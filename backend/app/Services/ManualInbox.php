<?php

namespace App\Services;

use App\Models\{DeviceTestMapping as Mapping, LabDevice, Test};
use App\Services\{BiolineBc230 as BC, GenruiFa50 as FA, MadinaDh3x as DH};
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

final class ManualInbox
{
    public const MODELS = [BC::ADAPTER, FA::ADAPTER, DH::ADAPTER];

    public static function available(int $lab): bool
    {
        return $lab > 0 && (string) config('madina.lab_id') === (string) $lab;
    }

    public static function enabled(int $lab, bool $lock = false): bool
    {
        if (!self::available($lab)) return false;
        $q = DB::table('manual_device_settings')->where('lab_id',$lab);
        return (bool) ($lock ? $q->lockForUpdate() : $q)->value('enabled');
    }

    public static function requireLegacy(LabDevice $device): void
    {
        abort_if(self::enabled($device->lab_id_fk) && in_array($device->bridgeSettings()['adapter'],self::MODELS,true),409,'Manual selection enabled. Use Manual Relay.');
    }

    public static function readings(int $lab)
    {
        return DB::table('manual_device_readings')->where('lab_id',$lab);
    }

    private static function parse(LabDevice $device, array $item): array
    {
        $kind = $item['adapter'];
        $raw = $item['raw'];
        $related = $hold = null;
        $flags = '';
        $number = '';
        if ($kind === BC::ADAPTER) {
            abort_unless(($item['checksum_verified'] ?? false) === true && isset($item['occurrence'],$item['line'],$item['batch_hash']),422,'BC230 checksum or batch missing.');
            $source = BC::parse($raw,$item['occurrence']);
            $delivery = $source['fingerprint'];
            abort_unless(hash_equals($delivery,$item['client_id']),422,'Invalid BC230 fingerprint.');
            $sample = $source['pid'];
            $row = $source['row'];
            $flags = $row['flags'];
            $time = $source['date'];
        } elseif ($kind === FA::ADAPTER) {
            $source = app(FA::class)->basketReading($raw,['test_name'=>$item['name']]+$item,true);
            $delivery = $source['delivery'];
            $row = $source['row'];
            $flags = trim($row['flags'].($source['review'] ? ' • ST / مراجعة يدوية' : ''));
            $sample = trim($source['sample']['sample_id']);
            $number = trim($source['sample']['sample_number']);
            $time = $source['sample']['test_time'];
            // Only observations physically under one order in this exact frame; never join by PID alone.
            if ($sample !== '' && $number !== '' && substr_count($raw,"\rOBR|") === 1) {
                $related = hash('sha256',$device->id."\0".$raw);
            }
        } else {
            ['meta'=>$meta,'rows'=>$rows,'sample'=>$sample] = LabBasket::parsePanel($item,true);
            $delivery = $meta['dh3x_identity'];
            abort_unless(hash_equals($delivery,$item['client_id']),422,'Invalid CBC identity.');
            $row = ['test_name'=>'CBC','value'=>(string) count($rows),'unit'=>'panel'];
            $time = $meta['orders'][0]['analysis_time'];
            $flags = implode(' • ',array_column($meta['comments'],'text'));
            if ($meta['dh3x_hold']) $hold = implode(' ',$meta['warnings']);
        }
        $name = $row['test_name'];
        $unit = $row['unit'];
        $value = $row['value'];
        abort_unless($item['sample'] === $sample && $item['name'] === $name && $item['unit'] === $unit
            && $item['value'] === $value && mb_strlen($name)<=255 && trim($unit)!=='' && mb_strlen($unit)<=50,
            422,'Reading differs from source or has no unit.');
        return compact('delivery','sample','name','unit','value','related','hold','flags','number','time');
    }

