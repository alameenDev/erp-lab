<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // The live database already has this column; it was added there by hand.
    public function up(): void
    {
        if (Schema::hasColumn('manual_device_readings','archived_at')) return;
        Schema::table('manual_device_readings',fn(Blueprint $t)=>$t->timestamp('archived_at')->nullable());
    }

    public function down(): void
    {
        // Keep the column: dropping it would bring archived readings back into the lists.
    }
};
