<?php

namespace App\Http\Controllers;

use App\Models\{DeviceTestMapping as Mapping, Invoice, LabDevice};
use App\Services\{AccountAccess, BiolineBc230 as BC};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class Bc230Controller extends DeviceResultController
{
    private function device(Request $request, bool $lock = false): LabDevice
    {
        $source = $this->authenticateDevice($request);
        abort_unless($source, 401, 'Invalid device token.');
        $device = $lock ? LabDevice::lockForUpdate()->findOrFail($source->id) : $source;
        abort_unless(hash_equals($device->api_token, $source->api_token), 401);
        BC::authorizeDevice($device);
        if ($request->has('device_id') || !$request->is('api/device/bc230/sync')) {
            abort_unless($request->input('device_id') === $device->id
                && $request->input('lab_id') === (int) $device->lab_id_fk, 409, 'Device or lab changed.');
        }
        return $device;
    }

    private function reply(LabDevice $device, array $body, int $status = 200)
    {
        return response()->json(['protocol'=>'bc230-v1','device_id'=>$device->id,
            'lab_id'=>(int) $device->lab_id_fk] + $body, $status)->header('Cache-Control', 'private, no-store');
    }

    /** No patient or reading data is needed to register newly observed code/unit pairs. */
    public function sync(Request $request)
    {
        return DB::transaction(function () use ($request) {
            $device = $this->device($request, true);
            $data = $request->validate(['sources'=>'sometimes|array|list|max:300',
                'sources.*.name'=>'required|string|max:100','sources.*.unit'=>'required|string|max:50']);
            abort_if(!empty($data['sources']) && !$request->has('device_id'), 409, 'Check device first.');
            foreach ($data['sources'] ?? [] as $entry) {
                $src = BC::source($entry['name'], $entry['unit']);
                Mapping::updateOrCreate(['device_id'=>$device->id, 'source_key'=>$src['source_key']],
                    $src + ['last_seen_at'=>now()]);
            }
            $maps = Mapping::sources($device);
            $tests = Mapping::catalog($device)->whereIn('id', $maps->pluck('test_id'))
                ->get(['id','name','unit','interface_code'])->keyBy('id');
            $rows = $maps->map(function ($map) use ($tests) {
                $test = $tests->get($map->test_id);
                return ['name'=>$map->source_name, 'unit'=>$map->unit,
                    'test'=>$test && Mapping::bcUnit((string) $test->unit) === $map->unit ? $test : null];
            })->values();
            $device->update(['status'=>'online','last_seen_at'=>now()]);
            return $this->reply($device, ['device_name'=>$device->name,'lab_name'=>$device->lab->name,'mappings'=>$rows]);
        });
    }

    public function orders(Request $request)
    {
        $device = $this->device($request);
        return $this->reply($device, self::openOrders($request, $device->lab));
    }

    public static function openOrders(Request $request, \App\Models\User $lab): array
    {
        $data = $request->validate(['barcode'=>['nullable','string','regex:/^[A-Za-z0-9_-]{1,50}$/D'],
            'q'=>'nullable|string|max:100','page'=>'sometimes|integer|min:1|max:10000']);
        $tenant = app(AccountAccess::class)->tenantUserIds($lab);
        $invoices = Invoice::whereIn('lab_id_fk', $tenant)->whereNotNull('barcode')->where('barcode','!=','')
            ->whereHas('patient', fn ($p) => $p->whereNull('patients.deleted_at')->whereIn('creator_id', $tenant)
                ->whereHas('user', fn ($u) => $u->whereNull('users.deleted_at')))
            ->whereNull('signed_by_id_fk')->whereNull('report_sent_at');
        foreach (['is_done','is_signed','sent_to_patient'] as $flag) {
            $invoices->where(fn ($q) => $q->whereNull($flag)->orWhere($flag,false));
        }
        $barcode = $data['barcode'] ?? '';
        if ($barcode !== '') {
            $invoices->where('barcode', $barcode);
        } elseif (trim($data['q'] ?? '') !== '') {
            $term = str_replace(['!', '%', '_'], ['!!','!%','!_'], trim($data['q']));
            $invoices->whereHas('patient.user', fn ($u) => $u->whereRaw("name LIKE ? ESCAPE '!'", ['%'.$term.'%']));
        }
        $page = $invoices->with('patient.user:id,name')->orderByDesc('id')
            ->simplePaginate(25, ['id','barcode','patient_id_fk','created_at'], 'page', $data['page'] ?? 1);
        $rows = [];
        foreach ($page as $invoice) {
            if ($barcode !== '' && (string) $invoice->barcode !== $barcode) continue;
            $rows[] = ['invoice_id'=>$invoice->id,'barcode'=>(string) $invoice->barcode,
                'patient_id'=>(int) $invoice->patient_id_fk,'patient_name'=>$invoice->patient->user->name,
                'date'=>$invoice->created_at?->toDateString()];
        }
        return ['orders'=>$rows,'has_more'=>$page->hasMorePages()];
    }

    private function stored(LabDevice $device, string $uuid, ?string $hash = null)
    {
        $entry = DB::table('bc230_submissions')->where('device_id',$device->id)->where('submission',$uuid)->first();
        if (!$entry) return null;
        abort_if($hash !== null && !hash_equals($entry->payload_hash, $hash), 409, 'Submission ID reused with changed data.');
        $ids = json_decode($entry->result_ids, true, flags: JSON_THROW_ON_ERROR);
        $results = $device->deviceResults()->whereIn('id',$ids)->orderBy('id')->get();
        abort_unless(count($ids) === $results->count(), 409, 'Incomplete receipt. Review the inbox.');
        return $this->reply($device, ['submission_id'=>$uuid, 'state'=>'stored','results'=>$results->map(fn ($r) =>
            ['id'=>$r->id,'client_id'=>$r->delivery_id,'barcode'=>$r->specimen_barcode,
                'invoice_id'=>$r->invoice_id_fk,'status'=>$r->status])]);
    }

    public function receipt(Request $request)
    {
        $device = $this->device($request);
        $uuid = $request->validate(['submission_id'=>'required|uuid'])['submission_id'];
        return $this->stored($device, $uuid) ?? $this->reply($device, ['submission_id'=>$uuid,'state'=>'unknown']);
    }

    public function preview(Request $request)
    {
        return $this->process($request, false);
    }

    public function batch(Request $request)
    {
        return $this->process($request, true);
    }

    private function process(Request $request, bool $save)
    {
        abort_if(strlen($request->getContent()) > 262144, 413);
        return DB::transaction(function () use ($request, $save) {
            $device = $this->device($request, true);
            \App\Services\ManualInbox::requireLegacy($device);
            $data = $request->validate([
                'submission_id'=>'required|uuid', 'invoice_id'=>'required|integer|min:1','patient_id'=>'required|integer|min:1',
                'barcode'=>['required','string','regex:/^[A-Za-z0-9_-]{1,50}$/D'],
                'source'=>'required|in:device,manual','reason'=>'nullable|string|max:200','operator'=>'required|string|max:100',
                'readings'=>'required|array|list|min:1|max:50',
                'readings.*.raw'=>'required|string|max:1024','readings.*.line'=>'required|integer|min:2',
                'readings.*.occurrence'=>'required|integer|min:1|max:500000',
                'readings.*.test_id'=>'required|integer|min:1|distinct',
                'readings.*.client_id'=>['required','distinct','regex:/^[a-f0-9]{64}$/D'],
                'readings.*.batch_hash'=>['required','regex:/^[a-f0-9]{64}$/D'],
                'readings.*.checksum_verified'=>'required|accepted',
            ]);
            $uuid = $data['submission_id'];
            $hash = hash('sha256', json_encode($data, JSON_THROW_ON_ERROR));
            if ($save && ($prior = $this->stored($device, $uuid, $hash))) return $prior;
            $invoice = BC::invoice($device, $data['barcode'], (int) $data['invoice_id'], (int) $data['patient_id']);
            $targets = BC::targets($invoice);
            $requested = Mapping::catalog($device)->whereIn('id', array_keys($targets))->pluck('name');
            $pids = [];
            $rows = [];
            $ids = [];
            foreach ($data['readings'] as $r) {
                $parsed = BC::parse($r['raw'], (int) $r['occurrence']);
                abort_unless(hash_equals($parsed['fingerprint'], $r['client_id']), 422, 'Source line changed.');
                $pid = $parsed['pid'];
                $pids[$pid] = true;
                abort_if(count($pids) > 1, 422, 'Choose readings from one sample only.');
                abort_if($data['source'] === 'device' && $pid !== $data['barcode'], 422, 'PID does not match barcode.');
                abort_if($pid !== '' && $pid !== $data['barcode'] && trim($data['reason'] ?? '') === '',
                    422, 'A reason is required to change the original PID.');
                $test = BC::mapped($device, $parsed['key'], (int) $r['test_id'], $parsed['unit']);
                BC::target($targets, $test);
                abort_if($device->deviceResults()->where('delivery_id',$r['client_id'])->exists(),
                    409, 'Reading already staged. Check earlier submissions.');
                $rows[] = ['client_id'=>$r['client_id'],'name'=>$test->name,'test_id'=>$test->id,
                    'value'=>$parsed['row']['value'],'unit'=>$parsed['row']['unit']];
                if (!$save) continue;
                $meta = ['adapter'=>BC::ADAPTER,'mapping_key'=>$parsed['key'],'patient_id'=>(int) $data['patient_id'],
                    'target'=>$test->only('id','name','unit'),'submission'=>$uuid,'occurrence'=>(int) $r['occurrence'],
                    'orders'=>[['pid'=>$pid,'date'=>$parsed['date'],'mode'=>$parsed['mode'],'source'=>$data['source'],
                        'reason'=>$data['reason'] ?? '', 'operator'=>$data['operator'],'line'=>$r['line'],'batch_hash'=>$r['batch_hash']]]];
                $ids[] = $device->deviceResults()->create([
                    'delivery_id'=>$r['client_id'],'delivery_hash'=>$hash,'specimen_barcode'=>$data['barcode'],
                    'invoice_id_fk'=>$invoice->id,'matched_at'=>now(),'status'=>'matched',
                    'parsed_results'=>[$parsed['row']], 'raw_message'=>$r['raw'],'instrument_metadata'=>$meta,
                ])->id;
            }
            if (!$save) {
                return $this->reply($device, ['state'=>'preview','submission_id'=>$uuid,'barcode'=>$data['barcode'],
                    'invoice_id'=>$invoice->id,'patient_id'=>(int) $invoice->patient_id_fk,
                    'patient_name'=>$invoice->patient->user->name,'requested'=>$requested,'rows'=>$rows]);
            }
            DB::table('bc230_submissions')->insert(['device_id'=>$device->id,'submission'=>$uuid,
                'payload_hash'=>$hash,'result_ids'=>json_encode($ids),'created_at'=>now()]);
            return $this->stored($device, $uuid, $hash);
        }, 3);
    }
}
