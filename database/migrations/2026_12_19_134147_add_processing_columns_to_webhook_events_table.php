<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Tentatives de traitement et dernière erreur : un événement en échec reste visible */
    public function up(): void
    {
        Schema::table('webhook_events', function (Blueprint $table) {
            $table->unsignedSmallInteger('attempts')->default(0)->after('processed_at');
            $table->text('last_error')->nullable()->after('attempts');
        });
    }

    public function down(): void
    {
        Schema::table('webhook_events', function (Blueprint $table) {
            $table->dropColumn(['attempts', 'last_error']);
        });
    }
};
