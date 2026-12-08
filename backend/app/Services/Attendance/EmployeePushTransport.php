<?php
namespace App\Services\Attendance;
use App\Services\PortalPushTransport;
use Minishlink\WebPush\WebPush;
class EmployeePushTransport extends PortalPushTransport {
 protected function client(array $keys): WebPush {
  // Attendance reminders must not remain queued at a provider for an hour.
  return new WebPush(['VAPID'=>$keys+['subject'=>config('portal_push.subject')]],['TTL'=>60,'urgency'=>'high'],8,['allow_redirects'=>false]);
 }
}
