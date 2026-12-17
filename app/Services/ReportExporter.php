<?php

namespace App\Services;

use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\Response;

/**
 * Turns a report "document" into CSV, Excel (.xlsx) or PDF.
 *
 * Document shape:
 * [
 *   'title' => 'Course report', 'subtitle' => 'Demo School · Last 30 days',
 *   'orientation' => 'portrait' | 'landscape',
 *   'kpis' => [['label' => 'Students', 'value' => '34'], ...],
 *   'sections' => [[
 *       'title' => 'Lessons', 'header' => ['Lesson', 'Completed'], 'rows' => [['Intro', 12], ...],
 *       'bar' => 1,            // optional: column index drawn as a bar in the PDF (0–100)
 *       'align' => ['left', 'right'], 'note' => 'optional footnote',
 *   ], ...],
 *   'excel_sections' => [...],  // optional: used instead of 'sections' for Excel
 * ]
 */
class ReportExporter
{
    public const FORMATS = ['csv', 'xlsx', 'pdf'];

    public function download(array $document, string $format, string $basename, ?array $csv = null): Response
    {
        $basename = Str::slug($basename) ?: 'report';

        return match ($format) {
            'xlsx' => $this->xlsx($document, $basename . '.xlsx'),
            'pdf' => $this->pdf($document, $basename . '.pdf'),
            default => $this->csv($csv ?? $this->firstSection($document), $basename . '.csv'),
        };
    }

    /* ==================== CSV ==================== */

    /** @param array{0: array, 1: array} $table [header, rows] */
    public function csv(array $table, string $filename): Response
    {
        [$header, $rows] = $table;

        return response()->streamDownload(function () use ($header, $rows) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // UTF-8 BOM so Excel shows ₹/€ correctly
            fputcsv($out, $header);
            foreach ($rows as $row) {
                fputcsv($out, array_map(fn ($v) => self::safeText($v), $row));
            }
            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /* ==================== EXCEL ==================== */

    public function xlsx(array $document, string $filename): Response
    {
        $book = new Spreadsheet();
        $book->getProperties()->setTitle($document['title'] ?? 'Report')->setCreator(config('app.name'));
        $book->removeSheetByIndex(0);

        // Summary sheet: title, subtitle, KPIs.
        if (! empty($document['kpis']) || ! empty($document['subtitle'])) {
            $sheet = $book->createSheet();
            $sheet->setTitle('Summary');
            $sheet->setCellValue('A1', $document['title'] ?? 'Report');
            $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(14);
            $sheet->setCellValueExplicit('A2', (string) ($document['subtitle'] ?? ''), DataType::TYPE_STRING);
            $sheet->getStyle('A2')->getFont()->getColor()->setRGB('6B7280');
            $sheet->setCellValueExplicit('A3', 'Generated ' . \App\Support\Regional::format(now(), 'M j, Y g:i A'), DataType::TYPE_STRING);
            $sheet->getStyle('A3')->getFont()->getColor()->setRGB('6B7280');

            $r = 5;
            foreach ($document['kpis'] ?? [] as $kpi) {
                $sheet->setCellValueExplicit("A{$r}", (string) $kpi['label'], DataType::TYPE_STRING);
                $this->setCell($sheet, "B{$r}", $kpi['raw'] ?? $kpi['value']);
                $sheet->getStyle("A{$r}")->getFont()->setBold(true);
                $r++;
            }
            $sheet->getColumnDimension('A')->setWidth(32);
            $sheet->getColumnDimension('B')->setWidth(22);
        }

        $used = ['Summary' => true];
        // A report can give Excel a fuller table than the PDF (e.g. with e-mails and exact numbers).
        foreach ($document['excel_sections'] ?? $document['sections'] ?? [] as $section) {
            $sheet = $book->createSheet();
            $sheet->setTitle($this->sheetName($section['title'] ?? 'Data', $used));

            $cols = count($section['header']);
            foreach (array_values($section['header']) as $c => $label) {
                $sheet->setCellValueExplicit([$c + 1, 1], (string) $label, DataType::TYPE_STRING);
            }
            $last = Coordinate::stringFromColumnIndex(max(1, $cols));
            $sheet->getStyle("A1:{$last}1")->applyFromArray([
                'font' => ['bold' => true, 'color' => ['rgb' => '111827']],
                'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'F3F4F6']],
            ]);
            $sheet->freezePane('A2');

            foreach (array_values($section['rows']) as $i => $row) {
                foreach (array_values($row) as $c => $value) {
                    $this->setCell($sheet, [$c + 1, $i + 2], $value);
                }
            }

            for ($c = 1; $c <= $cols; $c++) {
                $sheet->getColumnDimension(Coordinate::stringFromColumnIndex($c))->setAutoSize(true);
            }
            if ($section['rows']) {
                $sheet->setAutoFilter("A1:{$last}" . (count($section['rows']) + 1));
            }
            if (! empty($section['note'])) {
                $noteRow = count($section['rows']) + 3;
                $sheet->setCellValueExplicit("A{$noteRow}", (string) $section['note'], DataType::TYPE_STRING);
                $sheet->getStyle("A{$noteRow}")->getFont()->setItalic(true)->getColor()->setRGB('6B7280');
                $sheet->getStyle("A{$noteRow}")->getAlignment()->setWrapText(false)->setHorizontal(Alignment::HORIZONTAL_LEFT);
            }
        }

        if ($book->getSheetCount() === 0) {
            $book->createSheet()->setTitle('Report');
        }
        $book->setActiveSheetIndex(0);

        $path = tempnam(sys_get_temp_dir(), 'xlsx');
        (new Xlsx($book))->save($path);
        $book->disconnectWorksheets();

        return response()->download($path, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ])->deleteFileAfterSend();
    }

    /** Numbers stay numbers; everything else is stored as plain text (never a formula). */
    private function setCell($sheet, $coordinate, $value): void
    {
        if ($value === null || $value === '') {
            return;
        }

        if (is_int($value) || is_float($value)) {
            $sheet->setCellValueExplicit($coordinate, $value, DataType::TYPE_NUMERIC);
            return;
        }

        $sheet->setCellValueExplicit($coordinate, (string) $value, DataType::TYPE_STRING);
    }

    private function sheetName(string $title, array &$used): string
    {
        $name = trim(str_replace(['\\', '/', '?', '*', '[', ']', ':'], ' ', $title)) ?: 'Data';
        $name = Str::limit($name, 28, '');
        $candidate = $name;
        $n = 2;
        while (isset($used[$candidate])) {
            $candidate = Str::limit($name, 25, '') . ' ' . $n++;
        }
        $used[$candidate] = true;

        return $candidate;
    }

    /* ==================== PDF ==================== */

    public function pdf(array $document, string $filename): Response
    {
        return Pdf::loadView('reports.pdf', [
            'doc' => $document,
            'organization' => auth()->user()?->organization,
        ])
            ->setPaper('a4', $document['orientation'] ?? 'portrait')
            ->setOption(['isFontSubsettingEnabled' => true])
            ->download($filename);
    }

    /* ==================== HELPERS ==================== */

    private function firstSection(array $document): array
    {
        $s = $document['sections'][0] ?? ['header' => [], 'rows' => []];

        return [$s['header'], $s['rows']];
    }

    /** Stop spreadsheet formula injection from names/titles in CSV. */
    public static function safeText($v)
    {
        return is_string($v) && preg_match('/^[=+\-@\t\r]/', $v) ? "'" . $v : $v;
    }

    public static function format(string $format): string
    {
        return in_array($format, self::FORMATS, true) ? $format : 'csv';
    }
}
