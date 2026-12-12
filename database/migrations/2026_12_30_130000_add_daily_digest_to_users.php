<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Resumen de la mañana: día en que ya se le mandó a cada persona (evita repetirlo si el comando corre varias veces). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->date('digest_sent_on')->nullable();
            $table->date('digest_team_sent_on')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn(['digest_sent_on', 'digest_team_sent_on']));
    }
};
