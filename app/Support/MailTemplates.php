<?php

namespace App\Support;

use App\Models\MailTemplate;
use Illuminate\Mail\Markdown;

/**
 * Plantillas de correo editables: define qué correos existen (config/mail_templates.php), si están activos y
 * cómo se arma cada uno (asunto + cuerpo Markdown con {variables} y botones) dentro del diseño con la marca de Laia.
 */
class MailTemplates
{
    /** @return array<string, array<string, mixed>> */
    public static function definitions(): array
    {
        $all = config('mail_templates.templates');

        try {
            foreach (MailTemplate::where('is_custom', true)->orderBy('label')->get() as $row) {
                $all[$row->key] = self::customDefinition($row);
            }
        } catch (\Throwable) {
            // base aún no disponible (migraciones): solo las plantillas del sistema
        }

        return $all;
    }

    public static function exists(string $key): bool
    {
        return isset(self::definitions()[$key]);
    }

    public static function isCustom(string $key): bool
    {
        return str_starts_with($key, 'custom.');
    }

    /** Texto inicial de una plantilla nueva. */
    public static function starter(): array
    {
        return config('mail_templates.custom_starter');
    }

    /** Las plantillas propias sirven para comunicados a clientes: mismas variables que «Comunicado a clientes». */
    private static function customDefinition(MailTemplate $row): array
    {
        return [
            'group' => 'Personalizadas',
            'label' => $row->label ?: 'Plantilla sin nombre',
            'description' => $row->description ?: 'Plantilla propia. Se elige al enviar un comunicado a clientes.',
            'audience' => 'cliente',
            'motive' => null,
            'locked' => false,
            'enabled' => true,
            'custom' => true,
            'subject' => $row->subject ?? self::starter()['subject'],
            'body' => $row->body ?? self::starter()['body'],
            'variables' => config('mail_templates.templates')['announcement.sent']['variables'],
        ];
    }

    /** @return array<string, mixed> */
    public static function definition(string $key): array
    {
        $def = self::definitions()[$key] ?? null;
        abort_if($def === null, 404, "Plantilla de correo desconocida: {$key}");

        return $def;
    }

    private static function override(string $key): ?MailTemplate
    {
        return MailTemplate::where('key', $key)->first();
    }

    /** ¿Este correo se envía? Los bloqueados (invitación, restablecer contraseña) siempre se envían. */
    public static function enabled(string $key): bool
    {
        $def = self::definition($key);
        if ($def['locked']) {
            return true;
        }

        try {
            $row = self::override($key);
        } catch (\Throwable) {
            return (bool) $def['enabled']; // base aún no disponible (migraciones): vale el valor por defecto
        }

        return $row?->enabled ?? (bool) $def['enabled'];
    }

    /** @return array{subject: string, body: string, enabled: bool, customized: bool} */
    public static function current(string $key): array
    {
        $def = self::definition($key);
        $row = self::override($key);

        return [
            'subject' => $row?->subject ?? $def['subject'],
            'body' => $row?->body ?? $def['body'],
            'enabled' => self::enabled($key),
            'customized' => $row !== null && ($row->subject !== null || $row->body !== null),
        ];
    }

    /** Variables comunes (marca) + las del correo, con los valores recibidos. */
    /** @param array<string, string|null> $vars */
    private static function values(string $key, array $vars): array
    {
        $contact = Brand::contact();

        return $vars + [
            'empresa' => Brand::shortName(),
            'sitio_web' => $contact['website'] ?? '',
            'email_contacto' => $contact['email'] ?? '',
            'telefono' => $contact['phone'] ?? '',
        ];
    }

    /**
     * Bloque «Etiqueta: valor» ya listo para una variable raw. Los valores se escapan acá; las filas vacías se omiten.
     *
     * @param  array<string, string|null>  $rows
     */
    public static function detail(array $rows): string
    {
        $lines = collect($rows)->filter(fn ($v) => $v !== null && trim((string) $v) !== '')
            ->map(fn ($v, $k) => str_replace([':', "\n"], ['.', ' '], $k).': '.trim(preg_replace('/\s+/', ' ', (string) $v)))->implode("\n");

        return $lines === '' ? '' : "<x-detalle>\n".e($lines)."\n</x-detalle>";
    }

