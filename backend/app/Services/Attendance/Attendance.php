<?php
namespace App\Services\Attendance;
use App\Models\User;
use App\Services\{AccountAccess,OwnerAccess,OwnerNotifications};
use Carbon\CarbonImmutable as Clock;
use Illuminate\Support\Facades\DB;
class Attendance {
 public function lab(User $user,?int $requested,string $permission='attendance view'): int {
  abort_if($user->attendance_portal_only,403);
  if($user->owner_portal_only){abort_unless($requested,422,'اختر مختبراً.');app(OwnerAccess::class)->selected($user,$requested);return $requested;}
  abort_if((int)$user->role_id===1,403,'سجلات الحضور متاحة لإدارة المختبر فقط.');
  $lab=app(AccountAccess::class)->tenantId($user);abort_unless(!$requested||$requested===$lab,403);
  abort_unless((int)$user->role_id===2||($permission==='attendance view'?$user->hasAnyPermission(['attendance view','attendance manage','attendance approve','attendance export']):$user->hasPermissionTo($permission)),403);return $lab;
 }
 public function settings(int $lab): object {return DB::table('attendance_settings')->where('lab_id',$lab)->first()??(object)['lab_id'=>$lab,'available'=>true,'enabled'=>false,'retention_days'=>365,'privacy_notice'=>'','notifications'=>'[]'];}
 public function enabled(int $lab): object {$s=$this->settings($lab);abort_unless($s->available&&$s->enabled,403,'خدمة الحضور غير مفعلة لهذا المختبر.');return $s;}
 public function assignment(User $user,int $id,bool $lock=false): object {
  $q=DB::table('employee_shift_assignments')->where('user_id',$user->id)->where('active',true);if($lock)$q->lockForUpdate();$a=$q->find($id);abort_unless($a,404);abort_unless(app(AccountAccess::class)->tenantId($user)===(int)$a->lab_id,403);$this->enabled($a->lab_id);return $a;
 }
 public function period(object $a,string $date,?object $s=null): array {
  $s=$s??DB::table('work_shifts')->where(['lab_id'=>$a->lab_id,'active'=>true])->find($a->shift_id);abort_unless($s,422,'الشفت غير متاح.');
  $s=ShiftSchedule::forDate($s,$date);
  $start=Clock::parse($date.' '.$s->starts_at,'Asia/Baghdad');$end=Clock::parse($date.' '.$s->ends_at,'Asia/Baghdad');if($end<=$start)$end=$end->addDay();
  abort_unless($date>=$a->starts_on&&(!$a->ends_on||$date<=$a->ends_on)&&in_array($start->dayOfWeek,json_decode($s->weekdays,true),true),422,'لا يوجد دوام مجدول لهذا اليوم.');
  return [$start,$end,$s];
 }
 public function distance(float $lat,float $lon,float $lat2,float $lon2): float {$x=sin(deg2rad($lat2-$lat)/2)**2+cos(deg2rad($lat))*cos(deg2rad($lat2))*sin(deg2rad($lon2-$lon)/2)**2;return 6371000*2*asin(sqrt(min(1,max(0,$x))));}
 public function location(object $a,array $input): array {
  $l=DB::table('attendance_locations')->where(['lab_id'=>$a->lab_id,'active'=>true])->find($a->location_id);abort_unless($l,422,'الفرع غير متاح.');
  $d=$this->distance($input['latitude'],$input['longitude'],$l->latitude,$l->longitude);
  abort_if($input['accuracy']>$l->max_accuracy,422,'دقة الموقع ضعيفة. أعد القياس.');
  abort_if($d+$input['accuracy']>$l->radius,422,'الموقع خارج النطاق أو قريب من حدوده. أعد القياس داخل المختبر.');
  return [$l,$d];
 }
 public function audit(int $lab,int $actor,string $action,?int $id=null,mixed $before=null,mixed $after=null,?string $reason=null): void {
  DB::table('attendance_audit_logs')->insert(['lab_id'=>$lab,'actor_id'=>$actor,'action'=>$action,'subject_id'=>$id,'before_data'=>$before===null?null:json_encode($before),'after_data'=>$after===null?null:json_encode($after),'reason'=>$reason,'created_at'=>now()]);
 }
 public function qr(int $lab,int $location): string {$payload=Identity::encode(json_encode(['lab'=>$lab,'location'=>$location,'expires'=>time()+60,'nonce'=>bin2hex(random_bytes(16))]));return $payload.'.'.hash_hmac('sha256',$payload,config('app.key'));}
 public function verifyQr(int $lab,int $location,?string $qr): ?string {
  $parts=explode('.',$qr??'');abort_unless(count($parts)===2&&hash_equals(hash_hmac('sha256',$parts[0],config('app.key')),$parts[1]),422,'رمز المختبر غير صالح.');$p=json_decode(Identity::decode($parts[0]),true);abort_unless(($p['lab']??null)===$lab&&($p['location']??null)===$location&&($p['expires']??0)>=time()&&($p['expires']??0)<=time()+60,422,'انتهى الرمز أو يخص فرعاً آخر.');return hash('sha256',$qr);
 }
 public function effective(int $assignment,string $date): array {
  $events=DB::table('attendance_events')->where(['assignment_id'=>$assignment,'shift_date'=>$date])->get()->keyBy('kind');$effective=[];
  foreach(['in','out'] as $kind){$c=DB::table('attendance_correction_requests')->where(['assignment_id'=>$assignment,'shift_date'=>$date,'kind'=>$kind,'status'=>'approved'])->orderByDesc('reviewed_at')->orderByDesc('id')->first();$effective[$kind]=$c?->proposed_at??($events[$kind]->occurred_at??null);}
  return [$effective,$events->values()->all()];
 }
 public function record(User $user,object $a,array $context,?int $credential): object {
  [$start,$end,$shift]=$this->period($a,$context['date']);$now=Clock::now('UTC');
  abort_unless($now>=$start->subHours(2)&&$now<=$end->addHours(6),422,'الوقت خارج نافذة تسجيل الشفت.');
  [$l,$distance]=$this->location($a,$context);$qr=($l->qr_required||!empty($context['qr']))?$this->verifyQr((int)$a->lab_id,(int)$l->id,$context['qr']??null):null;
  [$times]=$this->effective($a->id,$context['date']);$kind=$context['kind'];abort_if($times[$kind],409,'تم تسجيل هذه العملية مسبقاً.');
  abort_if($kind==='out'&&!$times['in'],422,'سجل الحضور أولاً أو أرسل طلب تصحيح.');
  abort_if($kind==='out'&&Clock::parse($times['in'],'UTC')>$now,422,'وقت الانصراف غير صحيح.');
  if($qr)abort_if(DB::table('attendance_events')->where(['user_id'=>$user->id,'kind'=>$kind,'qr_hash'=>$qr])->exists(),409,'تم استخدام الرمز لهذه العملية.');
  $id=DB::table('attendance_events')->insertGetId(['lab_id'=>$a->lab_id,'user_id'=>$user->id,'assignment_id'=>$a->id,'shift_date'=>$context['date'],'kind'=>$kind,'occurred_at'=>$now,'latitude'=>$context['latitude'],'longitude'=>$context['longitude'],'accuracy'=>$context['accuracy'],'distance'=>round($distance,2),'credential_id'=>$credential,'qr_hash'=>$qr,'source'=>'verified','created_at'=>$now]);
  $this->audit($a->lab_id,$user->id,'attendance_'.$kind,$id,null,['kind'=>$kind,'time'=>$now->toIso8601String()]);
  $this->notify($a->lab_id,$kind,'event:'.$id,$user->name.($kind==='in'?' سجّل الحضور':' سجّل الانصراف'));
  if($kind==='in'&&$now>$start->addMinutes($shift->grace_minutes))$this->notify($a->lab_id,'late','late:'.$id,$user->name.' سجّل الحضور بعد فترة السماح');
  app(EmployeeNotifications::class)->attendanceChanged($a,$context['date'],'event:'.$id);
  return DB::table('attendance_events')->find($id);
 }
 public function notify(int $lab,string $event,string $key,string $body): void {
  if(!in_array($event,json_decode($this->settings($lab)->notifications??'[]',true)?:[],true))return;
  foreach(User::where('owner_portal_only',true)->where('status',1)->whereIn('id',DB::table('owner_labs')->where('lab_id',$lab)->select('owner_id'))->get() as $owner)app(OwnerNotifications::class)->create($owner,$lab,'attendance:'.$key,'attendance','الحضور والانصراف',$body,['lab_id'=>$lab,'event'=>$event]);
 }
 public function deduction(int $minutes,string $mode,int $rate): int {return $minutes>0?match($mode){'per_minute'=>$minutes*$rate,'per_shift'=>$rate,default=>0}:0;}
 public function report(int $lab,string $from,string $to,?int $user=null,array $filters=[]): array {
  $start=Clock::parse($from,'Asia/Baghdad');$stop=Clock::parse($to,'Asia/Baghdad');abort_if($stop<$start||$start->diffInDays($stop)>31,422,'الفترة القصوى 32 يوماً.');
  abort_if($start<Clock::now('Asia/Baghdad')->subDays($this->settings($lab)->retention_days)->startOfDay()->addDay(),422,'الفترة خارج مدة الاحتفاظ بالسجلات.');
  $q=DB::table('employee_shift_assignments as a')->join('users as u','u.id','=','a.user_id')->join('work_shifts as s','s.id','=','a.shift_id')->join('attendance_locations as l','l.id','=','a.location_id')->where('a.lab_id',$lab)->where('a.starts_on','<=',$to)->where(fn($q)=>$q->whereNull('a.ends_on')->orWhere('a.ends_on','>=',$from));
  if($user)$q->where('a.user_id',$user);foreach(['location_id','shift_id'] as $f)if(!empty($filters[$f]))$q->where('a.'.$f,$filters[$f]);
  $assignments=$q->select('a.*','u.name as employee','s.name as shift','l.name as location')->limit(501)->get();abort_if($assignments->count()>500,422,'ضيّق نطاق التقرير.');$rows=[];$now=Clock::now('UTC');
  $shifts=DB::table('work_shifts')->where('lab_id',$lab)->get()->keyBy('id');
  $versions=DB::table('work_shift_versions')->where('lab_id',$lab)->orderBy('effective_from')->get()->groupBy('shift_id');foreach($shifts as $s)$s->versions=$versions->get($s->id)??collect();
  $allEvents=DB::table('attendance_events')->where('lab_id',$lab)->whereBetween('shift_date',[$from,$to])->get()->groupBy(fn($e)=>$e->assignment_id.':'.$e->shift_date);
  $corrections=DB::table('attendance_correction_requests')->where(['lab_id'=>$lab,'status'=>'approved'])->whereIn('kind',['in','out'])->whereBetween('shift_date',[$from,$to])->orderBy('reviewed_at')->orderBy('id')->get()->groupBy(fn($e)=>$e->assignment_id.':'.$e->shift_date);
  foreach($assignments as $a)for($day=$start;$day<=$stop;$day=$day->addDay()){
   try{[$begin,$end,$shift]=$this->period($a,$day->toDateString(),$shifts->get($a->shift_id));}catch(\Symfony\Component\HttpKernel\Exception\HttpException $e){continue;}
   $key=$a->id.':'.$day->toDateString();$events=($allEvents->get($key)??collect())->all();$times=['in'=>null,'out'=>null];foreach($events as $event)$times[$event->kind]=$event->occurred_at;foreach($corrections->get($key)??[] as $c)$times[$c->kind]=$c->proposed_at;$in=$times['in']?Clock::parse($times['in'],'UTC'):null;$out=$times['out']?Clock::parse($times['out'],'UTC'):null;
   $late=$in?max(0,(int)$begin->addMinutes($shift->grace_minutes)->diffInMinutes($in,false)):0;
   $early=$out?max(0,(int)$out->diffInMinutes($end,false)):0;
   $earlyDeduction=$this->deduction($early,$a->early_deduction_mode,(int)$a->early_deduction_rate);
   $lateDeduction=$this->deduction($late,$a->late_deduction_mode,(int)$a->late_deduction_rate);
   $state=$out?'finished':($in?($now>$end?'incomplete':($late?'late':'present')):($now>$end?'absent':'scheduled'));
   if(!$a->active&&!$in&&!$out)continue;
   if(!empty($filters['status'])&&$filters['status']!==$state)continue;
   $rows[]=['assignment_id'=>$a->id,'user_id'=>$a->user_id,'employee'=>$a->employee,'location'=>$a->location,'shift'=>$shift->name,'date'=>$day->toDateString(),'starts_at'=>$begin->toIso8601String(),'ends_at'=>$end->toIso8601String(),'in'=>$in?->toIso8601String(),'out'=>$out?->toIso8601String(),'status'=>$state,'monthly_salary'=>(int)$a->monthly_salary,'late_deduction_mode'=>$a->late_deduction_mode,'late_deduction_rate'=>(int)$a->late_deduction_rate,'late_deduction'=>$lateDeduction,'early_deduction_mode'=>$a->early_deduction_mode,'early_deduction_rate'=>(int)$a->early_deduction_rate,'early_deduction'=>$earlyDeduction,'total_deduction'=>$lateDeduction+$earlyDeduction,'late_minutes'=>$late,'early_minutes'=>$early,'worked_minutes'=>$in&&$out?max(0,(int)$in->diffInMinutes($out,false)-$shift->break_minutes):null,'overtime_minutes'=>$out?max(0,(int)$end->diffInMinutes($out,false)):0,'events'=>$events];
  }
  return ['data'=>$rows,'summary'=>array_count_values(array_column($rows,'status')),'late_deduction_total'=>array_sum(array_column($rows,'late_deduction')),'early_deduction_total'=>array_sum(array_column($rows,'early_deduction')),'deduction_total'=>array_sum(array_column($rows,'total_deduction')),'timezone'=>'Asia/Baghdad'];
 }
}
