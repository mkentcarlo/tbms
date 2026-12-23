<?php

namespace Tests\Feature;

class ExpenseClassSearchTest extends BulkAppropriationTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->makeExpenseClass('Social Services', 'Health Office', 'Travelling Expenses');
        $this->makeExpenseClass('Social Services', 'Health Office', 'Medical Supplies');
        $this->makeExpenseClass('Economic Services', 'Engineering', 'Travelling Costs');
    }

    private function search(string $text, array $more = [])
    {
        return $this->actingAsAdmin()->get(route('office.expense_classes', ['search' => $text] + $more))->assertOk();
    }

    private function found(string $text): array
    {
        return $this->search($text)->viewData('expense_classes')->pluck('name')->all();
    }

    public function test_finds_by_class_office_or_group_name()
    {
        $this->assertSame(['Travelling Expenses', 'Travelling Costs'], $this->found('travel'));
        $this->assertSame(['Travelling Expenses', 'Medical Supplies'], $this->found('health'));
        $this->assertSame(['Travelling Costs'], $this->found('economic'));
        $this->assertCount(3, $this->found('  '));
    }

    public function test_every_word_must_match_somewhere()
    {
        $this->assertSame(['Travelling Expenses'], $this->found('health travel'));
        $this->assertSame([], $this->found('engineering medical'));
    }

    public function test_percent_and_underscore_are_ordinary_characters()
    {
        $this->assertSame([], $this->found('%'));
        $this->assertSame([], $this->found('_'));
    }

    public function test_page_keeps_the_search_and_says_when_nothing_matches()
    {
        $this->search('zzz')->assertSee('value="zzz"', false)->assertSee('No expense classes match')->assertDontSee('Get started by');
        foreach (range(1, 16) as $i) {
            $this->makeExpenseClass('Social Services', 'Health Office', "Training $i");
        }
        $this->search('training')->assertSee('search=training&amp;page=2', false);
        $this->assertCount(1, $this->search('training', ['page' => 2])->viewData('expense_classes'));
    }

    public function test_office_and_group_are_under_the_right_titles()
    {
        $this->search('medical')->assertSeeInOrder(['Expense Class</th>', 'Office</th>', 'Office Group</th>', 'Medical Supplies', 'Health Office', 'Social Services'], false);
    }
}
