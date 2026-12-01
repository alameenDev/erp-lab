<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up(): void {
  Schema::table('work_shifts',function(Blueprint $t){$t->json('weekly_schedule')->nullable();});
  Schema::create('work_shift_versions',function(Blueprint $t){$t->id();$t->unsignedBigInteger('lab_id')->index();$t->unsignedBigInteger('shift_id');$t->date('effective_from');$t->json('schedule');$t->unsignedBigInteger('created_by');$t->timestamps();$t->unique(['shift_id','effective_from']);});
  Schema::table('employee_shift_assignments',function(Blueprint $t){$t->string('early_deduction_mode',20)->default('none');$t->unsignedInteger('early_deduction_rate')->default(0);});
 }
 public function down(): void {
  Schema::table('employee_shift_assignments',fn(Blueprint $t)=>$t->dropColumn(['early_deduction_mode','early_deduction_rate']));
  Schema::dropIfExists('work_shift_versions');
  Schema::table('work_shifts',fn(Blueprint $t)=>$t->dropColumn('weekly_schedule'));
 }
};
