<?php

namespace App\Services;

use App\Exports\AppropriationSheetExport;
use App\Models\Allotment;
use App\Models\Office;
use App\Models\Transaction;
use Illuminate\Support\Facades\DB;

/**
 * Turns an uploaded appropriation sheet into a review summary, and saves the approved amounts.
 */
class AppropriationUpload
{
    public static function parse(array $rows): array
    {
        $result = [
            'year' => null, 'error' => null, 'rows_read' => 0,
            'changed' => [], 'new' => [], 'unchanged' => 0, 'problems' => [], 'targets' => [],
        ];

        $year = self::wholeNumber($rows[0][1] ?? null);
        if ($year === null || $year < 2000 || $year > 2100) {
            $result['error'] = 'This does not look like the appropriation sheet: the year in cell B1 is missing or not a year. Please download a new sheet and try again.';
            return $result;
        }
        $result['year'] = $year;

        // The amount column is found by its header, so sheets from the older flat layout (amount in E) still work.
        $amountColumn = array_search('Appropriation', array_map(fn ($h) => trim((string) $h), $rows[AppropriationSheetExport::FIRST_DATA_ROW - 2] ?? []), true);
        if ($amountColumn === false) {
            $amountColumn = count(AppropriationSheetExport::HEADER) - 1;
        }

        $dataRows = [];
        foreach (array_slice($rows, AppropriationSheetExport::FIRST_DATA_ROW - 1) as $i => $row) {
            $rawId = $row[0] ?? null;
            if ($rawId === null || trim((string) $rawId) === '') {
                continue;
            }
            $dataRows[$i + AppropriationSheetExport::FIRST_DATA_ROW] = $row;
        }
        $result['rows_read'] = count($dataRows);

        $ids = array_filter(array_map(fn ($row) => self::wholeNumber($row[0]), $dataRows));
        $offices = Office::with('category.parent')->whereIn('id', $ids)->get()->keyBy('id');
        $totals = Allotment::where('year', $year)->where('month', 0)->whereIn('office_id', $ids)
            ->groupBy('office_id')->selectRaw('office_id, SUM(amount) as total')->pluck('total', 'office_id');

        $seen = [];
        foreach ($dataRows as $rowNumber => $row) {
            $problem = function (string $message) use (&$result, $rowNumber) {
                $result['problems'][] = ['row' => $rowNumber, 'message' => $message];
            };
            $id = self::wholeNumber($row[0]);

            if ($id === null || !$offices->has($id)) {
                $problem('No expense class with ID ' . trim((string) $row[0]));
                continue;
            }
            if (isset($seen[$id])) {
                $problem("ID $id appears more than once (first on row {$seen[$id]})");
                continue;
            }
            $seen[$id] = $rowNumber;

            $raw = $row[$amountColumn] ?? null;
            if ($raw === null || trim((string) $raw) === '') {
                $result['unchanged']++;
                continue;
            }
            $clean = is_string($raw) ? str_replace([',', ' ', '₱'], '', $raw) : $raw;
            if (!is_numeric($clean)) {
                $problem('"' . trim((string) $raw) . '" is not a number');
                continue;
            }
            $to = round((float) $clean, 2);
            if ($to < 0) {
                $problem('Amount cannot be negative');
                continue;
            }

            $from = isset($totals[$id]) ? round((float) $totals[$id], 2) : null;
            if ($from !== null && abs($from - $to) < 0.005) {
                $result['unchanged']++;
                continue;
            }

            $office = $offices[$id];
            $entry = [
                'office_id' => $id,
                'label' => $office->getDescription(),
                'from' => $from,
                'to' => $to,
            ];
            $result[$from === null ? 'new' : 'changed'][] = $entry;
            $result['targets'][$id] = $to;
        }

        return $result;
    }

    public const REMARK = 'Bulk appropriation upload';

    /**
     * What each changed/new row looked like when it was reviewed: office_id => ['from' => ?float, 'label' => string].
     */
    public static function expectedFrom(array $parsed): array
    {
        $expected = [];
        foreach (array_merge($parsed['changed'], $parsed['new']) as $entry) {
            $expected[$entry['office_id']] = ['from' => $entry['from'], 'label' => $entry['label']];
        }
        return $expected;
    }

