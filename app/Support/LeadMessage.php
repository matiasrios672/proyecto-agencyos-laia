<?php

namespace App\Support;

use App\Models\CatalogService;
use App\Models\Lead;

/** Arma las variables de un correo a un lead: personaliza el texto y construye servicios y llamada a reunión. */
class LeadMessage
{
    public static function personalize(string $text, ?Lead $lead): string
    {
        return strtr($text, [
            '{nombre}' => $lead?->name ?? 'Estudio Rivera',
            '{rubro}' => $lead ? mb_strtolower($lead->industry ?? 'su rubro') : 'gastronomía',
            '{ciudad}' => $lead?->location ?: 'su zona',
            '{empresa}' => Brand::shortName(),
        ]);
    }

    /**
     * @param  array{subject: string, title: string, subtitle?: ?string, message: string, service_ids?: array<int>, meeting?: bool, meeting_url?: ?string}  $campaign
     * @return array<string, string>
     */
    public static function vars(array $campaign, ?Lead $lead): array
    {
        return [
            'nombre' => $lead?->name ?? 'Estudio Rivera',
            'asunto' => self::personalize($campaign['subject'], $lead),
            'titulo' => self::personalize($campaign['title'] ?? '', $lead),
            'bajada' => self::personalize((string) ($campaign['subtitle'] ?? ''), $lead),
            'mensaje' => self::personalize($campaign['message'] ?? '', $lead),
            'servicios' => self::services($campaign['service_ids'] ?? []),
            'reunion' => ($campaign['meeting'] ?? false) ? self::meeting($campaign['meeting_url'] ?? null) : '',
        ];
    }

    /** @param  array<int>  $ids */
    private static function services(array $ids): string
    {
        $lines = CatalogService::whereIn('id', $ids)->where('is_active', true)->orderBy('name')->get()
            ->map(fn (CatalogService $s) => e((string) Lead::clean($s->name)).' | '.e((string) Lead::clean($s->description)));

        return $lines->isEmpty() ? '' : "<x-servicios>\n".$lines->implode("\n")."\n</x-servicios>";
    }

    /** Botón de reunión: agenda online si hay; si no, WhatsApp; si no, un correo de respuesta. */
    private static function meeting(?string $url): string
    {
        $url = trim((string) ($url ?: Settings::get('leads.meeting_url')));

        if ($url === '') {
            $wa = Brand::whatsapp('lead');
            $email = Brand::contact()['email'];
            $url = $wa
                ? 'https://wa.me/'.$wa['number'].'?text='.rawurlencode('Hola '.Brand::shortName().', quiero coordinar una reunión.')
                : ($email ? 'mailto:'.$email.'?subject='.rawurlencode('Quiero coordinar una reunión') : '');
        }

        return $url === '' ? '**¿Coordinamos una reunión?** Responda este correo indicando el día y horario que le resulten cómodos.' : "[[boton: Coordinar una reunión | {$url}]]";
    }
}
