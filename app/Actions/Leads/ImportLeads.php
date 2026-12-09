<?php

namespace App\Actions\Leads;

use App\Models\Lead;
use App\Models\User;
use App\Support\Phone;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Carga leads desde un CSV (nombre, rubro, ciudad o provincia, email, teléfono), sin duplicar los que ya están. */
class ImportLeads
{
    private const COLUMNS = [
        'name' => ['nombre', 'name', 'empresa', 'negocio', 'razon social', 'cliente'],
        'industry' => ['rubro', 'categoria', 'industria', 'actividad', 'sector'],
        'location' => ['ubicacion', 'ciudad', 'localidad', 'zona', 'lugar', 'ciudad/provincia', 'location', 'city'],
        'province' => ['provincia', 'estado', 'region', 'province', 'pais', 'country'],
        'email' => ['email', 'e-mail', 'mail', 'correo', 'correo electronico'],
        'phone' => ['telefono', 'tel', 'celular', 'whatsapp', 'phone', 'movil'],
    ];

    /** @return array{imported: int, duplicated: int, skipped: int, skipped_rows: array<int>, updated: int} */
    public function handle(string $contents, User $actor): array
    {
        $rows = $this->parse($contents);
        $header = array_shift($rows) ?? [];
        $map = $this->map($header);

        if (! isset($map['name']) || (! isset($map['email']) && ! isset($map['phone']))) {
            throw ValidationException::withMessages(['file' => 'La primera fila tiene que tener los títulos: nombre, rubro, email, telefono.']);
        }

        $max = (int) config('leads.max_import_rows');
        if (count($rows) > $max) {
            throw ValidationException::withMessages(['file' => "El archivo tiene más de {$max} filas. Dividilo en partes."]);
        }

        // Ya cargados (y los que pidieron la baja, aunque se hayan borrado: no se vuelven a sumar).
        $known = Lead::withTrashed()->where(fn ($q) => $q->whereNull('deleted_at')->orWhereNotNull('unsubscribed_at'))->get(['email', 'whatsapp']);
        $emails = $known->pluck('email')->filter()->flip()->all();
        $phones = $known->pluck('whatsapp')->filter()->flip()->all();
        $result = ['imported' => 0, 'duplicated' => 0, 'skipped' => 0, 'skipped_rows' => [], 'updated' => 0];

        DB::transaction(function () use ($rows, $map, $actor, &$emails, &$phones, &$result) {
            foreach ($rows as $i => $row) {
                $get = fn (string $field) => trim((string) (isset($map[$field]) ? ($row[$map[$field]] ?? '') : ''));

                $name = Lead::clean($get('name'));
                $email = mb_strtolower($get('email'));
                $email = filter_var($email, FILTER_VALIDATE_EMAIL) && mb_strlen($email) <= 190 ? $email : '';
                $phone = mb_substr($get('phone'), 0, 40);
                $wa = Phone::whatsapp($phone);

                if ($name === null || ($email === '' && preg_replace('/\D+/', '', $phone) === '')) {
                    $result['skipped']++;
                    if (count($result['skipped_rows']) < 10) {
                        $result['skipped_rows'][] = $i + 2; // número de fila como se ve en la planilla
                    }

                    continue;
                }

                $place = collect([$get('location'), $get('province')])->filter()->unique(fn ($p) => mb_strtolower($p))->implode(', ');

                if (($email !== '' && isset($emails[$email])) || ($wa !== null && isset($phones[$wa]))) {
                    $result['duplicated']++;

                    // Ya existía: si no tenía ubicación y el archivo la trae, se la completa.
                    if ($place !== '') {
                        $existing = Lead::query()->whereNull('location')
                            ->where(fn ($q) => $q->when($email !== '', fn ($w) => $w->where('email', $email))->when($wa !== null, fn ($w) => $w->orWhere('whatsapp', $wa)))
                            ->first();
                        if ($existing) {
                            $existing->update(['location' => mb_substr($place, 0, 160)]);
                            $result['updated']++;
                        }
                    }

                    continue;
                }

                Lead::create([
                    'name' => mb_substr($name, 0, 160),
                    'industry' => mb_substr($get('industry'), 0, 120),
                    'location' => mb_substr($place, 0, 160),
                    'email' => $email,
                    'phone' => $phone ?: null,
                    'created_by' => $actor->id,
                ]);
                $result['imported']++;

                if ($email !== '') {
                    $emails[$email] = true;
                }
                if ($wa !== null) {
                    $phones[$wa] = true;
                }
            }
        });

        return $result;
    }

    /** Acepta coma, punto y coma o tabulación, y los archivos de Excel que no vienen en UTF-8. */
    private function parse(string $contents): array
    {
        $contents = preg_replace('/^\xEF\xBB\xBF/', '', $contents);
        if (! mb_check_encoding($contents, 'UTF-8')) {
            $contents = mb_convert_encoding($contents, 'UTF-8', 'Windows-1252');
        }

        $first = strtok($contents, "\r\n") ?: '';
        $delimiter = collect([',', ';', "\t"])->sortByDesc(fn ($d) => substr_count($first, $d))->first();

        $stream = fopen('php://temp', 'r+');
        fwrite($stream, $contents);
        rewind($stream);

        $rows = [];
        while (($row = fgetcsv($stream, 0, $delimiter, '"', '')) !== false) {
            if (collect($row)->filter(fn ($v) => trim((string) $v) !== '')->isNotEmpty()) {
                $rows[] = $row;
            }
        }
        fclose($stream);

        return $rows;
    }

    /** @return array<string, int> campo => número de columna */
    private function map(array $header): array
    {
        $map = [];
        foreach ($header as $index => $title) {
            $title = trim(mb_strtolower(Str::ascii((string) $title)));
            foreach (self::COLUMNS as $field => $names) {
                if (! isset($map[$field]) && in_array($title, $names, true)) {
                    $map[$field] = $index;
                }
            }
        }

        return $map;
    }
}
