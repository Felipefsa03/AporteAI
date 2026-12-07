<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Liga conversa e outbox a um prospecto quando não há investidor. Aditivo e
 * nullable: o fluxo de investidor existente permanece inalterado. Corrige o
 * colapso do firstOrCreate, que hoje agruparia todos os prospectos na mesma
 * conversa (investor_id = null).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('whatsapp_conversations', function (Blueprint $table): void {
            $table->uuid('prospect_id')->nullable()->after('investor_id');
            $table->foreign('prospect_id')->references('id')->on('prospects')->nullOnDelete();
            $table->index(['bot_phone_number_id', 'prospect_id']);
        });

        Schema::table('whatsapp_outbox_messages', function (Blueprint $table): void {
            $table->uuid('prospect_id')->nullable()->after('investor_id');
            $table->foreign('prospect_id')->references('id')->on('prospects')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('whatsapp_outbox_messages', function (Blueprint $table): void {
            $table->dropForeign(['prospect_id']);
            $table->dropColumn('prospect_id');
        });

        Schema::table('whatsapp_conversations', function (Blueprint $table): void {
            $table->dropForeign(['prospect_id']);
            $table->dropIndex(['bot_phone_number_id', 'prospect_id']);
            $table->dropColumn('prospect_id');
        });
    }
};
