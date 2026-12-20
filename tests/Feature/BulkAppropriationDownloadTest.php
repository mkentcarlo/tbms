<?php

namespace Tests\Feature;

use App\Exports\AppropriationSheetExport;

class BulkAppropriationDownloadTest extends BulkAppropriationTestCase
{
    public function test_sheet_lists_every_expense_class_with_current_appropriation()
    {
        $a = $this->makeExpenseClass('Health Services', 'Office of the Treasurer', 'Travelling Expenses');
        $b = $this->makeExpenseClass('Health Services', 'Office of the Treasurer', 'Training Expenses');
        $this->makeAppropriation($a, 2026, 60000);
        $this->makeAppropriation($a, 2026, 40000);
        $this->makeAppropriation($a, 2025, 999);

        $rows = (new AppropriationSheetExport(2026))->array();

        $this->assertSame(['Year', 2026], $rows[0]);
        $this->assertSame(['ID', 'Office Group', 'Office', 'Expense Class', 'Appropriation'], $rows[2]);
        $this->assertEquals([$b->id, 'Health Services', 'Office of the Treasurer', 'Training Expenses', null], $rows[3]);
        $this->assertEquals([$a->id, 'Health Services', 'Office of the Treasurer', 'Travelling Expenses', 100000.0], $rows[4]);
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
