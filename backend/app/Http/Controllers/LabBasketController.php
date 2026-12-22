<?php

namespace App\Http\Controllers;

use App\Models\{DeviceTestMapping as Mapping, LabDevice, Subscription, Test, User};
use App\Services\{AccountAccess, AuditTrail, BiolineBc230 as BC, BridgeCbcService, GenruiFa50 as FA, MadinaDh3x as DH, LabBasket};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class LabBasketController extends Controller
{
    private function owner(Request $request, bool $write = false): User
    {
        $user = $request->user();
        abort_unless($user->hasPermissionTo('devices view')
            && (!$write || $user->hasPermissionTo('medical reports update')), 403, 'Check operator permissions.');
        $id = app(AccountAccess::class)->tenantId($user);
        $owner = User::where('role_id', 2)->where('status', 1)->findOrFail($id);
        abort_unless(Subscription::where('lab_id_fk',$id)->whereIn('status',['active','trial'])
            ->where('end_date','>=',today()->toDateString())->exists(), 403, 'Lab subscription required.');
        if (!$request->is('api/lab-basket/profile')) {
            abort_unless($request->input('lab_id') === $id, 403, 'Wrong laboratory.');
        }
        return $owner;
    }

    private function reply(User $owner, array $fields)
    {
        return response()->json(['protocol'=>'basket-v1','lab_id'=>$owner->id] + $fields)
            ->header('Cache-Control','private, no-store');
    }

    public function profile(Request $request)
    {
        $owner = $this->owner($request);
        $user = $request->user();
        return $this->reply($owner, [
            'lab_name'=>$owner->name, 'operator_id'=>$user->id, 'operator'=>$user->name,
            'edit'=>$user->hasPermissionTo('devices edit'), 'send'=>$user->hasPermissionTo('medical reports update'),
            'devices'=>LabDevice::where('lab_id_fk',$owner->id)->get()
                ->map(fn ($d)=>['id'=>$d->id,'name'=>$d->name,'adapter'=>$d->bridgeSettings()['adapter']])
                ->whereIn('adapter',[BC::ADAPTER,FA::ADAPTER,DH::ADAPTER])->values(),
        ]);
    }

    private function device(Request $request, User $owner, int $id): LabDevice
    {
        $d = LabDevice::where('lab_id_fk',$owner->id)->lockForUpdate()->findOrFail($id);
        $d->setRelation('lab', $owner);
        $token = $request->header('X-Lab-Device-'.$id);
        abort_unless(is_string($token) && strlen($token) === 64 && hash_equals((string)$d->api_token, $token),
            401, 'Check device token #'.$id);
        $adapter = $d->bridgeSettings()['adapter'];
        if ($adapter === BC::ADAPTER) BC::authorizeDevice($d);
        elseif ($adapter === FA::ADAPTER) FA::authorizeDevice($d);
        else abort_unless($adapter === DH::ADAPTER && DH::permits($owner->id), 403, 'Incorrect analyzer or lab.');
        return $d;
    }

    public function orders(Request $request)
    {
        $owner = $this->owner($request, true);
        return $this->reply($owner, Bc230Controller::openOrders($request, $owner));
    }

    public function sync(Request $request)
    {
        $owner = $this->owner($request);
        $input = $request->validate(['device_id'=>'required|integer|min:1','adapter'=>'required|string',
            'sources'=>'sometimes|array|list|max:300','sources.*.name'=>'required|string|max:100',
            'sources.*.unit'=>'required|string|max:50']);
        return DB::transaction(function () use ($owner,$input,$request) {
            $d = $this->device($request,$owner,$input['device_id']);
            $kind = $d->bridgeSettings()['adapter'];
            abort_unless($input['adapter'] === $kind,409,'Device model changed.');
            $tenant = app(AccountAccess::class)->tenantUserIds($owner);
            if ($kind === DH::ADAPTER) {
                $code = $d->bridgeSettings()['cbc_interface_code'];
                $tests = Test::whereIn('lab_id_fk',$tenant)->whereNotNull('interface_code')
                    ->where('interface_code','!=','')->get(['id','name','shortcut','interface_code','unit']);
                $matches = $tests->filter(fn($test)=>(string)$test->interface_code === $code);
                $rows = [['name'=>'CBC','unit'=>'panel','key'=>'panel','code'=>$code,
                    'test_id'=>$matches->count()===1 ? $matches->first()->id : null]];
            } else {
                foreach ($input['sources'] ?? [] as $src) {
                    $name = trim($src['name']);
                    $unit = $kind === BC::ADAPTER ? Mapping::bcUnit($src['unit']) : trim($src['unit']);
                    abort_if(!$name || !$unit || preg_match('/[\x00-\x1f|;]/',$name.$unit),422,'Invalid source.');
                    Mapping::updateOrCreate(['device_id'=>$d->id,'source_key'=>Mapping::keyFor($name,$unit)],
                        ['source_name'=>$name,'unit'=>$unit,'last_seen_at'=>now()]);
                }
                $tests = Mapping::catalog($d)->get(['id','name','shortcut','interface_code','unit']);
                $rows = Mapping::sources($d)->map(function ($map) use ($tests,$kind) {
                    $code = $kind === FA::ADAPTER ? Mapping::code($map->source_name) : $map->source_name;
                    $match = $kind === FA::ADAPTER ? $tests->whereStrict('interface_code',$code) : collect();
                    $id = $map->test_id ?? ($match->count()===1 ? $match->first()->id : null);
                    return ['name'=>$map->source_name,'unit'=>$map->unit,'code'=>$code,'key'=>$map->source_key,
                        'test_id'=>$id,'previous_id'=>$map->test_id];
                })->values();
            }
            $d->update(['last_seen_at'=>now(),'status'=>'online']);
            return $this->reply($owner,['device_id'=>$d->id,'adapter'=>$kind,'mappings'=>$rows,
                'tests'=>$tests->map(fn ($t)=>$t->only('id','name','shortcut','unit','interface_code'))->values()]);
        });
    }

    public function panel(Request $request)
    {
        $owner = $this->owner($request);
        abort_unless($request->user()->hasPermissionTo('devices edit'),403);
        $input = $request->validate(['device_id'=>'required|integer|min:1','test_id'=>'required|integer|min:1',
            'previous'=>'required|string','code'=>'required|string|max:100|regex:/^[A-Za-z0-9_.-]+$/D']);
        return DB::transaction(function () use ($request,$owner,$input) {
            $d = $this->device($request,$owner,$input['device_id']);
            abort_unless($d->bridgeSettings()['adapter']===DH::ADAPTER &&
                $d->bridgeSettings()['cbc_interface_code']===$input['previous'],409,'Reload panel mapping.');
            LabBasket::panelTest($d,$input['code'],$input['test_id']);
            $old = $d->toArray();
            $d->update(['connection_config'=>array_replace($d->connection_config,['cbc_interface_code'=>$input['code']])]);
            ActivityLogController::updateActivity('CBC interface #'.$d->id,$old,$d);
            return $this->reply($owner,['code'=>$input['code']]);
        });
    }

    private function stored(User $owner, string $uuid, ?string $hash = null)
    {
        $record = DB::table('lab_baskets')->where('lab_id',$owner->id)->where('submission',$uuid)->first();
        if (!$record) return null;
        abort_if($hash !== null && !hash_equals($record->payload_hash,$hash),409,'Basket ID already used.');
        return $this->reply($owner,json_decode($record->receipt,true, flags:JSON_THROW_ON_ERROR));
    }

    public function receipt(Request $request)
    {
        $owner = $this->owner($request,true);
        $uuid = $request->validate(['submission_id'=>'required|uuid'])['submission_id'];
        return $this->stored($owner,$uuid) ?? $this->reply($owner,['submission_id'=>$uuid,'state'=>'unknown']);
    }
    public function preview(Request $request)
    {
        return $this->process($request,false);
    }
    public function send(Request $request)
    {
        return $this->process($request,true);
    }

    private function process(Request $request,bool $save)
    {
        abort_if(strlen($request->getContent())>1500000,413);
        $owner = $this->owner($request,true);
        $input = $request->validate([
            'submission_id'=>'required|uuid','invoice_id'=>'required|integer|min:1','patient_id'=>'required|integer|min:1',
            'barcode'=>['required','string','regex:/^[A-Za-z0-9_-]{1,50}$/D'],'reason'=>'nullable|string|max:200',
            'items'=>'required|array|list|min:1|max:50',
            'items.*.device_id'=>'required|integer|min:1','items.*.adapter'=>'required|string|max:50',
            'items.*.client_id'=>'required|string|distinct|regex:/^[a-f0-9]{64}$/D',
            'items.*.test_id'=>'required|integer|min:1|distinct','items.*.raw'=>'required|string|max:65535',
            'items.*.sample'=>'present|string|max:255','items.*.name'=>'required|string|max:100',
            'items.*.value'=>'required|string|max:500','items.*.unit'=>'required|string|max:50',
            'items.*.flags'=>'sometimes|string|max:50','items.*.reference_range'=>'sometimes|string|max:255',
            'items.*.line'=>'sometimes|integer|min:2','items.*.occurrence'=>'sometimes|integer|min:1|max:500000',
            'items.*.batch_hash'=>'sometimes|string|regex:/^[a-f0-9]{64}$/D',
            'items.*.checksum_verified'=>'sometimes|accepted',
        ]);
        return DB::transaction(function () use ($owner,$request,$input,$save) {
            $ids = collect($input['items'])->pluck('device_id')->unique()->sort();
            abort_if($ids->count()>3,422,'Too many analyzers.');
            $devices = [];
            foreach ($ids as $id) $devices[$id] = $this->device($request,$owner,$id);
            \App\Services\ManualInbox::requireLegacy(reset($devices));
            $uuid = $input['submission_id'];
            $hash = hash('sha256',json_encode($input,JSON_THROW_ON_ERROR));
            if ($save && ($receipt=$this->stored($owner,$uuid,$hash))) return $receipt;
            $invoice = BC::invoice(reset($devices),$input['barcode'],$input['invoice_id'],$input['patient_id']);
            $operator = $request->user()->id;
            $selection = (new LabBasket())->prepare($invoice,$devices,$input);
            $summary = ['submission_id'=>$uuid,'patient_id'=>$invoice->patient_id_fk,'invoice_id'=>$invoice->id,
                'barcode'=>$input['barcode'],'patient_name'=>$invoice->patient->user->name,
                'rows'=>array_column($selection,'summary')];
            $proof = hash_hmac('sha256',json_encode([$operator,$hash,$summary], JSON_THROW_ON_ERROR),config('app.key'));
            if (!$save) return $this->reply($owner,$summary+['state'=>'preview','proof'=>$proof]);
            abort_unless($request->input('confirmed')===true && is_string($request->input('proof'))
                && hash_equals($proof,$request->input('proof')),409,'Repeat preview before confirming.');
            app(AuditTrail::class)->watchInvoice($invoice->id);
            $ids = LabBasket::write($invoice,$selection,$input,$operator);
            $receipt = ['submission_id'=>$uuid,'state'=>'saved','invoice_id'=>$invoice->id,
                'patient_id'=>$invoice->patient_id_fk,'barcode'=>$input['barcode'],'results'=>$ids];
            DB::table('lab_baskets')->insert(['lab_id'=>$owner->id,'operator_id'=>$operator,'submission'=>$uuid,
                'payload_hash'=>$hash,'receipt'=>json_encode($receipt,JSON_THROW_ON_ERROR),'created_at'=>now()]);
            return $this->reply($owner,$receipt);
        },3);
    }
}
