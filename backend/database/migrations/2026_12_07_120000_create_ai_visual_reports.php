<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void {
        Schema::create('ai_visual_reports', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->unsignedBigInteger('invoice_id')->index();
            $t->unsignedBigInteger('lab_id')->index();
            $t->char('source_hash', 64);
            $t->string('language', 2);
            $t->string('audience', 16);
            $t->longText('content');
            $t->unsignedBigInteger('created_by');
            $t->unsignedBigInteger('reviewed_by')->nullable();
            $t->timestamp('reviewed_at')->nullable();
            $t->timestamps();
            $t->index(['invoice_id', 'source_hash']);
        });
    }
    public function down(): void { Schema::dropIfExists('ai_visual_reports'); }
};
