<?php

namespace Tests\Feature;

use App\Exports\AppropriationSheetExport;
use App\Models\Allotment;
use App\Models\Transaction;
use App\Services\AppropriationUpload;

class BulkAppropriationSaveTest extends BulkAppropriationTestCase
{
    public function test_apply_replaces_creates_and_adjusts()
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
        // Two records (AB + supplemental): both kept, the difference is added as its own record.
        $this->assertSame(3, Allotment::where(['office_id' => $two->id, 'year' => 2026, 'month' => 0])->count());
        $this->assertEquals(0, $two->getAppropriation(2026));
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
        $parsed = AppropriationUpload::parse([['Year', 2026], [], AppropriationSheetExport::HEADER, [$o->id, 'Supplies', 50000]]);
        $this->actingAsAdmin()->withSession(['bulk_appropriation' => $parsed])
            ->get(route('bulk_appropriation.review'))
            ->assertSee('id="save-changes"', false)
            ->assertDontSee('id="save-changes" disabled', false);
    }

    public function test_save_applies_pending_upload_and_clears_session()
    {
        $o = $this->makeExpenseClass('G', 'O', 'Supplies'); $this->makeAppropriation($o, 2026, 45000);
        $parsed = AppropriationUpload::parse([['Year', 2026], [], AppropriationSheetExport::HEADER, [$o->id, 'Supplies', 50000]]);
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

    public function test_class_with_annual_and_supplemental_gets_a_difference_record()
    {
        $o = $this->makeExpenseClass('G', 'O', 'Supplies');
        $ab = $this->makeAppropriation($o, 2026, 1000);
        $supple = $this->makeAppropriation($o, 2026, 500);

        $res = AppropriationUpload::apply(2026, [$o->id => 2000.0]);

        $this->assertSame(1, $res['changed']);
        $this->assertEquals(1000, $ab->fresh()->amount);
        $this->assertEquals(500, $supple->fresh()->amount);
        $diff = Allotment::where(['office_id' => $o->id, 'year' => 2026, 'month' => 0])->whereNotIn('id', [$ab->id, $supple->id])->sole();
        $this->assertEquals(500, $diff->amount);
        $this->assertSame('Bulk appropriation upload', $diff->remarks);
        $this->assertEquals(500, $diff->transaction->amount);
        $this->assertEquals(2000, $o->getAppropriation(2026));
    }

    public function test_lowering_annual_and_supplemental_adds_a_negative_difference()
    {
        $o = $this->makeExpenseClass('G', 'O', 'Supplies');
        $ab = $this->makeAppropriation($o, 2026, 1000);
        $supple = $this->makeAppropriation($o, 2026, 500);

        AppropriationUpload::apply(2026, [$o->id => 1200.0]);

        $this->assertEquals(1000, $ab->fresh()->amount);
        $this->assertEquals(500, $supple->fresh()->amount);
        $this->assertEquals(1200, $o->getAppropriation(2026));
        $this->assertEquals(-300, Allotment::where(['office_id' => $o->id, 'month' => 0, 'remarks' => 'Bulk appropriation upload'])->sole()->amount);
    }

    public function test_single_record_is_still_updated_in_place()
    {
        $o = $this->makeExpenseClass('G', 'O', 'Supplies');
        $ab = $this->makeAppropriation($o, 2026, 1000);
        AppropriationUpload::apply(2026, [$o->id => 1500.0]);
        $this->assertSame(1, Allotment::where(['office_id' => $o->id, 'month' => 0])->count());
        $this->assertEquals(1500, $ab->fresh()->amount);
    }

    public function test_same_total_on_several_records_adds_nothing()
    {
        $o = $this->makeExpenseClass('G', 'O', 'Supplies');
        $this->makeAppropriation($o, 2026, 1000);
        $this->makeAppropriation($o, 2026, 500);
        AppropriationUpload::apply(2026, [$o->id => 1500.0]);
        $this->assertSame(2, Allotment::where(['office_id' => $o->id, 'month' => 0])->count());
    }

    public function test_later_uploads_adjust_the_same_difference_record()
    {
        $o = $this->makeExpenseClass('G', 'O', 'Supplies');
        $this->makeAppropriation($o, 2026, 1000);
        $this->makeAppropriation($o, 2026, 500);
        $bulk = fn () => Allotment::with('transaction')->where(['office_id' => $o->id, 'month' => 0, 'remarks' => 'Bulk appropriation upload'])->get();

        AppropriationUpload::apply(2026, [$o->id => 2000.0]);
        AppropriationUpload::apply(2026, [$o->id => 2500.0]);

        $this->assertCount(1, $bulk());
        $this->assertEquals(1000, $bulk()->first()->amount);
        $this->assertEquals(1000, $bulk()->first()->transaction->amount);
        $this->assertEquals(2500, $o->getAppropriation(2026));

        AppropriationUpload::apply(2026, [$o->id => 1500.0]);   // back to AB + supplemental only
        $this->assertCount(0, $bulk());
        $this->assertSame(2, Allotment::where(['office_id' => $o->id, 'month' => 0])->count());
        $this->assertSame(2, \App\Models\Transaction::where('type', 'allotment')->where('recepient', $o->id)->count());
        $this->assertEquals(1500, $o->getAppropriation(2026));
    }
}
