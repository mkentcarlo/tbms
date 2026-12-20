<?php

namespace Tests\Feature;

use App\Models\Allotment;
use App\Models\Office;
use App\Models\OfficeCategory;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Database\Events\MigrationEnded;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

abstract class BulkAppropriationTestCase extends TestCase
{
    use RefreshDatabase;

    /**
     * The super-admin migration assumes the seeded 'admin' and 'user' roles exist,
     * so create them as soon as the roles table appears.
     */
    protected function beforeRefreshingDatabase()
    {
        Event::listen(MigrationEnded::class, function () {
            if (Schema::hasTable('roles') && !Role::where('name', 'admin')->exists()) {
                Role::create(['name' => 'admin']);
                Role::create(['name' => 'user']);
            }
        });
    }

    protected function actingAsAdmin(): static
    {
        $user = User::factory()->create(['menuroles' => 'user,admin']);
        $user->assignRole(Role::firstOrCreate(['name' => 'admin']));
        return $this->actingAs($user);
    }

    protected function makeExpenseClass(string $group, string $office, string $class, string $tag = ''): Office
    {
        $g = OfficeCategory::where(['name' => $group, 'parent_id' => 0])->first()
            ?? OfficeCategory::forceCreate(['name' => $group, 'parent_id' => 0]);
        $o = OfficeCategory::where(['name' => $office, 'parent_id' => $g->id])->first()
            ?? OfficeCategory::forceCreate(['name' => $office, 'parent_id' => $g->id]);
        return Office::forceCreate(['office_category_id' => $o->id, 'name' => $class, 'description' => $tag]);
    }

    protected function makeAppropriation(Office $office, int $year, float $amount, bool $withTransaction = true): Allotment
    {
        $a = Allotment::forceCreate(['office_id' => $office->id, 'year' => $year, 'month' => 0, 'amount' => $amount]);
        if ($withTransaction) {
            Transaction::forceCreate([
                'reference_id' => $a->id, 'type' => 'allotment', 'recepient' => $office->id, 'amount' => $amount,
                'ending_balance' => 0, 'transaction_date' => $a->created_at,
                'allotment_total_quarter' => 0, 'expense_total' => 0, 'allotment_available' => 0,
            ]);
        }
        return $a;
    }
}
