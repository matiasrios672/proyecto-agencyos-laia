<?php

namespace App\Support;

use App\Models\Lead;

/**
 * HTML propio para los correos a leads: se limpia lo que un correo no debe llevar, se personaliza y se garantiza el
 * enlace de baja. (El correo lo escribe alguien del equipo, pero igual se quita todo lo ejecutable por prolijidad
 * y para que la vista previa y el envío sean idénticos.)
 */
class EmailHtml
{
    public const MAX_LENGTH = 60000;

    /** Quita scripts, iframes, formularios, manejadores on*="" y enlaces javascript:. */
    public static function clean(string $html): string
    {
        $html = preg_replace('#<(script|iframe|object|embed|form|style\b[^>]*\bsrc)\b[^>]*>.*?</\1\s*>#is', '', $html) ?? $html;
        $html = preg_replace('#<(script|iframe|object|embed|form|base|meta\s+http-equiv|link\s+rel=["\']?import)\b[^>]*>#is', '', $html) ?? $html;
        $html = preg_replace('#\son[a-z]+\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]+)#i', '', $html) ?? $html;
        $html = preg_replace('#(href|src|action|formaction)\s*=\s*(["\'])\s*(javascript|vbscript|data)\s*:[^"\']*\2#i', '$1=$2#$2', $html) ?? $html;

        return trim($html);
    }

    /**
     * Personaliza con {nombre}, {rubro}, {empresa} (escapados: un nombre con "<" no rompe el HTML) y {baja} (enlace de baja).
     * Si el HTML no incluye {baja} ni el enlace, se agrega un pie de baja: todo correo comercial tiene que poder darse de baja.
     */
    public static function render(string $html, ?Lead $lead, string $unsubscribeUrl): string
    {
        $html = self::clean($html);
        $hasUnsubscribe = str_contains($html, '{baja}');

        $html = strtr($html, [
            '{nombre}' => e($lead?->name ?? 'Estudio Rivera'),
            '{rubro}' => e($lead ? mb_strtolower($lead->industry ?? 'su rubro') : 'gastronomía'),
            '{ciudad}' => e($lead?->location ?: 'su zona'),
            '{empresa}' => e(Brand::shortName()),
            '{baja}' => e($unsubscribeUrl),
        ]);

        if (! $hasUnsubscribe) {
            $footer = '<div style="margin:24px auto 0;max-width:600px;padding:16px;text-align:center;font:12px/1.5 Arial,sans-serif;color:#6f7894;">'
                .'Le escribimos porque creemos que nuestro trabajo puede ser de utilidad para su negocio.<br>'
                .'<a href="'.e($unsubscribeUrl).'" style="color:#6f7894;">No deseo recibir más correos</a>.</div>';
            $html = preg_match('#</body>#i', $html) ? (string) preg_replace('#</body>#i', $footer.'</body>', $html, 1) : $html.$footer;
        }

        return $html;
    }

    /** Versión de texto plano (mejora la entrega: los filtros desconfían de un correo solo-HTML). */
    public static function toText(string $html): string
    {
        $html = preg_replace('#<(style|head|script)\b.*?</\1>#is', '', $html) ?? $html;
        $html = preg_replace('#<a\b[^>]*href=["\']([^"\']+)["\'][^>]*>(.*?)</a>#is', '$2 ($1)', $html) ?? $html;
        $html = preg_replace('#<(br|/p|/div|/tr|/h[1-6]|/li)\b[^>]*>#i', "\n", $html) ?? $html;
        $text = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return trim((string) preg_replace("/\n{3,}/", "\n\n", preg_replace('/[ \t]+/', ' ', $text)));
    }
}
