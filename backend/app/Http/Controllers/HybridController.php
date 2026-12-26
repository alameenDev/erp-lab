<?php

namespace App\Http\Controllers;

use App\Models\{AgeUnit, Gender, Patient, PaymentMethod, Subscription, Test, Title, User};
use App\Services\AccountAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class HybridController extends Controller
{
    public function toggle(Request $request, int $lab)
    {
        abort_unless((int)$request->user()->role_id === 1,403);
        $request->validate(['enabled'=>'required|boolean']);
        User::where('role_id',2)->findOrFail($lab);
        DB::table('hybrid_labs')->upsert([[
            'lab_id'=>$lab, 'enabled'=>$request->boolean('enabled'), 'changed_by'=>$request->user()->id,
            'created_at'=>now(), 'updated_at'=>now(),
        ]],['lab_id'],['enabled','changed_by','updated_at']);
        return response()->json(['enabled'=>$request->boolean('enabled')]);
    }

    private function access(Request $r, bool $lock=false): array
    {
        $user=$r->user();
        abort_unless(collect(['patients view','patients create','invoices create','medical reports update'])->every(fn($p)=>$user->hasPermissionTo($p)),403);
        $access=app(AccountAccess::class);
        $lab=User::where('role_id',2)->where('status',1)->findOrFail($access->tenantId($user));
        $mode=DB::table('hybrid_labs')->where('lab_id',$lab->id);
        if ($lock) $mode->lockForUpdate();
        abort_unless($mode->value('enabled'),403,'Hybrid disabled');
        $end=Subscription::where('lab_id_fk',$lab->id)->whereIn('status',['active','trial'])
            ->whereDate('end_date','>=',today())->max('end_date');
        abort_unless($end,403);
        return [$lab,$access->tenantUserIds($lab),$end];
    }

    private function catalog(array $tenant)
    {
        return Test::whereIn('lab_id_fk',$tenant)->whereIn('result_type_id_fk',[1,2])
            ->where(fn($q)=>$q->whereNull('is_special_test')->orWhere('is_special_test',false))
            ->whereDoesntHave('questions');
    }

    private function price(Test $t): int
    {
        $value=$t->for_customer_price ?? $t->price;
        abort_unless(is_numeric($value) && (float)$value === (float)(int)$value && $value>=0,422);
        return (int)$value;
    }

    public function bootstrap(Request $r)
    {
        [$lab,$tenant,$end]=$this->access($r);
        $tests=$this->catalog($tenant)->orderBy('name')->get()
            ->filter(fn($t)=>empty($t->sub_tests) && empty($t->content) &&
                is_numeric($p=$t->for_customer_price ?? $t->price) && $p>=0 && (float)$p===(float)(int)$p)
            ->map(fn($t)=>['id'=>$t->id,'name'=>$t->name,'unit'=>(string)$t->unit,'price'=>$this->price($t)])->values();
        $patients=Patient::whereIn('creator_id',$tenant)->whereHas('user',fn($q)=>$q->whereNull('users.deleted_at'))->with('user:id,name')
            ->orderBy('id')->get()->map(fn($p)=>['id'=>$p->id,'name'=>$p->user->name,'code'=>$p->code]);
        return response()->json([
            'lab_id'=>$lab->id,'operator_id'=>$r->user()->id,'lab'=>$lab->name,'operator'=>$r->user()->name,
            'expires'=>min(now()->addDay()->timestamp,\Carbon\Carbon::parse($end)->endOfDay()->timestamp),
            'tests'=>$tests,'patients'=>$patients,'currency'=>$lab->labSetting?->currency_code ?? 'IQD',
            'titles'=>Title::get(['id','title as name']),'genders'=>Gender::get(['id','gender_type as name']),
            'ages'=>AgeUnit::get(['id','unit_name as name']),
            'methods'=>PaymentMethod::whereIn('lab_id_fk',$tenant)->get(['id','name']),
        ])->header('Cache-Control','private, no-store');
    }

    public function push(Request $r)
    {
        $v=$r->validate([
            'operation'=>'required|uuid','operator_id'=>'required|integer','lab_id'=>'required|integer',
            'recorded'=>'required|date_format:Y-m-d\TH:i:s\Z','patient_id'=>'nullable|integer',
            'name'=>'required|string|max:120','code'=>'nullable|string|max:64',
            'age'=>'required_without:patient_id|nullable|integer|min:0|max:50000',
            'title'=>'required_without:patient_id|nullable|integer','gender'=>'required_without:patient_id|nullable|integer',
            'age_unit'=>'required_without:patient_id|nullable|integer','paid'=>'required|integer|min:0',
            'method'=>'nullable|integer','currency'=>'required|string|max:10',
            'lines'=>'required|array|list|min:1|max:100','lines.*.id'=>'required|integer|distinct',
            'lines.*.price'=>'required|integer|min:0','lines.*.name'=>'required|string',
            'lines.*.unit'=>'nullable|string|max:100','lines.*.result'=>['nullable','string','max:30','regex:/^-?\d+(\.\d+)?$/D'],
        ]);
        return DB::transaction(function () use ($v,$r) {
            [$lab,$tenant]=$this->access($r,true);
            abort_unless($lab->id===$v['lab_id'] && $r->user()->id===$v['operator_id'],403);
            $key=$v['operation'];
            $hash=hash('sha256',json_encode($v,JSON_THROW_ON_ERROR));
            $receipt=DB::table('hybrid_receipts')->where('operation',$key)->first();
            if ($receipt) {
                abort_unless($receipt->lab_id==$lab->id && $receipt->operator_id==$r->user()->id && hash_equals($receipt->digest,$hash),409);
                return response()->json($receipt);
            }
            abort_unless(($lab->labSetting?->currency_code ?? 'IQD')===$v['currency'],409,'تغيرت العملة');
            $tests=$this->catalog($tenant)->whereIn('id',array_column($v['lines'],'id'))->lockForUpdate()->get()->keyBy('id');
            $lines=[];
            foreach ($v['lines'] as $line) {
                $test=$tests->get($line['id']);
                abort_unless($test && empty($test->sub_tests) && empty($test->content)
                    && $test->name===$line['name'] && (string)$test->unit===(string)($line['unit'] ?? '')
                    && $this->price($test)===$line['price'],409,'تغير التحليل أو السعر أو الوحدة');
                $lines[]=['test_id_fk'=>$test->id,'price'=>$line['price'],'result'=>$line['result'] ?? null,'is_done'=>false];
            }
            $total=array_sum(array_column($lines,'price'));
            abort_if($v['paid']>$total,422);
            $payments=[];
            if ($v['paid']) {
                abort_unless(PaymentMethod::whereIn('lab_id_fk',$tenant)->whereKey($v['method'] ?? 0)->exists(),422);
                $payments[]=['amount'=>$v['paid'],'payment_method_id_fk'=>$v['method']];
            }
            $patients=Patient::whereIn('creator_id',$tenant);
            if (!empty($v['patient_id'])) {
                $p=$patients->lockForUpdate()->find($v['patient_id']);
                abort_unless($p && !$p->user?->deleted_at && $p->user?->name===$v['name'] && (string)$p->code===(string)($v['code'] ?? ''),409,'راجع هوية المريض');
                $pid=$p->id;
            } else {
                abort_if($patients->whereHas('user',fn($q)=>$q->where('name',$v['name']))->exists(),409,'اسم مريض مطابق موجود؛ راجع السجل');
                $response=app(PatientsController::class)->store(Request::create('/patients/create','POST',[
                    'name'=>$v['name'],'title_id_fk'=>$v['title'],'gender_id_fk'=>$v['gender'],
                    'age'=>$v['age'],'age_unit_id_fk'=>$v['age_unit'],
                ]));
                abort_unless($response->isSuccessful(),422);
                $pid=$response->getData(true)['id'];
            }
            $request=Request::create('/invoices/create','POST',[
                'patient_id_fk'=>$pid,'tests'=>$lines,'total'=>$total,'sub_total'=>$total,'paid'=>$v['paid'],
                'payment_details'=>$payments,'discount'=>0,'is_printed'=>false,
                'selection_order'=>array_map(fn($t)=>['field'=>'tests','id'=>$t['test_id_fk']],$lines),
            ]);
            $response=app(InvoiceController::class)->store($request);
            abort_unless($response->isSuccessful(),422,'تعذر إنشاء الفاتورة');
            $invoice=$response->getData(true);
            $receipt=['operation'=>$key,'digest'=>$hash,'operator_id'=>$r->user()->id,'lab_id'=>$lab->id,
                'patient_id'=>$pid,'invoice_id'=>$invoice['id'],'barcode'=>$invoice['barcode'],
                'recorded_utc'=>str_replace(['T','Z'],[' ',''],$v['recorded']),'created_at'=>now()];
            DB::table('hybrid_receipts')->insert($receipt);
            return response()->json($receipt);
        });
    }

    private function station(Request $r): array
    {
        [$lab,,$end]=$this->access($r);
        abort_unless((int)$r->user()->id===(int)$lab->id,403);
        $r->validate(['device'=>'required|regex:/^[a-f0-9]{64}$/','license'=>'required|string|max:100']);
        $config=config('desktop_cloud.stations.'.$lab->id);
        abort_unless($config && hash_equals($config['device'],$r->device)
            && hash_equals($config['license'],$r->license),403);
        return [$lab,$end,$config];
    }

    private function grant(Request $r,array $config): string
    {
        return hash_hmac('sha256',json_encode([$r->user()->id,$r->device,$r->license,$config['hash'],hash('sha256',(string)$r->bearerToken())]),config('app.key'));
    }

    public function connectDesktop(Request $r)
    {
        [$lab,$end,$config]=$this->station($r);
        abort_unless(is_string($r->input('code')) && strlen($r->code)<=128
            && password_verify($r->code,$config['hash']),403);
        return ['grant'=>$this->grant($r,$config),'lab'=>(int)$lab->id,'email'=>$lab->email,'device'=>$r->device,
            'until'=>min(now()->addDays(7)->timestamp,\Carbon\Carbon::parse($end)->endOfDay()->timestamp)];
    }

    public function archiveDesktop(Request $r)
    {
        [$lab,$end,$config]=$this->station($r);
        abort_unless(hash_equals($this->grant($r,$config),(string)$r->header('X-Station-Grant')),403);
        if ($r->boolean('heartbeat')) return ['lab'=>(int)$lab->id,'until'=>min(now()->addDays(7)->timestamp,\Carbon\Carbon::parse($end)->endOfDay()->timestamp)];
        $data=$r->validate(['bucket'=>'required|regex:/^[a-z_]{1,48}$/D','page'=>'required|integer|min:0',
            'digest'=>'required|regex:/^[a-f0-9]{64}$/D','payload'=>'required|string|max:1500000']);
        $bytes=base64_decode($data['payload'],true);
        abort_unless($bytes!==false && hash_equals(hash('sha256',$bytes),$data['digest']),422);
        $key=['lab_id'=>$lab->id,'device'=>$r->device,'bucket'=>$data['bucket'],'page'=>$data['page']];
        DB::table('desktop_archives')->upsert([$key+['digest'=>$data['digest'],
            'payload'=>encrypt($data['payload']),'updated_at'=>now()]],array_keys($key),['digest','payload','updated_at']);
        return $key+['digest'=>$data['digest']];
    }
}
