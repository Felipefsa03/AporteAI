<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Prospecto: lead cru que iniciou conversa pelo WhatsApp, antes de qualquer
 * cadastro de investidor. Separado de `investors` para manter o núcleo que passou
 * pelos gates intacto e isolar a superfície LGPD do lead (docs/product/prospectos-conversa-bot.md §4).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('prospects', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('phone_e164')->unique();
            $table->string('display_name')->nullable();
            $table->string('funnel_status')->default('draft');
            $table->text('interest_note')->nullable();
            $table->string('source')->default('whatsapp_inbound');
            $table->uuid('converted_investor_id')->nullable();
            $table->timestampTz('first_contact_at');
            $table->timestampTz('last_contact_at');
            $table->timestampTz('opted_out_at')->nullable();
            $table->timestampTz('deleted_at')->nullable();
            $table->timestampsTz();

            $table->foreign('converted_investor_id')->references('id')->on('investors')->nullOnDelete();
            $table->index('funnel_status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('prospects');
    }
};
