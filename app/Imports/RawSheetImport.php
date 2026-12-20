<?php

namespace App\Imports;

use Maatwebsite\Excel\Concerns\ToArray;
use Maatwebsite\Excel\Concerns\WithCalculatedFormulas;

/** Reads a sheet as plain rows (formulas calculated); used with Excel::toArray(). */
class RawSheetImport implements ToArray, WithCalculatedFormulas
{
    public function array(array $array)
    {
    }
}