    /** @return array<string, string> valores de ejemplo para la vista previa y el correo de prueba */
    public static function sampleVars(string $key): array
    {
        return collect(self::definition($key)['variables'])->map(fn ($v) => $v['sample'])->all();
    }

    /**
     * Reemplaza variables y arma botones/paneles. $subject/$body permiten previsualizar texto sin guardar.
     *
     * @param  array<string, string|null>  $vars
     * @return array{subject: string, body: string, motive: ?string, hero: ?array{eyebrow: string, title: string, subtitle: string}}
     */
    public static function render(string $key, array $vars, ?string $subject = null, ?string $body = null): array
    {
        $def = self::definition($key);
        $current = self::current($key);

        // El botón de reunión del correo a leads no va suelto en el texto: es el llamado a la acción del bloque azul de cierre
        // (así hay un solo pedido al final, no un botón y otro bloque de WhatsApp repitiendo lo mismo).
        $ctaUrl = null;
        if ($key === 'lead.outreach' && preg_match('/\[\[boton:[^|\]]*\|\s*([^\]\s]+)\s*\]\]/', (string) ($vars['reunion'] ?? ''), $mm)) {
            $ctaUrl = $mm[1];
            $vars['reunion'] = '';
        }
        $values = self::values($key, $vars);
        $raw = collect($def['variables'])->filter(fn ($v) => ! empty($v['raw']))->keys()->all();

        $subjectText = self::substitute($subject ?? $current['subject'], $values, $raw, escape: false);
        $subjectText = trim(preg_replace('/\s+/', ' ', strip_tags($subjectText)));

        $bodyText = self::substitute($body ?? $current['body'], $values, $raw, escape: true);
        [$hero, $bodyText] = self::hero($bodyText);
        $bodyText = self::components($bodyText);

        return ['subject' => $subjectText, 'body' => $bodyText, 'motive' => $def['motive'], 'hero' => $hero, 'cta_url' => $ctaUrl];
    }

    /** HTML final del correo (con estilos en línea), tal como lo recibe la persona. */
    public static function html(string $key, array $vars, ?string $subject = null, ?string $body = null): string
    {
        $rendered = self::render($key, $vars, $subject, $body);

        return (string) app(Markdown::class)->theme(MailStyle::key())->render('mail.template', [
            'bodyMarkdown' => $rendered['body'],
            'motive' => $rendered['motive'],
            'hero' => $rendered['hero'],
            'ctaUrl' => $rendered['cta_url'],
            // Vista previa: el correo a leads se muestra con su pie de baja, como llega de verdad.
            'unsubscribeUrl' => $key === 'lead.outreach' ? '#' : null,
        ]);
    }

    /** @param array<string, string|null> $values @param array<int, string> $raw */
    private static function substitute(string $text, array $values, array $raw, bool $escape): string
    {
        return preg_replace_callback('/\{([a-z_]+)\}/', function ($m) use ($values, $raw, $escape) {
            $name = $m[1];
            if (! array_key_exists($name, $values)) {
                return $m[0]; // variable desconocida: se deja visible para que se note en la vista previa
            }
            $value = (string) ($values[$name] ?? '');
            if (! $escape || in_array($name, $raw, true)) {
                return $value;
            }

            // Texto de personas (nombres, mensajes): se escapa y los saltos de línea se respetan.
            return str_replace("\n", "  \n", e($value));
        }, $text);
    }

