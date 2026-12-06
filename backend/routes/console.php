<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function (): void {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote')->hourly();


Artisan::command('portal:push-setup', function (): void {
    if (!config('portal_push.enabled')) { $this->info('Patient portal push is disabled.'); return; }
    app(\App\Services\PortalPushTransport::class)->setup();
    $this->info('Patient portal push keys are ready (private keys were not displayed).');
})->purpose('Create persistent private Web Push keys without rotating existing subscriptions');

Artisan::command('portal:deliver-notifications {--limit=20}', function (): void {
    $count = app(\App\Services\PortalNotifications::class)->deliver(max(1, min(100, (int) $this->option('limit'))));
    $this->info('Processed '.$count.' notification delivery attempts.');
})->purpose('Send pending patient portal notifications and retry temporary failures');

// Start employee reminders before other notification deliveries can block the scheduler.
Artisan::command('attendance:notify {--limit=30}', function (): void {
    $service=app(\App\Services\Attendance\EmployeeNotifications::class);
    $service->schedule();
    $count=$service->deliver(max(1,min(100,(int)$this->option('limit'))));
    $this->info('Processed '.$count.' employee notification attempts.');
})->purpose('Prepare shift reminders and deliver employee notifications without duplicate events');
\Illuminate\Support\Facades\Schedule::command('attendance:notify --limit=30')->everyMinute()->runInBackground()->withoutOverlapping(5);

\Illuminate\Support\Facades\Schedule::command('portal:deliver-notifications --limit=20')->everyMinute()->withoutOverlapping(5);


Artisan::command('owners:daily-summary {--date=}', function (): void {
    try {
        $count = app(\App\Services\OwnerNotifications::class)->daily($this->option('date') ?: null);
        $this->info('Prepared '.$count.' owner daily summaries.');
    } catch (\InvalidArgumentException $error) { $this->fail($error->getMessage()); }
})->purpose('Prepare completed Baghdad-day summaries, with three-day automatic catch-up');

Artisan::command('owners:deliver-notifications {--limit=20}', function (): void {
    $count = app(\App\Services\OwnerNotifications::class)->deliver(max(1, min(100, (int) $this->option('limit'))));
    $this->info('Processed '.$count.' owner notification delivery attempts.');
})->purpose('Deliver and retry owner Web Push notifications');

\Illuminate\Support\Facades\Schedule::command('owners:daily-summary')->everyMinute()->withoutOverlapping(30);
\Illuminate\Support\Facades\Schedule::command('owners:deliver-notifications --limit=20')->everyMinute()->withoutOverlapping(5);

Artisan::command('attendance:maintenance', function (): void {
    $hr=app(\App\Services\Attendance\Attendance::class);
    foreach(\Illuminate\Support\Facades\DB::table('attendance_settings')->get() as $s){
        $cutoff=now('UTC')->subDays($s->retention_days);
        foreach(['attendance_events','attendance_correction_requests','attendance_audit_logs','attendance_notifications'] as $table)\Illuminate\Support\Facades\DB::table($table)->where('lab_id',$s->lab_id)->where('created_at','<',$cutoff)->delete();
        \Illuminate\Support\Facades\DB::table('attendance_credentials')->where('lab_id',$s->lab_id)->whereNotNull('revoked_at')->where('revoked_at','<',$cutoff)->delete();
        if(!$s->enabled||!$s->available||!in_array('absent',json_decode($s->notifications??'[]',true)?:[],true))continue;
        $today=\Carbon\CarbonImmutable::now('Asia/Baghdad');
        foreach($hr->report($s->lab_id,$today->subDay()->toDateString(),$today->toDateString())['data'] as $row)if($row['status']==='absent')$hr->notify($s->lab_id,'absent','absence:'.$row['assignment_id'].':'.$row['date'],$row['employee'].' لم يسجل حضوراً لشفت '.$row['date']);
    }
    \Illuminate\Support\Facades\DB::table('attendance_challenges')->where('expires_at','<',now()->subDay())->delete();
    $this->info('Attendance retention and absence notifications processed.');
})->purpose('Apply approved attendance retention and prepare idempotent absence notifications');
\Illuminate\Support\Facades\Schedule::command('attendance:maintenance')->hourly()->withoutOverlapping(55);
