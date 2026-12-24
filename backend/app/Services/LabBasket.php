<?php

namespace App\Services;

use App\Models\{DeviceTestMapping as Mapping, Invoice, LabDevice, Test};
use App\Services\{BiolineBc230 as BC, GenruiFa50 as FA, MadinaDh3x as DH};

final class LabBasket
{
    public static function panelTest(LabDevice $device, string $code, int $testId): Test
    {
        $tests = Test::whereIn('lab_id_fk',app(AccountAccess::class)->tenantUserIds($device->lab))
            ->where('interface_code',$code)->lockForUpdate()->limit(2)->get();
        abort_unless($tests->count()===1 && (string)$tests->first()->interface_code===$code
            && $tests->first()->id===$testId,422,'CBC: select a unique matching interface code.');
        return $tests->first();
    }

    public static function parsePanel(array $item, bool $manual = false): array
    {
        abort_unless(DH::supportsPng(),503,'PHP GD/PNG is required for CBC.');
        $raw = $item['raw'];
        $rows = [];
        $sample = '';
        foreach (explode("\r",$raw) as $line) {
            $p = explode('|',$line);
            if ($p[0]==='OBR') $sample = trim(explode('^',$p[3] ?? '')[0]);
            if ($p[0]!=='OBX' || ($p[2] ?? '')!=='NM' || count($p)<12) continue;
            $name = explode('^',$p[3])[1] ?? '';
            if (!in_array($name, DH::measurementNames(), true)) continue;
            $rows[] = ['test_code'=>$name,'test_name'=>$name,'value'=>$p[5],'raw_value'=>$p[5],'unit'=>$p[6],
                'flags'=>$p[8],'reference_range'=>$p[7],'result_status'=>$p[11],'research_only'=>false];
        }
        try {
            $verified = DH::verify(['raw_message'=>$raw,'specimen_barcode'=>$sample,'parsed_results'=>$rows], $manual);
        } catch (\InvalidArgumentException $e) {
            abort(422,$e->getMessage());
        }
        $meta = $verified['instrument_metadata'];
        return compact('meta','sample','rows');
    }

    /** Autosave stores an empty editor as {"html":"<p></p>","text":null}; that is not a result. */
    public static function blankContent(mixed $content): bool
    {
        for ($i = 0; $i < 2 && is_string($content); $i++) {
            $decoded = json_decode($content,true);
            if ($decoded === null && trim($content) !== 'null') break;
            $content = $decoded;
        }
        if ($content === null || $content === []) return true;
        if (is_string($content)) $content = ['html'=>$content];
        if (!is_array($content)) return false;
        foreach ($content as $key=>$value) {
            if ($value === null || $value === '' || $value === []) continue;
            if (!in_array($key,['html','text'],true) || !is_string($value)
                || preg_match('/<(?!\/?(?:p|br|div|span)\b)[a-z]/i',$value)) return false;
            $plain = html_entity_decode(strip_tags($value),ENT_QUOTES|ENT_HTML5,'UTF-8');
            if (preg_replace('/[\s\x{00A0}\x{200B}\x{FEFF}]+/u','',$plain) !== '') return false;
        }
        return true;
    }

    private function panel(LabDevice $device, array $item, array $targets, bool $manual): array
    {
        $raw = $item['raw'];
        ['meta'=>$meta,'sample'=>$sample,'rows'=>$rows] = self::parsePanel($item,$manual);
        abort_if($meta['dh3x_hold'],422,'DH3x: '.implode(' ',$meta['warnings']));
        $delivery = hash('sha256',$raw);
        abort_unless(hash_equals($meta['dh3x_identity'],$item['client_id']),422,'CBC changed.');
        abort_if($device->deviceResults()->where('instrument_metadata->dh3x_identity',$meta['dh3x_identity'])->exists(),
            409,'CBC already received.');
        $code = $device->bridgeSettings()['cbc_interface_code'];
        $test = self::panelTest($device,$code,$item['test_id']);
        $locations = $targets[$test->id] ?? [];
        abort_unless(count($locations)===1,422,'CBC missing or repeated in invoice.');
        [$rel,$field,$idx,$items] = $locations[0];
        $old = $field ? $items[$idx] : $rel->toArray();
        abort_if($rel->to_lab_id_fk || $rel->is_done || !empty($old['is_done']),422,'تحليل CBC مغلق أو محوّل لمختبر آخر. افتحه للتعديل أولاً.');
        abort_if(!self::blankContent($old['content'] ?? null) || !empty($old['fa50_reading'])
            || app(BridgeCbcService::class)->hasValues($old),422,'تحليل CBC يحتوي نتيجة سابقة.');
        $summary = ['value'=>(string)count($rows),'unit'=>'panel','name'=>'CBC',
            'alerts'=>array_column($meta['comments'],'text'),'review'=>true];
        return compact('rows','meta','sample','delivery','test','summary');
    }

