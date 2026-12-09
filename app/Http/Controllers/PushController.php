<?php

namespace App\Http\Controllers;

use App\Models\PushSubscription;
use App\Support\NotificationPrefs;
use App\Support\Push;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/** Avisos push del usuario autenticado: activar/desactivar en un dispositivo y elegir qué tipos recibir. */
class PushController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        $user = $request->user();

        return response()->json([
            'enabled' => Push::enabled(),
            'problem' => Push::keyProblem(),
            'public_key' => Push::enabled() ? config('push.public_key') : null,
            'devices' => $user->pushSubscriptions()->count(),
            'categories' => collect(config('push.categories'))->map(fn (string $label, string $key) => [
                'key' => $key, 'label' => $label, 'on' => Push::prefsFor($user)[$key] ?? true,
            ])->values(),
            'prefs' => NotificationPrefs::matrix($user),
        ])->header('Cache-Control', 'no-store, private');
    }

    public function subscribe(Request $request): JsonResponse
    {
        abort_unless(Push::enabled(), 503, 'Los avisos push no están configurados en este servidor.');

        $data = $request->validate([
            'endpoint' => ['required', 'url:https', 'max:2000'],
            'keys.p256dh' => ['required', 'string', 'max:255'],
            'keys.auth' => ['required', 'string', 'max:255'],
        ]);

        // El mismo dispositivo puede pasar de una cuenta a otra: el endpoint es único y se reasigna.
        PushSubscription::updateOrCreate(
            ['endpoint_hash' => hash('sha256', $data['endpoint'])],
            [
                'user_id' => $request->user()->id,
                'endpoint' => $data['endpoint'],
                'p256dh' => $data['keys']['p256dh'],
                'auth' => $data['keys']['auth'],
                'user_agent' => Str::limit((string) $request->userAgent(), 250, ''),
            ],
        );

        return response()->json(['ok' => true]);
    }

    public function unsubscribe(Request $request): JsonResponse
    {
        $data = $request->validate(['endpoint' => ['required', 'string', 'max:2000']]);

        $request->user()->pushSubscriptions()->where('endpoint_hash', hash('sha256', $data['endpoint']))->delete();

        return response()->json(['ok' => true]);
    }

    public function preferences(Request $request): JsonResponse
    {
        $keys = array_keys(config('push.categories'));
        $data = $request->validate(collect($keys)->mapWithKeys(fn ($k) => [$k => ['sometimes', 'boolean']])->all());

        NotificationPrefs::update($request->user(), ['push' => array_intersect_key($data, array_flip($keys))]);

        return response()->json(['ok' => true]);
    }

    /** Tabla «tipo de aviso × canal» del Perfil: {bell|push|mail: {categoría: bool}}. */
    public function updateNotices(Request $request): JsonResponse
    {
        $rules = [];
        foreach (NotificationPrefs::CHANNELS as $ch) {
            $rules[$ch] = ['sometimes', 'array:'.implode(',', NotificationPrefs::categories())];
            foreach (NotificationPrefs::categories() as $c) {
                $rules["$ch.$c"] = ['sometimes', 'boolean'];
            }
        }
        $data = $request->validate($rules);

        NotificationPrefs::update($request->user(), $data);

        return response()->json(['ok' => true, 'prefs' => NotificationPrefs::matrix($request->user()->fresh())]);
    }

    public function test(Request $request): JsonResponse
    {
        $problem = Push::keyProblem();
        if ($problem !== null) {
            return response()->json(['sent' => 0, 'problems' => [$problem]]);
        }
        if (! $request->user()->pushSubscriptions()->exists()) {
            return response()->json(['sent' => 0, 'problems' => ['Este usuario no tiene ningún dispositivo activado. Tocá «Activar» primero.']]);
        }

        $sent = Push::send($request->user(), [
            'title' => 'Avisos activados',
            'body' => 'Si ves esto, las notificaciones llegan a este dispositivo.',
            'url' => '/perfil',
            'tag' => 'push-test',
        ], null, $problems);

        return response()->json(['sent' => $sent, 'problems' => $problems]);
    }
}
