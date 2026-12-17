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
    private function parse(string $raw, array $submitted): array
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
                abort_if(count($p) < 16 || (trim($p[3]) === '' && trim($p[5]) === '') || trim($p[7]) === '',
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
            $matches[] = [$row, $sample, $key, $p[2]];
        }
        abort_unless(count($matches) === 1, 422, 'The selected FA50 reading must match exactly one observation.');
        return $matches[0];
    }

    private function invoice(LabDevice $device, string $barcode): ?Invoice
    {
        $found = Invoice::whereIn('lab_id_fk', app(AccountAccess::class)->tenantUserIds($device->lab))
            ->where('barcode', $barcode)->limit(2)->lockForUpdate()->get();
        return $found->count() === 1 && (string) $found[0]->barcode === $barcode ? $found[0] : null;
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
        [$row, $sample, $key, $type] = $this->parse($data['raw_message'], $data['parsed_results'][0]);
        $barcode = $data['specimen_barcode'];
        // Resends change MSH time and control ID. Never let a retry reassign a reading.
        $delivery = hash('sha256', json_encode([self::ADAPTER, $sample, $key, $row, $type], JSON_THROW_ON_ERROR));
        return DB::transaction(function () use ($source, $data, $row, $sample, $key, $barcode, $delivery, $type) {
            $device = LabDevice::lockForUpdate()->findOrFail($source->id);
            self::authorizeDevice($device);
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
                if ($type !== 'NM' || $row['result_status'] !== 'F' || !preg_match('/^[+-]?(?:\d+(?:\.\d*)?|\.\d+)$/D', $row['value'])) {
                    $warnings[] = 'النتيجة غير رقمية أو غير نهائية. راجع الجهاز قبل الإدخال اليدوي.';
                }
                $result = $device->deviceResults()->create([
                    'delivery_id'=>$delivery, 'delivery_hash'=>hash('sha256', $data['raw_message']),
                    'specimen_barcode'=>$barcode, 'raw_message'=>$data['raw_message'], 'parsed_results'=>[$row],
                    'instrument_metadata'=>['adapter'=>self::ADAPTER, 'mapping_key'=>$key, 'orders'=>[$sample],
                        'warnings'=>$warnings, 'barcode_source'=>'operator'],
                    'invoice_id_fk'=>$invoice?->id, 'status'=>$invoice ? 'matched' : 'pending',
                    'matched_at'=>$invoice ? now() : null, 'error_message'=>$warnings[0] ?? null,
                ]);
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
        foreach ($rows as $row) {
            $map = $maps->get($row->device_id_fk.':'.$row->instrument_metadata['mapping_key']);
            $test = $map && $devices->has($row->device_id_fk) ? $tests->get($map->test_id) : null;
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
            abort_if(!in_array($result->status, ['pending','matched'], true) || !empty($meta['warnings']),
                422, 'النتيجة مطبّقة أو تحتاج إلى مراجعة يدوية.');
            $row = $result->parsed_results[0];
            $map = Mapping::where('device_id', $device->id)->where('source_key', $meta['mapping_key'])->lockForUpdate()->first();
            abort_if(!$map || !$map->test_id || $map->test_id !== (int) $data['mapped_test_id'],
                409, 'الربط غير موجود أو تغير. راجع ربط التحاليل أولاً.');
            $test = Mapping::catalog($device)->lockForUpdate()->find($map->test_id);
            abort_unless($test && $map->unit !== '' && trim((string) $test->unit) === $map->unit
                && trim($row['unit']) === $map->unit, 422, 'راجع تحليل النظام ووحدة القياس.');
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
                || (isset($old['unit']) && trim($old['unit']) !== $map->unit)
                || (isset($old['result_type_id_fk']) && $old['result_type_id_fk'] != $test->result_type_id_fk),
                422, 'التحليل مكتمل أو فيه نتيجة سابقة أو تختلف وحدته. لم يتم الاستبدال.');
            if ($field) {
                $items[$index]['result'] = $row['value'];
                $items[$index]['is_done'] = false;
                $rel->$field = $items;
            } else {
                $rel->result = $row['value'];
            }
            $rel->save();
            $invoice->update(['result_doc'=>null, 'pdf_qr_code'=>null]);
            $meta['applied_test'] = $test->only('id','name','unit');
            $meta['applied_by'] = auth()->id();
            $result->update(['invoice_id_fk'=>$invoice->id, 'matched_at'=>$result->matched_at ?? now(),
                'applied_at'=>now(), 'status'=>'applied', 'instrument_metadata'=>$meta, 'error_message'=>null]);
            return response()->json(['applied_count'=>1, 'total_results'=>1]);
        });
    }
}
