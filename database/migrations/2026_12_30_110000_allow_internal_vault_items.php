<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/** Cuentas de Laia: las credenciales internas son ítems de la bóveda sin cliente (client_id nulo). */
return new class extends Migration
{
    private const PERMISSIONS = ['vault.laia', 'vault.laia_manage'];

    public function up(): void
    {
        Schema::table('vault_items', fn (Blueprint $t) => $t->foreignId('client_id')->nullable()->change());

        app(PermissionRegistrar::class)->forgetCachedPermissions();
        foreach (self::PERMISSIONS as $name) {
            Permission::findOrCreate($name, 'web');
        }
        Role::where('name', 'dueno')->where('guard_name', 'web')->first()?->givePermissionTo(self::PERMISSIONS);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        DB::table('vault_items')->whereNull('client_id')->delete();
        Schema::table('vault_items', fn (Blueprint $t) => $t->foreignId('client_id')->nullable(false)->change());
        Permission::whereIn('name', self::PERMISSIONS)->where('guard_name', 'web')->get()->each->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
