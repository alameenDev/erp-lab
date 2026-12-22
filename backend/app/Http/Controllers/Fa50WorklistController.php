<?php

namespace App\Http\Controllers;

use App\Models\{DeviceResult, DeviceTestMapping, Invoice, LabDevice, Patient};
use App\Services\{AccountAccess, GenruiFa50};
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Only the existing Madina FA50 device token can read this minimal worklist or submit a verified batch. */
final class Fa50WorklistController extends DeviceResultController
{
    private function fa50Device(Request $request): LabDevice
    {
        $device = $this->authenticateDevice($request);
        abort_unless($device, 401, 'Invalid device token.');
        GenruiFa50::authorizeDevice($device);
        abort_unless(Schema::hasTable('device_test_mappings'), 503, 'FA50 migration required.');
        return $device;
    }

    private function activePatients(array $tenant): Builder
    {
        return Patient::query()->whereIn('creator_id', $tenant)
            ->whereHas('user', fn ($q) => $q->whereNull('users.deleted_at'));
    }

    private function openInvoices(array $tenant): Builder
    {
        $q = Invoice::query()->whereIn('lab_id_fk', $tenant)
            ->whereNotNull('barcode')->where('barcode', '<>', '')
            ->whereNull('signed_by_id_fk')->whereNull('report_sent_at');
        foreach (['is_done', 'is_signed', 'sent_to_patient'] as $flag) {
            $q->where(fn ($part) => $part->where($flag, false)->orWhereNull($flag));
        }
        return $q;
    }

