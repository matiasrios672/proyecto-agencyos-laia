<?php

namespace App\Support;

/**
 * Estética de los correos. Tres líneas institucionales sobre el mismo contenido:
 *  · marino     — corporativa: franja marino con el logo en blanco, cifras sobre fondo oscuro.
 *  · editorial  — papel marfil, tipografía con serif, filetes finos; sobria y clásica.
 *  · moderno    — tarjeta redondeada con sombra suave, acento celeste, botones en píldora.
 * Se elige en Configuración (clave mail.style); la hoja de estilos sale de themes/{estilo}.css.
 */
class MailStyle
{
    public const STYLES = ['marino' => 'Marino corporativo', 'editorial' => 'Editorial marfil', 'moderno' => 'Moderno redondeado'];

    public static function key(): string
    {
        $key = (string) (config('laia.mail_style') ?: Settings::get('mail.style'));

        return array_key_exists($key, self::STYLES) ? $key : 'moderno';
    }

    /** Valores que usan los componentes con estilos en línea (estado, destacado, detalle, pasos, servicios). */
    public static function tokens(): array
    {
        $base = [
            'serif' => "Georgia,'Times New Roman',serif",
            'navy' => '#162660',
            'text' => '#3b4460',
            'muted' => '#6f7894',
            'rule' => '#e3e7f1',
            'tagRadius' => '3px',
            'stepRadius' => '2px',
            'stepBg' => '#162660',
            'stepFg' => '#ffffff',
            'stepBorder' => '',
            'statBox' => 'background:#f4f6fb;border-left:3px solid #f5a773;',
            'statLabel' => '#b0642a',
            'statValue' => '#162660',
            'statNote' => '#5b6489',
            'statFont' => "Georgia,'Times New Roman',serif",
            'statWeight' => '700',
            'detailBox' => 'border-top:2px solid #162660;border-bottom:1px solid #e3e7f1;',
            'detailInner' => '',
            'amountFont' => "Georgia,'Times New Roman',serif",
            'serviceRule' => 'border-top:1px solid #e3e7f1;',
            'servicePad' => '14px 2px 12px',
        ];

        return match (self::key()) {
            'editorial' => array_merge($base, [
                'tagRadius' => '0',
                'stepRadius' => '50%',
                'stepBg' => 'transparent',
                'stepFg' => '#162660',
                'stepBorder' => 'border:1px solid #162660;',
                'statBox' => 'background:#faf7f1;border-top:1px solid #d9d0bf;border-bottom:1px solid #d9d0bf;',
                'statLabel' => '#8a6a3b',
                'detailBox' => 'border-top:3px double #162660;border-bottom:1px solid #d9d0bf;',
                'serviceRule' => 'border-top:1px solid #d9d0bf;',
                'rule' => '#e6dfd2',
            ]),
            'moderno' => array_merge($base, [
                'serif' => "'Montserrat','Segoe UI',Arial,sans-serif",
                'tagRadius' => '999px',
                'stepRadius' => '50%',
                'statBox' => 'background:#eef5fb;border-radius:14px;',
                'statLabel' => '#2d86a0',
                'statFont' => "'Montserrat','Segoe UI',Arial,sans-serif",
                'statWeight' => '800',
                'detailBox' => 'background:#f6f8fc;border-radius:14px;',
                'detailInner' => 'padding:6px 20px;',
                'amountFont' => "'Montserrat','Segoe UI',Arial,sans-serif",
                'serviceRule' => 'background:#f6f8fc;border-radius:12px;',
                'servicePad' => '14px 18px',
            ]),
            default => array_merge($base, [
                'statBox' => 'background:#162660;border-radius:2px;',
                'statLabel' => '#f5a773',
                'statValue' => '#ffffff',
                'statNote' => '#c4cdee',
            ]),
        };
    }
}
