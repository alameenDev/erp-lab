<?php
namespace Tests\Feature;
use App\Models\User;
use App\Services\Attendance\{Attendance,Identity};
use Carbon\Carbon;
use Database\Seeders\ReferenceDataSeeder;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;
class AttendanceTest extends TestCase {
 use DatabaseMigrations;
 private User $lab; private User $staff; private int $assignment; private int $location; private int $shift; private mixed $key; private string $credential;
 protected function setUp(): void {parent::setUp();\Illuminate\Support\Facades\Cache::flush();$this->seed(ReferenceDataSeeder::class);config(['attendance.origin'=>'https://attendance.example.test']);$this->travelTo(Carbon::parse('2026-11-29 09:15:00','Asia/Baghdad')->utc());$this->lab=User::create(['name'=>'HR lab','email'=>'hrlab@example.test','password'=>'test-password-123','role_id'=>2,'status'=>1]);$this->staff=User::create(['name'=>'Employee','email'=>'hrstaff@example.test','password'=>'test-password-123','role_id'=>4,'creator_id'=>$this->lab->id,'status'=>1]);
 DB::table('attendance_settings')->insert(['lab_id'=>$this->lab->id,'available'=>true,'enabled'=>true,'privacy_notice'=>'Attendance location consent test policy','retention_days'=>365]);
 $this->location=DB::table('attendance_locations')->insertGetId(['lab_id'=>$this->lab->id,'name'=>'Branch','latitude'=>33.3,'longitude'=>44.4,'radius'=>100,'max_accuracy'=>30]);
 $this->shift=DB::table('work_shifts')->insertGetId(['lab_id'=>$this->lab->id,'name'=>'Morning','starts_at'=>'09:00','ends_at'=>'17:00','weekdays'=>'[0,1,2,3,4,5,6]','grace_minutes'=>10,'break_minutes'=>30]);
 $this->assignment=DB::table('employee_shift_assignments')->insertGetId(['lab_id'=>$this->lab->id,'user_id'=>$this->staff->id,'location_id'=>$this->location,'shift_id'=>$this->shift,'starts_on'=>'2026-11-01','consent_hash'=>hash('sha256','Attendance location consent test policy')]);$this->actingAs($this->staff);
 }
 private function challenge(string $purpose,array $extra=[]): array {$r=$this->postJson('/api/attendance/me/challenge',array_merge(['assignment_id'=>$this->assignment,'purpose'=>$purpose,'date'=>'2026-11-29','latitude'=>33.3,'longitude'=>44.4,'accuracy'=>5,'password'=>'test-password-123'],$extra));$this->assertSame(200,$r->status(),$r->getContent());return $r->json();}
 private function client(array $c,string $type,array $extra=[]): string{return json_encode(array_merge(['type'=>$type,'challenge'=>$c['options']['publicKey']['challenge'],'origin'=>'https://attendance.example.test','crossOrigin'=>false],$extra));}
 private function register(): void {
  $this->key=openssl_pkey_new(['private_key_type'=>OPENSSL_KEYTYPE_EC,'curve_name'=>'prime256v1']);$details=openssl_pkey_get_details($this->key);$this->credential=random_bytes(32);$c=$this->challenge('register');
  // OpenSSL may omit leading zero bytes. Both P-256 coordinates are declared as 32-byte CBOR strings.
  $x = str_pad($details['ec']['x'], 32, "\x00", STR_PAD_LEFT);
  $y = str_pad($details['ec']['y'], 32, "\x00", STR_PAD_LEFT);
  $cose=hex2bin('a5010203262001215820').$x.hex2bin('225820').$y;
  $auth=hash('sha256','attendance.example.test',true).chr(0x45).pack('N',0).str_repeat(chr(0),16).pack('n',strlen($this->credential)).$this->credential.$cose;
  $att=hex2bin('a363666d74646e6f6e656761747453746d74a068617574684461746159').pack('n',strlen($auth)).$auth;
  $r=$this->postJson('/api/attendance/me/verify',['challenge_id'=>$c['id'],'id'=>Identity::encode($this->credential),'clientDataJSON'=>Identity::encode($this->client($c,'webauthn.create')),'attestationObject'=>Identity::encode($att),'name'=>'Test authenticator']);$this->assertSame(200,$r->status(),$r->getContent());
 }
 private function assertion(array $c,int $counter=1,int $flags=5,array $clientExtra=[]): array {$client=$this->client($c,'webauthn.get',$clientExtra);$auth=hash('sha256','attendance.example.test',true).chr($flags).pack('N',$counter);openssl_sign($auth.hash('sha256',$client,true),$signature,$this->key,OPENSSL_ALGO_SHA256);return ['challenge_id'=>$c['id'],'id'=>Identity::encode($this->credential),'clientDataJSON'=>Identity::encode($client),'authenticatorData'=>Identity::encode($auth),'signature'=>Identity::encode($signature)];}
 public function test_real_webauthn_registration_attendance_replay_and_night_shift_reporting(): void {
  $this->register();$c=$this->challenge('in');$assertion=$this->assertion($c);$this->postJson('/api/attendance/me/verify',$assertion)->assertOk();$this->postJson('/api/attendance/me/verify',$assertion)->assertStatus(422);$this->postJson('/api/attendance/me/verify',$this->assertion($this->challenge('in'),2))->assertStatus(409);$this->assertDatabaseCount('attendance_events',1);
  $this->travelTo(Carbon::parse('2026-11-29 17:30','Asia/Baghdad')->utc());$this->postJson('/api/attendance/me/verify',$this->assertion($this->challenge('out'),3))->assertOk();$r=$this->getJson('/api/attendance/me/history?from=2026-11-29&to=2026-11-29')->assertOk();$r->assertJsonPath('data.0.worked_minutes',465)->assertJsonPath('data.0.late_minutes',5)->assertJsonPath('data.0.overtime_minutes',30);
  DB::table('work_shifts')->where('id',$this->shift)->update(['starts_at'=>'22:00','ends_at'=>'06:00']);$a=DB::table('employee_shift_assignments')->find($this->assignment);[$start,$end]=app(Attendance::class)->period($a,'2026-11-29');$this->assertSame('2026-11-30 06:00',$end->format('Y-m-d H:i'));$this->assertEquals(8,$start->diffInHours($end));
 }
 public function test_location_uncertainty_identity_failures_and_expiry_fail_closed(): void {
  $this->register();foreach([['latitude'=>34],['accuracy'=>80],['latitude'=>33.3008,'accuracy'=>30]] as $bad)$this->postJson('/api/attendance/me/challenge',array_merge(['assignment_id'=>$this->assignment,'purpose'=>'in','date'=>'2026-11-29','latitude'=>33.3,'longitude'=>44.4,'accuracy'=>5],$bad))->assertStatus(422);
  foreach([['flags'=>1],['origin'=>'https://evil.example.test'],['crossOrigin'=>true]] as $bad){$c=$this->challenge('in');$flags=$bad['flags']??5;unset($bad['flags']);$this->postJson('/api/attendance/me/verify',$this->assertion($c,1,$flags,$bad))->assertStatus(422);}
  $c=$this->challenge('in');$this->travel(3)->minutes();$this->postJson('/api/attendance/me/verify',$this->assertion($c))->assertStatus(422);$this->assertDatabaseCount('attendance_events',0);
 }
 public function test_qr_scope_duplicate_clock_out_and_correction_audit(): void {
  $this->register();$this->postJson('/api/attendance/me/verify',$this->assertion($this->challenge('out')))->assertStatus(422);
  DB::table('attendance_locations')->where('id',$this->location)->update(['qr_required'=>true]);$this->postJson('/api/attendance/me/verify',$this->assertion($this->challenge('in')))->assertStatus(422);
  $qr=app(Attendance::class)->qr($this->lab->id,$this->location);$this->postJson('/api/attendance/me/verify',$this->assertion($this->challenge('in',['qr'=>$qr])))->assertOk();
  $original=DB::table('attendance_events')->first();$r=$this->postJson('/api/attendance/me/requests',['assignment_id'=>$this->assignment,'date'=>'2026-11-29','kind'=>'in','proposed_at'=>'2026-11-29T09:00:00+03:00','reason'=>'تصحيح وقت الحضور بسبب مشكلة الاتصال'])->assertOk();
  $this->postJson('/api/attendance/admin/requests/'.$r->json('id').'/decision',['status'=>'approved','reason'=>'تم التحقق من الموظف'])->assertForbidden();$this->actingAs($this->lab);$this->postJson('/api/attendance/admin/requests/'.$r->json('id').'/decision',['status'=>'approved','reason'=>'تم التحقق من الموظف'])->assertOk();$this->assertSame($original->occurred_at,DB::table('attendance_events')->first()->occurred_at);$report=$this->getJson('/api/attendance/admin/report?from=2026-11-29&to=2026-11-29')->assertOk();$report->assertJsonPath('data.0.late_minutes',0);$this->assertDatabaseHas('attendance_audit_logs',['action'=>'correction_approved','actor_id'=>$this->lab->id]);
 }
 public function test_tenant_boundaries_disabled_service_and_no_self_approval(): void {
  $other=User::create(['name'=>'Other','email'=>'otherhr@example.test','password'=>'password','role_id'=>2,'status'=>1]);$this->actingAs($other);$this->getJson('/api/attendance/admin?lab_id='.$this->lab->id)->assertForbidden();$this->getJson('/api/attendance/me/history?from=2026-11-29&to=2026-11-29')->assertJsonCount(0,'data');$this->postJson('/api/attendance/me/consent',['assignment_id'=>$this->assignment,'accepted'=>true])->assertNotFound();$this->actingAs($this->staff);DB::table('attendance_settings')->where('lab_id',$this->lab->id)->update(['enabled'=>false]);$this->postJson('/api/attendance/me/challenge',['assignment_id'=>$this->assignment,'purpose'=>'register','password'=>'test-password-123'])->assertForbidden();
 }
 public function test_assignment_overlap_and_export_are_permission_scoped(): void {
  $this->actingAs($this->lab);$this->postJson('/api/attendance/admin/assignments',['user_id'=>$this->staff->id,'shift_id'=>$this->shift,'location_id'=>$this->location,'starts_on'=>'2026-11-29'])->assertStatus(422);
  $this->getJson('/api/attendance/admin/report?from=2026-11-29&to=2026-11-29&export=1&format=json')->assertOk();$this->assertDatabaseHas('attendance_audit_logs',['action'=>'export']);$this->actingAs($this->staff);$this->getJson('/api/attendance/admin/report?from=2026-11-29&to=2026-11-29&export=1')->assertForbidden();
 }
 public function test_device_reset_on_rest_day_requires_another_approver_and_revokes_credentials(): void {
  $this->register();DB::table('work_shifts')->where('id',$this->shift)->update(['weekdays'=>'[1]']);
  $r=$this->postJson('/api/attendance/me/requests',['assignment_id'=>$this->assignment,'date'=>'2026-11-29','kind'=>'reset','reason'=>'تغيير الهاتف بعد فقدان الهاتف السابق'])->assertOk();
  $this->staff->givePermissionTo('attendance approve');
  $this->postJson('/api/attendance/admin/requests/'.$r->json('id').'/decision',['status'=>'approved','reason'=>'اعتماد الطلب الشخصي'])->assertForbidden();
  $this->actingAs($this->lab);$this->postJson('/api/attendance/admin/requests/'.$r->json('id').'/decision',['status'=>'approved','reason'=>'تم التحقق من هوية الموظف'])->assertOk();
  $this->assertNotNull(DB::table('attendance_credentials')->first()->revoked_at);
 }
 public function test_owner_requires_linked_lab_and_expired_history_is_not_reported_as_absence(): void {
  $owner=User::create(['name'=>'Owner','email'=>'hrowner@example.test','password'=>'password','role_id'=>4,'status'=>1]);$owner->forceFill(['owner_portal_only'=>true])->save();
  $this->actingAs($owner);$this->getJson('/api/owner-portal/attendance?lab_id='.$this->lab->id)->assertNotFound();
  DB::table('owner_labs')->insert(['owner_id'=>$owner->id,'lab_id'=>$this->lab->id]);
  $this->getJson('/api/owner-portal/attendance?lab_id='.$this->lab->id)->assertOk();
  $this->getJson('/api/owner-portal/attendance/report?lab_id='.$this->lab->id.'&from=2025-01-01&to=2025-01-02')->assertStatus(422);
 }
 public function test_excel_keeps_worked_late_and_early_minutes_in_their_named_columns(): void {
  $this->register();$this->postJson('/api/attendance/me/verify',$this->assertion($this->challenge('in')))->assertOk();
  $this->travelTo(Carbon::parse('2026-11-29 17:30','Asia/Baghdad')->utc());$this->postJson('/api/attendance/me/verify',$this->assertion($this->challenge('out'),2))->assertOk();
  $this->actingAs($this->lab);$response=$this->get('/api/attendance/admin/report?from=2026-11-29&to=2026-11-29&export=1')->assertOk();
  $path=tempnam(sys_get_temp_dir(),'attendance');
  try{file_put_contents($path,$response->streamedContent());$sheet=\PhpOffice\PhpSpreadsheet\IOFactory::load($path)->getActiveSheet();$this->assertSame('465',$sheet->getCell('H2')->getValue());$this->assertSame('5',$sheet->getCell('I2')->getValue());$this->assertSame('0',$sheet->getCell('J2')->getValue());$this->assertSame('30',$sheet->getCell('K2')->getValue());}finally{unlink($path);}
 }