    /** Called with device row locked. A retry returns the existing receipt, never another option. */
    public static function capture(LabDevice $device, array $item, ?array &$fresh = null): array
    {
        $lab = $device->lab_id_fk;
        $kind = $item['adapter'];
        try {
            $data = self::parse($device,$item);
        } catch (HttpExceptionInterface $e) {
            if ($e->getStatusCode() !== 422) throw $e;
            $data = ['delivery'=>hash('sha256',"held\0".$item['raw']."\0".$item['client_id']),
                'hold'=>mb_substr($e->getMessage(),0,500),'flags'=>'','number'=>'','time'=>'']
                + array_intersect_key($item,array_flip(['sample','name','unit','value']));
        }
        $receipt = ['client_id'=>$item['client_id']];
        $prior = self::readings($lab)->where('device_id',$device->id)->where('delivery',$data['delivery'])->first();
        if ($prior) return $receipt + ['id'=>$prior->id,'held'=>(bool)$prior->hold];
        $data = self::classify($device,$kind,$data);
        $item['sample_number'] = $data['number'];
        $item['measurement_time'] = $data['time'];
        unset($data['time'],$data['number']);
        $id = DB::table('manual_device_readings')->insertGetId($data + [
            'lab_id'=>$lab,'device_id'=>$device->id,'adapter'=>$kind,'device'=>$device->name,
            'payload'=>json_encode($item,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),'received_at'=>now(),
        ]);
        if ($fresh !== null && empty($data['hold'])) $fresh[] = $id;
        return $receipt + ['id'=>$id,'held'=>!empty($data['hold'])];
    }

    /** Re-check a stored original with current rules. Damaged or incomplete frames stay held. */
    public static function recheck(LabDevice $device, object $row): void
    {
        try {
            $data = self::parse($device,json_decode($row->payload,true,flags:JSON_THROW_ON_ERROR));
        } catch (HttpExceptionInterface) {
            return;
        }
        if (!hash_equals($row->delivery,$data['delivery'])) return;
        if (empty($data['hold'])) $data = self::classify($device,$row->adapter,$data);
        if (!empty($data['hold'])) return;
        self::readings($device->lab_id_fk)->where('id',$row->id)->whereNull('applied_at')->whereNull('archived_at')->whereNotNull('hold')
            ->update(['hold'=>null,'source_key'=>$data['source_key'],'flags'=>$data['flags']]);
    }

    /** Called with device row locked. */
    private static function classify(LabDevice $device, string $kind, array $data): array
    {
        $data['source_key'] = null;
        if (empty($data['hold'])) {
            $unit = $kind === BC::ADAPTER ? Mapping::bcUnit($data['unit']) : trim($data['unit']);
            $key = Mapping::keyFor($data['name'],$unit);
            $mapping = Mapping::firstOrNew(['device_id'=>$device->id,'source_key'=>$key]);
            $mapping->fill(['source_name'=>$data['name'],'unit'=>$unit,'last_seen_at'=>now()]);
            if (!$mapping->exists && $kind !== BC::ADAPTER) {
                $catalog = $kind === DH::ADAPTER ? Test::whereIn('lab_id_fk',app(AccountAccess::class)->tenantUserIds($device->lab)) : Mapping::catalog($device);
                $code = $kind === DH::ADAPTER ? $device->bridgeSettings()['cbc_interface_code'] : Mapping::code($data['name']);
                $matches = $code !== '' ? $catalog->where('interface_code',$code)->limit(2)->get() : collect();
                if ($matches->count()===1 && (string)$matches[0]->interface_code===$code
                    && ($kind===DH::ADAPTER || trim((string)$matches[0]->unit)===$unit)
                    && !Mapping::where('device_id',$device->id)->where('test_id',$matches[0]->id)->exists()) {
                    $mapping->test_id = $matches[0]->id;
                }
            }
            $mapping->save();
            $data['source_key'] = $key;
            $column = $kind === DH::ADAPTER ? 'instrument_metadata->dh3x_identity' : 'delivery_id';
            if ($device->deviceResults()->where($column,$data['delivery'])->exists()) $data['hold']='سبق استلامها عبر الربط القديم';
        }
        return $data;
    }
}
