<?php

namespace Tests\Feature;

use App\Exports\AppropriationSheetExport;
use App\Services\AppropriationUpload;
use Illuminate\Http\UploadedFile;
use Maatwebsite\Excel\Excel as ExcelFormat;
use Maatwebsite\Excel\Facades\Excel;

class BulkAppropriationUploadTest extends BulkAppropriationTestCase
{
    private function sheet(array $dataRows, $year = 2026): array
    {
        return array_merge([['Year', $year], [], AppropriationSheetExport::HEADER], $dataRows);
    }

    private function exportAsUpload(int $year): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'appr') . '.xlsx';
        file_put_contents($path, Excel::raw(new AppropriationSheetExport($year), ExcelFormat::XLSX));
        return new UploadedFile($path, "appropriations-$year.xlsx", null, null, true);
    }

    public function test_classifies_rows()
    {
        $chg = $this->makeExpenseClass('G', 'O', 'Supplies');  $this->makeAppropriation($chg, 2026, 45000);
        $new = $this->makeExpenseClass('G', 'O', 'Training');
        $same = $this->makeExpenseClass('G', 'O', 'Travel');   $this->makeAppropriation($same, 2026, 100000);
        $blank = $this->makeExpenseClass('G', 'O', 'Fuel');    $this->makeAppropriation($blank, 2026, 5000);
        $zero = $this->makeExpenseClass('G', 'O', 'Repairs');  $this->makeAppropriation($zero, 2026, 7000);

        $r = AppropriationUpload::parse($this->sheet([
            [$chg->id, 'Supplies', '50,000.00'],
            [$new->id, 'Training', 20000],
            [$same->id, 'Travel', 100000],
            [$blank->id, 'Fuel', null],
            [$zero->id, 'Repairs', 0],
            [999999, 'Ghost', 10],
            [$same->id, 'Travel', 1],
            [$chg->id, 'Supplies', 'abc'],
            [null, 'notes', null, null, null],
            [$new->id + 1000, 'X', -5],
        ]));

        $this->assertSame(2026, $r['year']);
        $this->assertNull($r['error']);
        $this->assertSame(9, $r['rows_read']);
        $this->assertEquals([
            ['office_id' => $chg->id, 'label' => 'G > O > Supplies', 'from' => 45000.0, 'to' => 50000.0],
            ['office_id' => $zero->id, 'label' => 'G > O > Repairs', 'from' => 7000.0, 'to' => 0.0],
        ], $r['changed']);
        $this->assertEquals([['office_id' => $new->id, 'label' => 'G > O > Training', 'from' => null, 'to' => 20000.0]], $r['new']);
        $this->assertSame(2, $r['unchanged']);
        $this->assertSame([9, 10, 11, 13], array_column($r['problems'], 'row'));
        $this->assertStringContainsString('more than once', $r['problems'][2]['message']);
        $this->assertSame([$chg->id => 50000.0, $new->id => 20000.0, $zero->id => 0.0], $r['targets']);
    }

    public function test_rejects_missing_or_bad_year()
    {
        $this->assertNotNull(AppropriationUpload::parse([['Year', 'next'], [], []])['error']);
        $this->assertNotNull(AppropriationUpload::parse([['Year', null]])['error']);
        $this->assertNotNull(AppropriationUpload::parse([])['error']);
        $this->assertSame(2026, AppropriationUpload::parse([['Year', '2026']])['year']);
    }

    public function test_float_noise_is_no_change()
    {
        $o = $this->makeExpenseClass('G', 'O', 'Supplies'); $this->makeAppropriation($o, 2026, 45000);
        $r = AppropriationUpload::parse($this->sheet([[$o->id, 'Supplies', 45000.000000001]]));
        $this->assertSame(1, $r['unchanged']);
        $this->assertSame([], $r['targets']);
    }

    public function test_round_trip_unchanged_sheet_has_no_changes()
    {
        $o = $this->makeExpenseClass('G', 'O', 'Supplies'); $this->makeAppropriation($o, 2026, 45000);
        $this->makeExpenseClass('G', 'O', 'Training');

        $this->actingAsAdmin()->post(route('bulk_appropriation.upload'), ['sheet' => $this->exportAsUpload(2026)])
            ->assertRedirect(route('bulk_appropriation.review'));
        $this->assertSame([], session('bulk_appropriation')['targets']);
        $this->assertSame(2, session('bulk_appropriation')['unchanged']);
        $this->get(route('bulk_appropriation.review'))
            ->assertOk()
            ->assertSee('2 no change')
            ->assertSee('id="save-changes" disabled', false);
    }

    public function test_review_lists_changes()
    {
        $o = $this->makeExpenseClass('G', 'O', 'Supplies'); $this->makeAppropriation($o, 2026, 45000);
        $this->actingAsAdmin()->withSession(['bulk_appropriation' => AppropriationUpload::parse(
            $this->sheet([[$o->id, 'Supplies', 50000], [5555, 'X', 1]]))])
            ->get(route('bulk_appropriation.review'))
            ->assertOk()
            ->assertSee('G > O > Supplies')
            ->assertSee('45,000.00')
            ->assertSee('50,000.00')
            ->assertSee('Row 5');
    }

    public function test_upload_rejects_non_xlsx()
    {
        $this->actingAsAdmin()->post(route('bulk_appropriation.upload'),
            ['sheet' => UploadedFile::fake()->create('budget.pdf', 10, 'application/pdf')])
            ->assertSessionHasErrors('sheet');
    }

    public function test_file_level_error_returns_to_bulk_page()
    {
        $path = tempnam(sys_get_temp_dir(), 'appr') . '.xlsx';
        file_put_contents($path, Excel::raw(new class implements \Maatwebsite\Excel\Concerns\FromArray {
            public function array(): array { return [['Year', ''], [], ['ID']]; }
        }, ExcelFormat::XLSX));

        $this->actingAsAdmin()->post(route('bulk_appropriation.upload'),
            ['sheet' => new UploadedFile($path, 'sheet.xlsx', null, null, true)])
            ->assertRedirect(route('bulk_appropriation.index'))
            ->assertSessionHas('error');
        $this->assertNull(session('bulk_appropriation'));
    }

    public function test_review_without_upload_redirects()
    {
        $this->actingAsAdmin()->get(route('bulk_appropriation.review'))->assertRedirect(route('bulk_appropriation.index'));
    }

    public function test_sheet_downloaded_before_the_tree_layout_still_uploads()
    {
        $o = $this->makeExpenseClass('G', 'O', 'Supplies'); $this->makeAppropriation($o, 2026, 45000);
        $r = AppropriationUpload::parse([
            ['Year', 2026], [], ['ID', 'Office Group', 'Office', 'Expense Class', 'Appropriation'],
            [$o->id, 'G', 'O', 'Supplies', 50000],
        ]);
        $this->assertSame([$o->id => 50000.0], $r['targets']);
    }

    public function test_tree_sheet_round_trip_reads_only_class_rows()
    {
        $a = $this->makeExpenseClass('G', 'O', 'Salaries', 'Personal Services'); $this->makeAppropriation($a, 2026, 1000);
        $this->makeExpenseClass('G', 'O', 'Supplies', 'MOOE');

        $this->actingAsAdmin()->post(route('bulk_appropriation.upload'), ['sheet' => $this->exportAsUpload(2026)])
            ->assertRedirect(route('bulk_appropriation.review'));
        $pending = session('bulk_appropriation');
        $this->assertSame(2, $pending['rows_read']);
        $this->assertSame([], $pending['problems']);
        $this->assertSame([], $pending['targets']);
    }

    public function test_review_labels_tell_apart_same_office_names_in_different_groups()
    {
        $a = $this->makeExpenseClass('General Public Services', "Mayor's Office", 'Salaries');
        $b = $this->makeExpenseClass('Special Education Fund', "Mayor's Office", 'Salaries');
        $loose = \App\Models\Office::forceCreate(['office_category_id' => 0, 'name' => 'Loose', 'description' => '']);

        $r = AppropriationUpload::parse($this->sheet([[$a->id, 'Salaries', 1], [$b->id, 'Salaries', 2], [$loose->id, 'Loose', 3]]));

        $this->assertSame([
            "General Public Services > Mayor's Office > Salaries",
            "Special Education Fund > Mayor's Office > Salaries",
            'No Office Group > No Office > Loose',
        ], array_column($r['new'], 'label'));
    }
}
