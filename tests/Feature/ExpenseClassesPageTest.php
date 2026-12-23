<?php

namespace Tests\Feature;

class ExpenseClassesPageTest extends BulkAppropriationTestCase
{
    public function test_office_and_group_are_under_the_right_titles()
    {
        $this->makeExpenseClass('Social Services', 'Health Office', 'Medical Supplies');
        $this->actingAsAdmin()->get(route('office.expense_classes'))->assertOk()
            ->assertSeeInOrder(['Expense Class</th>', 'Office</th>', 'Office Group</th>', 'Medical Supplies', 'Health Office', 'Social Services'], false);
    }
}
