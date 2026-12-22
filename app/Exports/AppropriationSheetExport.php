<?php

namespace App\Exports;

use App\Models\Allotment;
use App\Models\Office;
use App\Models\OfficeCategory;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithColumnFormatting;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\Protection;

/**
 * Sheet for bulk appropriation entry, laid out as a tree in the same order as the Reports page:
 * Office Group > Office > type (Personal Services / MOOE / Capital Outlay) > Expense Class.
 * Only expense class rows carry an ID and an editable amount (their appropriation = allotments with month 0);
 * heading rows show live SUBTOTALs of the rows below them.
 */
class AppropriationSheetExport implements FromArray, WithColumnFormatting, WithColumnWidths, WithEvents
{
    public const HEADER = ['ID', 'Office / Expense Class', 'Appropriation'];
    public const FIRST_DATA_ROW = 4;
    public const TYPE_ORDER = ['Personal Services', 'MOOE', 'Capital Outlay'];

    /** @var array<int, int> sheet row => tree level (0 group, 1 office, 2 type, 3 expense class) */
    private array $levels = [];

    public function __construct(private int $year)
    {
    }

    public function array(): array
    {
        $totals = Allotment::where('year', $this->year)->where('month', 0)
            ->groupBy('office_id')->selectRaw('office_id, SUM(amount) as total')
            ->pluck('total', 'office_id');

        $tree = $this->tree();
        $rows = [];
        $this->levels = [];
        $add = function (int $level, ?int $id, string $label, $amount) use (&$rows) {
            $rows[] = [$id, $label, $amount];
            $this->levels[self::FIRST_DATA_ROW + count($rows) - 1] = $level;
            return count($rows) - 1;
        };
        // A heading's total covers every row after it up to the end of its block; SUBTOTAL skips nested SUBTOTALs.
        $close = function (int $index) use (&$rows) {
            $first = self::FIRST_DATA_ROW + $index + 1;
            $last = self::FIRST_DATA_ROW + count($rows) - 1;
            $rows[$index][2] = "=SUBTOTAL(9,C{$first}:C{$last})";
        };

        foreach ($tree as $group) {
            $g = $add(0, null, $group['name'], null);
            foreach ($group['offices'] as $office) {
                $o = $add(1, null, $office['name'], null);
                foreach ($office['types'] as $type => $classes) {
                    $t = $add(2, null, $type, null);
                    foreach ($classes as $class) {
                        $add(3, $class->id, $class->name, isset($totals[$class->id]) ? round((float) $totals[$class->id], 2) : null);
                    }
                    $close($t);
                }
                $close($o);
            }
            $close($g);
        }

        return array_merge([
            ['Year', $this->year],
            ['Type amounts only in the yellow Appropriation cells (the rest is locked). Leave an amount blank to keep it as it is.'],
            self::HEADER,
        ], $rows);
    }

    /**
     * Groups and offices in creation order (as on the Reports page); classes grouped by type.
     *
     * @return array<int, array{name: string, offices: array<int, array{name: string, types: array<string, Office[]>}>}>
     */
    private function tree(): array
    {
        $categories = OfficeCategory::orderBy('id')->get();
        $groups = $categories->where('parent_id', 0);
        $officeIds = $categories->whereIn('parent_id', $groups->pluck('id'))->pluck('id')->all();
        $classes = Office::orderBy('id')->get()->groupBy('office_category_id');

        $tree = [];
        foreach ($groups as $group) {
            $offices = [];
            foreach ($categories->where('parent_id', $group->id) as $office) {
                if (isset($classes[$office->id])) {
                    $offices[] = ['name' => $office->name, 'types' => $this->byType($classes[$office->id])];
                }
            }
            if ($offices) {
                $tree[] = ['name' => $group->name, 'offices' => $offices];
            }
        }

        // Expense classes not under a group > office pair still need to be editable.
        $loose = Office::orderBy('id')->whereNotIn('office_category_id', $officeIds)->get();
        if ($loose->isNotEmpty()) {
            $offices = [];
            foreach ($loose->groupBy(fn ($class) => $categories->firstWhere('id', $class->office_category_id)->name ?? 'No Office') as $name => $classes) {
                $offices[] = ['name' => (string) $name, 'types' => $this->byType($classes)];
            }
            // Real office names first (creation order), 'No Office' last.
            usort($offices, fn ($a, $b) => ($a['name'] === 'No Office') <=> ($b['name'] === 'No Office'));
            $tree[] = ['name' => 'No Office Group', 'offices' => $offices];
        }

        return $tree;
    }

    /** @return array<string, Office[]> type label => classes, in TYPE_ORDER, then other tags A–Z, then 'Other' */
    private function byType($classes): array
    {
        $byType = [];
        foreach ($classes as $class) {
            $tag = trim((string) $class->description);
            $byType[$tag === '' ? 'Other' : $tag][] = $class;
        }
        uksort($byType, function ($a, $b) {
            $rank = fn ($t) => ($i = array_search($t, self::TYPE_ORDER, true)) !== false ? $i : ($t === 'Other' ? 99 : 50);
            return [$rank($a), $a] <=> [$rank($b), $b];
        });
        return $byType;
    }

    public function columnFormats(): array
    {
        return ['C' => '#,##0.00'];
    }

    public function columnWidths(): array
    {
        return ['A' => 8, 'B' => 60, 'C' => 20];
    }

    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $event) {
                $sheet = $event->sheet->getDelegate();
                $sheet->getStyle('A1:B1')->getFont()->setBold(true);
                $sheet->getStyle('A2')->getFont()->setItalic(true);
                $sheet->getStyle('A3:C3')->getFont()->setBold(true);
                $sheet->getStyle('A3:C3')->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('DBEAFE');
                $sheet->freezePane('A' . self::FIRST_DATA_ROW);

                // Only the class amounts can be typed into; headings, totals, IDs and names are locked.
                // (Review > Unprotect Sheet in Excel lifts this; there is no password.)
                $sheet->getProtection()->setSheet(true);
                $sheet->getProtection()->setFormatColumns(false);
                $sheet->getProtection()->setFormatRows(false);

                foreach ($this->levels as $row => $level) {
                    $sheet->getStyle("B$row")->getAlignment()->setIndent($level * 2);
                    if ($level < 3) {
                        $sheet->getStyle("B$row:C$row")->getFont()->setBold(true);
                        if ($level === 0) {
                            $sheet->getStyle("A$row:C$row")->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('E5E7EB');
                        }
                    } else {
                        $sheet->getStyle("A$row")->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('F3F4F6');
                        $sheet->getStyle("C$row")->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('FEF9C3');
                        $sheet->getStyle("C$row")->getProtection()->setLocked(Protection::PROTECTION_UNPROTECTED);
                    }
                }
            },
        ];
    }
}
