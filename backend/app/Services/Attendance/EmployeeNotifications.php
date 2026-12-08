<?php
namespace App\Services\Attendance;
use App\Models\{AttendancePushSubscription,User};
use App\Services\AccountAccess;
use Carbon\CarbonImmutable as Clock;
use Illuminate\Support\Facades\{Cache,DB};
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpException;

/** Employee-only inbox/outbox. Request transactions never perform push network calls. */
class EmployeeNotifications {
 public function __construct(private Attendance $hr){}
 public function eligible(User $user,int $lab): bool {
  $settings=$this->hr->settings($lab);
  if(!$user->status||$user->owner_portal_only||$user->referral_portal_only||!$settings->available||!$settings->enabled)return false;
  try{return app(AccountAccess::class)->tenantId($user)===$lab;}catch(HttpException $e){return false;}
 }
 public function create(int $lab,int $user,?int $assignment,string $event,string $kind,string $title,string $body,array $data,Clock $expires,?int $device=null): object {
  return DB::transaction(function()use($lab,$user,$assignment,$event,$kind,$title,$body,$data,$expires,$device){
   $key=hash('sha256',$lab.':'.$user.':'.$event);$id=(string)Str::uuid();
   $inserted=DB::table('attendance_notifications')->insertOrIgnore(['id'=>$id,'lab_id'=>$lab,'user_id'=>$user,'assignment_id'=>$assignment,'event_key'=>$key,'kind'=>$kind,'title'=>$title,'body'=>$body,'data'=>json_encode($data,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR),'expires_at'=>$expires->utc(),'created_at'=>now(),'updated_at'=>now()]);
   $notice=DB::table('attendance_notifications')->where('event_key',$key)->first();
   if($inserted){$q=AttendancePushSubscription::where(['lab_id'=>$lab,'user_id'=>$user]);if($device)$q->whereKey($device);elseif($kind==='deduction')$q->where('deductions_enabled',true);else $q->where('reminders_enabled',true);
    foreach($q->pluck('id') as $sub)DB::table('attendance_push_deliveries')->insertOrIgnore(['notification_id'=>$notice->id,'subscription_id'=>$sub,'next_attempt_at'=>now(),'created_at'=>now(),'updated_at'=>now()]);
   }return $notice;
  });
 }
 public function amounts(object $a,string $date): array {
  [$start,$end,$shift]=$this->hr->period($a,$date);[$times]=$this->hr->effective($a->id,$date);
  $in=$times['in']?Clock::parse($times['in'],'UTC'):null;$out=$times['out']?Clock::parse($times['out'],'UTC'):null;
  $late=$in?max(0,(int)$start->addMinutes($shift->grace_minutes)->diffInMinutes($in,false)):0;
  $early=$out?max(0,(int)$out->diffInMinutes($end,false)):0;
  $lateAmount=$this->hr->deduction($late,$a->late_deduction_mode,(int)$a->late_deduction_rate);$earlyAmount=$this->hr->deduction($early,$a->early_deduction_mode,(int)$a->early_deduction_rate);
  return ['date'=>$date,'shift'=>$shift->name,'starts_at'=>$start->toIso8601String(),'ends_at'=>$end->toIso8601String(),'in'=>$in?->toIso8601String(),'out'=>$out?->toIso8601String(),'minutes_after_start'=>$in?max(0,(int)$start->diffInMinutes($in,false)):0,'grace_minutes'=>(int)$shift->grace_minutes,'late_minutes'=>$late,'late_deduction'=>$lateAmount,'early_minutes'=>$early,'early_deduction'=>$earlyAmount,'total_deduction'=>$lateAmount+$earlyAmount,'late_mode'=>$a->late_deduction_mode,'late_rate'=>(int)$a->late_deduction_rate,'early_mode'=>$a->early_deduction_mode,'early_rate'=>(int)$a->early_deduction_rate];
 }
 public function attendanceChanged(object $a,string $date,string $event,bool $correction=false): void {
  $user=User::find($a->user_id);if(!$user||!$this->eligible($user,(int)$a->lab_id))return;
  $d=$this->amounts($a,$date);if(!$correction&&!$d['late_minutes']&&!$d['early_minutes'])return;
  $body=$date.' · التأخير بعد السماح '.$d['late_minutes'].' دقيقة، خصمه '.number_format($d['late_deduction']).' د.ع. الانصراف المبكر '.$d['early_minutes'].' دقيقة، خصمه '.number_format($d['early_deduction']).' د.ع. الإجمالي '.number_format($d['total_deduction']).' د.ع.';
  $d['corrected']=$correction;
  $this->create($a->lab_id,$a->user_id,$a->id,$event,'deduction',$correction?'تحديث حساب دوامك بعد التصحيح':'تفاصيل التأخير والاستقطاع',$body,$d,Clock::now('UTC')->addDay());
 }
 public function schedule(): int {
  $now=Clock::now('Asia/Baghdad');$count=0;
  DB::table('employee_shift_assignments')->where('active',true)->where('starts_on','<=',$now->addDay()->toDateString())->where(fn($q)=>$q->whereNull('ends_on')->orWhere('ends_on','>=',$now->subDay()->toDateString()))->orderBy('id')->chunkById(100,function($rows)use($now,&$count){
   foreach($rows as $a){$user=User::find($a->user_id);if(!$user||!$this->eligible($user,(int)$a->lab_id))continue;
    foreach([$now->subDay(),$now,$now->addDay()] as $day){$date=$day->toDateString();try{[$start,$end,$shift]=$this->hr->period($a,$date);}catch(HttpException $e){continue;}
     [$times]=$this->hr->effective($a->id,$date);$kind=null;
     if(!$times['in']&&$now>=$start->subMinutes(5)&&$now<$start){$kind='start';$title='اقترب موعد بصمة الدخول';$body='يبدأ دوامك الساعة '.$start->format('H:i').' · '.$shift->name.' · استعد لتسجيل الحضور.';$due=$start;$expires=$start;}
     elseif(!$times['out']&&$now>=$end&&$now<$end->addMinutes(10)){$kind='end';$title='انتهى وقت دوامك';$body='انتهى شفت '.$shift->name.' الساعة '.$end->format('H:i').' · '.($times['in']?'لا تنسَ تسجيل الانصراف.':'لم تسجل حضوراً لهذا الشفت؛ راجع الإدارة عند الحاجة.');$due=$end;$expires=$end->addMinutes(10);}
     if(!$kind)continue;
     // Event keys include the scheduled instant, so cancelled future schedules cannot poison replacements.
     $this->create($a->lab_id,$a->user_id,$a->id,$kind.':'.$a->id.':'.$date.':'.$due->timestamp,$kind,$title,$body,['date'=>$date,'shift'=>$shift->name,'due_at'=>$due->toIso8601String()],$expires);$count++;
    }
   }
  });
  Cache::put('attendance_push_worker_at',now()->toIso8601String(),now()->addDay());return $count;
 }
 public function current(object $notice): bool {
  if(Clock::parse($notice->expires_at,'UTC')->isPast())return false;
  if($notice->kind==='test')return true;
  $a=DB::table('employee_shift_assignments')->where(['id'=>$notice->assignment_id,'lab_id'=>$notice->lab_id,'user_id'=>$notice->user_id])->first();if(!$a)return false;
  $d=json_decode($notice->data,true);
  try{
   if($notice->kind==='deduction'){$live=$this->amounts($a,$d['date']);unset($d['corrected']);return $live==$d;}
   if(!$a->active)return false;[$start,$end]=$this->hr->period($a,$d['date']);[$times]=$this->hr->effective($a->id,$d['date']);$now=Clock::now('UTC');
   return $notice->kind==='start'?(!$times['in']&&$now>=$start->subMinutes(5)&&$now<$start&&$d['due_at']===$start->toIso8601String()):(!$times['out']&&$now>=$end&&$now<$end->addMinutes(10)&&$d['due_at']===$end->toIso8601String());
  }catch(HttpException $e){return false;}
 }
 public function deliver(int $limit=30): int {
  $transport=app(EmployeePushTransport::class);if(!$transport->keys())return 0;$processed=0;$deadline=microtime(true)+45;
  while($processed<$limit&&microtime(true)<$deadline){
   $job=DB::transaction(function(){
    $row=DB::table('attendance_push_deliveries')->where(fn($q)=>$q->where(fn($p)=>$p->whereIn('status',['pending','retry'])->where('next_attempt_at','<=',now()))->orWhere(fn($p)=>$p->where('status','processing')->where('updated_at','<',now()->subMinutes(2))))->orderBy('id')->lockForUpdate()->first();if(!$row)return null;
    $row->claim=(string)Str::uuid();$row->attempts++;DB::table('attendance_push_deliveries')->where('id',$row->id)->update(['claim'=>$row->claim,'status'=>'processing','attempts'=>$row->attempts,'updated_at'=>now()]);return $row;
   });if(!$job)break;$processed++;
   $notice=DB::table('attendance_notifications')->find($job->notification_id);$sub=AttendancePushSubscription::find($job->subscription_id);$user=$sub?User::find($sub->user_id):null;
   $token=$user?$user->tokens()->find($sub->auth_token_id):null;
   // Push opt-in outlives the API session's normal time limit (e.g. next morning).
   // Explicit token removal, logout and account/profile revocation still cancel delivery.
   $tokenValid=(bool)$token;
   $eligible=$notice&&!$notice->read_at&&$sub&&$user&&$tokenValid&&(int)$notice->user_id===(int)$sub->user_id&&(int)$notice->lab_id===(int)$sub->lab_id&&$this->eligible($user,(int)$sub->lab_id)&&($notice->kind==='test'||($notice->kind==='deduction'?$sub->deductions_enabled:$sub->reminders_enabled))&&$this->current($notice);
   $status='cancelled';
   if($eligible&&$job->attempts<=5){try{
    $result=$transport->send($sub->subscription,['id'=>$notice->id,'user_id'=>$user->id,'kind'=>$notice->kind,'title'=>$notice->title,'body'=>$notice->body,'expires_at'=>Clock::parse($notice->expires_at,'UTC')->toIso8601String(),'url'=>'/employee-portal/?notice='.$notice->id]);
    if($result==='expired'){$sub->delete();continue;}$status=$result==='accepted'?'accepted':($job->attempts<5?'retry':'failed');
   }catch(\Throwable $e){$status=$job->attempts<5?'retry':'failed';}}
   DB::table('attendance_push_deliveries')->where('id',$job->id)->where('claim',$job->claim)->update(['status'=>$status,'next_attempt_at'=>$status==='retry'?now()->addMinute():null,'updated_at'=>now()]);
  }return $processed;
 }
}
