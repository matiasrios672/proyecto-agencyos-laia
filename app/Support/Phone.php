<?php

namespace App\Support;

/** Convierte un teléfono escrito a mano en el número que entiende wa.me (por defecto, celulares de Argentina). */
class Phone
{
    public static function whatsapp(?string $phone): ?string
    {
        $raw = trim((string) $phone);
        $digits = preg_replace('/\D+/', '', $raw);
        if ($digits === '') {
            return null;
        }

        $international = str_starts_with($raw, '+') || str_starts_with($digits, '00');
        $digits = preg_replace('/^00/', '', $digits);

        if (str_starts_with($digits, '54') && strlen($digits) >= 12) {
            $digits = substr($digits, 2);
            $digits = str_starts_with($digits, '9') ? substr($digits, 1) : $digits;

            return self::argentine($digits);
        }

        if ($international) {
            return strlen($digits) >= 8 && strlen($digits) <= 15 ? $digits : null; // otro país: se respeta
        }

        return self::argentine($digits);
    }

    /** Número local: sin el 0 de larga distancia ni el 15 de celular; quedan 10 dígitos (área + número). */
    private static function argentine(string $digits): ?string
    {
        $digits = ltrim($digits, '0');

        if (strlen($digits) === 12) {
            foreach (str_starts_with($digits, '11') ? [2] : [3, 4] as $at) {
                if (substr($digits, $at, 2) === '15') {
                    $digits = substr($digits, 0, $at).substr($digits, $at + 2);
                    break;
                }
            }
        }

        return strlen($digits) === 10 ? '549'.$digits : null;
    }
}
