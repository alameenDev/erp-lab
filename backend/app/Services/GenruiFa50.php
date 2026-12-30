<?php

namespace App\Services;

use App\Models\{DeviceResult, DeviceTestMapping as Mapping, Invoice, InvoiceTestRel, LabDevice};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class GenruiFa50
{
    public const ADAPTER = 'genrui_fa50';

    public static function authorizeDevice(LabDevice $device): void
    {
        abort_unless($device->bridgeSettings()['adapter'] === self::ADAPTER
            && MadinaDh3x::permits($device->lab_id_fk), 403, 'Incorrect FA50 device or laboratory.');
    }

    public static function isFrame(Request $request): bool
    {
        $raw = $request->input('raw_message');
        return is_string($raw) && preg_match('/^\s*MSH\|[^|\r]*\|\s*Genius\s*\|\s*FA50\s*\|/i', $raw);
    }

    /** FA50 PRO submits one reading per request, including its entire source frame.
     * OBX-4 is the assay. OBR-3 is not assumed to be an invoice barcode. */
    private function parse(string $raw, array $submitted, bool $manual = false): array
    {
        $lines = explode("\r", $raw);
        $header = explode('|', array_shift($lines));
        abort_if(strlen($raw) > 65535 || preg_match('/[\x00-\x0c\x0e-\x1f]/', $raw)
            || ($header[1] ?? '') !== '^~\\&' || ($header[8] ?? '') !== 'ORU^R01'
            || trim($header[9] ?? '') === '' || ($header[10] ?? '') !== 'P' || ($header[11] ?? '') !== '2.3.1',
            422, 'Invalid FA50 result header.');
        $order = null;
        $matches = [];
        $seen = [];
        foreach ($lines as $line) {
            $p = explode('|', $line);
            if ($line === '' || (in_array($p[0], ['PID', 'PV1'], true) && !$order)) continue;
            if ($p[0] === 'OBR') {
                abort_if(count($p) < 16 || (!$manual && trim($p[3]) === '' && trim($p[5]) === '') || trim($p[7]) === '',
                    422, 'Missing FA50 sample or analysis time.');
                $order = $p;
                continue;
            }
            abort_if(!$order || $p[0] !== 'OBX' || count($p) < 9 || trim($p[4]) === ''
                || mb_strlen($p[4]) > 255 || trim($p[5]) === ''
                || (trim($order[6]) !== '' && Mapping::normalize($order[6]) !== Mapping::normalize($p[4])),
                422, 'Invalid FA50 observation.');
            $name = trim($p[4]);
            $key = Mapping::keyFor($name, $p[6]);
            $group = json_encode([$order[3], $order[5], $key]);
            abort_if(isset($seen[$group]), 422, 'Repeated FA50 reading: review manually.');
            $seen[$group] = true;
            $values = ['value'=>$p[5], 'unit'=>$p[6], 'flags'=>$p[8],
                'reference_range'=>$p[7] === '0-0' ? '' : $p[7]];
            foreach ($values as $field => $value) {
                if (($submitted[$field] ?? '') !== $value) continue 2;
            }
            if (isset($submitted['test_name']) && $submitted['test_name'] !== $name) continue;
            $row = $values + ['test_code'=>Mapping::code($name), 'test_name'=>$name, 'result_status'=>$p[11] ?? ''];
            $sample = ['sample_id'=>$order[3], 'sample_number'=>$order[5], 'test_time'=>$order[7],
                'sample_type'=>$order[15], 'measurement_range'=>$p[14] ?? ''];
            $matches[] = [$row, $sample, $key, $p[2], $p[13] ?? null];
        }
        abort_unless(count($matches) === 1, 422, 'The selected FA50 reading must match exactly one observation.');
        return $matches[0];
    }

    /** Match the exact raw observation and keep the same resend identity as the standalone bridge. */
    public function basketReading(string $raw, array $submitted, bool $manual = false): array
    {
        abort_unless(preg_match('/^MSH\|[^|\r]*\|\s*Genius\s*\|\s*FA50\s*\|/i', $raw)
            && substr_count($raw, 'MSH|') === 1, 422, 'Not an FA50 message.');
        [$row,$sample,$key,$type,$repeat] = $this->parse($raw, $submitted, $manual);
        $review = self::reviewable($type,$row,$repeat,$manual && (int) config('madina.lab_id')===1010354);
        abort_unless($review || ($type === 'NM' && $row['result_status'] === 'F' && self::numeric($row)),
            422, 'FA50: unsupported value or status.');
        $delivery = hash('sha256', json_encode([self::ADAPTER,$sample,$key,$row,$type], JSON_THROW_ON_ERROR));
        return compact('row','sample','key','review','delivery');
    }

    private function invoice(LabDevice $device, string $barcode): ?Invoice
    {
        $found = Invoice::whereIn('lab_id_fk', app(AccountAccess::class)->tenantUserIds($device->lab))
            ->where('barcode', $barcode)->limit(2)->lockForUpdate()->get();
        return $found->count() === 1 && (string) $found[0]->barcode === $barcode ? $found[0] : null;
    }

    private static function numeric(array $row): bool
    {
        return (bool) preg_match('/^[+-]?(?:\d+(?:\.\d*)?|\.\d+)$/D', $row['value']);
    }

    // Observed FA50 text profile: OBX-13 echoes OBX-5. An empty OBX-11 is NOT final.
    private static function reviewable(string $type, array $row, ?string $repeat, bool $critical=false): bool
    {
        return $type === 'ST' && $row['result_status'] === '' && self::numeric($row)
            && $repeat === $row['value'] && trim($row['unit']) !== ''
            && in_array($row['flags'], $critical ? ['N','H','L','HH','LL','AA'] : ['N','H','L'], true);
    }

    private static function eligibleForReview(DeviceResult $result): bool
    {
        $meta = $result->instrument_metadata;
        $warnings = $meta['warnings'] ?? [];
        if (!in_array($result->status, ['matched','pending'], true)
            || ($result->parsed_results[0]['result_status'] ?? null) !== ''
            || ($warnings !== [] && $warnings !== ['النتيجة غير رقمية أو غير نهائية. راجع الجهاز قبل الإدخال اليدوي.'])
            || !hash_equals((string)$result->delivery_hash, hash('sha256', (string)$result->raw_message))) return false;
        try {
            [$row, $sample, $key, $type, $repeat] = (new self)->parse($result->raw_message, $result->parsed_results[0]);
            return self::reviewable($type, $row, $repeat) && $key === $meta['mapping_key']
                && $row['test_code'] === $result->parsed_results[0]['test_code'];
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            return false;
        }
    }

    public function receive(LabDevice $source, Request $request)
    {
        self::authorizeDevice($source);
        abort_unless(self::isFrame($request), 422, 'Expected a Genrui FA50 frame.');
        $data = $request->validate([
            'specimen_barcode'=>['required','string','regex:/^[A-Za-z0-9_-]{1,50}$/D'],
            'device_id'=>'sometimes|required|integer', 'raw_message'=>'required|string|max:65535',
            'parsed_results'=>'required|array|list|size:1', 'parsed_results.0'=>'required|array',
            'parsed_results.0.test_name'=>'sometimes|required|string|max:255',
            'parsed_results.0.value'=>'required|string|max:500', 'parsed_results.0.unit'=>'nullable|string|max:50',
            'parsed_results.0.flags'=>'nullable|string|max:20', 'parsed_results.0.reference_range'=>'nullable|string|max:255',
        ]);
        abort_if(isset($data['device_id']) && (int) $data['device_id'] !== $source->id, 409, 'FA50 device mismatch.');
        [$row, $sample, $key, $type, $repeat] = $this->parse($data['raw_message'], $data['parsed_results'][0]);
        $review = self::reviewable($type, $row, $repeat);
        $barcode = $data['specimen_barcode'];
        // Resends change MSH time and control ID. Never let a retry reassign a reading.
        $delivery = hash('sha256', json_encode([self::ADAPTER, $sample, $key, $row, $type], JSON_THROW_ON_ERROR));
        return DB::transaction(function () use ($source, $data, $row, $sample, $key, $barcode, $delivery, $type, $review) {
            $device = LabDevice::lockForUpdate()->findOrFail($source->id);
            self::authorizeDevice($device);
            ManualInbox::requireLegacy($device);
            abort_unless(hash_equals($device->api_token, $source->api_token), 401);
            $device->update(['last_seen_at'=>now(), 'status'=>'online']);
            $result = $device->deviceResults()->where('delivery_id', $delivery)->first();
            $duplicate = (bool) $result;
            if ($result) {
                abort_if($result->specimen_barcode !== $barcode, 409, 'FA50 reading already assigned to another barcode.');
            } else {
                Mapping::updateOrCreate(['device_id'=>$device->id, 'source_key'=>$key],
                    ['source_name'=>$row['test_name'], 'unit'=>trim($row['unit']), 'last_seen_at'=>now()]);
                $invoice = $this->invoice($device, $barcode);
                $warnings = [];
                if (!$review && ($type !== 'NM' || $row['result_status'] !== 'F' || !self::numeric($row))) {
                    $warnings[] = 'النتيجة غير رقمية أو غير نهائية. راجع الجهاز قبل الإدخال اليدوي.';
                }
                $result = $device->deviceResults()->create([
                    'delivery_id'=>$delivery, 'delivery_hash'=>hash('sha256', $data['raw_message']),
                    'specimen_barcode'=>$barcode, 'raw_message'=>$data['raw_message'], 'parsed_results'=>[$row],
                    'instrument_metadata'=>['adapter'=>self::ADAPTER, 'mapping_key'=>$key, 'orders'=>[$sample],
                        'review_required'=>$review, 'warnings'=>$warnings, 'barcode_source'=>'operator'],
                    'invoice_id_fk'=>$invoice?->id, 'status'=>$invoice ? 'matched' : 'pending',
                    'matched_at'=>$invoice ? now() : null, 'error_message'=>$warnings[0] ?? null,
                ]);
            }
            if ($review && $duplicate && self::eligibleForReview($result)) {
                $meta = $result->instrument_metadata;
                $meta['warnings'] = [];
                $meta['review_required'] = true;
                $result->update(['instrument_metadata'=>$meta, 'error_message'=>null]);
            }
            // Retry a previously unmatched delivery after the lab adds the code.
            if (in_array($result->status, ['matched','pending'], true)
                && empty($result->instrument_metadata['warnings'])) {
                $targets = Mapping::catalog($device)->where('interface_code', $row['test_code'])
                    ->lockForUpdate()->limit(2)->get();
                if ($targets->isNotEmpty()) {
                    try {
                        $test = $targets->first();
                        abort_if($targets->count() !== 1, 422, 'كود الربط مكرر في التحاليل.');
                        $legacy = Mapping::where('device_id',$device->id)->where('source_key',$key)
                            ->lockForUpdate()->value('test_id');
                        abort_if($legacy && (int)$legacy !== $test->id, 422, 'ربط الجهاز القديم يشير إلى تحليل مختلف.');
                        if ($review) {
                            $peers = $device->deviceResults()->where('specimen_barcode', $barcode)
                                ->where('id', '<>', $result->id)->whereIn('status', ['matched','pending','applied'])
                                ->whereRaw("JSON_UNQUOTE(JSON_EXTRACT(parsed_results, '$[0].test_code')) = ?", [$row['test_code']])->exists();
                            abort_if($peers, 422, 'توجد قراءة أخرى لهذا التحليل. راجع القراءات واختر الصحيحة من صندوق النتائج.');
                        }
                        $this->writeDraft($device, $result, $test, true);
                    } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
                        if ($e->getStatusCode() !== 422) throw $e;
                        $result->update(['error_message'=>$e->getMessage()]);
                    }
                }
            }
            // PRO's receipt describes invoice matching, not approval of a patient report.
            return response()->json(['id'=>$result->id, 'invoice_matched'=>(bool) $result->invoice_id_fk,
                'status'=>$result->invoice_id_fk ? 'matched' : 'pending', 'duplicate'=>$duplicate,
                'device_id'=>$device->id, 'applied'=>$result->status === 'applied'], 201);
        });
    }


    /** Current mapping for review, or the original frozen destination once applied. */
    public static function present(array $items): void
    {
        $rows = collect($items)->filter(fn ($r) => ($r->instrument_metadata['adapter'] ?? '') === self::ADAPTER);
        if ($rows->isEmpty()) return;
        $maps = Mapping::whereIn('device_id', $rows->pluck('device_id_fk'))
            ->whereIn('source_key', $rows->pluck('instrument_metadata.mapping_key'))->get()
            ->keyBy(fn ($m) => $m->device_id.':'.$m->source_key);
        $owner = MadinaDh3x::ownerId();
        $devices = LabDevice::whereIn('id', $rows->pluck('device_id_fk'))->where('lab_id_fk', $owner)->where('connection_config->bridge_adapter', self::ADAPTER)->get()->keyBy('id');
        $tests = $devices->isNotEmpty() ? Mapping::catalog($devices->first())
            ->whereIn('id', $maps->pluck('test_id'))->get(['id','name','unit'])->keyBy('id') : collect();
        $codes = $devices->isNotEmpty() ? Mapping::catalog($devices->first())
            ->whereIn('interface_code', $rows->pluck('parsed_results.0.test_code')->filter())
            ->get(['id','name','unit','interface_code'])->groupBy('interface_code') : collect();
        foreach ($rows as $row) {
            $map = $maps->get($row->device_id_fk.':'.$row->instrument_metadata['mapping_key']);
            $test = $map && $devices->has($row->device_id_fk) ? $tests->get($map->test_id) : null;
            if ($devices->has($row->device_id_fk) && self::eligibleForReview($row)) {
                $matches = $codes->get($row->parsed_results[0]['test_code'], collect());
                $target = $matches->count() === 1 ? $matches->first() : null;
                $row->review_required = true;
                $row->mapped_test = $target && (!$map?->test_id || $map->test_id === $target->id)
                    ? $target->only('id','name','unit') : null;
                $row->error_message = $row->mapped_test
                    ? (!empty($row->instrument_metadata['warnings']) ? null : $row->error_message)
                    : 'تحقق من كود الربط في إعدادات التحليل وعدم تعارضه مع ربط الجهاز.';
                continue;
            }
            $row->mapped_test = $row->instrument_metadata['applied_test'] ??
                ($test && trim((string) $test->unit) === $map->unit ? $test->only('id','name','unit') : null);
        }
    }

    public function apply(DeviceResult $source, Request $request)
    {
        $data = $request->validate(['mapped_test_id'=>'required|integer|min:1', 'replace_existing'=>'sometimes|declined']);
        return DB::transaction(function () use ($source, $data) {
            $device = LabDevice::lockForUpdate()->findOrFail($source->device_id_fk);
            self::authorizeDevice($device);
            $result = $device->deviceResults()->lockForUpdate()->findOrFail($source->id);
            $meta = $result->instrument_metadata;
            if (self::eligibleForReview($result)) {
                $code = $result->parsed_results[0]['test_code'];
                $targets = Mapping::catalog($device)->where('interface_code',$code)->lockForUpdate()->limit(2)->get();
                $legacy = Mapping::where('device_id',$device->id)->where('source_key',$meta['mapping_key'])
                    ->lockForUpdate()->value('test_id');
                abort_if($targets->count() !== 1 || $targets->first()->id !== (int)$data['mapped_test_id']
                    || ($legacy && (int)$legacy !== $targets->first()->id), 409, 'راجع كود ربط التحليل.');
                $meta['review_required'] = true;
                $meta['warnings'] = [];
                $result->instrument_metadata = $meta;
                $this->writeDraft($device, $result, $targets->first(), true, auth()->id());
                return response()->json(['applied_count'=>1, 'total_results'=>1]);
            }
            abort_if(!in_array($result->status, ['pending','matched'], true) || !empty($meta['warnings'])
                || !empty($meta['review_required']),
                422, 'النتيجة مطبّقة أو تحتاج إلى مراجعة يدوية.');
            $row = $result->parsed_results[0];
            $map = Mapping::where('device_id', $device->id)->where('source_key', $meta['mapping_key'])->lockForUpdate()->first();
            abort_if(!$map || !$map->test_id || $map->test_id !== (int) $data['mapped_test_id'],
                409, 'الربط غير موجود أو تغير. راجع ربط التحاليل أولاً.');
            $test = Mapping::catalog($device)->lockForUpdate()->find($map->test_id);
            abort_unless($test && $map->unit !== '' && trim((string) $test->unit) === $map->unit
                && trim($row['unit']) === $map->unit, 422, 'راجع تحليل النظام ووحدة القياس.');
            $this->writeDraft($device, $result, $test, false);
            return response()->json(['applied_count'=>1, 'total_results'=>1]);
        });
    }

    private function writeDraft($device, $result, $test, bool $automatic, ?int $operator = null): void
    {
        $meta = $result->instrument_metadata;
        $row = $result->parsed_results[0];
        $invoice = $this->invoice($device, $result->specimen_barcode);
        abort_if(!$invoice || ($result->invoice_id_fk && $result->invoice_id_fk != $invoice->id),
            422, 'لا توجد فاتورة واحدة مطابقة للباركود في المختبر.');
        abort_if($invoice->is_signed || $invoice->signed_by_id_fk || $invoice->reportActionStatus()['sent'] || $invoice->is_done,
            422, 'الفاتورة مكتملة أو موقعة أو مرسلة.');
        $targets = [];
        foreach (InvoiceTestRel::where('invoice_id_fk', $invoice->id)->lockForUpdate()->get() as $rel) {
            if ($rel->test_id_fk) {
                if ($rel->test_id_fk == $test->id) $targets[] = [$rel, null, null, null];
                continue;
            }
            foreach (['package_tests'=>'package_id_fk', 'test_group_tests'=>'test_group_id_fk'] as $field=>$fk) {
                if (!$rel->$fk) continue;
                $items = InvoiceTestItems::resolve($rel, $field);
                foreach ($items as $i=>$item) {
                    if (($item['test_id_fk'] ?? $item['id'] ?? null) == $test->id) {
                        $targets[] = [$rel, $field, $i, $items];
                    }
                }
            }
        }
        abort_unless(count($targets) === 1, 422, 'يجب أن يظهر التحليل المرتبط مرة واحدة في الفاتورة.');
        [$rel, $field, $index, $items] = $targets[0];
        $old = $field ? $items[$index] : $rel->toArray();
        abort_if($rel->is_done || $rel->to_lab_id_fk || !empty($old['is_done']) || !empty($old['is_special_test'])
            || ($old['result'] ?? '') !== '' || !empty($old['sub_tests'])
            || (!$automatic && isset($old['unit']) && trim($old['unit']) !== trim($row['unit']))
            || (isset($old['result_type_id_fk']) && $old['result_type_id_fk'] != $test->result_type_id_fk),
            422, 'التحليل مكتمل أو فيه نتيجة سابقة أو تختلف وحدته. لم يتم الاستبدال.');
        $snapshot = $automatic ? $this->readingFields($row, $test) : [];
        if ($field) {
            $items[$index] = array_replace($items[$index], $snapshot);
            $items[$index]['result'] = $row['value'];
            $items[$index]['is_done'] = false;
            $rel->$field = $items;
        } else {
            if ($automatic) $rel->fa50_reading = $snapshot + ['test_id'=>$test->id];
            $rel->result = $row['value'];
        }
        $rel->save();
        $invoice->update(['result_doc'=>null, 'pdf_qr_code'=>null]);
        $meta['applied_test'] = $test->only('id','name','unit');
        $meta['applied_by'] = $automatic ? $operator : auth()->id();
        if ($automatic) {
            $meta['applied_test']['unit'] = trim($row['unit']);
            $meta['automatic_code'] = $row['test_code'];
        }
        $result->error_message = null;
        $result->update(['invoice_id_fk'=>$invoice->id, 'matched_at'=>$result->matched_at ?? now(),
            'applied_at'=>now(), 'status'=>'applied', 'instrument_metadata'=>$meta, 'error_message'=>null]);
    }

    public function readingFields(array $row, $test): array
    {
        $unit = trim($row['unit']);
        $range = trim($row['reference_range']);
        $sameUnit = trim((string) $test->unit) === $unit;
        abort_if($unit === '' || (!$sameUnit && $range === ''), 422,
            'راجع وحدة الجهاز والمدى المرجعي قبل اعتماد القراءة.');
        $fields = ['unit'=>$unit];
        if ($range !== '') {
            $numeric = preg_match('/^([+-]?\d+(?:\.\d+)?)\s*[-–]\s*([+-]?\d+(?:\.\d+)?)$/uD', $range, $parts);
            abort_if($numeric && (float)$parts[1] > (float)$parts[2], 422, 'راجع مدى الجهاز.');
            $fields['test_reference_ranges'] = [[
                'from'=>$numeric ? $parts[1] : null, 'to'=>$numeric ? $parts[2] : null,
                'notes'=>$numeric ? null : $range, 'gender_id_fk'=>null, 'age_from'=>null, 'age_to'=>null,
                'age_unit_id_fk'=>null, 'test_reference_options'=>null,
            ]];
        }
        return $fields;
    }
}
