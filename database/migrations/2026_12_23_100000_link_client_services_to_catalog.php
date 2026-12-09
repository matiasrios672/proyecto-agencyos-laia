<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('client_services', function (Blueprint $table) {
            $table->foreignId('catalog_service_id')->nullable()->constrained('service_catalog')->nullOnDelete();
        });

        // Vínculo retroactivo: servicios ya contratados cuyo nombre coincide con uno del catálogo.
        DB::statement('UPDATE client_services SET catalog_service_id = (SELECT c.id FROM service_catalog c WHERE lower(c.name) = lower(client_services.name) ORDER BY c.id LIMIT 1)');
    }

    public function down(): void
    {
        Schema::table('client_services', fn (Blueprint $t) => $t->dropConstrainedForeignId('catalog_service_id'));
    }
};
