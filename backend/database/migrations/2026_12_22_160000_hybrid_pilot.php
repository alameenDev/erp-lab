<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('hybrid_labs', function (Blueprint $t) {
            $t->unsignedBigInteger('lab_id')->primary();
            $t->boolean('enabled')->default(false);
            $t->unsignedBigInteger('changed_by');
            $t->timestamps();
        });
        Schema::create('hybrid_receipts', function (Blueprint $t) {
            $t->uuid('operation')->primary();
            $t->unsignedBigInteger('lab_id')->index();
            $t->unsignedBigInteger('operator_id');
            $t->char('digest',64);
            $t->unsignedBigInteger('invoice_id')->unique();
            $t->unsignedBigInteger('patient_id');
            $t->string('barcode',64);
            $t->dateTime('recorded_utc');
            $t->dateTime('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hybrid_receipts');
        Schema::dropIfExists('hybrid_labs');
    }
};
