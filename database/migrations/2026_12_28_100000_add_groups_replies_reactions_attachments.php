<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Mensajería: grupos, respuestas citando, reacciones y archivos adjuntos. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('conversations', function (Blueprint $table) {
            $table->string('name', 80)->nullable();                                          // solo grupos
            $table->foreignId('owner_id')->nullable()->constrained('users')->nullOnDelete();  // quien administra el grupo
            // Cambia cada vez que alguien sale del grupo: el canal de tiempo real pasa a llamarse distinto y
            // quien quedó suscripto al anterior deja de recibir mensajes.
            $table->unsignedInteger('channel_version')->default(0);
        });

        Schema::table('messages', function (Blueprint $table) {
            $table->foreignId('reply_to_id')->nullable()->constrained('messages')->nullOnDelete();
        });

        Schema::create('message_reactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('message_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('reaction', 16);
            $table->timestamps();
            $table->unique(['message_id', 'user_id']);   // una reacción por persona y mensaje
        });

        Schema::create('message_attachments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('message_id')->constrained()->cascadeOnDelete();
            $table->string('name', 160);
            $table->string('path');                      // disco privado
            $table->string('mime', 100);
            $table->unsignedBigInteger('size');
            $table->boolean('is_image')->default(false);
            $table->unsignedInteger('width')->nullable();
            $table->unsignedInteger('height')->nullable();
            $table->timestamps();
            $table->index('message_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('message_attachments');
        Schema::dropIfExists('message_reactions');
        Schema::table('messages', fn (Blueprint $table) => $table->dropConstrainedForeignId('reply_to_id'));
        Schema::table('conversations', function (Blueprint $table) {
            $table->dropConstrainedForeignId('owner_id');
            $table->dropColumn(['name', 'channel_version']);
        });
    }
};
