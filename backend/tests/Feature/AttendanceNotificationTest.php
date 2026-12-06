<?php
namespace Tests\Feature;
use App\Models\{User,AttendancePushSubscription};
use App\Services\Attendance\{Attendance,EmployeeNotifications,EmployeePushTransport};
use App\Services\PortalPushTransport;
use Carbon\Carbon;
use Database\Seeders\ReferenceDataSeeder;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\{Cache,DB};
use Tests\TestCase;
class AttendanceNotificationTest extends TestCase {
 use DatabaseMigrations;
 private User $lab;private User $employee;private object $assignment;private object $token;private int $shift;
 protected function setUp(): void {
  parent::setUp();Cache::flush();$this->seed(ReferenceDataSeeder::class);$this->at('2026-12-06 08:54');
  $this->lab=User::create(['name'=>'Alert lab','email'=>'alerts@example.test','password'=>'test-password-123','role_id'=>2,'status'=>1]);
  $this->employee=User::create(['name'=>'Employee','email'=>'employeealerts@example.test','password'=>'test-password-123','role_id'=>4,'creator_id'=>$this->lab->id,'status'=>1]);$this->employee->forceFill(['attendance_portal_only'=>true,'attendance_username'=>'alert.employee'])->save();
  DB::table('attendance_settings')->insert(['lab_id'=>$this->lab->id,'available'=>true,'enabled'=>true,'privacy_notice'=>'Attendance employee notification test policy','retention_days'=>365]);
  $location=DB::table('attendance_locations')->insertGetId(['lab_id'=>$this->lab->id,'name'=>'Branch','latitude'=>33.3,'longitude'=>44.4,'radius'=>100,'max_accuracy'=>30]);
  $this->shift=DB::table('work_shifts')->insertGetId(['lab_id'=>$this->lab->id,'name'=>'Morning','starts_at'=>'09:00','ends_at'=>'17:00','weekdays'=>'[0,1,2,3,4,5,6]','grace_minutes'=>10,'break_minutes'=>0]);
  $id=DB::table('employee_shift_assignments')->insertGetId(['lab_id'=>$this->lab->id,'user_id'=>$this->employee->id,'location_id'=>$location,'shift_id'=>$this->shift,'starts_on'=>'2026-12-01','late_deduction_mode'=>'per_minute','late_deduction_rate'=>100,'early_deduction_mode'=>'per_minute','early_deduction_rate'=>20]);$this->assignment=DB::table('employee_shift_assignments')->find($id);
  $this->token=$this->employee->createToken('alerts')->accessToken;$this->employee->withAccessToken($this->token);$this->actingAs($this->employee,'sanctum');
  $this->mock(PortalPushTransport::class,fn($m)=>$m->shouldReceive('keys')->andReturn(['publicKey'=>'test','privateKey'=>'test']));
 }
 private function at(string $date): void {$this->travelTo(Carbon::parse($date,'Asia/Baghdad')->utc());}
 private function subscription(string $suffix='one'): array {return ['endpoint'=>'https://fcm.googleapis.com/fcm/send/'.$suffix,'keys'=>['p256dh'=>rtrim(strtr(base64_encode(chr(4).random_bytes(64)),'+/','-_'),'='),'auth'=>rtrim(strtr(base64_encode(random_bytes(16)),'+/','-_'),'=')]];}
 private function subscribe(array $preferences=[]): object {$d=['subscription'=>$this->subscription(),'reminders_enabled'=>true,'deductions_enabled'=>true];$this->postJson('/api/attendance/me/push/subscribe',array_replace($d,$preferences))->assertOk()->assertJsonPath('subscribed',true);return AttendancePushSubscription::firstOrFail();}
 private function punch(string $kind,string $date='2026-12-06'): void {app(Attendance::class)->record($this->employee,$this->assignment,['date'=>$date,'kind'=>$kind,'latitude'=>33.3,'longitude'=>44.4,'accuracy'=>5],null);}
 private function transport(int $count,string $result='accepted'): void {$this->mock(EmployeePushTransport::class,function($m)use($count,$result){$m->shouldReceive('keys')->andReturn(['publicKey'=>'test','privateKey'=>'test']);if($count)$m->shouldReceive('send')->times($count)->andReturn($result);else $m->shouldNotReceive('send');});}
 public function test_five_minute_reminder_is_idempotent_and_checkout_reminder_is_due_at_end(): void {
  $this->subscribe();$s=app(EmployeeNotifications::class);$s->schedule();$this->assertDatabaseCount('attendance_notifications',0);
  $this->at('2026-12-06 08:55');$s->schedule();$s->schedule();$this->assertDatabaseCount('attendance_notifications',1);$this->assertDatabaseCount('attendance_push_deliveries',1);$this->assertDatabaseHas('attendance_notifications',['kind'=>'start']);
  $this->transport(1);$s->deliver();$s->deliver();$this->assertDatabaseHas('attendance_push_deliveries',['status'=>'accepted']);
  $this->at('2026-12-06 09:00');$this->punch('in');$this->at('2026-12-06 16:59');$s->schedule();$this->assertDatabaseCount('attendance_notifications',1);
  $this->at('2026-12-06 17:00');$s->schedule();$s->schedule();$this->assertDatabaseCount('attendance_notifications',2);$this->assertDatabaseHas('attendance_notifications',['kind'=>'end']);$this->transport(1);$s->deliver();
 }
 public function test_reminders_cancel_after_punch_schedule_change_or_expiry(): void {
  $this->subscribe();$s=app(EmployeeNotifications::class);$this->at('2026-12-06 08:55');$s->schedule();$this->punch('in');$this->transport(0);$s->deliver();$this->assertDatabaseHas('attendance_push_deliveries',['status'=>'cancelled']);
  $this->at('2026-12-06 17:00');$s->schedule();$this->punch('out');$s->deliver();$this->assertSame(2,DB::table('attendance_push_deliveries')->where('status','cancelled')->count());
  $this->at('2026-12-07 08:55');$s->schedule();DB::table('work_shifts')->where('id',$this->shift)->update(['starts_at'=>'10:00']);$s->deliver();$this->assertSame(3,DB::table('attendance_push_deliveries')->where('status','cancelled')->count());
  $this->at('2026-12-07 09:55');$s->schedule();$this->at('2026-12-07 10:00');$s->deliver();$this->assertSame(4,DB::table('attendance_push_deliveries')->where('status','cancelled')->count());
 }
 public function test_night_shift_end_and_next_day_start_work_across_midnight_and_rest_days(): void {
  $s=app(EmployeeNotifications::class);DB::table('work_shifts')->where('id',$this->shift)->update(['starts_at'=>'22:00','ends_at'=>'06:00']);
  $this->at('2026-12-05 21:55');$s->schedule();$this->assertDatabaseHas('attendance_notifications',['kind'=>'start']);$this->at('2026-12-06 06:00');$s->schedule();$end=DB::table('attendance_notifications')->where('kind','end')->first();$this->assertSame('2026-12-05',json_decode($end->data,true)['date']);
  DB::table('attendance_notifications')->delete();DB::table('work_shifts')->where('id',$this->shift)->update(['weekly_schedule'=>json_encode([['day'=>0,'starts_at'=>'00:02','ends_at'=>'08:00','grace_minutes'=>5,'break_minutes'=>0]])]);
  $this->at('2026-12-05 23:57');$s->schedule();$n=DB::table('attendance_notifications')->first();$this->assertSame('2026-12-06',json_decode($n->data,true)['date']);$this->at('2026-12-06 23:57');$s->schedule();$this->assertDatabaseCount('attendance_notifications',1);
 }
 public function test_lateness_deduction_details_match_report_and_approved_correction_supersedes_pending_amounts(): void {
  $this->subscribe();$this->at('2026-12-06 09:15');$this->punch('in');$n=DB::table('attendance_notifications')->first();$d=json_decode($n->data,true);$this->assertSame(15,$d['minutes_after_start']);$this->assertSame(10,$d['grace_minutes']);$this->assertSame(5,$d['late_minutes']);$this->assertSame(500,$d['total_deduction']);
  $this->at('2026-12-06 16:30');$this->punch('out');$notices=DB::table('attendance_notifications')->orderBy('created_at')->get();$this->assertSame(1100,json_decode($notices->last()->data,true)['total_deduction']);
  $this->at('2026-12-06 18:00');$id=$this->postJson('/api/attendance/me/requests',['assignment_id'=>$this->assignment->id,'date'=>'2026-12-06','kind'=>'in','proposed_at'=>'2026-12-06T09:00:00+03:00','reason'=>'تصحيح وقت الحضور الفعلي'])->assertOk()->json('id');$this->actingAs($this->lab,'sanctum');$this->postJson('/api/attendance/admin/requests/'.$id.'/decision',['status'=>'approved','reason'=>'تم التحقق من الحضور'])->assertOk();
  $last=DB::table('attendance_notifications')->orderByDesc('created_at')->first();$data=json_decode($last->data,true);$this->assertTrue($data['corrected']);$this->assertSame(0,$data['late_deduction']);$this->assertSame(600,$data['total_deduction']);$this->getJson('/api/attendance/admin/report?from=2026-12-06&to=2026-12-06')->assertJsonPath('data.0.total_deduction',600);
  $this->transport(1);app(EmployeeNotifications::class)->deliver();$this->assertSame(2,DB::table('attendance_push_deliveries')->where('status','cancelled')->count());$this->assertDatabaseHas('attendance_push_deliveries',['notification_id'=>$last->id,'status'=>'accepted']);
 }
 public function test_personal_inbox_subscriptions_validation_preferences_and_account_revocation(): void {
  $sub=$this->subscribe(['deductions_enabled'=>false]);$this->assertStringNotContainsString('fcm.googleapis.com',DB::table('attendance_push_subscriptions')->value('subscription'));
  $this->at('2026-12-06 09:15');$this->punch('in');$n=DB::table('attendance_notifications')->first();$this->assertDatabaseCount('attendance_push_deliveries',0);$this->getJson('/api/attendance/me/notifications')->assertOk()->assertJsonCount(1,'data')->assertJsonPath('data.0.data.total_deduction',500);$this->postJson('/api/attendance/me/notifications/'.$n->id.'/read')->assertOk();$this->getJson('/api/attendance/me/notifications')->assertJsonPath('unread',0);
  $bad=$this->subscription();$bad['endpoint']='http://127.0.0.1/secret';$this->postJson('/api/attendance/me/push/subscribe',['subscription'=>$bad,'reminders_enabled'=>true,'deductions_enabled'=>true])->assertStatus(422);
  $this->actingAs($this->lab,'sanctum');$this->getJson('/api/attendance/me/notifications')->assertForbidden();$this->postJson('/api/attendance/me/notifications/'.$n->id.'/read')->assertForbidden();
  $this->employee->status=0;$this->employee->save();$this->assertDatabaseCount('attendance_push_subscriptions',0);
 }
 public function test_revoked_token_expired_subscription_and_retry_are_not_reported_as_delivery(): void {
  $this->subscribe();$s=app(EmployeeNotifications::class);$this->at('2026-12-06 08:55');$s->schedule();$this->transport(1,'retry');$s->deliver();$this->assertDatabaseHas('attendance_push_deliveries',['status'=>'retry','attempts'=>1]);$this->at('2026-12-06 08:56');$this->token->delete();$this->transport(0);$s->deliver();$this->assertDatabaseHas('attendance_push_deliveries',['status'=>'cancelled']);
  $this->at('2026-12-07 08:55');$this->token=$this->employee->createToken('replacement')->accessToken;$this->employee->withAccessToken($this->token);$this->subscribe();$s->schedule();$this->transport(1,'expired');$s->deliver();$this->assertDatabaseCount('attendance_push_subscriptions',0);$this->assertDatabaseCount('attendance_push_deliveries',0);
 }
 public function test_shared_endpoint_transfers_without_old_deliveries_and_logout_removes_only_current_device(): void {
  $sub=$this->subscribe();$this->at('2026-12-06 08:55');app(EmployeeNotifications::class)->schedule();$second=User::create(['name'=>'Second','email'=>'secondalerts@example.test','password'=>'password123','role_id'=>4,'creator_id'=>$this->lab->id,'status'=>1]);$second->withAccessToken($second->createToken('second')->accessToken);DB::table('employee_shift_assignments')->insert(['lab_id'=>$this->lab->id,'user_id'=>$second->id,'location_id'=>$this->assignment->location_id,'shift_id'=>$this->shift,'starts_on'=>'2026-12-01']);$this->actingAs($second,'sanctum');$this->postJson('/api/attendance/me/push/subscribe',['subscription'=>$sub->subscription,'reminders_enabled'=>true,'deductions_enabled'=>true])->assertOk();$this->assertDatabaseCount('attendance_push_deliveries',0);$this->assertDatabaseHas('attendance_push_subscriptions',['user_id'=>$second->id]);$this->getJson('/api/attendance/me/notifications')->assertJsonCount(0,'data');$n=DB::table('attendance_notifications')->first();$this->postJson('/api/attendance/me/notifications/'.$n->id.'/read')->assertNotFound();
  $this->postJson('/api/user/logout')->assertOk();$this->assertDatabaseCount('attendance_push_subscriptions',0);
 }
 public function test_push_opt_in_survives_normal_api_session_expiry_for_next_morning(): void {
  config(['sanctum.expiration'=>480]);$this->subscribe();$this->at('2026-12-07 08:55');$service=app(EmployeeNotifications::class);$service->schedule();$this->transport(1);$service->deliver();$this->assertDatabaseHas('attendance_push_deliveries',['status'=>'accepted']);
 }
 public function test_cookie_only_session_gets_reauthentication_instead_of_server_error(): void {
  $this->employee->withAccessToken(new \Laravel\Sanctum\TransientToken);$this->actingAs($this->employee,'sanctum');$this->postJson('/api/attendance/me/push/subscribe',['subscription'=>$this->subscription(),'reminders_enabled'=>true,'deductions_enabled'=>true])->assertUnauthorized();$this->assertDatabaseCount('attendance_push_subscriptions',0);
 }

}
