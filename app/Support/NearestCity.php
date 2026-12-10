<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;

/**
 * Ciudad más cercana a unas coordenadas, con una lista local (sin mandar la ubicación a ningún servicio externo).
 * Datos: GeoNames (https://www.geonames.org), licencia CC BY 4.0. Argentina: localidades de 500+ habitantes;
 * resto del mundo: ciudades de 15.000+. Columnas de resources/data/cities.tsv: lat, lng, ciudad, provincia, país.
 */
class NearestCity
{
    /** Más lejos que esto no se nombra una ciudad: sería inventar. */
    private const MAX_KM = 80;

    /** @return array{name: string, region: string, country: string}|null */
    public static function find(float $lat, float $lng): ?array
    {
        $key = sprintf('geo.city.%.2f,%.2f', $lat, $lng);
        // Se cachea [] cuando no hay nada cerca, para no volver a recorrer la lista.
        $found = Cache::rememberForever($key, fn () => self::search($lat, $lng));

        return $found ?: null;
    }

    private static function search(float $lat, float $lng): array
    {
        $file = fopen(resource_path('data/cities.tsv'), 'r');
        $cos = cos(deg2rad($lat));
        // Distancia equirectangular al cuadrado, en grados: de sobra para comparar a escala de ciudades.
        $best = (self::MAX_KM / 111.2) ** 2;
        $found = [];

        while (($line = fgets($file)) !== false) {
            [$la, $ln, $name, $region, $country] = explode("\t", rtrim($line, "\r\n"));
            $dx = abs((float) $ln - $lng);
            $d = ((float) $la - $lat) ** 2 + (min($dx, 360 - $dx) * $cos) ** 2;
            if ($d < $best) {
                $best = $d;
                $found = ['name' => $name, 'region' => $region, 'country' => $country];
            }
        }
        fclose($file);

        return $found;
    }
}
