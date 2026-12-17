<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('device_test_mappings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('device_id')->constrained('lab_devices')->cascadeOnDelete();
            $table->char('source_key', 64);
            $table->string('source_name');
            $table->string('unit', 50);
            $table->foreignId('test_id')->nullable()->constrained('tests')->nullOnDelete();
            $table->timestamp('last_seen_at')->nullable();
            $table->timestamps();
            $table->unique(['device_id', 'source_key']);
            $table->unique(['device_id', 'test_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('device_test_mappings');
    }
};
