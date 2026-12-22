<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Office extends Model
{
    use HasFactory;

    protected $table = 'offices';

    /**
     * Get the User that owns the Notes.
     */
    public function category()
    {
        return $this->belongsTo('App\Models\OfficeCategory', 'office_category_id');
    }

    public function getAppropriation($year)
    {
        return Allotment::where('year', $year)->where('month', '0')->where('office_id', $this->id)->sum('amount');
    }

    public function getAllotmentTotal($start ='', $end='')
    {
        return Transaction::with('reference')->where('type', 'allotment')
                ->whereHas('reference', function($q){
                    $q->where('month', '<>', 0);
                })
                ->where('recepient', $this->id)
                ->where('transaction_date', '>=', $start)
                ->where('transaction_date', '<=', $end)
                ->sum('amount');
    }

    public function getAllotmentTotalByYear($year)
    {
        return Transaction::with('reference')->where('type', 'allotment')
                ->whereHas('reference', function($q) use($year){
                    $q->where('month', '<>', 0);
                    $q->where('year', $year);
                })
                ->where('recepient', $this->id)
                ->sum('amount');
    }

    public function getExpensesTotal($start ='', $end='')
    {
        return Transaction::where('type', 'expense')
                ->where('recepient', $this->id)
                ->where('transaction_date', '>=', $start)
                ->where('transaction_date', '<=', $end)
                ->sum('amount');
    }

    /**
     * Get the User that owns the Notes.
     */
    public function getExpenseClassesByDescription($category_id)
    {
        return $this->where('description', $this->description)->where('office_category_id', $category_id)->get();
    }

    /**
     * Group, office and class names. Classes that are not under a group > office pair get
     * 'No Office Group' (and 'No Office' when their office is missing) instead of an error.
     *
     * @return array{0: string, 1: string, 2: string}
     */
    public function pathNames(): array
    {
        $category = $this->category;
        if ($category && $category->parent_id && $category->parent) {
            return [$category->parent->name, $category->name, $this->name];
        }
        return ['No Office Group', $category ? $category->name : 'No Office', $this->name];
    }

    public function getDescription(){
        return implode(' > ', $this->pathNames());
    }

}


