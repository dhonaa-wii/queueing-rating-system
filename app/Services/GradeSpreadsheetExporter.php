<?php

namespace App\Services;

use App\Models\PresentationCategory;
use Illuminate\Support\Collection;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * Excel (.xlsx) export of the Generated Grades table (user-directed
 * 2026-09-13) — the exact rows GradeReportService::generate() returns for the
 * page, including its filters, so the file always matches what the admin is
 * looking at. $filterLabel is printed above the table as a record of which
 * filters produced it.
 */
class GradeSpreadsheetExporter
{
    /**
     * $paymentTypes (category_payment_types, empty when the category doesn't
     * require payment) — each is its own column, labelled with the type's
     * own name. $columns are the optional columns the admin picked in the
     * export modal (GradeReportService::optionalExportColumns() keys); null
     * means all of them. Tech Pitch always exports Registered Title and
     * Presenter; Standard always exports Name, Section and Track.
     */
    public function build(PresentationCategory $category, Collection $rows, ?string $filterLabel = null, ?Collection $paymentTypes = null, ?array $columns = null): Spreadsheet
    {
        $paymentTypes ??= collect();
        $category->loadMissing('presentationMode');
        $isTechPitch = $category->presentationMode?->code === 'TECH_PITCH';
        $optional = GradeReportService::optionalExportColumns($paymentTypes, $isTechPitch);
        $columns ??= array_keys($optional);

        // [header, value(row), horizontal alignment, two-decimal number]
        $definitions = $isTechPitch
            ? [
                ['Registered Title', fn ($r) => $r['project_title'] ?? '', null, false],
                ['Presenter', fn ($r) => $r['name'], null, false],
            ]
            : [
                ['Name', fn ($r) => $r['name'], null, false],
                ['Section', fn ($r) => $r['section'] ?? '', null, false],
                ['Track', fn ($r) => $r['track_name'] ?? '', null, false],
            ];

        foreach ($columns as $key) {
            $definitions[] = match (true) {
                $key === 'group' => ['Group', fn ($r) => $r['group_reference'], null, false],
                $key === 'individual_avg' => ['Individual Grade Avg.', fn ($r) => $r['individual_avg'], Alignment::HORIZONTAL_RIGHT, true],
                $key === 'presenter_grade' => ['Presenter Grade', fn ($r) => $r['presenter_grade'], Alignment::HORIZONTAL_RIGHT, true],
                $key === 'group_grade' => [$isTechPitch ? 'Pitch Grade' : 'Group Grade', fn ($r) => $r['group_grade'], Alignment::HORIZONTAL_RIGHT, true],
                $key === 'total' => ['Total', fn ($r) => $r['total'], Alignment::HORIZONTAL_RIGHT, true],
                $key === 'remarks' => ['Remarks', fn ($r) => $r['outcome'] ?? '', null, false],
                $key === 'attempt' => ['Attempt', fn ($r) => $r['attempt_number'], Alignment::HORIZONTAL_CENTER, false],
                default => [
                    $optional[$key],
                    fn ($r) => ($r['payment'][(int) substr($key, 4)] ?? false) ? 'Paid' : 'Unpaid',
                    Alignment::HORIZONTAL_CENTER,
                    false,
                ],
            };
        }

        $headers = array_column($definitions, 0);

        $spreadsheet = new Spreadsheet();
        $spreadsheet->getProperties()->setTitle("{$category->name} — Generated Grades");

        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Grades');

        $lastColumn = Coordinate::stringFromColumnIndex(count($headers));

        $sheet->setCellValue('A1', $category->name);
        $sheet->setCellValue('A2', implode(' · ', array_filter([
            $category->academicYear->name ?? null,
            $category->semester->name ?? null,
            $category->college->name ?? null,
        ])));
        $sheet->setCellValue('A3', (string) $filterLabel);
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(14);
        $sheet->getStyle('A2:A3')->getFont()->setSize(10)->getColor()->setRGB('6B6560');

        $headerRow = 5;
        $sheet->fromArray($headers, null, "A{$headerRow}");
        $sheet->getStyle("A{$headerRow}:{$lastColumn}{$headerRow}")->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'C1712E']],
            'alignment' => ['vertical' => Alignment::VERTICAL_CENTER],
        ]);
        $sheet->getRowDimension($headerRow)->setRowHeight(20);

        $row = $headerRow;
        foreach ($rows as $data) {
            $row++;
            $sheet->fromArray(array_map(fn ($definition) => $definition[1]($data), $definitions), null, "A{$row}", true);
        }

        if ($row > $headerRow) {
            $firstData = $headerRow + 1;

            foreach ($definitions as $index => [, , $alignment, $numeric]) {
                $letter = Coordinate::stringFromColumnIndex($index + 1);
                $range = "{$letter}{$firstData}:{$letter}{$row}";

                if ($numeric) {
                    $sheet->getStyle($range)->getNumberFormat()->setFormatCode(NumberFormat::FORMAT_NUMBER_00);
                }
                if ($alignment) {
                    $sheet->getStyle($range)->getAlignment()->setHorizontal($alignment);
                }
            }

            $sheet->getStyle("A{$headerRow}:{$lastColumn}{$row}")->getBorders()->getAllBorders()
                ->setBorderStyle(Border::BORDER_THIN)->getColor()->setRGB('E8E1D9');
        }

        // Same footer as the PDF exports: the timestamp on the left, and under
        // it the ARPQRS line centered — below the table and on every printed
        // page.
        $generated = 'Generated ' . now()->format('M j, Y g:i A');
        $footerText = GradePdfExporter::footerText($category);
        $stampRow = max($row, $headerRow) + 2;
        $markRow = $stampRow + 1;
        $sheet->setCellValue("A{$stampRow}", $generated);
        $sheet->mergeCells("A{$markRow}:{$lastColumn}{$markRow}");
        $sheet->setCellValue("A{$markRow}", $footerText);
        $sheet->getStyle("A{$markRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        $sheet->getStyle("A{$stampRow}:{$lastColumn}{$markRow}")->getFont()->setSize(9)->getColor()->setRGB('9A948E');
        $sheet->getHeaderFooter()->setOddFooter(
            '&L&8' . str_replace('&', '&&', $generated) . "\n" . '&C&8' . "\n" . str_replace('&', '&&', $footerText)
        );

        $sheet->setAutoFilter("A{$headerRow}:{$lastColumn}" . max($row, $headerRow));
        $sheet->freezePane('A' . ($headerRow + 1));

        foreach (range(1, count($headers)) as $index) {
            $sheet->getColumnDimension(Coordinate::stringFromColumnIndex($index))->setAutoSize(true);
        }

        return $spreadsheet;
    }

    public function writer(Spreadsheet $spreadsheet): Xlsx
    {
        return new Xlsx($spreadsheet);
    }
}
