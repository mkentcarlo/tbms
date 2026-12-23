<?php

namespace App\Services;

use App\Models\Allotment;
use App\Models\Expense;
use App\Models\Office;
use App\Models\Transaction;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Adds allotments (or appropriations, month 0) for all expense classes of one office at once. */
class OfficeAllotments
{
    /** The biggest amount the database column holds. */
    private const MAX_AMOUNT = 99999999.99;

    /** @return list<array{id: int, name: string, appropriation: float, balance: float, this_month: float}> */
    public static function rows(int $categoryId, int $year, int $month): array
    {
        $classes = Office::where('office_category_id', $categoryId)->orderBy('id')->get(['id', 'name']);
        $totals = Allotment::where('year', $year)
            ->whereIn('office_id', $classes->pluck('id'))
            ->selectRaw('office_id, month, SUM(amount) as total')
            ->groupBy('office_id', 'month')
            ->get()
            ->groupBy('office_id');

        return $classes->map(function ($class) use ($totals, $month) {
            $months = $totals->get($class->id, collect());
            $appropriation = (float) $months->where('month', 0)->sum('total');
            $allotted = (float) $months->where('month', '<>', 0)->sum('total');
            return [
                'id' => $class->id,
                'name' => $class->name,
                'appropriation' => round($appropriation, 2),
                'balance' => round($appropriation - $allotted, 2),
                'this_month' => round((float) $months->where('month', $month)->sum('total'), 2),
            ];
        })->values()->all();
    }

    /**
     * Saves every filled-in amount, or nothing when one of them is wrong.
     *
     * @param  array<int|string, mixed>  $amounts  typed amounts by expense class id; blank and zero are skipped
     * @return int how many were saved
     */
    public static function save(int $categoryId, int $year, int $month, array $amounts, ?string $remarks): int
    {
        return DB::transaction(function () use ($categoryId, $year, $month, $amounts, $remarks) {
            // Lock the classes, so two people saving at once cannot both use the same balance.
            Office::where('office_category_id', $categoryId)->lockForUpdate()->pluck('id');
            $rows = array_column(self::rows($categoryId, $year, $month), null, 'id');

            $toSave = self::check($rows, $month, $amounts);
            foreach ($toSave as $classId => $amount) {
                self::add($classId, $year, $month, $amount, $remarks);
            }
            return count($toSave);
        });
    }

    /** @return array<int, float> */
    private static function check(array $rows, int $month, array $amounts): array
    {
        $toSave = [];
        $errors = [];
        foreach ($amounts as $classId => $typed) {
            $typed = is_scalar($typed) ? str_replace([',', ' '], '', (string) $typed) : '';
            if ($typed === '') {
                continue;
            }
            if (!isset($rows[$classId])) {
                $errors['amounts'] = 'Some expense classes do not belong to the selected office. Select the office again.';
                continue;
            }
            $row = $rows[$classId];
            if (!preg_match('/^-?(\d{1,13}(\.\d*)?|\.\d+)$/', $typed)) {
                $errors["amounts.$classId"] = "{$row['name']}: enter a number, such as 25000 or 25,000.50.";
                continue;
            }
            $amount = round((float) $typed, 2);
            if ($amount == 0) {
                continue;
            }
            if (abs($amount) > self::MAX_AMOUNT) {
                $errors["amounts.$classId"] = "{$row['name']}: the biggest amount allowed is " . number_format(self::MAX_AMOUNT, 2) . '.';
                continue;
            }
            // Appropriations have no limit, and a negative amount is a correction.
            if ($month !== 0 && $amount > 0 && $amount - $row['balance'] > 0.005) {
                $errors["amounts.$classId"] = "{$row['name']}: " . number_format($amount, 2)
                    . ' is more than the balance left (' . number_format($row['balance'], 2) . ').';
                continue;
            }
            $toSave[(int) $classId] = $amount;
        }

        if (!$errors && !$toSave) {
            $errors['amounts'] = 'Enter an amount for at least one expense class.';
        }
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }
        return $toSave;
    }

    private static function add(int $classId, int $year, int $month, float $amount, ?string $remarks): void
    {
        $allotment = new Allotment();
        $allotment->year = $year;
        $allotment->month = $month;
        $allotment->office_id = $classId;
        $allotment->amount = $amount;
        $allotment->remarks = $remarks;
        $allotment->save();

        $transaction = new Transaction();
        $transaction->reference_id = $allotment->id;
        $transaction->type = 'allotment';
        $transaction->recepient = $classId;
        $transaction->amount = $amount;
        $transaction->ending_balance = $allotment->monthly_allocation($classId, $month, $year) - Expense::get_total_expenses($classId, null, $year);
        $transaction->remarks = $remarks;
        $transaction->transaction_date = $allotment->created_at;
        $transaction->allotment_total_quarter = 0;
        $transaction->expense_total = 0;
        $transaction->allotment_available = 0;
        $transaction->save();

        Transaction::recalculateEndingBalances($classId, $year);
    }
}