    private function chemistry(LabDevice $device, array $item): array
    {
        abort_unless(isset($item['line'],$item['batch_hash'],$item['occurrence'],$item['checksum_verified']),
            422,'Missing BC230 transfer details.');
        $parsed = BC::parse($item['raw'],$item['occurrence']);
        $delivery = $parsed['fingerprint'];
        abort_unless(hash_equals($delivery,$item['client_id']),422,'BC230 reading changed.');
        $test = BC::mapped($device,$parsed['key'],$item['test_id'],$parsed['unit']);
        $sample = $parsed['pid'];
        $rows = [$parsed['row']];
        $meta = ['adapter'=>BC::ADAPTER,'mapping_key'=>$parsed['key'],'occurrence'=>$item['occurrence'],
            'orders'=>[['pid'=>$sample,'mode'=>$parsed['mode'],'date'=>$parsed['date'],'source'=>'manual',
                'line'=>$item['line'],'batch_hash'=>$item['batch_hash']]]];
        return compact('rows','meta','sample','delivery','test');
    }

    private function hormone(LabDevice $device, array $item, bool $manual): array
    {
        $source = app(FA::class)->basketReading($item['raw'], ['test_name'=>$item['name']]+$item,$manual);
        $row = $source['row'];
        $unit = trim($row['unit']);
        $test = Mapping::catalog($device)->lockForUpdate()->find($item['test_id']);
        $explicit = Mapping::where('device_id',$device->id)->where('source_key',$source['key'])->lockForUpdate()->value('test_id');
        $codes = Mapping::catalog($device)->where('interface_code',$row['test_code'])->lockForUpdate()->limit(2)->pluck('id');
        abort_unless($test && $unit!=='' && trim((string)$test->unit)===$unit
            && ($explicit || $codes->isNotEmpty()) && (!$explicit || (int)$explicit===$test->id)
            && ($codes->isEmpty() || ($codes->count()===1 && (int)$codes->first()===$test->id)),
            422,'FA50: check mapping, link code and unit for '.$row['test_name']);
        $meta = ['adapter'=>FA::ADAPTER,'mapping_key'=>$source['key'],'review_required'=>$source['review'],
            'warnings'=>[],'orders'=>[$source['sample']],'barcode_source'=>'operator'];
        return ['rows'=>[$row],'meta'=>$meta,'sample'=>trim($source['sample']['sample_id']),
            'delivery'=>$source['delivery'],'test'=>$test];
    }

