<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

/** LaiaTime se quitó de la plataforma: su permiso deja de existir. Las columnas de clientes quedan (no se borran datos). */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('permissions')->where('name', 'laiatime.manage')->delete(); // las asignaciones caen en cascada
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void {}
};
