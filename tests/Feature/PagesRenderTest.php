<?php

namespace Tests\Feature;

use App\Models\OfficeCategory;
use App\Models\RoleHierarchy;
use App\Models\User;
use Spatie\Permission\Models\Role;

class PagesRenderTest extends BulkAppropriationTestCase
{
    private function actingAsSuperAdmin(): static
    {
        $user = User::factory()->create(['menuroles' => 'user,admin,super_admin']);
        $user->assignRole(Role::firstOrCreate(['name' => 'super_admin']));
        $user->assignRole('admin');
        return $this->actingAs($user);
    }

    private function assertModernPage($response): void
    {
        $response->assertOk()
            ->assertSee('/build/assets/', false)
            ->assertDontSee('c-sidebar', false)
            ->assertDontSee('container-fluid', false);
    }

    public function test_sidebar_pages_render()
    {
        $class = $this->makeExpenseClass('Health Services', 'Office of the Treasurer', 'Supplies');
        $this->makeAppropriation($class, (int) date('Y'), 1000);
        $this->actingAsSuperAdmin();

        foreach (['dashboard.index', 'expense.index', 'expense.create', 'allotment.index', 'allotment.create',
                  'bulk_appropriation.index', 'office.index', 'office.office_groups', 'office.expense_classes',
                  'office.object_expenditures', 'reports.index', 'users.index', 'roles.index', 'roles.create',
                  'settings.index', 'backup.index', 'update.index', 'profile.index'] as $name) {
            $this->assertModernPage($this->get(route($name)));
        }
    }

    public function test_office_edit_pages_use_modern_layout()
    {
        $class = $this->makeExpenseClass('Health Services', 'Office of the Treasurer', 'Supplies');
        $office = OfficeCategory::find($class->office_category_id);
        $group = OfficeCategory::find($office->parent_id);
        $this->actingAsSuperAdmin();

        $this->assertModernPage($this->get(route('office.edit', $class->id))->assertSee('value="Supplies"', false));
        $this->assertModernPage($this->get(route('office.edit_ooe', $office->id))->assertSee('value="Office of the Treasurer"', false));
        $this->assertModernPage($this->get(route('office.edit_main_office', $office->id)));
        $this->assertModernPage($this->get(route('office.edit_office_group', $group->id))->assertSee('value="Health Services"', false));
    }

    public function test_role_pages_use_modern_layout()
    {
        $role = Role::firstOrCreate(['name' => 'clerk']);
        $this->actingAsSuperAdmin();
        $this->assertModernPage($this->get(route('roles.edit', $role->id))->assertSee('value="clerk"', false));
        $this->assertModernPage($this->get(route('roles.show', $role->id))->assertSee('clerk'));
    }

    public function test_role_can_be_created_and_deleted()
    {
        $this->actingAsSuperAdmin();
        $this->post(route('roles.store'), ['name' => 'clerk'])->assertRedirect(route('roles.create'));
        $role = Role::where('name', 'clerk')->firstOrFail();
        $this->assertNotNull(RoleHierarchy::where('role_id', $role->id)->first());

        $this->delete(route('roles.destroy', $role->id))->assertRedirect(route('roles.index'));
        $this->assertNull(Role::where('name', 'clerk')->first());
    }

    public function test_built_in_or_assigned_roles_cannot_be_deleted()
    {
        $this->actingAsSuperAdmin();
        $admin = Role::where('name', 'admin')->first();
        $this->delete(route('roles.destroy', $admin->id))->assertRedirect(route('roles.index'))->assertSessionHas('error');
        $this->assertNotNull(Role::where('name', 'admin')->first());

        $clerk = Role::create(['name' => 'clerk']);
        User::factory()->create()->assignRole('clerk');
        $this->delete(route('roles.destroy', $clerk->id))->assertSessionHas('error');
        $this->assertNotNull(Role::where('name', 'clerk')->first());
    }

    public function test_unknown_url_shows_styled_404()
    {
        $this->actingAsSuperAdmin()->get('/no-such-page-here')
            ->assertNotFound()
            ->assertSee('Page not found')
            ->assertSee('/build/assets/', false);
    }

    public function test_admins_can_open_users_page_whatever_their_old_menu_roles()
    {
        foreach (['admin', 'super_admin'] as $role) {
            $user = User::factory()->create(['menuroles' => 'user']);
            $user->assignRole(Role::firstOrCreate(['name' => $role]));
            $this->actingAs($user)->get(route('users.index'))->assertOk();
        }
    }

    public function test_plain_users_cannot_open_users_page()
    {
        $user = User::factory()->create(['menuroles' => 'user,admin']);
        $user->assignRole('user');
        $this->actingAs($user)->get(route('users.index'))->assertForbidden();
    }

    public function test_built_in_roles_cannot_be_renamed()
    {
        $this->actingAsSuperAdmin();
        $superAdmin = Role::where('name', 'super_admin')->first();
        $this->put(route('roles.update', $superAdmin->id), ['id' => $superAdmin->id, 'name' => 'boss'])
            ->assertSessionHas('error');
        $this->assertSame('super_admin', $superAdmin->fresh()->name);

        $clerk = Role::create(['name' => 'clerk']);
        $this->put(route('roles.update', $clerk->id), ['id' => $clerk->id, 'name' => 'cashier'])
            ->assertRedirect(route('roles.edit', $clerk->id));
        $this->assertSame('cashier', $clerk->fresh()->name);
    }

    public function test_role_names_must_be_filled_in_and_unique()
    {
        $this->actingAsSuperAdmin();
        $this->post(route('roles.store'), ['name' => ''])->assertSessionHasErrors('name');
        $this->post(route('roles.store'), ['name' => 'admin'])->assertSessionHasErrors('name');
        $clerk = Role::create(['name' => 'clerk']);
        $this->put(route('roles.update', $clerk->id), ['id' => $clerk->id, 'name' => 'admin'])->assertSessionHasErrors('name');
        $this->assertSame('clerk', $clerk->fresh()->name);
    }

    public function test_profile_shows_real_role_names()
    {
        $user = User::factory()->create(['menuroles' => 'user']);
        $user->assignRole(Role::firstOrCreate(['name' => 'super_admin']));
        $html = $this->actingAs($user)->get(route('profile.index'))->assertOk()->getContent();
        $this->assertMatchesRegularExpression('#>Role</p>\s*<p[^>]*>Super Admin</p>#', $html);
    }

    public function test_expense_class_edit_does_not_add_a_second_blank_option()
    {
        $this->actingAsSuperAdmin();
        $class = $this->makeExpenseClass('Group A', 'Office B', 'Class C');
        $this->get(route('office.edit', $class->id))->assertOk()
            ->assertDontSee('<option value="">Select Object of Expenditures</option>\' + data', false);
    }

    public function test_classes_without_an_office_can_still_be_opened()
    {
        $this->actingAsSuperAdmin();
        $loose = \App\Models\Office::forceCreate(['office_category_id' => 0, 'name' => 'Loose', 'description' => 'MOOE']);
        $allotment = $this->makeAppropriation($loose, 2026, 100);

        $this->get(route('allotment.edit', $allotment->id))->assertOk();
        $this->get(route('office.edit', $loose->id))->assertOk();
        $this->assertSame('No Office Group > No Office > Loose', $loose->getDescription());
    }
}