    /**
     * Separa la portada del cuerpo: <x-portada etiqueta="…">Titular (1ª línea) y bajada (resto)</x-portada>.
     * Se dibuja en la cabecera del correo, y la bajada es además el texto de vista previa de la bandeja.
     *
     * @return array{0: ?array{eyebrow: string, title: string, subtitle: string}, 1: string}
     */
    private static function hero(string $text): array
    {
        $hero = null;
        $body = preg_replace_callback('/<x-portada(?:\s+etiqueta="([^"]*)")?\s*>(.*?)<\/x-portada>/s', function ($m) use (&$hero) {
            $lines = collect(preg_split('/\R/', $m[2]))->map(fn ($line) => trim($line))->filter()->values();
            $title = (string) $lines->shift();
            if ($title !== '') {
                $hero = ['eyebrow' => trim($m[1]), 'title' => $title, 'subtitle' => $lines->implode(' ')];
            }

            return '';
        }, $text);

        return [$hero, ltrim($body)];
    }

    /** Convierte [[boton: Texto | URL]] y <x-panel>…</x-panel> en HTML de correo. */
    private static function components(string $text): string
    {
        $text = preg_replace_callback('/\[\[boton:\s*(.+?)\s*\|\s*(.+?)\s*\]\]/u', function ($m) {
            [$label, $url] = [trim($m[1]), trim(html_entity_decode($m[2]))];
            if (! preg_match('#^(https?://|mailto:|tel:)#i', $url)) {
                return e($label); // URL inválida o sin completar: no se arma un enlace roto
            }

            return self::button($label, $url);
        }, $text);

        $text = self::visualComponents($text);

        return preg_replace_callback('/<x-panel>(.*?)<\/x-panel>/s', function ($m) {
            if (trim($m[1]) === '') {
                return ''; // panel vacío (p. ej. sin datos bancarios cargados): no se dibuja la caja
            }
            $inner = trim((string) Markdown::parse(trim($m[1])));
            $inner = preg_replace('/\n\s*\n/', "\n", $inner);

            return "\n\n".'<table class="panel" width="100%" cellpadding="0" cellspacing="0" role="presentation"><tr><td class="panel-content"><table width="100%" cellpadding="0" cellspacing="0" role="presentation"><tr><td class="panel-item">'
                .$inner.'</td></tr></table></td></tr></table>'."\n\n";
        }, $text);
    }

