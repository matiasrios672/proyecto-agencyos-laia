<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Support\Roles;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            'app' => ['name' => config('app.name')],
            'auth' => fn () => $request->user() ? [
                'user' => [
                    'id' => $request->user()->id,
                    'name' => $request->user()->name,
                    'email' => $request->user()->email,
                    'job_title' => $request->user()->job_title,
                    'role' => $request->user()->roleName(),
                    'role_label' => Roles::label($request->user()->roleName()),
                    'is_sysadmin' => $request->user()->isSysadmin(),
                    'geo_enabled' => (bool) $request->user()->geo_enabled,
                    'must_change_password' => (bool) $request->user()->must_change_password && ! $request->attributes->get('view_as'),
                ],
                'permissions' => $request->user()->isSysadmin()
                    ? collect(config('laia.permissions'))->flatMap(fn ($g) => array_keys($g))->values()
                    : $request->user()->getAllPermissions()->pluck('name')->values(),
            ] : null,
            // Contador de la campana listo al renderizar: evita el parpadeo del badge al navegar entre páginas.
            'unread_notifications' => fn () => $request->user()?->unreadNotifications()->count() ?? 0,
            // «Ver como»: quién está mirando (banner con salida) y a quién puede mirar el Superadmin.
            'view_as' => fn () => $request->attributes->get('view_as') ? ['name' => $request->user()->name, 'role_label' => Roles::label($request->user()->roleName())] : null,
            'view_as_options' => fn () => $request->user()?->isSysadmin() && ! $request->attributes->get('view_as')
                ? User::role(Roles::staff())->where('is_active', true)->with('roles')->orderBy('name')->get()
                    ->map(fn (User $u) => ['id' => $u->id, 'name' => $u->name, 'role_label' => Roles::label($u->roleName())])->values()
                : [],
            'flash' => fn () => [
                'success' => $request->session()->get('success'),
                'error' => $request->session()->get('error'),
            ],
        ];
    }
}
