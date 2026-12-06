<?php
namespace App\Http\Controllers;
use App\Models\AttendancePushSubscription;
use App\Rules\BrowserPushSubscription;
use App\Services\{AccountAccess,PortalPushTransport};
use App\Services\Attendance\{Attendance,EmployeeNotifications};
use Carbon\CarbonImmutable as Clock;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{Cache,DB};
use Illuminate\Support\Str;
class EmployeeNotificationController extends Controller {
 private function lab(Request $r): int {
  $lab=app(AccountAccess::class)->tenantId($r->user());abort_unless(app(EmployeeNotifications::class)->eligible($r->user(),$lab),403,'خدمة حضور الموظف غير مفعلة.');
  abort_unless(DB::table('employee_shift_assignments')->where(['lab_id'=>$lab,'user_id'=>$r->user()->id])->exists(),403,'لا يوجد تكليف لهذا الموظف.');return $lab;
 }
 private function json($data,int $status=200){return response()->json($data,$status)->header('Cache-Control','private, no-store');}
 private function notices(Request $r){return DB::table('attendance_notifications')->where(['lab_id'=>$this->lab($r),'user_id'=>$r->user()->id]);}
 public function config(Request $r){$this->lab($r);$keys=app(PortalPushTransport::class)->keys();return $this->json(['enabled'=>(bool)$keys,'public_key'=>$keys['publicKey']??null,'worker_last_seen'=>Cache::get('attendance_push_worker_at'),'timezone'=>'Asia/Baghdad']);}
 public function index(Request $r){$r->validate(['page'=>'sometimes|integer|min:1']);$q=$this->notices($r);$page=(clone $q)->orderByDesc('created_at')->orderByDesc('id')->paginate(20);return $this->json(['data'=>collect($page->items())->map(fn($n)=>array_merge((array)$n,['data'=>json_decode($n->data,true),'actionable'=>app(EmployeeNotifications::class)->current($n)])),'unread'=>(clone $q)->whereNull('read_at')->count(),'page'=>$page->currentPage(),'last_page'=>$page->lastPage(),'server_time'=>now()->toIso8601String()]);}
 public function read(Request $r,string $id){$q=$this->notices($r)->where('id',$id);abort_unless((clone $q)->exists(),404);$q->whereNull('read_at')->update(['read_at'=>now(),'updated_at'=>now()]);return $this->json(['ok'=>true]);}
 private function device(Request $r){$lab=$this->lab($r);$r->validate(['endpoint'=>'required|string|max:2048']);return AttendancePushSubscription::where(['lab_id'=>$lab,'user_id'=>$r->user()->id,'endpoint_hash'=>hash('sha256',$r->input('endpoint'))])->first();}
 private function sessionToken(Request $r): ?int {
  $t=$r->user()->currentAccessToken();
  if(!$t instanceof \Laravel\Sanctum\PersonalAccessToken)$t=$r->bearerToken()?\Laravel\Sanctum\PersonalAccessToken::findToken($r->bearerToken()):null;
  if(!$t||(int)$t->tokenable_id!==$r->user()->id||$t->tokenable_type!==$r->user()->getMorphClass()||($t->expires_at&&$t->expires_at->isPast())||(config('sanctum.expiration')&&$t->created_at->lte(now()->subMinutes(config('sanctum.expiration')))))return null;
  return $t->id;
 }
 private function state($s): array {return ['subscribed'=>(bool)$s,'reminders_enabled'=>$s?->reminders_enabled??true,'deductions_enabled'=>$s?->deductions_enabled??true];}
 public function status(Request $r){$s=$this->device($r);if($s&&($token=$this->sessionToken($r)))$s->update(['auth_token_id'=>$token]);return $this->json($this->state($s));}
 public function subscribe(Request $r){
  $lab=$this->lab($r);$d=$r->validate(['subscription'=>['required',new BrowserPushSubscription],'reminders_enabled'=>'required|boolean','deductions_enabled'=>'required|boolean']);
  $token=$this->sessionToken($r);abort_unless($token,401,'أعد تسجيل الدخول لتفعيل الإشعارات.');abort_unless(app(PortalPushTransport::class)->keys(),503,'خدمة الإشعارات تحتاج تفعيل مدير النظام.');
  $s=DB::transaction(function()use($lab,$d,$r,$token){$hash=hash('sha256',$d['subscription']['endpoint']);$s=AttendancePushSubscription::where('endpoint_hash',$hash)->lockForUpdate()->first();if($s&&((int)$s->user_id!==$r->user()->id||(int)$s->lab_id!==$lab)){$s->delete();$s=null;}$s??=new AttendancePushSubscription;$s->fill(['lab_id'=>$lab,'user_id'=>$r->user()->id,'auth_token_id'=>$token,'endpoint_hash'=>$hash,'subscription'=>['endpoint'=>$d['subscription']['endpoint'],'keys'=>$d['subscription']['keys']],'reminders_enabled'=>$d['reminders_enabled'],'deductions_enabled'=>$d['deductions_enabled']])->save();return $s;});return $this->json($this->state($s));
 }
 public function unsubscribe(Request $r){$this->device($r)?->delete();return $this->json(['ok'=>true]);}
 public function test(Request $r){$s=$this->device($r);abort_unless($s,422,'فعّل إشعارات الهاتف أولاً.');$n=app(EmployeeNotifications::class)->create($s->lab_id,$s->user_id,null,'test:'.Str::uuid(),'test','إشعارات دوامك جاهزة','هذا إشعار تجريبي. صوت الهاتف والاهتزاز حسب إعداداته.',[],Clock::now('UTC')->addMinutes(5),$s->id);return $this->json(['id'=>$n->id,'message'=>'أضيف الإشعار التجريبي للإرسال. قد يستغرق دقيقة.'],202);}
}
