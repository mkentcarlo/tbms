<?php

namespace Tests\Feature;

use App\Models\Allotment;

class AllotmentPercentTest extends BulkAppropriationTestCase
{
    public function test_expense_class_options_carry_appropriation()
    {
        $o = $this->makeExpenseClass('G', 'O', 'Supplies'); $this->makeAppropriation($o, 2026, 100000);
        // load_expense_classes reads $_GET and echoes its options instead of returning them
        $_GET['year'] = '2026';
        try {
            ob_start();
            $this->actingAsAdmin()->get(route('office.load_expense_classes', $o->office_category_id) . '?year=2026')->assertOk();
            $output = ob_get_clean();
        } finally {
            unset($_GET['year']);
        }
        $this->assertStringContainsString("data-appropriation='100000'", $output);
    }

    public function test_edit_page_shows_percent_buttons_with_appropriation()
    {
        $o = $this->makeExpenseClass('G', 'O', 'Supplies'); $this->makeAppropriation($o, 2026, 100000);
        $a = Allotment::forceCreate(['office_id' => $o->id, 'year' => 2026, 'month' => 3, 'amount' => 1000]);
        $this->actingAsAdmin()->get(route('allotment.edit', $a->id))
            ->assertOk()
            ->assertSee('data-appropriation="100000"', false)
            ->assertSee('data-percent="25"', false)
            ->assertSee('data-percent="100"', false);
    }

    public function test_create_page_has_percent_buttons()
    {
        $this->actingAsAdmin()->get(route('allotment.create'))
            ->assertOk()
            ->assertSee('id="percent-buttons"', false)
            ->assertSee('data-percent="50"', false);
    }
}