    /**
     * Set each expense class's appropriation (month 0) for the year to the target amount: a single record is
     * updated, none gets a new record, and several (annual budget + supplemental) get a new record for the difference.
     * With $expected, a row whose appropriation changed since it was reviewed is skipped, not overwritten.
     *
     * @param  array<int, float>  $targets  office_id => amount
     * @param  array<int, array{from: ?float, label: string}>|null  $expected  from expectedFrom()
     * @return array{changed: int, new: int, skipped: string[]}
     */
    public static function apply(int $year, array $targets, ?array $expected = null): array
    {
        $counts = ['changed' => 0, 'new' => 0, 'skipped' => []];

        DB::transaction(function () use ($year, $targets, $expected, &$counts) {
            foreach ($targets as $officeId => $amount) {
                $rows = Allotment::with('transaction')->where('office_id', $officeId)
                    ->where('year', $year)->where('month', 0)->orderBy('id')->lockForUpdate()->get();

                if ($expected !== null && isset($expected[$officeId])) {
                    $from = $expected[$officeId]['from'];
                    $now = $rows->isEmpty() ? null : round((float) $rows->sum('amount'), 2);
                    $same = $from === null ? $now === null : ($now !== null && abs($now - $from) < 0.005);
                    if (!$same) {
                        $counts['skipped'][] = $expected[$officeId]['label'];
                        continue;
                    }
                }

                if ($rows->count() === 1) {
                    $keep = $rows->first();
                    $keep->amount = $amount;
                    $keep->save();
                    if ($keep->transaction) {
                        $keep->transaction->amount = $amount;
                        $keep->transaction->save();
                    }
                    $counts['changed']++;
                    continue;
                }

                if ($rows->count() > 1) {
                    // Annual budget + supplemental records: keep them all and record only the difference.
                    $difference = round($amount - (float) $rows->sum('amount'), 2);
                    if (abs($difference) < 0.005) {
                        continue;
                    }
                    $counts['changed']++;
                    // Adjust the difference record from an earlier upload rather than adding another one.
                    $earlier = $rows->last(fn ($row) => $row->remarks === self::REMARK);
                    if (!$earlier) {
                        self::addRow($year, $officeId, $difference);
                        continue;
                    }
                    $earlier->amount = round((float) $earlier->amount + $difference, 2);
                    if (abs($earlier->amount) < 0.005 && $rows->count() > 2) {
                        // Back to the annual budget + supplemental records alone.
                        optional($earlier->transaction)->delete();
                        $earlier->delete();
                        continue;
                    }
                    $earlier->save();
                    if ($earlier->transaction) {
                        $earlier->transaction->amount = $earlier->amount;
                        $earlier->transaction->save();
                    }
                    continue;
                }

                self::addRow($year, $officeId, $amount);
                $counts['new']++;
            }
        });

        foreach (array_keys($targets) as $officeId) {
            Transaction::recalculateEndingBalances($officeId, $year);
        }

        return $counts;
    }

    private static function addRow(int $year, int $officeId, float $amount): void
    {
        $allotment = new Allotment();
        $allotment->year = $year;
        $allotment->month = 0;
        $allotment->office_id = $officeId;
        $allotment->amount = $amount;
        $allotment->remarks = self::REMARK;
        $allotment->save();

        $transaction = new Transaction();
        $transaction->reference_id = $allotment->id;
        $transaction->type = 'allotment';
        $transaction->recepient = $officeId;
        $transaction->amount = $amount;
        $transaction->ending_balance = 0;
        $transaction->remarks = self::REMARK;
        $transaction->transaction_date = $allotment->created_at;
        $transaction->allotment_total_quarter = 0;
        $transaction->expense_total = 0;
        $transaction->allotment_available = 0;
        $transaction->save();
    }

    private static function wholeNumber($value): ?int
    {
        if (is_int($value)) {
            return $value;
        }
        if (is_float($value) || (is_string($value) && is_numeric(trim($value)))) {
            $f = (float) $value;
            return floor($f) == $f ? (int) $f : null;
        }
        return null;
    }
}
