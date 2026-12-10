<?php

use App\Http\Controllers\WebLeadController;
use Illuminate\Support\Facades\Route;

// Integraciones externas. Incluido desde routes/web.php.

// Formulario de la web de Laia: sin sesión, protegido por token compartido.
Route::post('/api/web-leads', [WebLeadController::class, 'store'])->middleware('throttle:20,1')->name('web-leads.store');
