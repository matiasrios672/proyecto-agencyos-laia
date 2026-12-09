<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Tarjetas con varios responsables: tabla pivote; lo que había en assigned_user_id se traslada tal cual.
        Schema::create('kanban_card_user', function (Blueprint $table) {
            $table->id();
            $table->foreignId('kanban_card_id')->constrained('kanban_cards')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['kanban_card_id', 'user_id']);
            $table->index('user_id');
        });

        DB::table('kanban_cards')->whereNotNull('assigned_user_id')->orderBy('id')->each(function ($card) {
            DB::table('kanban_card_user')->insert([
                'kanban_card_id' => $card->id, 'user_id' => $card->assigned_user_id, 'created_at' => now(), 'updated_at' => now(),
            ]);
        });

        Schema::table('kanban_cards', function (Blueprint $table) {
            $table->dropIndex(['assigned_user_id', 'completed_at']);
        });
        Schema::table('kanban_cards', function (Blueprint $table) {
            $table->dropConstrainedForeignId('assigned_user_id');
        });

        // Passkeys (huella, rostro o llave de seguridad): solo se guarda la clave PÚBLICA del dispositivo.
        Schema::create('passkeys', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('name', 80);
            $table->string('credential_id', 512)->unique();
            $table->text('public_key');
            $table->integer('algorithm');
            $table->unsignedBigInteger('sign_count')->default(0);
            $table->timestamp('last_used_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('passkeys');
        Schema::dropIfExists('kanban_card_user');
    }
};
