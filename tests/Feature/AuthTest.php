<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get('/')->assertRedirect('/login');
        $this->get('/login')->assertOk()->assertInertia(fn (Assert $page) => $page->component('auth/Login'));
    }

    public function test_admin_logs_in_with_username_and_lands_on_dashboard(): void
    {
        User::factory()->admin()->create(['username' => 'boss', 'password' => 'secret123']);

        $this->post('/login', ['username' => 'boss', 'password' => 'secret123'])->assertRedirect('/');
        $this->get('/')->assertRedirect(route('dashboard'));
    }

    public function test_seller_lands_on_new_invoice(): void
    {
        User::factory()->create(['username' => 'samer', 'password' => 'secret123']);

        $this->post('/login', ['username' => 'samer', 'password' => 'secret123']);
        $this->get('/')->assertRedirect(route('invoices.create'));
    }

    public function test_wrong_password_is_rejected(): void
    {
        User::factory()->create(['username' => 'samer', 'password' => 'secret123']);

        $this->post('/login', ['username' => 'samer', 'password' => 'nope'])
            ->assertSessionHasErrors(['username' => 'اسم المستخدم أو كلمة المرور غير صحيحة.']);
        $this->assertGuest();
    }

    public function test_inactive_user_cannot_log_in(): void
    {
        User::factory()->inactive()->create(['username' => 'old', 'password' => 'secret123']);

        $this->post('/login', ['username' => 'old', 'password' => 'secret123'])
            ->assertSessionHasErrors(['username' => 'هذا الحساب معطّل. تواصل مع المدير.']);
        $this->assertGuest();
    }

    public function test_deactivated_user_is_logged_out_on_next_request(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        $user->update(['is_active' => false]);

        $this->get(route('invoices.index'))->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_user_can_change_password(): void
    {
        $user = User::factory()->create(['password' => 'old-pass']);

        $this->actingAs($user)
            ->put(route('account.password.update'), [
                'current_password' => 'old-pass',
                'password' => 'new-pass-1',
                'password_confirmation' => 'new-pass-1',
            ])
            ->assertSessionHasNoErrors();

        $this->assertTrue(\Hash::check('new-pass-1', $user->fresh()->password));
    }

    public function test_success_message_survives_the_home_redirect(): void
    {
        // تغيير كلمة المرور يحوّل إلى / الذي يحوّل بدوره إلى لوحة التحكم؛ الرسالة يجب أن تصل للوحة
        $admin = User::factory()->admin()->create(['password' => 'old-pass']);

        $this->actingAs($admin)
            ->followingRedirects()
            ->put(route('account.password.update'), [
                'current_password' => 'old-pass',
                'password' => 'new-pass-1',
                'password_confirmation' => 'new-pass-1',
            ])
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Dashboard')
                ->where('flash.success', 'تم تغيير كلمة المرور.'));
    }

    public function test_phone_number_username_accepts_arabic_digits(): void
    {
        $admin = \App\Models\User::factory()->admin()->create();

        $this->actingAs($admin)->post(route('users.store'), [
            'name' => 'سامر', 'username' => '٠٩٩٩١٢٣٤٥٦', 'role' => 'seller', 'password' => 'secret123', 'is_active' => true,
        ])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('users', ['username' => '0999123456']);

        $this->post(route('logout'));
        $this->post('/login', ['username' => '٠٩٩٩١٢٣٤٥٦', 'password' => 'secret123'])->assertRedirect('/');
        $this->assertAuthenticated();
    }
}
