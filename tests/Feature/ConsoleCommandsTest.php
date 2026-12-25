<?php

namespace Tests\Feature;

use App\Models\Shop;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class ConsoleCommandsTest extends TestCase
{
    use RefreshDatabase;

    public function test_create_admin_creates_new_admin_with_given_password(): void
    {
        $this->artisan('damas:create-admin', ['username' => 'owner', '--name' => 'صاحب المحل', '--password' => 'secret123'])
            ->expectsOutputToContain('Admin account created')
            ->assertSuccessful();

        $user = User::where('username', 'owner')->sole();
        $this->assertTrue($user->isAdmin());
        $this->assertTrue($user->is_active);
        $this->assertSame('صاحب المحل', $user->name);
        $this->assertTrue(Hash::check('secret123', $user->password));
    }

    public function test_create_admin_generates_password_when_omitted(): void
    {
        $this->artisan('damas:create-admin', ['username' => 'boss'])
            ->expectsOutputToContain('Save this password now')
            ->assertSuccessful();

        $user = User::where('username', 'boss')->sole();
        $this->assertTrue($user->isAdmin());
        $this->assertSame('المدير', $user->name);
        $this->assertNotEmpty($user->password);
    }

    public function test_create_admin_resets_existing_account(): void
    {
        $shop = Shop::factory()->create();
        $seller = User::factory()->inactive()->create(['username' => 'samer', 'name' => 'سامر', 'password' => 'old-pass']);
        $seller->shops()->attach($shop);

        $this->artisan('damas:create-admin', ['username' => 'samer', '--password' => 'new-pass-1'])
            ->expectsOutputToContain('now an active admin')
            ->assertSuccessful();

        $seller->refresh();
        $this->assertTrue($seller->isAdmin());
        $this->assertTrue($seller->is_active);
        $this->assertSame('سامر', $seller->name);
        $this->assertTrue(Hash::check('new-pass-1', $seller->password));
        $this->assertSame(0, $seller->shops()->count());
        $this->assertSame(1, User::where('username', 'samer')->count());
    }

    public function test_create_admin_rejects_invalid_input(): void
    {
        $this->artisan('damas:create-admin', ['username' => 'مدير'])->assertFailed();
        $this->artisan('damas:create-admin', ['username' => 'ok_user', '--password' => '123'])->assertFailed();

        $this->assertDatabaseCount('users', 0);
    }

    public function test_backup_fails_gracefully_without_mysql(): void
    {
        // الاختبارات تعمل على SQLite، والنسخ الاحتياطي خاص بـ MySQL
        $this->artisan('damas:backup')
            ->expectsOutputToContain('MySQL')
            ->assertFailed();
    }
}
