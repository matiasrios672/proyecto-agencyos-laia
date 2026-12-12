<?php

namespace App\Services;

use App\Exports\Dataset;
use App\Models\User;
use App\Support\Brand;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\CarbonInterface;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Cell\BooleanCell;
use OpenSpout\Common\Entity\Cell\DateTimeCell;
use OpenSpout\Common\Entity\Cell\EmptyCell;
use OpenSpout\Common\Entity\Cell\NumericCell;
use OpenSpout\Common\Entity\Cell\StringCell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Color;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Options;
use OpenSpout\Writer\XLSX\Writer;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Arma el Excel y el PDF de un Dataset con las columnas elegidas. */
class ExportService
{
    public const MAX_ROWS = 10000;

    public const MAX_PDF_ROWS = 1500;

    /**
     * Filas ya resueltas (valores crudos) en el orden de las columnas pedidas.
     *
     * @param  list<string>  $keys
     * @return array{rows: list<list<mixed>>, truncated: bool}
     */
    public function rows(Dataset $dataset, User $user, array $keys, array $filters, int $limit): array
    {
        $models = $dataset->query($user, $filters)->with($dataset->with())->limit($limit + 1)->get();
        $truncated = $models->count() > $limit;

        return [
            'rows' => $models->take($limit)->map(fn ($m) => $dataset->row($m, $keys, $user))->all(),
            'truncated' => $truncated,
        ];
    }

    /** @param list<string> $keys @param list<list<mixed>> $rows */
    public function xlsx(Dataset $dataset, User $user, array $keys, array $rows, string $filename): StreamedResponse
    {
        $defs = $dataset->columnsFor($user);

        return response()->streamDownload(function () use ($defs, $keys, $rows, $dataset) {
            $options = new Options;
            foreach ($keys as $i => $k) {
                $options->setColumnWidth(max(14, min(48, mb_strlen($defs[$k]['label']) + 6)), $i + 1);
            }
            $writer = new Writer($options);
            $writer->openToFile('php://output');

            $head = (new Style)->withFontBold(true)->withFontColor(Color::WHITE)->withBackgroundColor('162660');
            $writer->addRow(new Row(array_map(fn ($k) => new StringCell($defs[$k]['label'], $head), $keys)));

            foreach ($rows as $row) {
                $writer->addRow(new Row(array_map(fn ($v) => self::cell($v), $row)));
            }
            $writer->close();
        }, $filename, ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }

    /** @param list<string> $keys @param list<list<mixed>> $rows */
    public function pdf(Dataset $dataset, User $user, array $keys, array $rows, array $summary, bool $truncated, string $filename)
    {
        $defs = $dataset->columnsFor($user);

        return Pdf::loadView('pdf.export', [
            'company' => Brand::company(),
            'title' => $dataset->label(),
            'columns' => array_map(fn ($k) => ['label' => $defs[$k]['label'], 'money' => (bool) ($defs[$k]['money'] ?? false)], $keys),
            'rows' => array_map(fn (array $row) => array_map(fn ($v) => self::display($v), $row), $rows),
            'summary' => $summary,
            'by' => $user->name,
            'at' => now()->format('d/m/Y H:i'),
            'total' => count($rows),
            'truncated' => $truncated,
            'limit' => self::MAX_PDF_ROWS,
        ])->setPaper('a4', count($keys) > 6 ? 'landscape' : 'portrait')->download($filename);
    }

    /**
     * Siempre una celda tipada. Los textos van como texto (nunca como fórmula): una celda con «=…» que venga de un
     * dato cargado por alguien no se ejecuta al abrir el archivo (inyección de fórmulas).
     */
    private static function cell(mixed $v): Cell
    {
        return match (true) {
            $v === null || $v === '' => new EmptyCell(null),
            $v instanceof CarbonInterface => new DateTimeCell($v->toDateTimeImmutable()),
            is_bool($v) => new StringCell($v ? 'Sí' : 'No'),
            is_int($v) || is_float($v) => new NumericCell($v),
            default => new StringCell((string) $v),
        };
    }

    public static function display(mixed $v): string
    {
        return match (true) {
            $v === null => '',
            is_bool($v) => $v ? 'Sí' : 'No',
            $v instanceof CarbonInterface => $v->format($v->format('H:i') === '00:00' ? 'd/m/Y' : 'd/m/Y H:i'),
            is_float($v) => number_format($v, 2, ',', '.'),
            default => (string) $v,
        };
    }

    public static function filename(Dataset $dataset, string $ext): string
    {
        return 'laia-'.$dataset->key().'-'.now()->format('Y-m-d').'.'.$ext;
    }
}
