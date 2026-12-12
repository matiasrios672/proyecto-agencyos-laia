<?php

use App\Http\Controllers\Admin\RoleController;
use Illuminate\Support\Facades\Route;

// Roles personalizados: el Desarrollador y quien tenga admin.permissions (el CEO). La matriz de permisos está en web.php (/admin/permisos).
Route::middleware(['auth', 'can:admin.permissions'])->prefix('admin/roles')->name('admin.roles.')->group(function () {
    Route::post('/', [RoleController::class, 'store'])->name('store');
    Route::put('/{role}', [RoleController::class, 'update'])->name('update');
    Route::delete('/{role}', [RoleController::class, 'destroy'])->name('destroy');
});
