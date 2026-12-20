<?php

namespace App\Http\Controllers\admin;

use App\Exports\AppropriationSheetExport;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Facades\Excel;

class BulkAppropriationController extends Controller
{
    public const SESSION_KEY = 'bulk_appropriation';

    public function index()
    {
        session()->forget(self::SESSION_KEY);
        return view('dashboard.allotments.bulk', ['maxYear' => (int) date('Y') + 1]);
    }

    public function download(Request $request)
    {
        $data = $request->validate(['year' => 'required|integer|between:2021,' . ((int) date('Y') + 1)]);
        $year = (int) $data['year'];
        return Excel::download(new AppropriationSheetExport($year), "appropriations-$year.xlsx");
    }
}
