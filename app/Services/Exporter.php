<?php

namespace App\Services;

use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\CarbonInterface;
use Illuminate\Support\Str;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Cell\StringCell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Writer;
use Symfony\Component\HttpFoundation\Response;

/** Turns columns (key => [label, type]) and rows into a CSV, Excel, PDF or print page. */
class Exporter
{
    public function download(string $format, string $title, array $columns, iterable $rows, array $totals = [], ?string $subtitle = null): Response
    {
        $rows = collect($rows);
        $name = Str::slug($title).'-'.now()->format('Y-m-d');
        $view = compact('title', 'subtitle', 'columns', 'rows', 'totals');

        return match ($format) {
            'xlsx' => $this->xlsx($name, $columns, $rows, $totals),
            'pdf' => Pdf::loadView('exports.table', $view)->setPaper('a4', count($columns) > 5 ? 'landscape' : 'portrait')->download("$name.pdf"),
            'print' => response()->view('exports.table', $view + ['print' => true]),
            default => $this->csv($name, $columns, $rows, $totals),
        };
    }

    private function cells(array $columns, array $row, bool $excel): array
    {
        return collect($columns)->map(function ($column, $key) use ($row, $excel) {
            $value = $row[$key] ?? null;
            if ($value instanceof CarbonInterface) {
                return $value->format('d-m-Y');
            }
            if (in_array($column[1] ?? '', ['money', 'number'], true)) {
                return $value === null ? '' : $value + 0;
            }
            $value = (string) $value;

            // A leading =, +, - or @ would run as a formula when a CSV is opened in a spreadsheet.
            return ! $excel && preg_match('/^[=+\-@\t\r]/', $value) ? "'".$value : $value;
        })->values()->all();
    }

    private function totalRow(array $columns, $rows, array $totals): ?array
    {
        if (! $totals || $rows->isEmpty()) {
            return null;
        }
        $row = collect($columns)->map(fn ($c, $key) => in_array($key, $totals, true) ? $rows->sum($key) : null)->all();
        $row[array_key_first($columns)] ??= 'Total';

        return $row;
    }

    private function csv(string $name, array $columns, $rows, array $totals): Response
    {
        return response()->streamDownload(function () use ($columns, $rows, $totals) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, array_column($columns, 0), escape: '');
            foreach ($rows as $row) {
                fputcsv($out, $this->cells($columns, $row, false), escape: '');
            }
            if ($total = $this->totalRow($columns, $rows, $totals)) {
                fputcsv($out, $this->cells($columns, $total, false), escape: '');
            }
            fclose($out);
        }, "$name.csv", ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function xlsx(string $name, array $columns, $rows, array $totals): Response
    {
        $path = tempnam(sys_get_temp_dir(), 'xlsx');
        $writer = new Writer;
        $writer->openToFile($path);
        $bold = (new Style)->withFontBold(true);
        $writer->addRow(Row::fromValuesWithStyle(array_column($columns, 0), $bold));
        foreach ($rows as $row) {
            // Text is written as typed strings, so a value that starts with "=" must not become a formula.
            $writer->addRow($this->textSafeRow($this->cells($columns, $row, true)));
        }
        if ($total = $this->totalRow($columns, $rows, $totals)) {
            $writer->addRow(Row::fromValuesWithStyle($this->cells($columns, $total, true), $bold));
        }
        $writer->close();

        return response()->download($path, "$name.xlsx")->deleteFileAfterSend();
    }

    private function textSafeRow(array $values): Row
    {
        return new Row(array_map(fn ($v) => is_string($v) ? new StringCell($v, null) : Cell::fromValue($v), $values));
    }
}
