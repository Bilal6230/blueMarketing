<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('whatsapp_consent_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained('projects')->restrictOnDelete();
            $table->foreignId('customer_id')->constrained('leads')->restrictOnDelete();
            $table->foreignId('recorded_by')->constrained('users')->restrictOnDelete();
            $table->boolean('opted_in');
            $table->string('phone', 16)->nullable();
            $table->string('evidence_reference', 120);
            $table->dateTime('recorded_at');
            $table->unique(['project_id', 'customer_id', 'evidence_reference'], 'wa_consent_evidence_unique');
            $table->index(['project_id', 'customer_id', 'id'], 'wa_consent_latest_idx');
        });
    }

    public function down(): void
    {
        if (DB::table('whatsapp_consent_events')->exists()) {
            throw new \RuntimeException('Cannot roll back recorded WhatsApp consent history.');
        }
        Schema::dropIfExists('whatsapp_consent_events');
    }
};
