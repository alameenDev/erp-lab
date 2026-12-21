<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('bc230_submissions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('device_id')->constrained('lab_devices')->cascadeOnDelete();
            $table->uuid('submission');
            $table->char('payload_hash', 64);
            $table->json('result_ids');
            $table->timestamp('created_at');
            $table->unique(['device_id','submission']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bc230_submissions');
    }
};
