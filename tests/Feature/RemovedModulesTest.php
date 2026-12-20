<?php

namespace Tests\Feature;

use App\Models\User;

class RemovedModulesTest extends BulkAppropriationTestCase
{
    public function test_login_redirects_to_dashboard()
    {
        $user = User::factory()->create(['password' => bcrypt('secret-pass-1')]);
        $user->assignRole('admin');

        $this->post('/login', ['email' => $user->email, 'password' => 'secret-pass-1'])
            ->assertRedirect('/dashboard');
    }

    public function test_removed_pages_are_gone()
    {
        $this->actingAsAdmin();
        foreach (['/notes', '/mail', '/media', '/menu/element', '/menu/menu', '/bread', '/base/cards',
                  '/buttons/buttons', '/icon/flags', '/notifications/alerts', '/charts', '/colors',
                  '/typography', '/widgets', '/modern-test', '/phase2-demo', '/backup',
                  '/resource/1/resource'] as $uri) {
            $this->get($uri)->assertNotFound();
        }
    }

    public function test_register_page_is_gone()
    {
        $this->get('/register')->assertNotFound();
        $this->post('/register', ['name' => 'x', 'email' => 'x@x.test', 'password' => 'secret-pass-1', 'password_confirmation' => 'secret-pass-1'])
            ->assertStatus(404);
        $this->assertSame(0, User::where('email', 'x@x.test')->count());
    }

    public function test_login_page_has_no_register_link()
    {
        $this->get('/login')->assertOk()->assertDontSee('/register', false);
    }
}
