<?php

namespace Tests\Feature;

use App\Exports\AppropriationSheetExport;

class BulkAppropriationDownloadTest extends BulkAppropriationTestCase
{
    public function test_sheet_is_a_tree_in_report_order()
    {
        // Created out of name order on purpose: the sheet follows creation order like the Reports page.
        $travel = $this->makeExpenseClass('General Public Services', "Mayor's Office", 'Travel', 'MOOE');
        $salaries = $this->makeExpenseClass('General Public Services', "Mayor's Office", 'Salaries', 'Personal Services');
        $supplies = $this->makeExpenseClass('General Public Services', "Mayor's Office", 'Supplies', 'MOOE');
        $equipment = $this->makeExpenseClass('Economic Services', 'Agriculture', 'Equipment', 'Capital Outlay');
        $this->makeAppropriation($salaries, 2026, 1000);
        $this->makeAppropriation($supplies, 2026, 60);
        $this->makeAppropriation($supplies, 2026, 40);   // AB + supplemental: shown as one total
        $this->makeAppropriation($supplies, 2025, 999);  // other year ignored

        $rows = (new AppropriationSheetExport(2026))->array();

        $this->assertSame(['Year', 2026], $rows[0]);
        $this->assertSame(['ID', 'Office / Expense Class', 'Appropriation'], $rows[2]);
        $this->assertEquals([
            [null, 'General Public Services', '=SUBTOTAL(9,C5:C10)'],
            [null, "Mayor's Office", '=SUBTOTAL(9,C6:C10)'],
            [null, 'Personal Services', '=SUBTOTAL(9,C7:C7)'],
            [$salaries->id, 'Salaries', 1000.0],
            [null, 'MOOE', '=SUBTOTAL(9,C9:C10)'],
            [$travel->id, 'Travel', null],
            [$supplies->id, 'Supplies', 100.0],
            [null, 'Economic Services', '=SUBTOTAL(9,C12:C14)'],
            [null, 'Agriculture', '=SUBTOTAL(9,C13:C14)'],
            [null, 'Capital Outlay', '=SUBTOTAL(9,C14:C14)'],
            [$equipment->id, 'Equipment', null],
        ], array_slice($rows, 3));
    }

    public function test_untagged_and_unknown_tags_come_after_the_three_types()
    {
        $other = $this->makeExpenseClass('G', 'O', 'Misc', '');
        $fund = $this->makeExpenseClass('G', 'O', 'Aid', 'Financial Assistance');
        $ps = $this->makeExpenseClass('G', 'O', 'Salaries', 'Personal Services');

        $labels = array_column(array_slice((new AppropriationSheetExport(2026))->array(), 3), 1);

        $this->assertSame(['G', 'O', 'Personal Services', 'Salaries', 'Financial Assistance', 'Aid', 'Other', 'Misc'], $labels);
    }

    public function test_classes_outside_a_group_keep_their_office_name()
    {
        $this->makeExpenseClass('G', 'O', 'Salaries', 'Personal Services');
        $group = \App\Models\OfficeCategory::where('name', 'G')->first();
        $direct = \App\Models\Office::forceCreate(['office_category_id' => $group->id, 'name' => 'Under Group', 'description' => 'MOOE']);
        $loose = \App\Models\Office::forceCreate(['office_category_id' => 0, 'name' => 'Loose', 'description' => 'MOOE']);

        $rows = array_slice((new AppropriationSheetExport(2026))->array(), 3);
        $tail = array_column(array_slice($rows, array_search('No Office Group', array_column($rows, 1))), 1);

        $this->assertSame(['No Office Group', 'G', 'MOOE', 'Under Group', 'No Office', 'MOOE', 'Loose'], $tail);
        $this->assertEquals([$loose->id, 'Loose', null], end($rows));
    }

    public function test_only_class_amounts_can_be_edited_in_the_file()
    {
        $a = $this->makeExpenseClass('G', 'O', 'Salaries', 'Personal Services');
        $path = tempnam(sys_get_temp_dir(), 'appr') . '.xlsx';
        file_put_contents($path, \Maatwebsite\Excel\Facades\Excel::raw(new AppropriationSheetExport(2026), \Maatwebsite\Excel\Excel::XLSX));
        $sheet = \PhpOffice\PhpSpreadsheet\IOFactory::load($path)->getActiveSheet();
        $unprotected = \PhpOffice\PhpSpreadsheet\Style\Protection::PROTECTION_UNPROTECTED;

        $this->assertTrue($sheet->getProtection()->getSheet());
        $this->assertSame($unprotected, $sheet->getStyle('C7')->getProtection()->getLocked());     // Salaries amount
        $this->assertNotSame($unprotected, $sheet->getStyle('C4')->getProtection()->getLocked());  // group total
        $this->assertNotSame($unprotected, $sheet->getStyle('A7')->getProtection()->getLocked());  // ID
        $this->assertEquals($a->id, $sheet->getCell('A7')->getValue());
    }

    public function test_heading_totals_add_up_in_the_downloaded_file()
    {
        $a = $this->makeExpenseClass('G', 'O', 'Salaries', 'Personal Services'); $this->makeAppropriation($a, 2026, 1000);
        $b = $this->makeExpenseClass('G', 'O', 'Supplies', 'MOOE');             $this->makeAppropriation($b, 2026, 250.5);
        $c = $this->makeExpenseClass('G', 'O2', 'Fuel', 'MOOE');                $this->makeAppropriation($c, 2026, 9.5);

        $path = tempnam(sys_get_temp_dir(), 'appr') . '.xlsx';
        file_put_contents($path, \Maatwebsite\Excel\Facades\Excel::raw(new AppropriationSheetExport(2026), \Maatwebsite\Excel\Excel::XLSX));
        $values = array_column(\Maatwebsite\Excel\Facades\Excel::toArray(new \App\Imports\RawSheetImport(), $path)[0], 2, 1);

        $this->assertEquals(1260.0, $values['G']);
        $this->assertEquals(1250.5, $values['O']);
        $this->assertEquals(9.5, $values['O2']);
    }

    public function test_download_returns_xlsx_named_by_year()
    {
        $this->actingAsAdmin()->get(route('bulk_appropriation.download', ['year' => 2026]))
            ->assertOk()
            ->assertDownload('appropriations-2026.xlsx');
    }

    public function test_download_rejects_bad_year()
    {
        $this->actingAsAdmin()->get(route('bulk_appropriation.download', ['year' => 'abc']))
            ->assertSessionHasErrors('year');
    }

    public function test_allotments_page_links_to_bulk_page()
    {
        $this->actingAsAdmin()->get(route('allotment.index'))->assertSee(route('bulk_appropriation.index'));
    }
}
