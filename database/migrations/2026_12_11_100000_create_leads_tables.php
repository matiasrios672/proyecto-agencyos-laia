<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('leads', function (Blueprint $table) {
            $table->id();
            $table->string('name', 160);
            $table->string('industry', 120)->nullable()->index();
            $table->string('email', 190)->nullable()->index();
            $table->string('phone', 40)->nullable();
            $table->string('whatsapp', 20)->nullable()->index(); // teléfono normalizado para wa.me
            $table->string('status', 20)->default('nuevo')->index();
            $table->text('notes')->nullable();
            $table->timestamp('last_contacted_at')->nullable();
            $table->timestamp('unsubscribed_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('lead_contacts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('lead_id')->constrained()->cascadeOnDelete();
            $table->string('channel', 10); // email | whatsapp
            $table->string('subject', 200)->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('created_at')->index();
        });

        // Instalaciones que ya tenían los roles armados: Dirección recibe los permisos nuevos.
        // (En una base vacía los asigna el seeder de roles.)
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $dueno = Role::where('name', 'dueno')->where('guard_name', 'web')->first();
        if ($dueno && $dueno->permissions()->exists()) {
            foreach (['leads.view', 'leads.manage'] as $name) {
                $dueno->givePermissionTo(Permission::findOrCreate($name, 'web'));
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('lead_contacts');
        Schema::dropIfExists('leads');
    }
};
