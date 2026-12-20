<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** No role set-up helpers here: a brand-new database must migrate on its own. */
class FreshInstallTest extends TestCase
{
    use RefreshDatabase;

    public function test_fresh_migration_creates_super_admin_with_all_roles()
    {
        $user = User::where('email', 'superadmin@admin.com')->firstOrFail();
        $this->assertTrue($user->hasAllRoles(['super_admin', 'admin', 'user']));
    }
}
