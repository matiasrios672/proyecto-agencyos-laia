<?php

namespace App\Http\Controllers;

use App\Models\Lead;
use App\Models\User;
use App\Notifications\NewWebLead;
use App\Support\Phone;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Notification;

/**
 * Recibe las consultas del formulario de la web de Laia y las carga como leads (origen: web).
 * Sin sesión: se autentica con un token compartido (WEB_LEADS_TOKEN) que manda el servidor de la web.
 */
class WebLeadController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        $token = (string) config('laia.web_leads_token');
        if ($token === '') {
            return response()->json(['ok' => false, 'message' => 'Recepción de leads web no configurada.'], 503);
        }
        if (! hash_equals($token, (string) $request->bearerToken())) {
            return response()->json(['ok' => false], 401);
        }

        $data = $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'email' => ['nullable', 'required_without:phone', 'email', 'max:190'],
            'phone' => ['nullable', 'required_without:email', 'string', 'max:40'],
            'brand' => ['nullable', 'string', 'max:160'],
            'location' => ['nullable', 'string', 'max:120'],
            'service' => ['nullable', 'string', 'max:120'],
            'pack' => ['nullable', 'string', 'max:60'],
            'details' => ['nullable', 'string', 'max:3000'],
        ]);

        $email = isset($data['email']) ? mb_strtolower(trim($data['email'])) : null;
        $wa = Phone::whatsapp($data['phone'] ?? null);

        $lines = array_filter([
            'Consulta desde el formulario de la web ('.now()->locale('es')->translatedFormat('j \d\e F Y, H:i').')',
            ! empty($data['brand']) ? 'Marca o negocio: '.$data['brand'] : null,
            ! empty($data['location']) ? 'Lugar: '.$data['location'] : null,
            ! empty($data['service']) ? 'Le interesa: '.$data['service'] : null,
            ! empty($data['pack']) ? 'Pack: '.$data['pack'] : null,
            ! empty($data['details']) ? "Mensaje: {$data['details']}" : null,
        ]);
        $note = implode("\n", $lines);

        $existing = Lead::query()
            ->where(fn ($q) => $q->when($email, fn ($w) => $w->where('email', $email))->when($wa, fn ($w) => $w->orWhere('whatsapp', $wa)))
            ->first();

        if ($existing) {
            $existing->update([
                'notes' => trim($note."\n\n".$existing->notes),
                'source' => $existing->source ?? 'web',
                'location' => $existing->location ?: ($data['location'] ?? null),
            ]);
            $lead = $existing;
        } else {
            $lead = Lead::create([
                'name' => $data['name'],
                'industry' => $data['service'] ?? null,
                'location' => $data['location'] ?? null,
                'email' => $email,
                'phone' => $data['phone'] ?? null,
                'notes' => $note,
                'source' => 'web',
            ]);
        }

        $recipients = User::query()->where('is_active', true)->get()->filter(fn (User $u) => $u->can('leads.edit'));
        Notification::send($recipients, new NewWebLead($lead, $existing !== null));

        activity('leads')->withProperties(['lead' => $lead->id, 'source' => 'web'])->log('Lead recibido desde la web');

        return response()->json(['ok' => true]);
    }
}
