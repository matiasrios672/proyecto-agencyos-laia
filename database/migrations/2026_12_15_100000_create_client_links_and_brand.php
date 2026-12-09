<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('client_links', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_id')->constrained()->cascadeOnDelete();
            $table->string('category', 20); // carpeta | logo | tipografia | otro
            $table->string('label', 120);
            $table->string('url', 500)->nullable();
            $table->string('note', 300)->nullable();
            $table->timestamps();

            $table->index(['client_id', 'category']);
        });

        Schema::table('clients', function (Blueprint $table) {
            // Kit de marca: {"colors":[{"name":"Azul","hex":"#1A2B5F"}],"tone":"...","hashtags":"..."}
            $table->json('brand')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('clients', fn (Blueprint $table) => $table->dropColumn('brand'));
        Schema::dropIfExists('client_links');
    }
};
