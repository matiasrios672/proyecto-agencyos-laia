<?php

use App\Http\Controllers\Admin\AuditController;
use App\Http\Controllers\Admin\MailTemplateController;
use App\Http\Controllers\Admin\PermissionMatrixController;
use App\Http\Controllers\Admin\SettingsController;
use App\Http\Controllers\Admin\SystemStatusController;
use App\Http\Controllers\AnnouncementController;
use App\Http\Controllers\Auth\InvitationController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\PasskeyController;
use App\Http\Controllers\BankDetailsController;
use App\Http\Controllers\CatalogController;
use App\Http\Controllers\ClientAssetsController;
use App\Http\Controllers\ClientController;
use App\Http\Controllers\ClientServiceController;
use App\Http\Controllers\ClientTeamController;
use App\Http\Controllers\CollectionsController;
use App\Http\Controllers\CollectionSettingsController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\EmployeeController;
use App\Http\Controllers\ExpenseController;
use App\Http\Controllers\ExportController;
use App\Http\Controllers\FinanceController;
use App\Http\Controllers\InvoiceController;
use App\Http\Controllers\LaiaVaultController;
use App\Http\Controllers\LeadController;
use App\Http\Controllers\LeadSettingsController;
use App\Http\Controllers\LeadUnsubscribeController;
use App\Http\Controllers\LocationController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\PayoutController;
use App\Http\Controllers\PresenceController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\PushController;
use App\Http\Controllers\QuoteController;
use App\Http\Controllers\SearchController;
use App\Http\Controllers\VaultItemController;
use App\Http\Controllers\ViewAsController;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'create'])->name('login');
    Route::post('/login', [LoginController::class, 'store'])->middleware('throttle:auth')->name('login.store');
    Route::post('/passkeys/ingreso/opciones', [PasskeyController::class, 'loginOptions'])->middleware('throttle:auth')->name('passkeys.login.options');
    Route::post('/passkeys/ingreso', [PasskeyController::class, 'login'])->middleware('throttle:auth')->name('passkeys.login');
});

// Invitación de empleados (URL firmada). No requiere sesión.
Route::middleware('throttle:20,1,invitation')->group(function () {
    Route::get('/invitacion/{user}', [InvitationController::class, 'show'])->name('invitation.show');
    Route::post('/invitacion/{user}', [InvitationController::class, 'store'])->name('invitation.store');
});

// PDF público de un presupuesto: solo con URL firmada y vigente (se comparte por email / WhatsApp).
Route::get('/p/presupuesto/{quote}/pdf', [QuoteController::class, 'publicPdf'])
    ->middleware(['signed', 'throttle:60,1'])->name('quotes.public_pdf');

// Baja de correos comerciales: pública, solo con el enlace firmado que va en cada correo.
Route::middleware(['signed', 'throttle:30,1'])->group(function () {
    Route::get('/baja/{lead}', [LeadUnsubscribeController::class, 'show'])->whereNumber('lead')->name('leads.unsubscribe');
    Route::post('/baja/{lead}', [LeadUnsubscribeController::class, 'store'])->whereNumber('lead');
});

