<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** إعداد Inertia: صفحات الأخطاء، انتهاء صلاحية الجلسة، والبيانات المشتركة. */
class InertiaSetupTest extends TestCase
{
    use RefreshDatabase;

    public function test_unknown_url_renders_the_error_page(): void
    {
        $this->get('/no-such-page')
            ->assertNotFound()
            ->assertInertia(fn (Assert $page) => $page->component('Error')->where('status', 404));
    }

    public function test_missing_record_renders_the_error_page(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->get('/invoices/999999')
            ->assertNotFound()
            ->assertInertia(fn (Assert $page) => $page->component('Error')->where('status', 404));
    }

    public function test_seller_opening_admin_page_gets_forbidden_error_page(): void
    {
        $seller = User::factory()->create();

        $this->actingAs($seller)->get(route('dashboard'))
            ->assertForbidden()
            ->assertInertia(fn (Assert $page) => $page->component('Error')->where('status', 403));
    }

    public function test_expired_page_redirects_back_with_a_message(): void
    {
        // التحقق من CSRF معطّل أثناء الاختبارات، فنحاكي الخطأ نفسه
        Route::middleware('web')->put('/__expired', fn () => throw new TokenMismatchException);

        // 303 لا 302 حتى لا يكرر المتصفح طلب PUT نفسه
        $this->from('/login')->put('/__expired')
            ->assertStatus(303)
            ->assertRedirect('/login')
            ->assertSessionHas('error', 'انتهت صلاحية الصفحة بسبب عدم النشاط. أعد المحاولة.');
    }

    public function test_shared_user_props_contain_only_safe_fields(): void
    {
        $admin = User::factory()->admin()->create(['name' => 'المدير', 'username' => 'boss']);

        $this->actingAs($admin)->get(route('account.password'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('account/Password')
                ->has('auth.user', fn (Assert $user) => $user
                    ->where('id', $admin->id)
                    ->where('name', 'المدير')
                    ->where('username', 'boss')
                    ->where('role', 'admin')
                    ->where('role_label', 'مدير')
                    ->where('is_admin', true))
                ->has('flash')
                ->where('today', today()->toDateString())
                ->has('periods'));
    }

    public function test_guest_pages_share_no_user(): void
    {
        $this->get('/login')
            ->assertInertia(fn (Assert $page) => $page->component('auth/Login')->where('auth.user', null));
    }
}
