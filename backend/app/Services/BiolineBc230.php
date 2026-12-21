<?php

namespace App\Services;

use App\Models\{DeviceResult, DeviceTestMapping as Mapping, Invoice, InvoiceTestRel, LabDevice, Patient, Subscription};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class BiolineBc230
{
    public const ADAPTER = 'bioline_bc230';
    public const PRESETS = [
        'GLU'=>'mg/dL','CALCIUM'=>'mg/dL','TG'=>'mg/dL','CHOL'=>'mg/dL','ALB'=>'g/dL','CREAT'=>'mg/dL',
        'UREA'=>'mg/dL','BIL T'=>'mg/dL','ALP'=>'U/L','URIC A'=>'mg/dL','SGPT'=>'U/L',
    ];

    public static function authorizeDevice(LabDevice $device): void
    {
        abort_unless($device->bridgeSettings()['adapter'] === self::ADAPTER && $device->lab
            && !$device->lab->trashed() && (int) $device->lab->role_id === 2 && (int) $device->lab->status === 1,
            403, 'Active BC230 device required.');
        abort_unless(Subscription::where('lab_id_fk', $device->lab_id_fk)->whereIn('status',['active','trial'])
            ->where('end_date','>=',today()->toDateString())->exists(), 403, 'Lab subscription required.');
    }

    public static function source(string $name, string $unit): array
    {
        $name = trim($name);
        $unit = Mapping::bcUnit($unit);
        abort_if($name === '' || strtoupper($name) === 'DELETED' || $unit === '' ||
            preg_match('/[;\x00-\x1f]/', $name.$unit), 422, 'Invalid analyzer test or unit.');
        return ['source_key'=>Mapping::keyFor($name, $unit), 'source_name'=>$name, 'unit'=>$unit];
    }

    public static function parse(string $raw, int $occurrence): array
    {
        abort_if(preg_match('/[\x00-\x1f]/', $raw), 422, 'Expected one original BC230 line.');
        $parts = array_map('trim', explode(';', $raw));
        if (count($parts) === 8 && $parts[7] === '') array_pop($parts);
        abort_unless(count($parts) === 7, 422, 'Expected seven fields.');
        [$date,$name,$mode,$value,$unit,$pid,$remark] = $parts;
        $when = \DateTimeImmutable::createFromFormat('!d/m/y', $date);
        abort_unless($when && $when->format('d/m/y') === $date && $mode !== ''
            && mb_strlen($name) <= 100 && mb_strlen($unit) <= 50 && mb_strlen($pid) <= 100
            && mb_strlen($remark) <= 50 && strlen($value) <= 50
            && preg_match('/^[+-]?(?:\d+(?:\.\d*)?|\.\d+)$/D', $value), 422, 'Invalid BC230 reading.');
        $src = self::source($name, $unit);
        // Full history is resent. Position within the file is not a stable measurement ID.
        $fingerprint = hash('sha256', implode("\x1f", [...$parts, $occurrence]));
        return ['key'=>$src['source_key'], 'fingerprint'=>$fingerprint, 'unit'=>$src['unit'],
            'pid'=>$pid, 'mode'=>$mode, 'date'=>$date, 'row'=>['test_code'=>$name, 'test_name'=>$name,
                'value'=>$value, 'unit'=>$unit, 'flags'=>$remark, 'reference_range'=>'']];
    }

    public static function invoice(LabDevice $device, string $barcode, int $invoiceId, int $patientId): Invoice
    {
        $tenant = app(AccountAccess::class)->tenantUserIds($device->lab);
        $list = Invoice::whereIn('lab_id_fk', $tenant)->where('barcode', $barcode)->limit(2)->lockForUpdate()->get();
        $invoice = $list->first();
        abort_unless($list->count() === 1 && (string) $invoice->barcode === $barcode
            && (int) $invoice->id === $invoiceId && (int) $invoice->patient_id_fk === $patientId
            && !$invoice->is_signed && !$invoice->signed_by_id_fk && !$invoice->is_done && !$invoice->reportActionStatus()['sent'],
            422, 'Invoice closed, changed, or barcode not unique. Recheck patient and barcode.');
        $patient = Patient::whereIn('creator_id', $tenant)->whereHas('user', fn ($q) => $q->whereNull('users.deleted_at'))
            ->lockForUpdate()->find($patientId);
        abort_unless($patient && trim((string) $patient->user?->name) !== '', 422, 'Patient unavailable.');
        return $invoice->setRelation('patient', $patient);
    }

    public static function mapped(LabDevice $device, string $key, int $testId, string $unit)
    {
        $map = Mapping::where('device_id', $device->id)->where('source_key', $key)->lockForUpdate()->first();
        abort_unless($map && $map->test_id && $map->test_id === $testId && $map->unit === $unit,
            409, 'Mapping missing or changed. Sync tests again.');
        $test = Mapping::catalog($device)->lockForUpdate()->find($testId);
        abort_unless($test && Mapping::bcUnit((string) $test->unit) === $unit, 422, 'Invalid test or unit.');
        return $test;
    }

    /** Each location is retained: never guess between multiple occurrences of one ordered assay. */
    public static function targets(Invoice $invoice): array
    {
        $byTest = [];
        $related = [];
        foreach (['package.tests','package.testGroups.tests','testGroup.tests'] as $tests) {
            foreach (['lab','testGroup','category','durationUnit','sample','price_list_rel.priceList','resultType',
                'testReferenceRanges.gender','testReferenceRanges.ageUnit','questions.answerType'] as $relation) {
                $related[] = $tests.'.'.$relation;
            }
        }
        foreach (InvoiceTestRel::where('invoice_id_fk', $invoice->id)->with($related)->lockForUpdate()->get() as $rel) {
            if ($rel->test_id_fk) {
                $byTest[$rel->test_id_fk][] = [$rel,null,null,null];
                continue;
            }
            foreach (['package_tests'=>'package_id_fk','test_group_tests'=>'test_group_id_fk'] as $field=>$fk) {
                if (!$rel->$fk) continue;
                $items = InvoiceTestItems::resolve($rel, $field);
                foreach ($items as $i=>$item) {
                    $id = $item['test_id_fk'] ?? $item['id'] ?? null;
                    if ($id) $byTest[$id][] = [$rel,$field,$i,$items];
                }
            }
        }
        return $byTest;
    }

    public static function target(array $targets, $test): array
    {
        $matches = $targets[$test->id] ?? [];
        abort_unless(count($matches) === 1, 422, 'Missing or repeated invoice test: '.$test->name);
        [$rel,$field,$i,$items] = $matches[0];
        $item = $field ? $items[$i] : $rel->toArray();
        abort_if($rel->is_done || $rel->to_lab_id_fk || !empty($item['is_done']) || !empty($item['is_special_test'])
            || ($item['result'] ?? '') !== '' || !empty($item['sub_tests']) || !empty($item['fa50_reading'])
            || (isset($item['unit']) && Mapping::bcUnit((string) $item['unit']) !== Mapping::bcUnit($test->unit))
            || (isset($item['result_type_id_fk']) && $item['result_type_id_fk'] != $test->result_type_id_fk),
            422, 'Result already exists or invoice test changed: '.$test->name);
        return $matches[0];
    }

    public static function present(array $items): void
    {
        foreach ($items as $result) {
            $meta = $result->instrument_metadata;
            if (($meta['adapter'] ?? '') === self::ADAPTER) $result->mapped_test = $meta['target'];
        }
    }

    public function apply(DeviceResult $source, Request $request)
    {
        $data = $request->validate(['mapped_test_id'=>'required|integer|min:1', 'replace_existing'=>'sometimes|declined']);
        return DB::transaction(function () use ($source, $data) {
            $device = LabDevice::lockForUpdate()->findOrFail($source->device_id_fk);
            self::authorizeDevice($device);
            $result = $device->deviceResults()->lockForUpdate()->findOrFail($source->id);
            $m = $result->instrument_metadata;
            abort_unless($result->status === 'matched' && $result->invoice_id_fk
                && (int) $data['mapped_test_id'] === $m['target']['id'], 409, 'Review this delivery again.');
            $row = self::parse($result->raw_message, $m['occurrence']);
            abort_unless(hash_equals($row['fingerprint'], $result->delivery_id), 409, 'Reading changed.');
            $invoice = self::invoice($device, $result->specimen_barcode, $result->invoice_id_fk, $m['patient_id']);
            $test = self::mapped($device, $row['key'], $m['target']['id'], $row['unit']);
            [$rel,$field,$i,$items] = self::target(self::targets($invoice), $test);
            if ($field) {
                $items[$i]['result'] = $row['row']['value'];
                $items[$i]['is_done'] = false;
                $rel->$field = $items;
            } else {
                $rel->result = $row['row']['value'];
            }
            $rel->save();
            $invoice->update(['result_doc'=>null,'pdf_qr_code'=>null]);
            $result->update(['status'=>'applied','applied_at'=>now(),'instrument_metadata'=>$m + ['applied_by'=>auth()->id()]]);
            return response()->json(['applied_count'=>1,'total_results'=>1]);
        });
    }
}