 public function test_attendance_notifications_respect_lab_preferences_independently_of_invoice_alerts(): void {
  $owner=User::create(['name'=>'Push owner','email'=>'hrpush@example.test','password'=>'password','role_id'=>4,'status'=>1]);$owner->forceFill(['owner_portal_only'=>true])->save();
  DB::table('owner_labs')->insert(['owner_id'=>$owner->id,'lab_id'=>$this->lab->id]);
  \App\Models\OwnerPushSubscription::create(['owner_id'=>$owner->id,'endpoint_hash'=>hash('sha256','attendance-test'),'subscription'=>['endpoint'=>'https://example.test/push'],'invoice_enabled'=>false,'daily_enabled'=>false]);
  DB::table('attendance_settings')->where('lab_id',$this->lab->id)->update(['notifications'=>'["in"]']);
  app(Attendance::class)->notify($this->lab->id,'in','test-in','سجل الموظف الحضور');
  app(Attendance::class)->notify($this->lab->id,'out','test-out','سجل الموظف الانصراف');
  $this->assertDatabaseCount('owner_notifications',1);$this->assertDatabaseCount('owner_push_deliveries',1);
  $notice=\App\Models\OwnerNotification::first();$this->assertArrayNotHasKey('latitude',$notice->data);$this->assertArrayNotHasKey('longitude',$notice->data);
  DB::table('attendance_settings')->where('lab_id',$this->lab->id)->update(['notifications'=>'[]']);
  $this->mock(\App\Services\PortalPushTransport::class,function($mock){$mock->shouldReceive('keys')->andReturn(['publicKey'=>'test','privateKey'=>'test']);$mock->shouldNotReceive('send');});
  app(\App\Services\OwnerNotifications::class)->deliver();$this->assertDatabaseHas('owner_push_deliveries',['status'=>'cancelled']);
 }

