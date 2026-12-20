<?php

namespace Tests\Feature;

use App\Exports\AppropriationSheetExport;
use App\Models\Allotment;
use App\Models\Transaction;
use App\Services\AppropriationUpload;

class BulkAppropriationSaveTest extends BulkAppropriationTestCase
{
    public function test_apply_replaces_creates_and_merges()
    {
        $one = $this->makeExpenseClass('G', 'O', 'Supplies');  $this->makeAppropriation($one, 2026, 45000);
        $two = $this->makeExpenseClass('G', 'O', 'Travel');    $this->makeAppropriation($two, 2026, 30000); $this->makeAppropriation($two, 2026, 20000);
        $new = $this->makeExpenseClass('G', 'O', 'Training');
        $monthly = Allotment::forceCreate(['office_id' => $one->id, 'year' => 2026, 'month' => 3, 'amount' => 1000]);
        $otherYear = $this->makeAppropriation($one, 2025, 777);

        $res = AppropriationUpload::apply(2026, [$one->id => 50000.0, $two->id => 0.0, $new->id => 20000.0]);

        $this->assertSame(['changed' => 2, 'new' => 1, 'skipped' => []], $res);
        $this->assertEquals(50000, $one->getAppropriation(2026));
        $this->assertEquals(50000, Allotment::where(['office_id' => $one->id, 'year' => 2026, 'month' => 0])->sole()->transaction->amount);
        $this->assertSame(1, Allotment::where(['office_id' => $two->id, 'year' => 2026, 'month' => 0])->count());
        $this->assertEquals(0, $two->getAppropriation(2026));
        $this->assertSame(1, Transaction::where('type', 'allotment')
            ->whereIn('reference_id', Allotment::where('office_id', $two->id)->pluck('id'))->count());
        $created = Allotment::where(['office_id' => $new->id, 'month' => 0])->sole();
        $this->assertSame('Bulk appropriation upload', $created->remarks);
        $this->assertEquals(20000, $created->transaction->amount);
        $this->assertEquals(1000, $monthly->fresh()->amount);
        $this->assertEquals(777, $otherYear->fresh()->amount);
    }

    public function test_apply_handles_appropriation_without_transaction()
    {
        $o = $this->makeExpenseClass('G', 'O', 'Supplies'); $this->makeAppropriation($o, 2026, 45000, withTransaction: false);
        AppropriationUpload::apply(2026, [$o->id => 50000.0]);
        $this->assertEquals(50000, $o->getAppropriation(2026));
    }

    public function test_review_enables_save_when_there_are_changes()
    {
        $o = $this->makeExpenseClass('G', 'O', 'Supplies'); $this->makeAppropriation($o, 2026, 45000);
        $parsed = AppropriationUpload::parse([['Year', 2026], [], AppropriationSheetExport::HEADER, [$o->id, 'G', 'O', 'Supplies', 50000]]);
        $this->actingAsAdmin()->withSession(['bulk_appropriation' => $parsed])
            ->get(route('bulk_appropriation.review'))
            ->assertSee('id="save-changes"', false)
            ->assertDontSee('id="save-changes" disabled', false);
    }

    public function test_save_applies_pending_upload_and_clears_session()
    {
        $o = $this->makeExpenseClass('G', 'O', 'Supplies'); $this->makeAppropriation($o, 2026, 45000);
        $parsed = AppropriationUpload::parse([['Year', 2026], [], AppropriationSheetExport::HEADER, [$o->id, 'G', 'O', 'Supplies', 50000]]);
        $parsed['token'] = 'upload-token';

        $this->actingAsAdmin()->withSession(['bulk_appropriation' => $parsed])
            ->post(route('bulk_appropriation.save'), ['token' => 'upload-token'])
            ->assertRedirect(route('allotment.index'))
            ->assertSessionHas('message', 'Appropriations saved: 1 changed, 0 new.')
            ->assertSessionMissing('bulk_appropriation');
        $this->assertEquals(50000, $o->getAppropriation(2026));
    }

    public function test_save_without_pending_upload_writes_nothing()
    {
        $this->actingAsAdmin()->post(route('bulk_appropriation.save'))
            ->assertRedirect(route('bulk_appropriation.index'))
            ->assertSessionHas('error');
        $this->assertSame(0, Allotment::count());
    }
}
