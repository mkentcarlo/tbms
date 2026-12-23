<?php

namespace Tests\Feature;

use App\Models\Allotment;
use App\Models\Office;
use App\Models\Transaction;

class OfficeAllotmentsTest extends BulkAppropriationTestCase
{
    private Office $supplies;
    private Office $travel;
    private Office $training;

    protected function setUp(): void
    {
        parent::setUp();
        $this->supplies = $this->makeExpenseClass('G', 'O', 'Supplies');
        $this->travel = $this->makeExpenseClass('G', 'O', 'Travel');
        $this->training = $this->makeExpenseClass('G', 'O', 'Training');
        $this->makeAppropriation($this->supplies, 2026, 100000);
        $this->makeAppropriation($this->travel, 2026, 40000);
    }

    private function save(array $amounts, array $other = [])
    {
        return $this->actingAsAdmin()->from(route('allotment.create'))->post(route('allotment.store'), $other + [
            'year' => 2026, 'month' => 1, 'office_category_id' => $this->supplies->office_category_id, 'amounts' => $amounts,
        ]);
    }

    private function allotments()
    {
        return Allotment::where('month', '<>', 0)->orderBy('id')->get();
    }

    public function test_rows_show_appropriation_balance_and_what_the_month_already_has()
    {
        $this->makeExpenseClass('G', 'Other office', 'Elsewhere');
        $this->save([$this->supplies->id => '25000'])->assertSessionHasNoErrors();

        $url = fn ($month) => route('allotment.office_rows', ['category_id' => $this->supplies->office_category_id, 'year' => 2026, 'month' => $month]);
        $this->actingAsAdmin()->getJson($url(1))->assertOk()->assertExactJson([
            ['id' => $this->supplies->id, 'name' => 'Supplies', 'appropriation' => 100000, 'balance' => 75000, 'this_month' => 25000],
            ['id' => $this->travel->id, 'name' => 'Travel', 'appropriation' => 40000, 'balance' => 40000, 'this_month' => 0],
            ['id' => $this->training->id, 'name' => 'Training', 'appropriation' => 0, 'balance' => 0, 'this_month' => 0],
        ]);
        $this->getJson($url(2))->assertJsonPath('0.this_month', 0)->assertJsonPath('0.balance', 75000);
    }

    public function test_saves_filled_rows_with_their_transactions_and_skips_blank_ones()
    {
        $this->save([$this->supplies->id => '25,000.50', $this->travel->id => '10000', $this->training->id => ''], ['remarks' => 'Q1'])
            ->assertRedirect(route('allotment.index'));

        $saved = $this->allotments();
        $this->assertSame([[$this->supplies->id, 25000.5], [$this->travel->id, 10000.0]],
            $saved->map(fn ($a) => [(int) $a->office_id, (float) $a->amount])->all());
        $this->assertSame([2026, 1, 'Q1'], [(int) $saved[0]->year, (int) $saved[0]->month, $saved[0]->remarks]);

        $transaction = Transaction::where('type', 'allotment')->where('reference_id', $saved[0]->id)->sole();
        $this->assertSame([$this->supplies->id, 25000.5, 25000.5, 'Q1'],
            [(int) $transaction->recepient, (float) $transaction->amount, (float) $transaction->ending_balance, $transaction->remarks]);
    }

    public function test_one_amount_over_the_balance_saves_nothing()
    {
        $this->save([$this->supplies->id => '1000', $this->travel->id => '40000.01'])
            ->assertRedirect(route('allotment.create'))
            ->assertSessionHasErrors("amounts.{$this->travel->id}")
            ->assertSessionDoesntHaveErrors("amounts.{$this->supplies->id}");
        $this->assertCount(0, $this->allotments());

        $this->save([$this->training->id => '1'])->assertSessionHasErrors("amounts.{$this->training->id}");
        $this->save([$this->travel->id => '40000'])->assertSessionHasNoErrors();
        $this->assertCount(1, $this->allotments());
    }

    public function test_a_correction_with_a_negative_amount_is_allowed()
    {
        $this->save([$this->supplies->id => '-500'])->assertSessionHasNoErrors();
        $this->assertSame(-500.0, (float) $this->allotments()[0]->amount);
    }

    public function test_blank_month_adds_appropriations_without_a_limit()
    {
        $this->save([$this->training->id => '5000', $this->travel->id => '999999'], ['month' => 0])->assertSessionHasNoErrors();
        $this->assertCount(0, $this->allotments());
        $this->assertSame(5000.0, (float) $this->training->getAppropriation(2026));
        $this->assertSame(1039999.0, (float) $this->travel->getAppropriation(2026));
    }

    public function test_rejects_nothing_filled_in_bad_numbers_and_classes_of_another_office()
    {
        $this->save([$this->supplies->id => '', $this->travel->id => '0.00'])->assertSessionHasErrors('amounts');
        $this->save([$this->supplies->id => 'abc'])->assertSessionHasErrors("amounts.{$this->supplies->id}");
        $elsewhere = $this->makeExpenseClass('G', 'Other office', 'Elsewhere');
        $this->save([$elsewhere->id => '100'], ['month' => 0])->assertSessionHasErrors('amounts');
        $this->save([$this->supplies->id => '100'], ['month' => 13])->assertSessionHasErrors('month');
        $this->assertCount(0, $this->allotments());
    }

    public function test_the_page_lists_rows_and_brings_back_what_was_typed()
    {
        $this->actingAsAdmin()->get(route('allotment.create'))->assertOk()
            ->assertSee('id="office-rows"', false)
            ->assertSee('data-percent="50"', false)
            ->assertSee('id="search-rows"', false)
            ->assertDontSee('name="office_id"', false);

        $this->followingRedirects()->save([$this->travel->id => '77777'], ['remarks' => 'Keep me'])
            ->assertOk()->assertSee('77777')->assertSee('Keep me')
            ->assertSee('Travel: ', false);
    }

    public function test_an_amount_too_big_for_the_database_gets_a_message()
    {
        $this->save([$this->travel->id => '100000000'], ['month' => 0])->assertSessionHasErrors("amounts.{$this->travel->id}");
        $this->save([$this->travel->id => '99999999.99'], ['month' => 0])->assertSessionHasNoErrors();
    }
}
