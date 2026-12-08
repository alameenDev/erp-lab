<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up(): void {
  Schema::create('attendance_push_subscriptions', function(Blueprint $t){
   $t->id();$t->unsignedBigInteger('lab_id')->index();$t->foreignId('user_id')->constrained('users')->cascadeOnDelete();$t->unsignedBigInteger('auth_token_id');
   $t->string('endpoint_hash',64)->unique();$t->text('subscription');$t->boolean('reminders_enabled')->default(true);$t->boolean('deductions_enabled')->default(true);$t->timestamps();
  });
  Schema::create('attendance_notifications', function(Blueprint $t){
   $t->uuid('id')->primary();$t->unsignedBigInteger('lab_id')->index();$t->foreignId('user_id')->constrained('users')->cascadeOnDelete();$t->unsignedBigInteger('assignment_id')->nullable();
   $t->string('event_key',64)->unique();$t->string('kind',30);$t->string('title',180);$t->text('body');$t->json('data');$t->timestamp('expires_at');$t->timestamp('read_at')->nullable();$t->timestamps();$t->index(['user_id','created_at']);
  });
  Schema::create('attendance_push_deliveries', function(Blueprint $t){
   $t->id();$t->uuid('notification_id');$t->foreign('notification_id')->references('id')->on('attendance_notifications')->cascadeOnDelete();
   $t->foreignId('subscription_id')->constrained('attendance_push_subscriptions')->cascadeOnDelete();$t->string('status',20)->default('pending');$t->unsignedTinyInteger('attempts')->default(0);$t->uuid('claim')->nullable();$t->timestamp('next_attempt_at')->nullable();$t->timestamps();$t->unique(['notification_id','subscription_id'],'attendance_delivery_unique');$t->index(['status','next_attempt_at']);
  });
 }
 public function down(): void {Schema::dropIfExists('attendance_push_deliveries');Schema::dropIfExists('attendance_notifications');Schema::dropIfExists('attendance_push_subscriptions');}
};
