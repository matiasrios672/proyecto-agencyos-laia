<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // Última interacción real (clic, tecla, toque): distingue «activo» de una pestaña abierta y abandonada.
            $table->timestamp('last_active_at')->nullable();
            // Ubicación aproximada, solo si la persona la activa. Se guarda redondeada (~1 km), nunca el punto exacto.
            $table->boolean('geo_enabled')->default(false);
            $table->decimal('geo_lat', 5, 2)->nullable();
            $table->decimal('geo_lng', 5, 2)->nullable();
            $table->string('geo_timezone', 64)->nullable();
            $table->timestamp('geo_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['last_active_at', 'geo_enabled', 'geo_lat', 'geo_lng', 'geo_timezone', 'geo_at']);
        });
    }
};