 public function test_create_attendance_only_account_with_username_login_and_strict_api_isolation(): void {
  $this->actingAs($this->lab);
  $payload=['name'=>'Clock employee','username'=>'Furat.Ahmed','password'=>'clock-password-123','location_id'=>$this->location,'shift_id'=>$this->shift,'starts_on'=>'2026-11-29','monthly_salary'=>600000,'late_deduction_mode'=>'per_minute','late_deduction_rate'=>500];
  $response=$this->postJson('/api/attendance/admin/staff',$payload)->assertCreated();$id=$response->json('id');$employee=User::findOrFail($id);
  $this->assertTrue($employee->attendance_portal_only);$this->assertNull($employee->role_id);$this->assertSame('furat.ahmed',$employee->attendance_username);
  $this->assertDatabaseHas('employee_shift_assignments',['user_id'=>$id,'monthly_salary'=>600000,'late_deduction_mode'=>'per_minute','late_deduction_rate'=>500]);
  $this->assertStringNotContainsString('clock-password',json_encode(DB::table('attendance_audit_logs')->get()));
  $this->getJson('/api/attendance/admin')->assertJsonFragment(['attendance_username'=>'furat.ahmed']);
  $this->postJson('/api/attendance/admin/staff',$payload)->assertStatus(422);
  \App\Models\Subscription::create(['lab_id_fk'=>$this->lab->id,'plan_name'=>'Test','status'=>'active','start_date'=>today(),'end_date'=>today()->addYear()]);
  \Illuminate\Support\Facades\Auth::shouldUse('web');\Illuminate\Support\Facades\Auth::forgetGuards();
  $this->postJson('/api/attendance/login',['username'=>'furat.ahmed','password'=>'wrong-password'])->assertUnauthorized();
  $login=$this->postJson('/api/attendance/login',['username'=>'FURAT.AHMED','password'=>'clock-password-123'])->assertOk()->assertJsonPath('user.attendance_portal_only',true);
  \Illuminate\Support\Facades\Auth::guard('web')->logout();\Illuminate\Support\Facades\Auth::forgetGuards();$this->withToken($login->json('token'));
  $employee->givePermissionTo(['patients view','attendance manage']);
  $this->getJson('/api/attendance/me')->assertOk();$this->getJson('/api/user/access')->assertOk();
  $this->getJson('/api/patients')->assertForbidden();$this->getJson('/api/attendance/admin')->assertForbidden();$this->getJson('/api/lab-settings')->assertForbidden();
 }
 public function test_staff_creation_and_changes_are_tenant_scoped_and_password_reset_revokes_sessions(): void {
  $this->postJson('/api/attendance/admin/staff',[])->assertForbidden();
  $this->actingAs($this->lab);$d=['name'=>'Clock user','username'=>'clock.user','password'=>'long-password-123','location_id'=>$this->location,'shift_id'=>$this->shift,'starts_on'=>'2026-11-29','monthly_salary'=>500000,'late_deduction_mode'=>'none','late_deduction_rate'=>0];
  $id=$this->postJson('/api/attendance/admin/staff',$d)->assertCreated()->json('id');$user=User::findOrFail($id);$user->createToken('test');
  $other=User::create(['name'=>'Other lab','email'=>'hr-other@example.test','password'=>'password','role_id'=>2,'status'=>1]);$this->actingAs($other);
  $this->putJson('/api/attendance/admin/staff/'.$id,['name'=>'Tamper','status'=>true])->assertNotFound();
  $this->postJson('/api/attendance/admin/staff',$d+['lab_id'=>$this->lab->id])->assertForbidden();
  $this->actingAs($this->lab);$this->putJson('/api/attendance/admin/staff/'.$id,['name'=>'Clock user','status'=>true,'password'=>'replacement-password'])->assertOk();$this->assertSame(0,$user->tokens()->count());$this->assertTrue(\Illuminate\Support\Facades\Hash::check('replacement-password',$user->fresh()->password));
 }
 public function test_deductions_use_grace_effective_results_and_assignment_terms(): void {
  DB::table('employee_shift_assignments')->where('id',$this->assignment)->update(['monthly_salary'=>600000,'late_deduction_mode'=>'per_minute','late_deduction_rate'=>500]);
  $this->register();$this->postJson('/api/attendance/me/verify',$this->assertion($this->challenge('in')))->assertOk();
  $this->getJson('/api/attendance/me/history?from=2026-11-29&to=2026-11-29')->assertOk()->assertJsonPath('data.0.late_minutes',5)->assertJsonPath('data.0.late_deduction',2500)->assertJsonPath('late_deduction_total',2500);
  DB::table('employee_shift_assignments')->where('id',$this->assignment)->update(['late_deduction_mode'=>'per_shift','late_deduction_rate'=>1000]);
  $this->getJson('/api/attendance/me/history?from=2026-11-29&to=2026-11-29')->assertOk()->assertJsonPath('data.0.late_deduction',1000);
  $id=$this->postJson('/api/attendance/me/requests',['assignment_id'=>$this->assignment,'date'=>'2026-11-29','kind'=>'in','proposed_at'=>'2026-11-29T09:05:00+03:00','reason'=>'تصحيح وقت الحضور الفعلي'])->assertOk()->json('id');
  $this->actingAs($this->lab);$this->postJson('/api/attendance/admin/requests/'.$id.'/decision',['status'=>'approved','reason'=>'تم التحقق من الحضور'])->assertOk();
  $this->getJson('/api/attendance/admin/report?from=2026-11-29&to=2026-11-29')->assertOk()->assertJsonPath('data.0.late_deduction',0)->assertJsonPath('data.0.monthly_salary',600000);
 }
 public function test_even_optional_scanned_qr_must_belong_to_this_branch(): void {
  $this->register();$wrong=app(Attendance::class)->qr($this->lab->id,$this->location+100);
  $this->postJson('/api/attendance/me/verify',$this->assertion($this->challenge('in',['qr'=>$wrong])))
   ->assertStatus(422)->assertJsonPath('message','انتهى الرمز أو يخص فرعاً آخر.');
  $this->assertDatabaseCount('attendance_events',0);
 }

