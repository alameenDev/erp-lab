<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('lab_baskets', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('lab_id');
            $table->uuid('submission');
            $table->char('payload_hash', 64);
            $table->unsignedBigInteger('operator_id');
            $table->json('receipt');
            $table->timestamp('created_at');
            $table->unique(['lab_id','submission']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('lab_baskets');
    }
};
