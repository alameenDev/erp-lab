<?php
namespace App\Services\Attendance;
use Carbon\CarbonImmutable as Clock;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
class ShiftSchedule {
 public static function rules(): array {return ['name'=>'required|string|max:150','starts_at'=>'required_without:weekly_schedule|date_format:H:i','ends_at'=>'required_without:weekly_schedule|date_format:H:i','weekdays'=>'required_without:weekly_schedule|array|min:1|max:7','weekdays.*'=>'integer|between:0,6|distinct','grace_minutes'=>'required|integer|between:0,120','break_minutes'=>'required|integer|between:0,240','weekly_schedule'=>'sometimes|array|min:1|max:7','weekly_schedule.*.day'=>'required|integer|between:0,6|distinct','weekly_schedule.*.starts_at'=>'required|date_format:H:i','weekly_schedule.*.ends_at'=>'required|date_format:H:i','weekly_schedule.*.grace_minutes'=>'sometimes|integer|between:0,120','weekly_schedule.*.break_minutes'=>'sometimes|integer|between:0,240'];}
 public static function validated(Request $r): array {
  $d=$r->validate(self::rules());
  $days=$d['weekly_schedule']??array_map(fn($day)=>['day'=>$day,'starts_at'=>$d['starts_at'],'ends_at'=>$d['ends_at']],$d['weekdays']);
  foreach($days as &$day){$day['day']=(int)$day['day'];$day['grace_minutes']=(int)($day['grace_minutes']??$d['grace_minutes']);$day['break_minutes']=(int)($day['break_minutes']??$d['break_minutes']);abort_if($day['starts_at']===$day['ends_at'],422,'بداية ونهاية اليوم لا يمكن أن تكونا متطابقتين.');$s=Clock::parse('2026-01-01 '.$day['starts_at']);$e=Clock::parse('2026-01-01 '.$day['ends_at']);if($e<$s)$e=$e->addDay();abort_if($day['break_minutes']>=$s->diffInMinutes($e),422,'الاستراحة يجب أن تكون أقصر من دوام كل يوم.');}unset($day);
  usort($days,fn($a,$b)=>$a['day']<=>$b['day']);
  // A night shift must not overlap the next day's scheduled shift, including Saturday/Sunday.
  foreach($days as $day){$start=self::minutes($day['starts_at']);$end=self::minutes($day['ends_at']);if($end<$start)foreach($days as $next)if($next['day']===($day['day']+1)%7)abort_if(self::minutes($next['starts_at'])<$end,422,'يتداخل الشفت الليلي مع بداية اليوم التالي.');}
  return ['name'=>$d['name'],'starts_at'=>$days[0]['starts_at'],'ends_at'=>$days[0]['ends_at'],'weekdays'=>json_encode(array_column($days,'day')),'grace_minutes'=>$d['grace_minutes'],'break_minutes'=>$d['break_minutes'],'weekly_schedule'=>json_encode($days)];
 }
 private static function minutes(string $time): int {[$h,$m]=explode(':',$time);return (int)$h*60+(int)$m;}
 public static function snapshot(object $shift): array {return collect((array)$shift)->only(['name','starts_at','ends_at','weekdays','grace_minutes','break_minutes','weekly_schedule'])->all();}
 public static function forDate(object $shift,string $date): object {
  $versions=$shift->versions??DB::table('work_shift_versions')->where(['lab_id'=>$shift->lab_id,'shift_id'=>$shift->id])->orderBy('effective_from')->get();
  $resolved=clone $shift;foreach($versions as $v){if($v->effective_from<=$date)foreach(json_decode($v->schedule,true) as $key=>$value)$resolved->$key=$value;}
  $weekly=is_string($resolved->weekly_schedule??null)?json_decode($resolved->weekly_schedule,true):($resolved->weekly_schedule??null);
  if($weekly!==null){$day=Clock::parse($date,'Asia/Baghdad')->dayOfWeek;$entry=collect($weekly)->firstWhere('day',$day);abort_unless($entry,422,'لا يوجد دوام مجدول لهذا اليوم.');foreach(['starts_at','ends_at','grace_minutes','break_minutes'] as $key)$resolved->$key=$entry[$key]??$resolved->$key;}
  unset($resolved->versions);return $resolved;
 }
}
