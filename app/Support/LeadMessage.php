<?php

namespace App\Support;

use App\Models\CatalogService;
use App\Models\Lead;

/** Arma las variables de un correo a un lead: personaliza el texto y construye servicios y llamada a reunión. */
class LeadMessage
{
    /** Los servicios de la presentación institucional (nombre | descripción | ícono de public/brand/mail). */
    public const ALL_SERVICES = <<<'TXT'
Gestión de redes sociales | Estrategia, contenido, publicación, pauta y métricas. | redes
Diseño e identidad visual | Identidad de marca y piezas gráficas coherentes en todos los canales. | diseno
Desarrollo web y sistemas | Sitios institucionales, tiendas online, sistemas de stock y ventas, y automatizaciones. | web
Publicidad digital | Campañas en Meta Ads y Google Ads, con optimización y reportes periódicos. | publicidad
Producción audiovisual | Contenido UGC con storytelling para conectar con su audiencia. | audiovisual
Cobertura de eventos | Fotografía y video profesionales, listos para publicar. | eventos
TXT;

    /** Para la vista previa de la plantilla. */
    public static function sampleServices(): string
    {
        return "## Soluciones integrales para su marca\n\n<x-servicios>\n".self::ALL_SERVICES."\n</x-servicios>";
    }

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

        // Con servicios elegidos se muestran solo esos; sin elegir, la presentación completa. Nunca los dos (sería repetir).
        return $lines->isEmpty()
            ? "## Soluciones integrales para su marca\n\n<x-servicios>\n".self::ALL_SERVICES."\n</x-servicios>"
            : "## Servicios pensados para su empresa\n\n<x-servicios>\n".$lines->implode("\n")."\n</x-servicios>";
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
