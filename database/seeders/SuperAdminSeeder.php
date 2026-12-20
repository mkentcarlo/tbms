<?php

namespace Database\Seeders;

use App\Models\RoleHierarchy;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;

class SuperAdminSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        // Clear permission cache first
        app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();
        
        // Create roles if they don't exist (check by name only, let guard default)
        $superAdminRole = Role::where('name', 'super_admin')->first();
        if (!$superAdminRole) {
            $superAdminRole = Role::create(['name' => 'super_admin', 'guard_name' => 'web']);
            $this->command->info('Created super_admin role');
        }
        
        $adminRole = Role::where('name', 'admin')->first();
        if (!$adminRole) {
            $adminRole = Role::create(['name' => 'admin', 'guard_name' => 'web']);
            $this->command->info('Created admin role');
        }
        
        $userRole = Role::where('name', 'user')->first();
        if (!$userRole) {
            $userRole = Role::create(['name' => 'user', 'guard_name' => 'web']);
            $this->command->info('Created user role');
        }

        // Check if user already exists (including soft-deleted)
        // Order used by the Roles page (lowest number = highest rank)
        foreach ([$superAdminRole, $adminRole, $userRole] as $rank => $role) {
            RoleHierarchy::firstOrCreate(['role_id' => $role->id], ['hierarchy' => $rank]);
        }

        $superAdmin = User::withTrashed()->where('email', 'superadmin@admin.com')->first();

        if ($superAdmin) {
            // Restore if soft-deleted
            if ($superAdmin->trashed()) {
                $superAdmin->restore();
                $this->command->info('Super Admin user restored from trash!');
            }
            // Update existing user
            $superAdmin->name = 'Super Admin';
            $superAdmin->password = Hash::make('superadmin2026');
            $superAdmin->save();
            $this->command->info('Super Admin user updated!');
        } else {
            // Create new user using DB to avoid any model issues
            DB::table('users')->insert([
                'name' => 'Super Admin',
                'email' => 'superadmin@admin.com',
                'password' => Hash::make('superadmin2026'),
                'menuroles' => 'user',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $superAdmin = User::where('email', 'superadmin@admin.com')->first();
            $this->command->info('Super Admin user created!');
        }

        // Assign all roles to super admin
        $superAdmin->syncRoles(['super_admin', 'admin', 'user']);

        $this->command->info('Email: superadmin@admin.com');
        $this->command->info('Password: superadmin2026');
    }
}
