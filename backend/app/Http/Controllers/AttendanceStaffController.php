<?php
namespace App\Http\Controllers;
use App\Models\User;
use App\Services\Attendance\Attendance;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB,Hash};
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
class AttendanceStaffController extends Controller {
 public function __construct(private Attendance $hr){}
 public function login(Request $r){
  $d=$r->validate(['username'=>'required|string|max:80','password'=>'required|string']);
  $user=User::where('attendance_portal_only',true)->where('attendance_username',strtolower(trim($d['username'])))->first();
  if(!$user||!Hash::check($d['password'],$user->password))return response()->json(['message'=>'اسم المستخدم أو كلمة المرور غير صحيحة.'],401);
  $r->merge(['email'=>$user->email]);
  return app(AuthController::class)->login($r);
 }
 public function store(Request $r){
  $lab=$this->hr->lab($r->user(),$r->integer('lab_id')?:null,'attendance manage');
  $r->merge(['username'=>strtolower(trim((string)$r->input('username')))]);
  $d=$r->validate(['name'=>'required|string|max:150','phone_number'=>'nullable|string|max:30','address'=>'nullable|string|max:500','username'=>['required','string','min:3','max:80','regex:/^[a-z0-9][a-z0-9._-]+$/','unique:users,attendance_username'],'password'=>'required|string|min:10|max:128','location_id'=>'required|integer','shift_id'=>'required|integer','starts_on'=>'required|date_format:Y-m-d','ends_on'=>'nullable|date_format:Y-m-d|after_or_equal:starts_on','monthly_salary'=>'required|integer|min:0|max:1000000000','late_deduction_mode'=>'required|in:none,per_minute,per_shift','late_deduction_rate'=>'required|integer|min:0|max:1000000','early_deduction_mode'=>'sometimes|in:none,per_minute,per_shift','early_deduction_rate'=>'sometimes|integer|min:0|max:1000000']);
  foreach(['attendance_locations'=>'location_id','work_shifts'=>'shift_id'] as $table=>$key)abort_unless(DB::table($table)->where(['lab_id'=>$lab,'active'=>true])->where('id',$d[$key])->exists(),422,'اختر فرعاً وشفتاً من هذا المختبر.');
  $id=DB::transaction(function()use($d,$r,$lab){
   $user=new User(['name'=>$d['name'],'phone_number'=>$d['phone_number']??null,'address'=>$d['address']??null,'email'=>(string)Str::uuid().'@attendance.invalid','password'=>$d['password'],'creator_id'=>$lab,'status'=>1,'email_verified_at'=>now()]);
   $user->forceFill(['attendance_portal_only'=>true,'attendance_username'=>$d['username']])->save();
   $terms=collect($d)->only(['location_id','shift_id','starts_on','ends_on','monthly_salary','late_deduction_mode','late_deduction_rate','early_deduction_mode','early_deduction_rate'])->all();
   if(($terms['early_deduction_mode']??'none')==='none')$terms['early_deduction_rate']=0;
   if($terms['late_deduction_mode']==='none')$terms['late_deduction_rate']=0;
   $assignment=DB::table('employee_shift_assignments')->insertGetId($terms+['lab_id'=>$lab,'user_id'=>$user->id,'created_at'=>now(),'updated_at'=>now()]);
   $this->hr->audit($lab,$r->user()->id,'attendance_account_created',$user->id,null,['name'=>$user->name,'username'=>$d['username'],'assignment_id'=>$assignment]+$terms);
   return $user->id;
  });
  return response()->json(['id'=>$id,'username'=>$d['username']],201)->header('Cache-Control','no-store');
 }
 public function update(Request $r,int $id){
  $lab=$this->hr->lab($r->user(),$r->integer('lab_id')?:null,'attendance manage');
  if($r->has('username'))$r->merge(['username'=>strtolower(trim((string)$r->input('username')))]);
  $d=$r->validate(['name'=>'required|string|max:150','phone_number'=>'nullable|string|max:30','address'=>'nullable|string|max:500','username'=>['sometimes','required','string','min:3','max:80','regex:/^[a-z0-9][a-z0-9._-]+$/',Rule::unique('users','attendance_username')->ignore($id)],'status'=>'required|boolean','password'=>'nullable|string|min:10|max:128']);
  DB::transaction(function()use($r,$lab,$id,$d){
   $user=User::where('creator_id',$lab)->where('attendance_portal_only',true)->lockForUpdate()->findOrFail($id);
   $before=$user->only('name','status','attendance_username','phone_number','address');$user->fill(collect($d)->only('name','status','phone_number','address')->all());if(isset($d['username']))$user->forceFill(['attendance_username'=>$d['username']]);
   if(!empty($d['password']))$user->password=$d['password'];$user->save();
   if(!$user->status||!empty($d['password'])||$user->attendance_username!==$before['attendance_username']){$user->tokens()->delete();DB::table('attendance_challenges')->where('user_id',$id)->whereNull('used_at')->update(['used_at'=>now()]);}
   $this->hr->audit($lab,$r->user()->id,'attendance_account_updated',$id,$before,$user->only('name','status','attendance_username','phone_number','address')+['password_changed'=>!empty($d['password'])]);
  });
  return response()->json(['ok'=>true])->header('Cache-Control','no-store');
 }
}