    /**
     * Componentes visuales de los correos (estilos en línea para que se vean igual en todos los clientes de correo):
     *   <x-estado tono="aviso|alerta|ok">Texto</x-estado>   → etiqueta de color arriba del saludo
     *   <x-detalle>Etiqueta: valor (una por línea)</x-detalle> → tarjeta con filas; la fila "Importe" se destaca
     *   <x-pasos>un paso por línea</x-pasos>                 → lista numerada con círculos
     */
    private static function visualComponents(string $text): string
    {
        $font = "font-family:'Montserrat','Segoe UI',Arial,sans-serif;";
        $t = MailStyle::tokens();

        $text = preg_replace_callback('/<x-estado(?:\s+tono="(\w+)")?\s*>(.*?)<\/x-estado>/s', function ($m) use ($font, $t) {
            [$bg, $fg, $dot] = match ($m[1] ?: 'aviso') {
                'alerta' => ['#fde8e6', '#a3271b', '#dc2626'],
                'ok' => ['#e4f4f8', '#0f5e73', '#6ab9cf'],
                default => ['#fef0e4', '#8f4a12', '#f5a773'],
            };

            return "\n\n".'<table role="presentation" cellpadding="0" cellspacing="0" style="margin:0 0 18px;"><tr>'
                .'<td style="background:'.$bg.';border-radius:999px;padding:6px 14px 6px 12px;border-radius:'.$t['tagRadius'].';'.$font.'font-size:11px;font-weight:700;letter-spacing:1px;text-transform:uppercase;color:'.$fg.';">'
                .'<span style="display:inline-block;width:7px;height:7px;border-radius:50%;background:'.$dot.';margin-right:9px;"></span>'.trim($m[2])
                .'</td></tr></table>'."\n\n";
        }, $text);

        // <x-destacado etiqueta="…">Cifra (1ª línea) y aclaración (resto)</x-destacado> → el dato que importa, bien grande.
        $text = preg_replace_callback('/<x-destacado(?:\s+etiqueta="([^"]*)")?\s*>(.*?)<\/x-destacado>/s', function ($m) use ($font, $t) {
            $lines = collect(preg_split('/\R/', trim($m[2])))->map(fn ($line) => trim($line))->filter()->values();
            $value = (string) $lines->shift();
            if ($value === '') {
                return '';
            }
            $note = $lines->implode(' ');

            return "\n\n".'<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:4px 0 26px;"><tr><td align="left" style="'.$t['statBox'].'padding:22px 26px;">'
                .($m[1] !== '' ? '<div style="'.$font.'font-size:10px;font-weight:700;letter-spacing:2.2px;text-transform:uppercase;color:'.$t['statLabel'].';">'.$m[1].'</div>' : '')
                .'<div class="stat-value" style="font-family:'.$t['statFont'].';font-size:36px;font-weight:'.$t['statWeight'].';letter-spacing:-0.5px;line-height:1.2;color:'.$t['statValue'].';margin-top:6px;">'.$value.'</div>'
                .($note !== '' ? '<div style="'.$font.'font-size:13px;color:'.$t['statNote'].';margin-top:6px;">'.$note.'</div>' : '')
                .'</td></tr></table>'."\n\n";
        }, $text);

        // <x-cifras>valor | etiqueta (una por línea)</x-cifras> → cifras grandes en columnas.
        $text = preg_replace_callback('/<x-cifras>(.*?)<\/x-cifras>/s', function ($m) use ($font, $t) {
            $cells = collect(preg_split('/\R/', trim($m[1])))->map(fn ($l) => trim($l))->filter()->values()->take(4)
                ->map(function ($line) use ($font, $t) {
                    [$value, $label] = array_pad(array_map('trim', explode('|', $line, 2)), 2, '');

                    return '<td align="center" valign="top" style="'.$t['statBox'].'padding:20px 12px;">'
                        .'<div style="font-family:'.$t['statFont'].';font-size:32px;font-weight:'.$t['statWeight'].';letter-spacing:-0.5px;line-height:1.15;color:'.$t['statValue'].';">'.$value.'</div>'
                        .'<div style="'.$font.'font-size:12px;line-height:1.4;color:'.$t['statNote'].';margin-top:6px;">'.$label.'</div></td>';
                });
            if ($cells->isEmpty()) {
                return '';
            }

            return "\n\n".'<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:4px 0 18px;border-collapse:separate;border-spacing:8px 0;"><tr>'.$cells->implode('').'</tr></table>'."\n\n";
        }, $text);

        // <x-servicios>Nombre | descripción | ícono (opcional) (uno por línea)</x-servicios> → tarjetas de servicios.
        // El ícono es un PNG de public/brand/mail (redes, diseno, web, publicidad, audiovisual, eventos): los clientes de correo no muestran SVG.
        $text = preg_replace_callback('/<x-servicios>(.*?)<\/x-servicios>/s', function ($m) use ($font, $t) {
            $rows = collect(preg_split('/\R/', trim($m[1])))->map(fn ($line) => trim($line))->filter()->values()
                ->map(function ($line) use ($font, $t) {
                    [$name, $about, $icon] = array_pad(array_map('trim', explode('|', $line, 3)), 3, '');
                    $icon = preg_match('/^[a-z]+$/', $icon) && is_file(public_path("brand/mail/{$icon}.png"))
                        ? '<td width="58" valign="top" style="width:58px;min-width:58px;padding:0 14px 0 0;"><img src="'.e(rtrim((string) config('app.url'), '/')."/brand/mail/{$icon}.png").'" width="44" height="44" alt="" style="display:block;width:44px;min-width:44px;max-width:44px;height:44px;border:0;"></td>'
                        : '';

                    return '<tr><td style="padding:0 0 10px;"><table role="presentation" width="100%" cellpadding="0" cellspacing="0"><tr><td style="'.$t['serviceRule'].'padding:'.$t['servicePad'].';"><table role="presentation" width="100%" cellpadding="0" cellspacing="0"><tr>'.$icon.'<td valign="middle">'
                        .'<div style="'.$font.'font-size:15px;font-weight:700;color:#162660;">'.$name.'</div>'
                        .($about !== '' ? '<div style="'.$font.'font-size:13px;line-height:1.55;color:#5b6489;margin-top:3px;">'.$about.'</div>' : '')
                        .'</td></tr></table></td></tr></table></td></tr>';
                })->implode('');

            return $rows === '' ? '' : "\n\n".'<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:4px 0 14px;">'.$rows.'</table>'."\n\n";
        }, $text);

        $text = preg_replace_callback('/<x-detalle>(.*?)<\/x-detalle>/s', function ($m) use ($font, $t) {
            $rows = collect(preg_split('/\R/', trim($m[1])))
                ->map(fn ($line) => array_map('trim', explode(':', $line, 2)))
                ->filter(fn ($p) => count($p) === 2 && $p[1] !== '')
                ->values()
                ->map(function ($p, $i) use ($font, $t) {
                    $big = mb_strtolower($p[0]) === 'importe';
                    $border = $i === 0 ? '' : 'border-top:1px solid #edf0f7;';

                    return '<tr><td style="padding:13px 0;'.$border.$font.'font-size:12px;font-weight:600;color:#6f7894;width:38%;">'.$p[0].'</td>'
                        .'<td style="padding:13px 0;'.$border.$font.'text-align:right;color:#162660;'
                        .($big ? 'font-family:'.$t['amountFont'].';font-size:24px;font-weight:700;letter-spacing:-0.3px;' : 'font-size:14px;font-weight:600;').'">'.$p[1].'</td></tr>';
                })->implode('');

            return $rows === '' ? '' : "\n\n".'<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:4px 0 24px;"><tr><td style="'.$t['detailBox'].($t['detailInner'] ?: 'padding:2px 4px;').'">'
                .'<table role="presentation" width="100%" cellpadding="0" cellspacing="0">'.$rows.'</table></td></tr></table>'."\n\n";
        }, $text);

        return preg_replace_callback('/<x-pasos>(.*?)<\/x-pasos>/s', function ($m) use ($font, $t) {
            $rows = collect(preg_split('/\R/', trim($m[1])))->map(fn ($line) => trim($line))->filter()->values()
                ->map(fn ($step, $i) => '<tr><td valign="top" style="padding:0 14px 14px 0;width:44px;"><table role="presentation" cellpadding="0" cellspacing="0"><tr><td align="center" width="30" height="30" style="width:30px;min-width:30px;height:30px;line-height:30px;border-radius:'.$t['stepRadius'].';background:'.$t['stepBg'].';'.$t['stepBorder'].'color:'.$t['stepFg'].';'.$font.'font-size:12px;font-weight:700;">'.($i + 1).'</td></tr></table></td>'
                    .'<td valign="top" style="padding:5px 0 14px;'.$font.'font-size:14px;line-height:1.55;color:#3b4460;">'.$step.'</td></tr>')
                ->implode('');

            return $rows === '' ? '' : "\n\n".'<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:4px 0 14px;">'.$rows.'</table>'."\n\n";
        }, $text);
    }

    private static function button(string $label, string $url): string
    {
        return "\n\n".'<table class="action" align="center" width="100%" cellpadding="0" cellspacing="0" role="presentation"><tr><td align="center"><table border="0" cellpadding="0" cellspacing="0" role="presentation"><tr><td>'
            .'<a href="'.e($url).'" class="button button-primary" target="_blank" rel="noopener">'.e($label).'</a>'
            .'</td></tr></table></td></tr></table>'."\n\n";
    }
}