 public function test_weekly_edits_preserve_history_and_reject_invalid_schedules(): void {
  $this->actingAs($this->lab);$url='/api/attendance/admin/shifts/'.$this->shift;
  $d=['name'=>'Weekly','effective_from'=>'2026-11-30','grace_minutes'=>5,'break_minutes'=>0,'weekly_schedule'=>[['day'=>1,'starts_at'=>'10:00','ends_at'=>'15:00','grace_minutes'=>3],['day'=>2,'starts_at'=>'22:00','ends_at'=>'06:00','break_minutes'=>20]]];
  $this->putJson($url,$d)->assertOk();$a=DB::table('employee_shift_assignments')->find($this->assignment);$hr=app(Attendance::class);
  [$start,$end,$day]=$hr->period($a,'2026-11-29');$this->assertSame('09:00',$start->format('H:i'));$this->assertSame('17:00',$end->format('H:i'));$this->assertSame('Morning',$day->name);
  [$start,$end,$day]=$hr->period($a,'2026-11-30');$this->assertSame('10:00',$start->format('H:i'));$this->assertSame('15:00',$end->format('H:i'));$this->assertSame(3,$day->grace_minutes);
  [$start,$end,$day]=$hr->period($a,'2026-12-01');$this->assertSame('2026-12-02 06:00',$end->format('Y-m-d H:i'));$this->assertSame(20,$day->break_minutes);
  $this->getJson('/api/attendance/admin/report?from=2026-11-29&to=2026-12-02')->assertOk()->assertJsonCount(3,'data')->assertJsonPath('data.0.shift','Morning')->assertJsonPath('data.1.shift','Weekly');
  $this->putJson($url,array_replace($d,['effective_from'=>'2026-11-29']))->assertStatus(422);
  $bad=$d;$bad['weekly_schedule'][]=['day'=>3,'starts_at'=>'05:00','ends_at'=>'12:00'];$this->putJson($url,$bad)->assertStatus(422);
  $bad=$d;$bad['weekly_schedule'][0]['ends_at']='10:00';$this->putJson($url,$bad)->assertStatus(422);
  $bad=$d;$bad['weekly_schedule'][]=$bad['weekly_schedule'][0];$this->putJson($url,$bad)->assertStatus(422);$this->assertDatabaseCount('work_shift_versions',2);
  $other=User::create(['name'=>'Other shift lab','email'=>'shift-other@example.test','password'=>'password','role_id'=>2,'status'=>1]);$this->actingAs($other);$this->putJson($url,$d)->assertNotFound();
 }
 public function test_early_deductions_use_effective_checkout_and_reach_excel(): void {
  DB::table('employee_shift_assignments')->where('id',$this->assignment)->update(['early_deduction_mode'=>'per_minute','early_deduction_rate'=>100,'late_deduction_mode'=>'per_minute','late_deduction_rate'=>50]);
  $this->register();$this->postJson('/api/attendance/me/verify',$this->assertion($this->challenge('in')))->assertOk();$this->travelTo(Carbon::parse('2026-11-29 16:30','Asia/Baghdad')->utc());$this->postJson('/api/attendance/me/verify',$this->assertion($this->challenge('out'),2))->assertOk();
  $this->getJson('/api/attendance/me/history?from=2026-11-29&to=2026-11-29')->assertOk()->assertJsonPath('data.0.early_minutes',30)->assertJsonPath('data.0.early_deduction',3000)->assertJsonPath('data.0.total_deduction',3250)->assertJsonPath('deduction_total',3250);
  $this->actingAs($this->lab);$r=$this->get('/api/attendance/admin/report?from=2026-11-29&to=2026-11-29&export=1')->assertOk();$path=tempnam(sys_get_temp_dir(),'early');try{file_put_contents($path,$r->streamedContent());$sheet=\PhpOffice\PhpSpreadsheet\IOFactory::load($path)->getActiveSheet();$this->assertSame('3000',$sheet->getCell('N2')->getValue());$this->assertSame('3250',$sheet->getCell('O2')->getValue());}finally{unlink($path);}
  DB::table('employee_shift_assignments')->where('id',$this->assignment)->update(['early_deduction_mode'=>'per_shift','early_deduction_rate'=>1500]);$this->getJson('/api/attendance/admin/report?from=2026-11-29&to=2026-11-29')->assertJsonPath('early_deduction_total',1500);
  $this->travelTo(Carbon::parse('2026-11-29 17:15','Asia/Baghdad')->utc());$this->actingAs($this->staff);$id=$this->postJson('/api/attendance/me/requests',['assignment_id'=>$this->assignment,'date'=>'2026-11-29','kind'=>'out','proposed_at'=>'2026-11-29T17:00:00+03:00','reason'=>'تصحيح وقت الانصراف الفعلي'])->assertOk()->json('id');$this->actingAs($this->lab);$this->postJson('/api/attendance/admin/requests/'.$id.'/decision',['status'=>'approved','reason'=>'تم التحقق من الانصراف'])->assertOk();$this->getJson('/api/attendance/admin/report?from=2026-11-29&to=2026-11-29')->assertJsonPath('data.0.early_deduction',0)->assertJsonPath('deduction_total',250);
  $this->assertDatabaseHas('attendance_events',['assignment_id'=>$this->assignment,'kind'=>'out','occurred_at'=>'2026-11-29 13:30:00']);
 }
 public function test_assignment_edits_split_history_and_prevent_overlap(): void {
  $this->actingAs($this->lab);$url='/api/attendance/admin/assignments/'.$this->assignment;$d=['user_id'=>$this->staff->id,'shift_id'=>$this->shift,'location_id'=>$this->location,'effective_from'=>'2026-11-30','ends_on'=>null,'monthly_salary'=>800000,'late_deduction_mode'=>'per_minute','late_deduction_rate'=>100,'early_deduction_mode'=>'per_shift','early_deduction_rate'=>2000];
  $this->putJson($url,array_replace($d,['effective_from'=>'2026-11-29']))->assertStatus(422);$this->putJson($url,$d)->assertOk();$this->assertDatabaseHas('employee_shift_assignments',['id'=>$this->assignment,'ends_on'=>'2026-11-29','monthly_salary'=>0]);$next=DB::table('employee_shift_assignments')->where('id','!=',$this->assignment)->first();$this->assertSame(hash('sha256','Attendance location consent test policy'),$next->consent_hash);
  $this->getJson('/api/attendance/admin/report?from=2026-11-29&to=2026-11-30')->assertOk()->assertJsonCount(2,'data')->assertJsonPath('data.0.monthly_salary',0)->assertJsonPath('data.1.monthly_salary',800000)->assertJsonPath('data.1.early_deduction_rate',2000);
  $this->putJson($url,$d)->assertStatus(422);$this->putJson($url.'/end',['ends_on'=>'2026-11-30','reason'=>'تجربة تداخل التكليف'])->assertStatus(422);
  $this->putJson('/api/attendance/admin/assignments/'.$next->id,array_replace($d,['monthly_salary'=>900000]))->assertOk();$this->assertDatabaseCount('employee_shift_assignments',2);$this->assertDatabaseHas('employee_shift_assignments',['id'=>$next->id,'monthly_salary'=>900000]);
  $other=User::create(['name'=>'Other assignment lab','email'=>'assignment-other@example.test','password'=>'password','role_id'=>2,'status'=>1]);$this->actingAs($other);$this->putJson('/api/attendance/admin/assignments/'.$next->id,$d)->assertForbidden();
 }
 public function test_full_employee_edit_and_username_change_revoke_session(): void {
  $this->actingAs($this->lab);$d=['name'=>'Profile employee','username'=>'profile.user','password'=>'long-password-123','location_id'=>$this->location,'shift_id'=>$this->shift,'starts_on'=>'2026-11-29','monthly_salary'=>500000,'late_deduction_mode'=>'none','late_deduction_rate'=>0,'early_deduction_mode'=>'per_minute','early_deduction_rate'=>100,'phone_number'=>'07701234567','address'=>'Baghdad'];$id=$this->postJson('/api/attendance/admin/staff',$d)->assertCreated()->json('id');$u=User::findOrFail($id);$u->createToken('profile');
  $update=['name'=>'Updated employee','username'=>'Updated.User','phone_number'=>'07801234567','address'=>'New branch address','status'=>true];$this->putJson('/api/attendance/admin/staff/'.$id,$update)->assertOk();$this->assertDatabaseHas('users',['id'=>$id,'name'=>'Updated employee','attendance_username'=>'updated.user','phone_number'=>'07801234567','address'=>'New branch address']);$this->assertSame(0,$u->tokens()->count());$this->assertDatabaseHas('employee_shift_assignments',['user_id'=>$id,'early_deduction_rate'=>100]);
  $other=$this->postJson('/api/attendance/admin/staff',array_replace($d,['username'=>'another.user']))->assertCreated()->json('id');$this->putJson('/api/attendance/admin/staff/'.$other,$update)->assertStatus(422);
 }

}
