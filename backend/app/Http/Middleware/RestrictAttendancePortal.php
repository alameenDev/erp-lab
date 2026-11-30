<?php
namespace App\Http\Middleware;
use Closure;
use Illuminate\Http\Request;
class RestrictAttendancePortal {
 public function handle(Request $request,Closure $next){
  if($request->user()?->attendance_portal_only)abort_unless($request->is('api/attendance/me','api/attendance/me/*','api/user/access','api/user/logout'),403,'هذا الحساب مخصص للحضور والانصراف فقط.');
  return $next($request);
 }
}
