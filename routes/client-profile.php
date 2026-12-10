<?php

use App\Http\Controllers\ClientPhotoController;
use Illuminate\Support\Facades\Route;

// Perfil del negocio (logo y resumen). Incluido desde routes/web.php.
Route::middleware('auth')->prefix('/clientes/{client}/foto')->group(function () {
    Route::get('/', [ClientPhotoController::class, 'show'])->name('clients.photo');
    Route::post('/', [ClientPhotoController::class, 'store'])->middleware('throttle:20,1,client-photo')->name('clients.photo.store');
    Route::delete('/', [ClientPhotoController::class, 'destroy'])->name('clients.photo.destroy');
});