    public function prepare(Invoice $invoice,array $devices,array $input,bool $manual = false): array
    {
        $targets = BC::targets($invoice);
        $samples = $selection = $types = [];
        foreach ($input['items'] as $item) {
            $device = $devices[$item['device_id']];
            $kind = $device->bridgeSettings()['adapter'];
            abort_if($kind!==$item['adapter'] || strlen($item['raw'])>65535
                || ($types[$kind] ?? $device->id)!==$device->id,422,'Unexpected device or message size.');
            $types[$kind] = $device->id;
            $entry = match ($kind) {
                BC::ADAPTER=>$this->chemistry($device,$item),
                FA::ADAPTER=>$this->hormone($device,$item,$manual),
                DH::ADAPTER=>$this->panel($device,$item,$targets,$manual),
            };
            $sample = $entry['sample'];
            abort_if($sample!==$item['sample'] || ($samples[$kind] ?? $sample)!==$sample,
                422,'Different sample IDs on the same analyzer.');
            $samples[$kind] = $sample;
            if ($sample!=='' && $sample!==$input['barcode']) {
                $tenant = app(AccountAccess::class)->tenantUserIds($device->lab);
                abort_if(Invoice::whereIn('lab_id_fk',$tenant)->where('barcode',$sample)->lockForUpdate()->first(),
                    422,'Sample already identifies another invoice.');
                abort_if(trim($input['reason'] ?? '')==='',422,'Verify the sample and enter a reason for manual assignment.');
            }
            $test = $entry['test'];
            abort_if($device->deviceResults()->where('delivery_id',$entry['delivery'])->exists(),
                409,'Reading already received: '.$test->name);
            if ($kind!==DH::ADAPTER) {
                BC::target($targets,$test);
                $row = $entry['rows'][0];
                $entry['summary'] = ['name'=>$row['test_name'],'value'=>$row['value'],'unit'=>$row['unit'],
                    'alerts'=>array_filter([$row['flags']]),'review'=>$entry['meta']['review_required'] ?? false];
            }
            foreach (['name','value','unit'] as $field) {
                abort_unless($item[$field]===$entry['summary'][$field],422,'Displayed reading differs from source.');
            }
            $entry['summary'] += ['client_id'=>$item['client_id'],'target'=>$test->name,'test_id'=>$test->id,
                'sample'=>$sample,'device_id'=>$device->id];
            $selection[] = $entry + compact('item','device','kind');
        }
        return $selection;
    }

    /** The caller holds all device and invoice locks. Re-read JSON snapshots after every write. */
    public static function write(Invoice $invoice,array $selection,array $input,?int $operator): array
    {
        $results = [];
        foreach ($selection as $entry) {
            $test = $entry['test'];
            $item = $entry['item'];
            $meta = $entry['meta'] + ['submission'=>$input['submission_id'],'patient_id'=>$invoice->patient_id_fk,
                'applied_by'=>$operator,'target'=>$test->only('id','name','unit'),'applied_test'=>$test->only('id','name','unit'),
                'assignment_reason'=>$input['reason'] ?? '','source_id'=>$entry['sample'],'basket'=>true];
            if ($entry['kind']===BC::ADAPTER) {
                $meta['orders'][0] += ['operator'=>(string)$operator,'reason'=>$meta['assignment_reason']];
            }
            if ($operator === null) {
                $meta['barcode_source'] = 'exact_device_barcode';
                if ($entry['kind'] === BC::ADAPTER) $meta['orders'][0]['source'] = 'barcode';
            }
            $result = $entry['device']->deviceResults()->create([
                'delivery_id'=>$entry['delivery'],'delivery_hash'=>hash('sha256',$item['raw']),
                'specimen_barcode'=>$input['barcode'],'invoice_id_fk'=>$invoice->id,
                'matched_at'=>now(),'raw_message'=>$item['raw'],'parsed_results'=>$entry['rows'],
                'instrument_metadata'=>$meta,'status'=>'matched',
            ]);
            if ($entry['kind']===DH::ADAPTER) {
                $outcome = app(BridgeCbcService::class)->apply($result);
                abort_unless($outcome['applied'],422,$outcome['message'] ?? 'CBC not applied.');
            } else {
                [$rel,$field,$index,$items] = BC::target(BC::targets($invoice),$test);
                $row = $entry['rows'][0];
                $fields = $entry['kind']===FA::ADAPTER ? app(FA::class)->readingFields($row,$test) : [];
                if ($field) {
                    $items[$index] = array_replace($items[$index],$fields,['result'=>$row['value'],'is_done'=>false]);
                    $rel->$field = $items;
                } else {
                    if ($fields) $rel->fa50_reading = $fields+['test_id'=>$test->id];
                    $rel->result = $row['value'];
                }
                $rel->save();
                $result->update(['status'=>'applied','applied_at'=>now()]);
            }
            $results[] = ['client_id'=>$item['client_id'],'test_id'=>$test->id,'device_id'=>$entry['device']->id,
                'id'=>$result->id,'status'=>'applied'];
        }
        $invoice->update(['result_doc'=>null,'pdf_qr_code'=>null,'result_date'=>null]);
        return $results;
    }
}
