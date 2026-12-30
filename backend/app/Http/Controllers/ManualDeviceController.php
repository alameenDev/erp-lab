<?php

namespace App\Http\Controllers;

use App\Models\{DeviceTestMapping as Mapping, LabDevice, Subscription, Test, User};
use App\Services\{AccountAccess, AuditTrail, BiolineBc230 as BC, GenruiFa50 as FA, MadinaDh3x as DH, LabBasket, ManualInbox as Inbox};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class ManualDeviceController extends DeviceResultController
{
    private function reply(array $data)
    {
        return response()->json($data)->header('Cache-Control','private, no-store');
    }

    private function tenant(int $id): int
    {
        abort_unless(Inbox::available($id) && User::where('role_id',2)->where('status',1)->whereKey($id)->exists()
            && Subscription::where('lab_id_fk',$id)->whereIn('status',['active','trial'])
                ->where('end_date','>=',today()->toDateString())->exists(),403);
        return $id;
    }

    private function staff(Request $r, string $permission): int
    {
        abort_unless($r->user()->hasPermissionTo($permission),403);
        return $this->tenant(app(AccountAccess::class)->tenantId($r->user()));
    }

    private function checkDevice(LabDevice $d, string $adapter): void
    {
        abort_unless($d->bridgeSettings()['adapter']===$adapter && in_array($adapter,Inbox::MODELS,true),409,'Device model changed.');
        if ($adapter===BC::ADAPTER) BC::authorizeDevice($d);
        elseif ($adapter===FA::ADAPTER) FA::authorizeDevice($d);
        else abort_unless(DH::permits($d->lab_id_fk),403);
    }

    private function automatic(int $lab): bool
    {
        return $lab === 1010354 || (bool) DB::table('manual_device_settings')->where('lab_id',$lab)->value('barcode_drafts');
    }

    public function profile(Request $r)
    {
        $u = $r->user();
        $id = app(AccountAccess::class)->tenantId($u);
        if (!Inbox::available($id)) return $this->reply(['available'=>false]);
        return $this->reply(['available'=>true,'enabled'=>Inbox::enabled($id),
            'barcode_drafts'=>Inbox::enabled($id) && $this->automatic($id),
            'manage'=>(int)$u->role_id===2 || $u->can('lab settings edit'),
            'edit'=>$u->hasPermissionTo('devices edit'),'view'=>$u->hasPermissionTo('devices view')]);
    }

    public function settings(Request $r)
    {
        $u = $r->user();
        abort_unless((int)$u->role_id===2 || $u->can('lab settings edit'),403);
        $id = $this->tenant(app(AccountAccess::class)->tenantId($u));
        $r->validate(['enabled'=>'required|boolean','barcode_drafts'=>'sometimes|boolean']);
        DB::table('manual_device_settings')->upsert([['lab_id'=>$id,'enabled'=>$r->boolean('enabled'),
            'barcode_drafts'=>$r->boolean('enabled') && ($id === 1010354 || $r->boolean('barcode_drafts')),
            'updated_by'=>$u->id,'updated_at'=>now()]],['lab_id']);
        return $this->profile($r);
    }

    public function receive(Request $request)
    {
        $source = $this->authenticateDevice($request);
        abort_unless($source,401);
        $lab = $this->tenant($source->lab_id_fk);
        abort_if(strlen($request->getContent())>1500000,413);
        $data = $request->validate([
            'lab_id'=>'required|integer','device_id'=>'required|integer','adapter'=>'required|string|max:40',
            'items'=>'present|array|list|max:40',
            'items.*.client_id'=>'required|distinct|string|regex:/^[a-f0-9]{64}$/D',
            'items.*.raw'=>'required|string|max:65535','items.*.sample'=>'present|string|max:255',
            'items.*.name'=>'required|string|max:255','items.*.value'=>'required|string|max:500',
            'items.*.unit'=>'present|string|max:50','items.*.flags'=>'sometimes|string|max:255',
            'items.*.reference_range'=>'sometimes|string|max:255','items.*.received'=>'sometimes|string|max:50',
            'items.*.batch_hash'=>'sometimes|string|regex:/^[a-f0-9]{64}$/D',
            'items.*.occurrence'=>'sometimes|integer|min:1|max:500000','items.*.line'=>'sometimes|integer|min:2',
            'items.*.checksum_verified'=>'sometimes|boolean',
        ]);
        abort_unless((int)$data['lab_id']===$lab && (int)$data['device_id']===$source->id,403);
        return DB::transaction(function () use ($data,$lab,$source) {
            abort_unless(Inbox::enabled($lab,true),409,'Manual selection disabled.');
            $d = LabDevice::with('lab')->where('lab_id_fk',$lab)->lockForUpdate()->findOrFail($source->id);
            abort_unless(hash_equals($d->api_token,$source->api_token),401);
            $this->checkDevice($d,$data['adapter']);
            $fresh = $receipts = [];
            foreach ($data['items'] as $item) {
                $item = array_intersect_key($item,array_flip(['client_id','raw','sample','name','value','unit','flags',
                    'reference_range','received','batch_hash','occurrence','line','checksum_verified']));
                $receipts[] = Inbox::capture($d,$item+['device_id'=>$d->id,'adapter'=>$data['adapter']],$fresh);
            }
            if ($fresh && $this->automatic($lab)) {
                foreach ($this->entries($lab)->whereIn('r.id',$fresh)->whereNotNull('m.test_id')->get() as $row) {
                    try {
                        // A failed draft rolls back to a savepoint, preserving the inbox receipt.
                        DB::transaction(fn() => $this->barcodeDraft($lab,$d,$row));
                    } catch (\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $e) {
                        if (!in_array($e->getStatusCode(),[404,409,422],true)) throw $e;
                        logger()->info('Barcode draft deferred',['lab'=>$lab,'reading'=>$row->id,'status'=>$e->getStatusCode()]);
                    }
                }
            }
            $d->update(['last_seen_at'=>now(),'status'=>'online']);
            return $this->reply(['protocol'=>'manual-v1','device_id'=>$d->id,'device'=>$d->name,
                'lab_id'=>$lab,'lab'=>$d->lab->name,'receipts'=>$receipts]);
        },3);
    }

    private function barcodeDraft(int $lab, LabDevice $device, object $row): void
    {
        $barcode = (string)$row->sample;
        if (!preg_match('/^[A-Za-z0-9_-]{1,50}$/D',$barcode) || $row->hold || $row->applied_at) return;
        $target = (int)$row->mapped_id;
        $item = json_decode($row->payload,true,flags:JSON_THROW_ON_ERROR);
        if ($row->adapter === BC::ADAPTER && empty($item['checksum_verified'])) return;
        // BC230 retransmits history. Leave older or undated exports for manual review.
        if ($row->adapter === BC::ADAPTER &&
            ($item['measurement_time'] ?? '') !== now('Asia/Baghdad')->format('d/m/y')) return;
        $tenant = app(AccountAccess::class)->tenantUserIds($device->lab);
        $candidate = \App\Models\Invoice::whereIn('lab_id_fk',$tenant)->where('barcode',$barcode)
            ->lockForUpdate()->first();
        if (!$candidate) return;
        $invoice = BC::invoice($device,$barcode,$candidate->id,(int)$candidate->patient_id_fk);
        if ($row->related && Inbox::readings($lab)->where('related',$row->related)
            ->where('invoice_id','!=',$invoice->id)->lockForUpdate()->first()) return;
        // Never choose a winner among competing deliveries for the same assay.
        $other = $this->entries($lab)->where('r.sample',$barcode)->where('r.id','!=',$row->id)
            ->where(function ($q) use ($row,$target) {
                $q->where('m.test_id',$target)->orWhere('r.test_id',$target)
                    ->orWhere(fn($q)=>$q->where('r.device_id',$row->device_id)->where('r.name',$row->name));
            })->lockForUpdate()->first();
        if ($other) return;
        $data = ['items'=>[['test_id'=>$target]+$item],'barcode'=>$barcode,
            'submission_id'=>(string)Str::uuid(),'reason'=>'Automatic draft: exact analyzer barcode'];
        $selection = app(LabBasket::class)->prepare($invoice,[$device->id=>$device],$data,true);
        if ($selection[0]['sample'] !== $barcode) return;
        // Save the full alert on the staff-only draft; never sign or release it here.
        if (!empty($selection[0]['meta']['dh3x_review'])) {
            if ($lab !== 1010354) return;
            $selection[0]['meta']['review_required'] = true;
            $data['reason'] .= ' • '.implode(' • ',$selection[0]['meta']['dh3x_review']);
        }
        $result = LabBasket::write($invoice,$selection,$data,null)[0];
        $changed = Inbox::readings($lab)->where('id',$row->id)->whereNull('applied_at')->whereNull('hold')
            ->update(['invoice_id'=>$invoice->id,'test_id'=>$target,'result_id'=>$result['id'],
                'operator'=>'Auto · Barcode','applied_at'=>now()]);
        abort_unless($changed===1,409);
    }

    private function entries(int $lab)
    {
        return DB::table('manual_device_readings as r')->where('r.lab_id',$lab)
            ->leftJoin('device_test_mappings as m',function ($j) {
                $j->on('r.device_id','=','m.device_id')->on('r.source_key','=','m.source_key');
            })->select(['r.id','r.device','r.device_id','r.adapter','r.sample','r.name','r.value','r.unit','r.flags',
                'r.source_key','r.related','r.received_at','r.hold','r.operator','r.applied_at','r.invoice_id',
                'm.test_id as mapped_id','r.test_id','r.payload'])
            ->orderBy('r.received_at')->orderBy('r.id');
    }

    private function showEntry($row): array
    {
        $item = json_decode($row->payload,true,flags:JSON_THROW_ON_ERROR);
        unset($row->payload);
        $row->status = $row->applied_at ? 'Applied' : ($row->hold ? 'Review' : ($row->mapped_id ? 'Pending' : 'Unmapped'));
        return (array)$row + ['sample_number'=>$item['sample_number'],'measured'=>$item['measurement_time'],
            'received'=>$item['received'] ?? null];
    }

    public function inbox(Request $r)
    {
        $lab = $this->staff($r,'devices view');
        $devices = [];
        foreach (LabDevice::with('lab')->where('lab_id_fk',$lab)->get() as $d) {
            $kind = $d->bridgeSettings()['adapter'];
            if (!in_array($kind,Inbox::MODELS,true)) continue;
            $panel = $kind===DH::ADAPTER;
            $tests = $panel ? Test::whereIn('lab_id_fk',app(AccountAccess::class)->tenantUserIds($d->lab))
                ->whereNotNull('interface_code')->where('interface_code','!=','') : Mapping::catalog($d);
            $maps = Mapping::where('device_id',$d->id)->orderBy('source_name')->get()
                ->map(fn($m)=>['key'=>$m->source_key,'name'=>$m->source_name,'unit'=>$m->unit,'test_id'=>$m->test_id,
                    'code'=>match ($kind) {
                        DH::ADAPTER=>$d->bridgeSettings()['cbc_interface_code'],
                        FA::ADAPTER=>Mapping::code($m->source_name),default=>$m->source_name,
                    }]);
            $devices[] = ['id'=>$d->id,'name'=>$d->name,'adapter'=>$kind,'mappings'=>$maps,
                'tests'=>$tests->orderBy('name')->get(['id','name','shortcut','unit','interface_code'])
                    ->map(fn($t)=>$t->only('id','name','shortcut','unit','interface_code'))];
        }
        $q = $this->entries($lab);
        match ($r->query('status')) {
            'Applied'=>$q->whereNotNull('r.applied_at'),
            'Pending'=>$q->whereNull('r.applied_at')->whereNull('r.hold')->whereNotNull('m.test_id'),
            'Unmapped'=>$q->whereNull('r.hold')->whereNull('r.applied_at')->whereNull('m.test_id'),
            'Review'=>$q->whereNotNull('r.hold'),
            default=>null,
        };
        $page = $q->paginate(50);
        return $this->reply(['devices'=>$devices,'rows'=>$page->getCollection()->map(fn($row)=>$this->showEntry($row)),
            'last'=>$page->lastPage(),'total'=>$page->total()]);
    }

    public function mapping(Request $r)
    {
        $lab = $this->staff($r,'devices edit');
        $in = $r->validate(['device_id'=>'required|integer','key'=>'required|string|size:64',
            'previous_id'=>'present|nullable|integer','test_id'=>'present|nullable|integer|min:1']);
        return DB::transaction(function () use ($in,$lab,$r) {
            $d = LabDevice::with('lab')->where('lab_id_fk',$lab)->lockForUpdate()->findOrFail($in['device_id']);
            $kind = $d->bridgeSettings()['adapter'];
            $this->checkDevice($d,$kind);
            $m = Mapping::where('device_id',$d->id)->where('source_key',$in['key'])->lockForUpdate()->firstOrFail();
            if ($kind!==DH::ADAPTER) {
                if ($kind===FA::ADAPTER && $in['test_id']) {
                    $ids = Mapping::catalog($d)->where('interface_code',Mapping::code($m->source_name))->lockForUpdate()->pluck('id');
                    abort_if($ids->isNotEmpty() && ($ids->count()!==1 || $ids[0]!=(int)$in['test_id']),409,'تعارض مع كود الربط الحالي.');
                }
                return app(DeviceTestMappingController::class)->update($r,$d->id);
            }
            abort_if((int)$m->test_id!==(int)$in['previous_id'],409,'تغيّر الربط، حدّث القائمة.');
            $old = $m->toArray();
            if ($in['test_id']) {
                $test = Test::whereIn('lab_id_fk',app(AccountAccess::class)->tenantUserIds($d->lab))->findOrFail($in['test_id']);
                $code = (string)$test->interface_code;
                abort_unless(preg_match('/^[A-Za-z0-9_.-]{1,100}$/D',$code),422,'اختر CBC بكود ربط فريد.');
                LabBasket::panelTest($d,$code,$test->id);
                $d->update(['connection_config'=>array_replace($d->connection_config,['cbc_interface_code'=>$code])]);
            }
            $m->update(['test_id'=>$in['test_id']]);
            ActivityLogController::updateActivity('Manual CBC #'.$d->id,$old,$m);
            return $this->reply(['test_id'=>$m->test_id]);
        },3);
    }

    private function identity(Request $request): array
    {
        return $request->validate(['invoice_id'=>'required|integer|min:1','patient_id'=>'required|integer|min:1',
            'barcode'=>['required','string','regex:/^[A-Za-z0-9_-]{1,50}$/D']]);
    }

    public function options(Request $request)
    {
        $lab = $this->staff($request,'medical reports update');
        if (!Inbox::enabled($lab)) return $this->reply(['enabled'=>false]);
        $in = $this->identity($request);
        return DB::transaction(function () use ($lab,$in) {
            $devices = LabDevice::with('lab')->where('lab_id_fk',$lab)->get()->keyBy('id')
                ->filter(fn($d)=>in_array($d->bridgeSettings()['adapter'],Inbox::MODELS,true));
            if ($devices->isEmpty()) return $this->reply(['enabled'=>true,'rows'=>[]]);
            // Readings held by older alert rules become selectable without resending the sample.
            $cbc = $devices->filter(fn($d)=>$d->bridgeSettings()['adapter']===DH::ADAPTER);
            foreach (Inbox::readings($lab)->whereIn('device_id',$cbc->keys()->all())->where('adapter',DH::ADAPTER)
                ->whereNull('applied_at')->whereNotNull('hold')->where('sample',$in['barcode'])
                ->orderByDesc('id')->limit(10)->get()->groupBy('device_id') as $id=>$held) {
                $locked = LabDevice::with('lab')->where('lab_id_fk',$lab)->lockForUpdate()->findOrFail($id);
                foreach ($held as $row) Inbox::recheck($locked,$row);
            }
            $invoice = BC::invoice($devices->first(),$in['barcode'],$in['invoice_id'],$in['patient_id']);
            $ids = [];
            foreach (BC::targets($invoice) as $id=>$matches) {
                if (count($matches)!==1) continue;
                [$rel,$field,$idx,$items] = $matches[0];
                $item = $field ? $items[$idx] : $rel->toArray();
                if ($rel->is_done || $rel->to_lab_id_fk || !empty($item['is_done']) || !empty($item['fa50_reading'])
                    || ($item['result'] ?? '')!=='' || !empty($item['content']['bridge_cbc'])) continue;
                $ids[] = $id;
            }
            // Held panels may have no mapping yet. Never expose them as selectable rows.
            $heldPanels = DB::table('manual_device_readings')
                ->where('lab_id',$lab)->whereIn('device_id',$cbc->keys()->all())
                ->where('adapter',DH::ADAPTER)->whereNull('applied_at')->whereNotNull('hold')
                ->where('sample',$in['barcode'])->orderByDesc('id')
                ->get(['id','sample','device','received_at','hold','flags'])
                ->filter(fn($r)=>(string)$r->sample===$in['barcode'])->values();
            $q = $this->entries($lab)->whereNull('r.applied_at')->whereNull('r.hold')
                ->whereIn('r.device_id',$devices->keys()->all());
            $unmapped = (clone $q)->whereNull('m.test_id')->exists();
            // Once a trusted order has been used, its remaining assays belong to that invoice.
            $q->whereNotExists(function ($other) use ($lab,$invoice) {
                $other->selectRaw('1')->from('manual_device_readings as o')->where('o.lab_id',$lab)
                    ->whereColumn('o.related','r.related')->where('o.invoice_id','!=',$invoice->id);
            });
            $rows = [];
            foreach ($q->whereIn('m.test_id',$ids)->cursor() as $row) {
                if ($devices[$row->device_id]->bridgeSettings()['adapter']!==$row->adapter) continue;
                $row->test_id = $row->mapped_id;
                if ($row->adapter===DH::ADAPTER) {
                    $item = json_decode($row->payload,true,flags:JSON_THROW_ON_ERROR);
                    $panel = LabBasket::parsePanel($item,true);
                    $row->panel = $panel['rows'];
                    $row->alerts = $panel['meta']['dh3x_review'];
                }
                $rows[] = $this->showEntry($row);
            }
            $mapped = Mapping::whereIn('device_id',$devices->keys()->all())->whereIn('test_id',$ids)
                ->distinct()->pluck('test_id');
            return $this->reply(['enabled'=>true,
                'manual_version'=>$lab===1010354 ? Inbox::readings($lab)->where('invoice_id',$invoice->id)->count() : null,
                'rows'=>$rows,'mapped'=>$mapped,'unmapped'=>$unmapped,'held_panels'=>$heldPanels]);
        });
    }

    public function apply(Request $request)
    {
        $lab = $this->staff($request,'medical reports update');
        $user = $request->user();
        $in = $this->identity($request) + $request->validate([
            'confirmed'=>'required|accepted','items'=>'required|array|list|min:1|max:50',
            'items.*.id'=>'required|integer|min:1|distinct','items.*.test_id'=>'required|integer|min:1|distinct',
            'items.*.value'=>'required|string|max:500','alerts_reviewed'=>'sometimes|boolean',
        ]);
        return DB::transaction(function () use ($in,$lab,$user) {
            abort_unless(Inbox::enabled($lab,true),409,'الاختيار اليدوي متوقف.');
            $chosen = collect($in['items'])->keyBy('id');
            $rows = Inbox::readings($lab)->whereIn('id',$chosen->keys()->all())->orderBy('id')->lockForUpdate()->get();
            abort_unless($rows->count()===$chosen->count(),409,'الاختيار غير متاح.');
            $devices = LabDevice::with('lab')->where('lab_id_fk',$lab)->whereIn('id',$rows->pluck('device_id')->all())
                ->orderBy('id')->lockForUpdate()->get()->keyBy('id')->all();
            $items = [];
            foreach ($rows as $row) {
                abort_if($row->applied_at || $row->hold || !isset($devices[$row->device_id]),409,'النتيجة مستخدمة أو موقوفة. حدّث القائمة.');
                if ($row->related) {
                    abort_if(Inbox::readings($lab)->where('related',$row->related)
                        ->where('invoice_id','!=',$in['invoice_id'])->lockForUpdate()->first(),
                        409,'تم ربط طلب العينة بفاتورة أخرى.');
                }
                $d = $devices[$row->device_id];
                $this->checkDevice($d,$row->adapter);
                $target = Mapping::where('device_id',$d->id)->where('source_key',$row->source_key)->lockForUpdate()->value('test_id');
                abort_unless($target && (int)$target===(int)$chosen[$row->id]['test_id']
                    && $row->value===$chosen[$row->id]['value'],409,'تغيّر الربط أو القيمة. راجع الاختيار.');
                $items[] = ['test_id'=>(int)$target]+json_decode($row->payload,true,flags:JSON_THROW_ON_ERROR);
            }
            $invoice = BC::invoice(reset($devices),$in['barcode'],$in['invoice_id'],$in['patient_id']);
            $data = ['items'=>$items,'submission_id'=>(string)Str::uuid(),'reason'=>'Manual selection: sample and patient checked']+$in;
            $selection = app(LabBasket::class)->prepare($invoice,$devices,$data,true);
            $alerts = collect($selection)->flatMap(fn($s)=>$s['meta']['dh3x_review'] ?? [])->unique()->implode(' • ');
            if ($alerts !== '') {
                abort_unless(!empty($in['alerts_reviewed']),422,'الجهاز نبّه: '.$alerts.'. افحص العينة وأكّد المراجعة قبل الحفظ.');
                $data['reason'] .= '; analyzer alerts reviewed: '.$alerts;
            }
            app(AuditTrail::class)->watchInvoice($invoice->id);
            $results = LabBasket::write($invoice,$selection,$data,$user->id);
            foreach ($rows as $i=>$row) {
                $count = Inbox::readings($lab)->where('id',$row->id)->whereNull('applied_at')->update([
                    'invoice_id'=>$invoice->id,'result_id'=>$results[$i]['id'],'test_id'=>$results[$i]['test_id'],
                    'applied_at'=>now(),'applied_by'=>$user->id,'operator'=>$user->name,
                ]);
                abort_unless($count===1,409,'تم استخدام النتيجة.');
            }
            return $this->reply(['applied'=>count($results),'invoice_id'=>$invoice->id]);
        },3);
    }
}
