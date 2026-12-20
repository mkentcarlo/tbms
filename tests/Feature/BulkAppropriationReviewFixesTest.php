<?php

namespace Tests\Feature;

use App\Exports\AppropriationSheetExport;
use App\Models\Allotment;
use App\Services\AppropriationUpload;
use Illuminate\Http\UploadedFile;

class BulkAppropriationReviewFixesTest extends BulkAppropriationTestCase
{
    private function parsed(array $dataRows): array
    {
        return AppropriationUpload::parse(array_merge([['Year', 2026], [], AppropriationSheetExport::HEADER], $dataRows));
    }

    public function test_save_refuses_a_different_upload_than_the_one_reviewed()
    {
        $o = $this->makeExpenseClass('G', 'O', 'Supplies'); $this->makeAppropriation($o, 2026, 45000);
        $parsed = $this->parsed([[$o->id, 'G', 'O', 'Supplies', 50000]]);
        $parsed['token'] = 'tab-b-token';

        $this->actingAsAdmin()->withSession(['bulk_appropriation' => $parsed])
            ->post(route('bulk_appropriation.save'), ['token' => 'tab-a-token'])
            ->assertRedirect(route('bulk_appropriation.index'))
            ->assertSessionHas('error');
        $this->assertEquals(45000, $o->getAppropriation(2026));
    }

    public function test_review_form_carries_the_upload_token()
    {
        $o = $this->makeExpenseClass('G', 'O', 'Supplies'); $this->makeAppropriation($o, 2026, 45000);
        $parsed = $this->parsed([[$o->id, 'G', 'O', 'Supplies', 50000]]);
        $parsed['token'] = 'abc123token';
        $this->actingAsAdmin()->withSession(['bulk_appropriation' => $parsed])
            ->get(route('bulk_appropriation.review'))
            ->assertSee('name="token" value="abc123token"', false);
    }

    public function test_apply_skips_rows_changed_since_upload()
    {
        $edited = $this->makeExpenseClass('G', 'O', 'Supplies');  $this->makeAppropriation($edited, 2026, 45000);
        $added = $this->makeExpenseClass('G', 'O', 'Training');
        $fine = $this->makeExpenseClass('G', 'O', 'Travel');      $this->makeAppropriation($fine, 2026, 1000);
        $parsed = $this->parsed([
            [$edited->id, 'G', 'O', 'Supplies', 50000],
            [$added->id, 'G', 'O', 'Training', 20000],
            [$fine->id, 'G', 'O', 'Travel', 2000],
        ]);

        // someone else edits / adds in between
        Allotment::where(['office_id' => $edited->id, 'month' => 0])->update(['amount' => 60000]);
        $this->makeAppropriation($added, 2026, 7000);

        $res = AppropriationUpload::apply(2026, $parsed['targets'], AppropriationUpload::expectedFrom($parsed));

        $this->assertSame(['changed' => 1, 'new' => 0, 'skipped' => ['Supplies (O)', 'Training (O)']], $res);
        $this->assertEquals(60000, $edited->getAppropriation(2026));
        $this->assertEquals(7000, $added->getAppropriation(2026));
        $this->assertEquals(2000, $fine->getAppropriation(2026));
    }

    public function test_save_reports_skipped_rows()
    {
        $o = $this->makeExpenseClass('G', 'O', 'Supplies'); $this->makeAppropriation($o, 2026, 45000);
        $parsed = $this->parsed([[$o->id, 'G', 'O', 'Supplies', 50000]]);
        $parsed['token'] = 't';
        Allotment::where(['office_id' => $o->id, 'month' => 0])->update(['amount' => 60000]);

        $this->actingAsAdmin()->withSession(['bulk_appropriation' => $parsed])
            ->post(route('bulk_appropriation.save'), ['token' => 't'])
            ->assertRedirect(route('allotment.index'))
            ->assertSessionHas('message', fn ($m) => str_contains($m, 'Appropriations saved: 0 changed, 0 new.')
                && str_contains($m, 'Supplies (O)'));
    }

    public function test_xlsx_detected_as_zip_is_accepted_for_reading()
    {
        // e.g. some WPS / Google exports are detected as application/zip
        $path = tempnam(sys_get_temp_dir(), 'zip') . '.xlsx';
        $zip = new \ZipArchive();
        $zip->open($path, \ZipArchive::CREATE);
        $zip->addFromString('readme.txt', 'not really a workbook');
        $zip->close();

        $this->actingAsAdmin()->post(route('bulk_appropriation.upload'),
            ['sheet' => new UploadedFile($path, 'sheet.xlsx', null, null, true)])
            ->assertSessionDoesntHaveErrors('sheet')
            ->assertRedirect(route('bulk_appropriation.index'))
            ->assertSessionHas('error');
    }

    public function test_zip_without_xlsx_extension_is_rejected()
    {
        $path = tempnam(sys_get_temp_dir(), 'zip') . '.zip';
        $zip = new \ZipArchive();
        $zip->open($path, \ZipArchive::CREATE);
        $zip->addFromString('a.txt', 'x');
        $zip->close();

        $this->actingAsAdmin()->post(route('bulk_appropriation.upload'),
            ['sheet' => new UploadedFile($path, 'budget.zip', null, null, true)])
            ->assertSessionHasErrors('sheet');
    }
}
