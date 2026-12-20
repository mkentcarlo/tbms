<?php

namespace App\Exports;

use App\Models\Allotment;
use App\Models\Office;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithColumnFormatting;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Style\Fill;

/**
 * Sheet for bulk appropriation entry: one row per expense class with its
 * current appropriation (allotments with month 0) for the given year.
 */
class AppropriationSheetExport implements FromArray, WithColumnFormatting, WithEvents, ShouldAutoSize
{
    public const HEADER = ['ID', 'Office Group', 'Office', 'Expense Class', 'Appropriation'];
    public const FIRST_DATA_ROW = 4;

    public function __construct(private int $year)
    {
    }

    public function array(): array
    {
        $totals = Allotment::where('year', $this->year)->where('month', 0)
            ->groupBy('office_id')->selectRaw('office_id, SUM(amount) as total')
            ->pluck('total', 'office_id');

        $rows = Office::with('category.parent')->get()->map(fn (Office $o) => [
            $o->id,
            (string) optional(optional($o->category)->parent)->name,
            (string) optional($o->category)->name,
            $o->name,
            isset($totals[$o->id]) ? round((float) $totals[$o->id], 2) : null,
        ])->sort(fn ($a, $b) => [$a[1], $a[2], $a[3], $a[0]] <=> [$b[1], $b[2], $b[3], $b[0]])->values()->all();

        return array_merge([['Year', $this->year], ['Do not change the Year or the ID column. Leave an amount blank to keep it as it is.'], self::HEADER], $rows);
    }

    public function columnFormats(): array
    {
        return ['E' => '#,##0.00'];
    }

    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $event) {
                $sheet = $event->sheet->getDelegate();
                $last = max($sheet->getHighestRow(), self::FIRST_DATA_ROW);
                $sheet->getStyle('A1:B1')->getFont()->setBold(true);
                $sheet->getStyle('A2')->getFont()->setItalic(true);
                $sheet->getStyle('A3:E3')->getFont()->setBold(true);
                $sheet->getStyle('A3:E3')->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('DBEAFE');
                $sheet->getStyle('A' . self::FIRST_DATA_ROW . ':A' . $last)->getFill()
                    ->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('E5E7EB');
                $sheet->freezePane('A' . self::FIRST_DATA_ROW);
            },
        ];
    }
}
