<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Del contacto al cliente sin cortes: el presupuesto recuerda de qué lead salió y el lead, en qué cliente terminó.
        Schema::table('quotes', function (Blueprint $table) {
            $table->foreignId('lead_id')->nullable()->constrained('leads')->nullOnDelete();
        });
        Schema::table('leads', function (Blueprint $table) {
            $table->foreignId('converted_client_id')->nullable()->constrained('clients')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('leads', fn (Blueprint $t) => $t->dropConstrainedForeignId('converted_client_id'));
        Schema::table('quotes', fn (Blueprint $t) => $t->dropConstrainedForeignId('lead_id'));
    }
};
