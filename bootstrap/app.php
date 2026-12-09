<?php

use App\Http\Middleware\ApplyViewAs;
use App\Http\Middleware\AuditRequests;
use App\Http\Middleware\AuthenticateSessionForUser;
use App\Http\Middleware\EnsurePasswordIsChanged;
use App\Http\Middleware\EnsureTwoFactorSetup;
use App\Http\Middleware\EnsureUserIsActive;
use App\Http\Middleware\HandleInertiaRequests;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Spatie\Permission\Middleware\PermissionMiddleware;
use Spatie\Permission\Middleware\RoleMiddleware;
use Spatie\Permission\Middleware\RoleOrPermissionMiddleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    // Autorización de canales privados (ruta /broadcasting/auth, con sesión web).
    ->withBroadcasting(__DIR__.'/../routes/channels.php')
    ->withMiddleware(function (Middleware $middleware): void {
        // AuthenticateSession: al cambiar la contraseña (perfil o restablecimiento) se cierran todas las demás sesiones.
        // EnsureTwoFactorSetup: si la política lo exige, Superadmin y Dirección sin 2FA solo acceden al Perfil.
        // La baja de correos llega desde el cliente de correo (un clic), sin sesión: la protege el enlace firmado.
        $middleware->validateCsrfTokens(except: ['baja/*', 'api/web-leads']);

        $middleware->web(append: [
            AuthenticateSessionForUser::class,
            ApplyViewAs::class,
            EnsureUserIsActive::class,
            EnsurePasswordIsChanged::class,
            EnsureTwoFactorSetup::class,
            HandleInertiaRequests::class,
            AuditRequests::class,
        ]);
        // Detrás del proxy de Coolify (TLS terminado afuera): confiar en X-Forwarded-* para URLs https y URLs firmadas.
        // TRUSTED_PROXIES: "*" (por defecto) o lista de IP/CIDR separadas por coma.
        $trusted = trim((string) env('TRUSTED_PROXIES', '*'));
        $middleware->trustProxies(at: in_array($trusted, ['*', '**'], true)
            ? $trusted
            : array_values(array_filter(array_map('trim', explode(',', $trusted)))));
        $middleware->redirectGuestsTo('/login');
        $middleware->redirectUsersTo('/');
        $middleware->alias([
            'role' => RoleMiddleware::class,
            'permission' => PermissionMiddleware::class,
            'role_or_permission' => RoleOrPermissionMiddleware::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
