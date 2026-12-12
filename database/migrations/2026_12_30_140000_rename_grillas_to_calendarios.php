<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** «Grilla» pasa a llamarse «Calendario»: los títulos ya guardados ("Grilla de contenido — Mes") se actualizan. */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('content_grids')->where('title', 'like', 'Grilla de contenido —%')
            ->update(['title' => DB::raw("replace(title, 'Grilla de contenido', 'Calendario de contenido')")]);
    }

    public function down(): void
    {
        DB::table('content_grids')->where('title', 'like', 'Calendario de contenido —%')
            ->update(['title' => DB::raw("replace(title, 'Calendario de contenido', 'Grilla de contenido')")]);
    }
};
