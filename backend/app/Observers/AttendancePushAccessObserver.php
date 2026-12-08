<?php
namespace App\Observers;
use App\Models\{AttendancePushSubscription,User};
use Illuminate\Support\Facades\Schema;
class AttendancePushAccessObserver {
 public function saved(User $user): void {if($user->wasChanged(['password','status','creator_id','attendance_username','attendance_portal_only','owner_portal_only','referral_portal_only','role_id']))$this->revoke($user);}
 public function deleted(User $user): void {$this->revoke($user);}
 private function revoke(User $user): void {if(Schema::hasTable('attendance_push_subscriptions'))AttendancePushSubscription::where('user_id',$user->id)->delete();}
}
