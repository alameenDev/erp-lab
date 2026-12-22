<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('manual_device_settings', function (Blueprint $t) {
            $t->unsignedBigInteger('lab_id')->primary();
            $t->boolean('enabled')->default(false);
            $t->unsignedBigInteger('updated_by');
            $t->timestamp('updated_at');
        });
        Schema::create('manual_device_readings', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('lab_id');
            $t->unsignedBigInteger('device_id');
            $t->string('adapter', 40);
            $t->string('device');
            $t->char('source_key',64)->nullable();
            $t->char('delivery',64);
            $t->char('related',64)->nullable();
            $t->text('sample');
            $t->text('name');
            $t->text('unit');
            $t->text('value');
            $t->text('flags');
            $t->text('hold')->nullable();
            $t->longText('payload');
            $t->timestamp('received_at');
            $t->unsignedBigInteger('invoice_id')->nullable();
            $t->unsignedBigInteger('test_id')->nullable();
            $t->unsignedBigInteger('result_id')->nullable();
            $t->unsignedBigInteger('applied_by')->nullable();
            $t->string('operator')->nullable();
            $t->timestamp('applied_at')->nullable();
            $t->unique(['lab_id','device_id','delivery'],'manual_delivery');
            $t->index(['lab_id','applied_at','received_at','id'],'manual_fifo');
            $t->index(['lab_id','invoice_id']);
            $t->index(['lab_id','related']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('manual_device_readings');
        Schema::dropIfExists('manual_device_settings');
    }
};