Route::middleware('auth')->group(function () {
    Route::post('/logout', [LoginController::class, 'destroy'])->name('logout');
    Route::get('/', DashboardController::class)->name('dashboard');

    // Perfil propio y notificaciones internas.
    Route::get('/perfil', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::put('/perfil', [ProfileController::class, 'update'])->name('profile.update');
    Route::put('/perfil/datos-bancarios', [BankDetailsController::class, 'updateOwn'])->name('profile.bank');
    Route::put('/perfil/avisos', [PushController::class, 'updateNotices'])->name('profile.notices');
    Route::put('/perfil/contrasena', [ProfileController::class, 'password'])->middleware('throttle:6,1')->name('profile.password');
    Route::get('/notificaciones', [NotificationController::class, 'index'])->name('notifications.index');
    Route::post('/notificaciones/leer', [NotificationController::class, 'markAllRead'])->name('notifications.read_all');
    Route::post('/passkeys/registro/opciones', [PasskeyController::class, 'registerOptions'])->middleware('throttle:20,1')->name('passkeys.register.options');
    Route::post('/passkeys', [PasskeyController::class, 'store'])->middleware('throttle:20,1')->name('passkeys.store');
    Route::delete('/passkeys/{passkey}', [PasskeyController::class, 'destroy'])->name('passkeys.destroy');

    Route::get('/presencia', [PresenceController::class, 'index'])->name('presence.index');
    Route::post('/presencia/latido', [PresenceController::class, 'beat'])->middleware('throttle:60,1,presence')->name('presence.beat');
    Route::post('/presencia/salida', [PresenceController::class, 'leave'])->middleware('throttle:60,1,presence')->name('presence.leave');
    Route::put('/perfil/ubicacion', [LocationController::class, 'update'])->middleware('throttle:20,1')->name('profile.location');
    Route::delete('/perfil/ubicacion', [LocationController::class, 'destroy'])->name('profile.location.destroy');

    Route::get('/push', [PushController::class, 'show'])->name('push.show');
    Route::post('/push/suscribir', [PushController::class, 'subscribe'])->middleware('throttle:20,1')->name('push.subscribe');
    Route::post('/push/baja', [PushController::class, 'unsubscribe'])->middleware('throttle:20,1')->name('push.unsubscribe');
    Route::put('/push/preferencias', [PushController::class, 'preferences'])->name('push.preferences');
    Route::post('/push/prueba', [PushController::class, 'test'])->middleware('throttle:5,1,push-test')->name('push.test');
    Route::get('/buscar', SearchController::class)->middleware('throttle:60,1')->name('search');
    Route::post('/notificaciones/{id}/leer', [NotificationController::class, 'markRead'])->name('notifications.read');

    // Clientes (autorización por ClientPolicy dentro de cada controlador).
    Route::resource('clientes', ClientController::class)->parameters(['clientes' => 'client'])
        ->names('clients');
    Route::put('/clientes/{client}/equipo', [ClientTeamController::class, 'update'])->name('clients.team');
    Route::post('/clientes/{client}/enlaces', [ClientAssetsController::class, 'storeLink'])->name('clients.links.store');
    Route::put('/clientes/{client}/enlaces/{link}', [ClientAssetsController::class, 'updateLink'])->name('clients.links.update');
    Route::delete('/clientes/{client}/enlaces/{link}', [ClientAssetsController::class, 'destroyLink'])->name('clients.links.destroy');
    Route::put('/clientes/{client}/marca', [ClientAssetsController::class, 'updateBrand'])->name('clients.brand');

    // Finanzas: ver = finance.view · cada acción tiene su propio permiso (cobros, cobranzas, egresos, liquidar, comunicados). Las liquidaciones también las ve cada empleado (las suyas).
    Route::middleware('can:finance.view')->group(function () {
        Route::get('/finanzas', FinanceController::class)->name('finance.dashboard');
        Route::get('/cobranzas', [CollectionsController::class, 'index'])->name('collections.index');
        Route::get('/cobranzas/avisos/{invoice}/{type}/vista-previa', [CollectionsController::class, 'preview'])->name('collections.preview');
        Route::get('/cobros', [InvoiceController::class, 'index'])->name('invoices.index');
        Route::get('/egresos', [ExpenseController::class, 'index'])->name('expenses.index');
    });
    Route::middleware('can:communications.view')->group(function () {
        Route::get('/comunicados', [AnnouncementController::class, 'index'])->name('announcements.index');
        Route::get('/comunicados/{announcement}', [AnnouncementController::class, 'show'])->name('announcements.show');
    });
    Route::middleware('can:finance.collections')->group(function () {
        Route::get('/cobros/ajustes', [CollectionSettingsController::class, 'index'])->name('collection-settings.index');
        Route::put('/cobros/ajustes', [CollectionSettingsController::class, 'update'])->name('collection-settings.update');
        Route::post('/cobranzas/avisos', [CollectionsController::class, 'send'])->middleware('throttle:20,1')->name('collections.send');
        Route::post('/cobranzas/modo', [CollectionsController::class, 'mode'])->name('collections.mode');
        Route::post('/clientes/{client}/avisos', [CollectionsController::class, 'pause'])->name('collections.pause');
    });
    Route::middleware('can:finance.invoices')->group(function () {
        Route::post('/cobros', [InvoiceController::class, 'store'])->name('invoices.store');
        Route::post('/cobros/generar', [InvoiceController::class, 'generate'])->middleware('throttle:10,1')->name('invoices.generate');
        Route::post('/cobros/{invoice}/pagar', [InvoiceController::class, 'pay'])->name('invoices.pay');
        Route::post('/cobros/{invoice}/anular', [InvoiceController::class, 'void'])->name('invoices.void');
    });
    Route::post('/liquidaciones/liquidar', [PayoutController::class, 'settle'])->middleware('can:finance.payouts')->name('payouts.settle');
    Route::middleware('can:finance.expenses')->group(function () {
        Route::post('/egresos', [ExpenseController::class, 'store'])->name('expenses.store');
        Route::put('/egresos/{expense}', [ExpenseController::class, 'update'])->name('expenses.update');
        Route::delete('/egresos/{expense}', [ExpenseController::class, 'destroy'])->name('expenses.destroy');
    });
    Route::middleware(['can:communications.view', 'can:finance.announcements'])->group(function () {
        Route::post('/comunicados', [AnnouncementController::class, 'store'])->name('announcements.store');
        Route::post('/comunicados/{announcement}/enviar', [AnnouncementController::class, 'send'])->middleware('throttle:10,1')->name('announcements.send');
        Route::delete('/comunicados/{announcement}', [AnnouncementController::class, 'destroy'])->name('announcements.destroy');
    });
    Route::get('/liquidaciones', [PayoutController::class, 'index'])->name('payouts.index');

    // Servicios contratados por el cliente (monto, vencimiento, empleado y reparto).
    Route::post('/clientes/{client}/servicios', [ClientServiceController::class, 'store'])->name('client-services.store');
    Route::put('/clientes/{client}/servicios/{service}', [ClientServiceController::class, 'update'])->name('client-services.update');
    Route::delete('/clientes/{client}/servicios/{service}', [ClientServiceController::class, 'destroy'])->name('client-services.destroy');

    // Leads: posibles clientes.
    Route::get('/leads', [LeadController::class, 'index'])->middleware('can:leads.view')->name('leads.index');
    Route::get('/leads/ajustes', [LeadSettingsController::class, 'index'])->middleware('can:leads.edit')->name('lead-settings.index');
    Route::put('/leads/ajustes', [LeadSettingsController::class, 'update'])->middleware('can:leads.edit')->name('lead-settings.update');
    Route::prefix('/leads')->name('leads.')->group(function () {
        Route::middleware('can:leads.create')->group(function () {
            Route::post('/', [LeadController::class, 'store'])->name('store');
            Route::get('/plantilla.csv', [LeadController::class, 'sample'])->name('sample');
            Route::post('/importar', [LeadController::class, 'import'])->middleware('throttle:10,1')->name('import');
        });
        Route::middleware('can:leads.contact')->group(function () {
            Route::post('/vista-previa', [LeadController::class, 'preview'])->middleware('throttle:120,1')->name('preview');
            Route::post('/prueba', [LeadController::class, 'test'])->middleware('throttle:10,1')->name('test');
            Route::post('/enviar', [LeadController::class, 'send'])->middleware('throttle:10,1')->name('send');
            Route::post('/{lead}/whatsapp', [LeadController::class, 'whatsapp'])->name('whatsapp');
        });
        Route::middleware('can:leads.edit')->group(function () {
            Route::put('/{lead}', [LeadController::class, 'update'])->name('update');
            Route::post('/{lead}/estado', [LeadController::class, 'status'])->name('status');
            Route::post('/{lead}/seguimiento', [LeadController::class, 'followUp'])->name('follow_up');
        });
        Route::delete('/{lead}', [LeadController::class, 'destroy'])->middleware('can:leads.delete')->name('destroy');
    });

    // Catálogo de servicios y presupuestos.
    Route::prefix('/catalogo')->name('catalog.')->group(function () {
        Route::get('/', [CatalogController::class, 'index'])->name('index');
        Route::post('/', [CatalogController::class, 'store'])->name('store');
        Route::put('/{service}', [CatalogController::class, 'update'])->name('update');
        Route::delete('/{service}', [CatalogController::class, 'destroy'])->name('destroy');
    });
    Route::resource('presupuestos', QuoteController::class)->parameters(['presupuestos' => 'quote'])
        ->names('quotes');
    Route::prefix('/presupuestos/{quote}')->name('quotes.')->group(function () {
        Route::get('/pdf', [QuoteController::class, 'pdf'])->name('pdf');
        Route::post('/enviar', [QuoteController::class, 'send'])->middleware('throttle:20,1')->name('send');
        Route::post('/rechazar', [QuoteController::class, 'reject'])->name('reject');
        Route::post('/convertir', [QuoteController::class, 'convert'])->name('convert');
    });

    // Bóveda cifrada de credenciales.
    Route::prefix('/clientes/{client}/boveda')->name('vault.')->group(function () {
        Route::post('/', [VaultItemController::class, 'store'])->name('store');
        Route::put('/{item}', [VaultItemController::class, 'update'])->name('update');
        Route::delete('/{item}', [VaultItemController::class, 'destroy'])->name('destroy');
        Route::post('/{item}/revelar', [VaultItemController::class, 'reveal'])->middleware('throttle:30,1')->name('reveal');
    });

    // Exportar a Excel / PDF eligiendo columnas (cada conjunto valida su propio permiso).
    Route::prefix('/exportar')->name('exports.')->group(function () {
        Route::get('/{dataset}/columnas', [ExportController::class, 'columns'])->name('columns');
        Route::get('/{dataset}', [ExportController::class, 'download'])->middleware('throttle:20,1,exports')->name('download');
    });

    // Cuentas de Laia (bóveda interna, sin cliente): ver = vault.laia · gestionar = vault.laia_manage.
    Route::prefix('/cuentas-laia')->name('laia-vault.')->group(function () {
        Route::middleware('can:vault.laia')->group(function () {
            Route::get('/', [LaiaVaultController::class, 'index'])->name('index');
            Route::post('/{item}/revelar', [LaiaVaultController::class, 'reveal'])->middleware('throttle:30,1,laia-vault-reveal')->whereNumber('item')->name('reveal');
        });
        Route::middleware('can:vault.laia_manage')->group(function () {
            Route::post('/', [LaiaVaultController::class, 'store'])->middleware('throttle:30,1,laia-vault-write')->name('store');
            Route::put('/{item}', [LaiaVaultController::class, 'update'])->whereNumber('item')->name('update');
            Route::delete('/{item}', [LaiaVaultController::class, 'destroy'])->whereNumber('item')->name('destroy');
        });
    });

    // «Ver como» (solo lectura): el Superadmin mira el sistema como otra persona.
    Route::post('/ver-como/salir', [ViewAsController::class, 'stop'])->name('view_as.stop');
    Route::post('/ver-como/{user}', [ViewAsController::class, 'start'])->name('view_as.start');

    // Alta / baja de empleados.
    Route::prefix('/equipo')->name('employees.')->group(function () {
        Route::get('/', [EmployeeController::class, 'index'])->middleware('can:employees.view')->name('index');
        Route::post('/', [EmployeeController::class, 'store'])->middleware('can:employees.create')->name('store');
        Route::post('/cuenta-temporal', [EmployeeController::class, 'storeWithTemporaryPassword'])->middleware(['can:employees.create', 'throttle:20,1'])->name('store_temporary');
        Route::put('/{user}', [EmployeeController::class, 'update'])->middleware('can:employees.edit')->name('update');
        Route::put('/{user}/datos-bancarios', [BankDetailsController::class, 'update'])->middleware('can:employees.bank')->name('bank');
        Route::post('/{user}/invitacion', [EmployeeController::class, 'resendInvitation'])->middleware('can:employees.create')->name('invite');
        Route::post('/{user}/estado', [EmployeeController::class, 'toggleActive'])->middleware('can:employees.deactivate')->name('toggle');
        Route::post('/{user}/clave', [EmployeeController::class, 'setPassword'])->middleware(['can:employees.security', 'throttle:20,1'])->name('password');
    });

    // Configuración general: el CEO edita lo no técnico; SMTP y seguridad técnica son solo del Desarrollador (ver SettingsController).
    Route::middleware('can:admin.settings')->prefix('admin')->name('admin.')->group(function () {
        Route::get('/configuracion', [SettingsController::class, 'index'])->name('settings');
        Route::put('/configuracion', [SettingsController::class, 'update'])->name('settings.update');
    });

    // Roles y permisos: el Desarrollador y quien tenga admin.permissions (el CEO). Nadie reparte más acceso del que tiene.
    Route::middleware('can:admin.permissions')->prefix('admin')->name('admin.')->group(function () {
        Route::get('/permisos', [PermissionMatrixController::class, 'index'])->name('permissions');
        Route::post('/permisos/rol', [PermissionMatrixController::class, 'toggleRole'])->name('permissions.role');
        Route::post('/permisos/rol/grupo', [PermissionMatrixController::class, 'toggleRoleGroup'])->name('permissions.role_group');
        Route::post('/permisos/usuario/{user}', [PermissionMatrixController::class, 'toggleUser'])->name('permissions.user');
        Route::post('/permisos/usuario/{user}/plantilla', [PermissionMatrixController::class, 'applyPreset'])->name('permissions.preset');
    });

    // Plantillas de correo y estado del sistema: el Superadministrador, o quien reciba el permiso.
    Route::middleware('can:admin.mail_templates')->prefix('admin')->name('admin.')->group(function () {
        Route::get('/correos', [MailTemplateController::class, 'index'])->name('mail');
        Route::post('/correos', [MailTemplateController::class, 'store'])->name('mail.store');
        Route::get('/correos/{key}', [MailTemplateController::class, 'edit'])->name('mail.edit');
        Route::delete('/correos/{key}', [MailTemplateController::class, 'destroy'])->name('mail.destroy');
        Route::put('/correos/{key}', [MailTemplateController::class, 'update'])->name('mail.update');
        Route::post('/correos/{key}/estado', [MailTemplateController::class, 'toggle'])->name('mail.toggle');
        Route::post('/correos/{key}/restaurar', [MailTemplateController::class, 'reset'])->name('mail.reset');
        Route::post('/correos/{key}/vista-previa', [MailTemplateController::class, 'preview'])->name('mail.preview');
        Route::post('/correos/{key}/prueba', [MailTemplateController::class, 'test'])->name('mail.test');
    });
    Route::middleware('can:admin.audit')->prefix('admin')->name('admin.')->group(function () {
        Route::get('/auditoria', [AuditController::class, 'index'])->name('audit');
        Route::get('/auditoria/exportar', [AuditController::class, 'export'])->middleware('throttle:10,1')->name('audit.export');
    });
    Route::middleware('can:admin.system')->prefix('admin')->name('admin.')->group(function () {
        Route::get('/sistema', [SystemStatusController::class, 'index'])->name('system');
        Route::post('/sistema/reintentar', [SystemStatusController::class, 'retryFailed'])->name('system.retry');
        Route::delete('/sistema/fallidos', [SystemStatusController::class, 'flushFailed'])->name('system.flush');
    });
});

// Rutas por módulo (cada archivo tiene un único responsable; ver .claude/agent-rules.md).
foreach (['security', 'content', 'integrations', 'messaging', 'kanban', 'client-profile', 'roles'] as $module) {
    require __DIR__."/{$module}.php";
}
