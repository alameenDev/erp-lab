<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('invoice_test_rels', function (Blueprint $table) {
            $table->json('fa50_reading')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('invoice_test_rels', function (Blueprint $table) {
            $table->dropColumn('fa50_reading');
        });
    }
};
