<?php

namespace App\Http\Controllers\admin;

use App\Exports\AppropriationSheetExport;
use App\Http\Controllers\Controller;
use App\Imports\RawSheetImport;
use App\Services\AppropriationUpload;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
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

    public function upload(Request $request)
    {
        $request->validate(
            // Some spreadsheet apps save .xlsx files that are detected as plain zip files.
            ['sheet' => 'required|file|extensions:xlsx|mimes:xlsx,zip|max:5120'],
            [
                'sheet.extensions' => 'Please upload the Excel sheet (.xlsx) you downloaded from this page.',
                'sheet.mimes' => 'Please upload the Excel sheet (.xlsx) you downloaded from this page.',
            ]
        );

        try {
            $rows = Excel::toArray(new RawSheetImport, $request->file('sheet'))[0] ?? [];
        } catch (\Throwable $e) {
            report($e);
            return redirect()->route('bulk_appropriation.index')->with('error', 'The file could not be read. Please upload the .xlsx sheet you downloaded from this page.');
        }

        $result = AppropriationUpload::parse($rows);
        if ($result['error']) {
            return redirect()->route('bulk_appropriation.index')->with('error', $result['error']);
        }

        // Identifies this upload, so Save in an older tab cannot save a newer upload.
        $result['token'] = Str::random(32);
        session([self::SESSION_KEY => $result]);
        return redirect()->route('bulk_appropriation.review');
    }

    public function review()
    {
        $result = session(self::SESSION_KEY);
        if (!$result) {
            return redirect()->route('bulk_appropriation.index');
        }
        return view('dashboard.allotments.bulk_review', ['r' => $result]);
    }

    public function save(Request $request)
    {
        $result = session(self::SESSION_KEY);
        if (!$result || empty($result['targets'])) {
            return redirect()->route('bulk_appropriation.index')->with('error', 'Nothing to save. Please upload the sheet again.');
        }
        if (empty($result['token']) || !hash_equals($result['token'], (string) $request->input('token'))) {
            return redirect()->route('bulk_appropriation.index')
                ->with('error', 'A different sheet was uploaded after this one (maybe in another tab). Nothing was saved. Please upload the sheet again.');
        }

        session()->forget(self::SESSION_KEY);
        $counts = AppropriationUpload::apply((int) $result['year'], $result['targets'], AppropriationUpload::expectedFrom($result));

        $message = "Appropriations saved: {$counts['changed']} changed, {$counts['new']} new.";
        if ($counts['skipped']) {
            $message .= ' Not saved because they were changed by someone else after your upload: '
                . e(implode(', ', $counts['skipped'])) . '. Please download a new sheet to update them.';
        }

        return redirect()->route('allotment.index')->with('message', $message);
    }
}
