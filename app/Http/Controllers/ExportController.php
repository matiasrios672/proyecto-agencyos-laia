<?php

namespace App\Http\Controllers;

use App\Exports\Dataset;
use App\Exports\Registry;
use App\Services\ExportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Exportar a Excel o PDF eligiendo las columnas. Cada conjunto (clientes, leads, cobros…) define sus columnas y su permiso;
 * solo se puede pedir lo que la persona puede ver, y cada descarga queda en la auditoría.
 */
class ExportController extends Controller
{
    /** Columnas disponibles para el selector del navegador. */
    public function columns(Request $request, string $dataset): JsonResponse
    {
        $d = $this->dataset($request, $dataset);

        return response()->json([
            'label' => $d->label(),
            'columns' => $d->catalogFor($request->user()),
            'pdf_limit' => ExportService::MAX_PDF_ROWS,
        ])->header('Cache-Control', 'no-store, private');
    }

    public function download(Request $request, ExportService $service, string $dataset)
    {
        $d = $this->dataset($request, $dataset);
        $user = $request->user();
        $allowed = array_keys($d->columnsFor($user));

        $data = $request->validate([
            'formato' => ['required', Rule::in(['xlsx', 'pdf'])],
            'columnas' => ['required', 'array', 'min:1', 'max:40'],
            'columnas.*' => ['string', Rule::in($allowed)],   // lo que no puede ver, no se puede pedir
        ] + $d->filterRules());

        // Se respeta el orden del catálogo, sin repetidos.
        $keys = array_values(array_intersect($allowed, $data['columnas']));
        $filters = array_intersect_key($data, $d->filterRules());
        $pdf = $data['formato'] === 'pdf';

        $result = $service->rows($d, $user, $keys, $filters, $pdf ? ExportService::MAX_PDF_ROWS : ExportService::MAX_ROWS);

        activity('exports')->causedBy($user)
            ->withProperties(['dataset' => $d->key(), 'format' => $data['formato'], 'columns' => $keys, 'filters' => array_filter($filters), 'rows' => count($result['rows']), 'ip' => $request->ip()])
            ->log("Exportó {$d->label()} a ".strtoupper($data['formato']));

        $filename = ExportService::filename($d, $data['formato']);

        if ($pdf) {
            $summary = collect($filters)->filter(fn ($v) => $v !== null && $v !== '')->map(fn ($v, $k) => ucfirst($k).': '.$v)->values()->all();

            return $service->pdf($d, $user, $keys, $result['rows'], $summary, $result['truncated'], $filename);
        }

        return $service->xlsx($d, $user, $keys, $result['rows'], $filename);
    }

    private function dataset(Request $request, string $key): Dataset
    {
        $dataset = Registry::find($key);
        abort_if($dataset === null, 404);
        abort_unless($dataset->allows($request->user()), 403);

        return $dataset;
    }
}
