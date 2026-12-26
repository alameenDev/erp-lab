<?php
use Illuminate\Support\Facades\DB;
$app=require __DIR__.'/bootstrap.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$arg=json_decode(stream_get_contents(STDIN),true,8,JSON_THROW_ON_ERROR);
$lab=DB::table('users')->where('role_id',2)->sole();
if (strcasecmp($lab->email,$arg['email'])!==0 || !$lab->status) throw new RuntimeException('Wrong local lab');
if (!isset($arg['bucket'])) {echo '{}';exit;}
$ids=DB::table('invoices')->where('lab_id_fk',$lab->id);
$q=match($arg['bucket']){
    'invoices'=>$ids,
    'patients'=>DB::table('patients')->whereIn('id',$ids->select('patient_id_fk')),
    'names'=>DB::table('users')->select('id','name','phone_number')->whereIn('id',DB::table('patients')->select('user_id')->whereIn('id',$ids->select('patient_id_fk'))),
    'invoice_paid_details','invoice_test_rels'=>DB::table($arg['bucket'])->whereIn('invoice_id_fk',$ids->select('id')),
    'tests'=>DB::table('tests')->whereIn('id',DB::table('invoice_test_rels')->select('test_id_fk')->whereIn('invoice_id_fk',$ids->select('id'))),
};
$from=(int)$arg['from'];
$rows=$q->where('id','>=',$from)->orderBy('id')->limit(250)->get();
if (!$rows->count()) {echo '{"end":true}';exit;}
$page=intdiv($rows->first()->id,250);
echo json_encode(['page'=>$page,'rows'=>$rows->filter(fn($row)=>intdiv($row->id,250)===$page)->values()],JSON_THROW_ON_ERROR);