<?php

use App\Http\Controllers\ContentGridController;
use Illuminate\Support\Facades\Route;

// Rutas del módulo "content". Incluido desde routes/web.php.

// ── Calendarios mensuales de contenido (PDF) ────────────────────────────────────────────────────────────────────────
// PDF público de un calendario: solo con URL firmada y vigente (se comparte por WhatsApp). Sin sesión.
Route::get('/p/contenido/{grid}/pdf', [ContentGridController::class, 'publicFile'])
    ->middleware(['signed', 'throttle:60,1'])->name('content.public_file');

Route::middleware('auth')->group(function () {
    Route::get('/contenido', [ContentGridController::class, 'overview'])->name('content.overview');
    Route::get('/clientes/{client}/contenido', [ContentGridController::class, 'clientIndex'])->name('content.client');
    Route::post('/clientes/{client}/contenido', [ContentGridController::class, 'store'])->middleware('throttle:30,1')->name('content.store');
    Route::get('/contenido/{grid}/archivo', [ContentGridController::class, 'file'])->name('content.file');
    Route::patch('/contenido/{grid}/estado', [ContentGridController::class, 'updateStatus'])->name('content.status');
    Route::post('/contenido/{grid}/compartir', [ContentGridController::class, 'share'])->middleware('throttle:60,1')->name('content.share');
    Route::delete('/contenido/{grid}', [ContentGridController::class, 'destroy'])->name('content.destroy');
});
// ── fin: calendarios de contenido ───────────────────────────────────────────────────────────────────────────────────
