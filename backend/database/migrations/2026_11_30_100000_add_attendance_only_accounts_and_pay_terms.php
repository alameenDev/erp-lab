<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up(): void {
  Schema::table('users',function(Blueprint $t){$t->boolean('attendance_portal_only')->default(false);$t->string('attendance_username',80)->nullable()->unique();});
  Schema::table('employee_shift_assignments',function(Blueprint $t){$t->unsignedBigInteger('monthly_salary')->default(0);$t->string('late_deduction_mode',20)->default('none');$t->unsignedInteger('late_deduction_rate')->default(0);});
 }
 public function down(): void {
  Schema::table('employee_shift_assignments',fn(Blueprint $t)=>$t->dropColumn(['monthly_salary','late_deduction_mode','late_deduction_rate']));
  Schema::table('users',function(Blueprint $t){$t->dropUnique(['attendance_username']);$t->dropColumn(['attendance_portal_only','attendance_username']);});
 }
};