    public function worklist(Request $request)
    {
        $device = $this->fa50Device($request);
        $data = $request->validate(['q'=>'nullable|string|max:100', 'page'=>'sometimes|integer|min:1|max:10000']);
        $tenant = app(AccountAccess::class)->tenantUserIds($device->lab);
        $q = trim($data['q'] ?? '');
        $patients = $this->activePatients($tenant);
        if ($q !== '') {
            // Bound parameters, not dynamic SQL. Barcode search is exact; names/code may be partial.
            $patients->where(function ($p) use ($q, $tenant) {
                $p->whereHas('user', fn ($u) => $u->whereNull('users.deleted_at')->where('name', 'like', '%'.$q.'%'))
                    ->orWhere('code', 'like', '%'.$q.'%')
                    ->orWhereIn('id', $this->openInvoices($tenant)->where('barcode', $q)->select('patient_id_fk'));
                if (ctype_digit($q) && strlen($q) <= 16) $p->orWhere('patients.id', (int) $q);
            });
        }
        $page = $patients->with('user:id,name,deleted_at')->orderByDesc('id')
            ->simplePaginate(25, ['id','user_id','code'], 'page', $data['page'] ?? 1);
        $rows = [];
        foreach ($page->items() as $patient) {
            $name = trim((string) $patient->user?->name);
            if ($name === '') continue;
            $invoices = $this->openInvoices($tenant)->where('patient_id_fk', $patient->id)
                ->orderByRaw('CASE WHEN barcode = ? THEN 0 ELSE 1 END', [$q])->orderByDesc('id')
                ->limit(20)->get(['id','barcode','registration_date','created_at']);
            $eligible = $invoices->filter(fn ($inv) => preg_match('/^[A-Za-z0-9_-]{1,50}$/D', (string) $inv->barcode));
            $person = ['patient_id'=>(int) $patient->id, 'patient_name'=>$name, 'patient_code'=>(string) ($patient->code ?? '')];
            if ($eligible->isEmpty()) {
                $rows[] = $person + ['invoice_id'=>null, 'barcode'=>'', 'invoice_date'=>''];
                continue;
            }
            foreach ($eligible as $invoice) {
                $rows[] = $person + ['invoice_id'=>(int) $invoice->id, 'barcode'=>(string) $invoice->barcode,
                    'invoice_date'=>$invoice->registration_date?->toDateString() ?? $invoice->created_at?->toDateString() ?? ''];
            }
        }
        return response()->json([
            'protocol'=>'fa50-worklist-v1','device_id'=>(int) $device->id,'lab_id'=>(int) $device->lab_id_fk,
            'lab_name'=>(string) $device->lab?->name,'device_name'=>(string) $device->name,
            'rows'=>$rows,'page'=>$page->currentPage(),'has_more'=>$page->hasMorePages(),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function batch(Request $request)
    {
        $source = $this->fa50Device($request);
        abort_if(strlen($request->getContent()) > 1048576, 413, 'Batch exceeds 1 MiB.');
        $data = $request->validate([
            'device_id'=>'required|integer|min:1', 'lab_id'=>'required|integer|min:1',
            'invoice_id'=>'required|integer|min:1', 'patient_id'=>'required|integer|min:1',
            'specimen_barcode'=>['required','string','regex:/^[A-Za-z0-9_-]{1,50}$/D'],
            'readings'=>'required|array|list|min:1|max:20',
            'readings.*.client_id'=>['required','string','distinct','regex:/^[a-f0-9]{64}$/D'],
            'readings.*.raw_message'=>'required|string|max:65535',
            'readings.*.parsed_results'=>'required|array|list|size:1',
            'readings.*.parsed_results.0.test_name'=>'required|string|max:255',
            'readings.*.parsed_results.0.value'=>'required|string|max:500',
            'readings.*.parsed_results.0.unit'=>'present|nullable|string|max:50',
            'readings.*.parsed_results.0.flags'=>'present|nullable|string|max:20',
            'readings.*.parsed_results.0.reference_range'=>'present|nullable|string|max:255',
        ]);
        abort_unless((int) $data['device_id'] === (int) $source->id && (int) $data['lab_id'] === (int) $source->lab_id_fk,
            409, 'Device or laboratory mismatch.');
        // Outer transaction rolls back all readings if even one is invalid. Nested FA50 receive
        // uses the existing raw-HL7 verification, idempotency key and mapping discovery.
        $receipt = DB::transaction(function () use ($source, $data) {
            $device = LabDevice::lockForUpdate()->findOrFail($source->id);
            \App\Services\ManualInbox::requireLegacy($device);
            GenruiFa50::authorizeDevice($device);
            abort_unless(hash_equals($device->api_token, $source->api_token)
                && (int) $device->lab_id_fk === (int) $data['lab_id'], 401, 'Device changed.');
            $tenant = app(AccountAccess::class)->tenantUserIds($device->lab);
            $patient = $this->activePatients($tenant)->lockForUpdate()->find($data['patient_id']);
            abort_unless($patient, 422, 'Patient is no longer available in this laboratory.');
            $barcode = $data['specimen_barcode'];
            $candidates = Invoice::whereIn('lab_id_fk', $tenant)->where('barcode', $barcode)->limit(2)->lockForUpdate()->get();
            abort_unless($candidates->count() === 1 && (string) $candidates[0]->barcode === $barcode
                && (int) $candidates[0]->id === (int) $data['invoice_id']
                && (int) $candidates[0]->patient_id_fk === (int) $patient->id
                && $this->openInvoices($tenant)->whereKey($candidates[0]->id)->exists(),
                422, 'Invoice changed, is closed, or barcode is not unique. Refresh patient selection.');
            $invoice = $candidates[0];
            $assays = [];
            $receipts = [];
            foreach ($data['readings'] as $row) {
                $name = DeviceTestMapping::normalize($row['parsed_results'][0]['test_name']);
                abort_if(isset($assays[$name]), 422, 'Multiple readings for one assay: select only one after review.');
                $assays[$name] = true;
                $inner = Request::create('/api/device/results', 'POST', [
                    'device_id'=>(int) $device->id, 'specimen_barcode'=>$barcode,
                    'raw_message'=>$row['raw_message'], 'parsed_results'=>$row['parsed_results'],
                ]);
                $response = app(GenruiFa50::class)->receive($device, $inner);
                $r = $response->getData(true);
                abort_unless($response->getStatusCode() === 201 && ($r['invoice_matched'] ?? false) === true
                    && ($r['status'] ?? '') === 'matched' && (int) ($r['device_id'] ?? 0) === (int) $device->id,
                    409, 'Reading could not be matched to the selected invoice.');
                $stored = DeviceResult::where('device_id_fk', $device->id)->findOrFail($r['id']);
                abort_unless((int) $stored->invoice_id_fk === (int) $invoice->id
                    && (string) $stored->specimen_barcode === $barcode, 409, 'Prior reading has a different invoice.');
                $receipts[] = ['client_id'=>$row['client_id'], 'id'=>(int) $stored->id,
                    'status'=>'matched','duplicate'=>(bool) ($r['duplicate'] ?? false),'applied'=>(bool) ($r['applied'] ?? false)];
            }
            return [
                'protocol'=>'fa50-batch-v1','device_id'=>(int) $device->id,'lab_id'=>(int) $device->lab_id_fk,
                'invoice_id'=>(int) $invoice->id,'patient_id'=>(int) $patient->id,'barcode'=>$barcode,'results'=>$receipts,
            ];
        });
        return response()->json($receipt, 201)->header('Cache-Control', 'private, no-store');
    }
}
