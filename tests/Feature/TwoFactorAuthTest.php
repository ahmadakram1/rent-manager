<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\TwoFactorService;
use App\Support\Access;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

class TwoFactorAuthTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        if (! extension_loaded('pdo_sqlite')) {
            $this->markTestSkipped('pdo_sqlite is not installed.');
        }

        parent::setUp();
    }

    public function test_accountant_can_open_account_page(): void
    {
        $user = User::factory()->create(['is_admin' => false, 'permissions' => ['dashboard']]);

        $this->actingAs($user)
            ->get('/password')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Password/Edit')
                ->where('two_factor_enabled', false)
                ->where('can_change_password', false));
    }

    public function test_regular_user_cannot_change_password(): void
    {
        $user = User::factory()->create(['is_admin' => false, 'permissions' => ['dashboard']]);

        $this->actingAs($user)
            ->put('/password', [
                'current_password' => 'password',
                'password' => 'NewSecret!12',
                'password_confirmation' => 'NewSecret!12',
            ])
            ->assertForbidden();
    }

    public function test_logged_in_user_can_start_two_factor_setup_without_password(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->post('/password/two-factor')
            ->assertRedirect();

        $this->actingAs($user)
            ->get('/password')
            ->assertInertia(fn (Assert $page) => $page
                ->component('Password/Edit')
                ->where('two_factor_enabled', false)
                ->has('setup.secret')
                ->has('setup.qr'));
    }

    public function test_login_asks_for_app_code_when_two_factor_is_on(): void
    {
        $user = User::factory()->create(['username' => 'Admin', 'is_admin' => true]);
        $secret = $this->enableTwoFactor($user);

        $this->post('/login', [
            'username' => 'admin',
            'password' => 'password',
        ])->assertRedirect('/login/two-factor');

        $this->assertGuest();

        $this->get('/login')
            ->assertRedirect('/login/two-factor');

        $this->get('/login/two-factor')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Auth/TwoFactor'));

        $this->post('/login/two-factor', [
            'code' => app(Google2FA::class)->getCurrentOtp($secret),
        ])->assertRedirect('/');

        $this->assertAuthenticatedAs($user);
    }

    public function test_wrong_app_code_keeps_the_user_logged_out(): void
    {
        $user = User::factory()->create(['username' => 'guard', 'is_admin' => true]);
        $this->enableTwoFactor($user);

        $this->post('/login', ['username' => 'guard', 'password' => 'password']);
        $this->post('/login/two-factor', ['code' => '000000'])->assertSessionHasErrors('code');
        $this->assertGuest();
    }

    public function test_collections_user_lands_on_collections_after_app_code(): void
    {
        $user = User::factory()->create([
            'username' => 'collector',
            'is_admin' => false,
            'permissions' => ['collections'],
        ]);
        $secret = $this->enableTwoFactor($user);

        $this->post('/login', ['username' => 'collector', 'password' => 'password']);
        $this->post('/login/two-factor', [
            'code' => app(Google2FA::class)->getCurrentOtp($secret),
        ])->assertRedirect('/collections');

        $this->assertAuthenticatedAs($user);
        $this->get('/collections')->assertOk();
        $this->get('/users')->assertForbidden();
        $this->get('/password')->assertOk();
        $this->get('/')->assertRedirect('/collections');
    }

    public function test_regular_user_cannot_disable_someone_elses_app_code(): void
    {
        $clerk = User::factory()->create([
            'is_admin' => false,
            'permissions' => ['dashboard', 'receipts'],
        ]);
        $other = User::factory()->create();
        $this->enableTwoFactor($other);

        $this->actingAs($clerk)
            ->post('/users/'.$other->id.'/two-factor/disable')
            ->assertForbidden();

        $this->assertTrue(app(TwoFactorService::class)->enabled($other->fresh()));
    }

    public function test_guest_cannot_open_two_factor_setup(): void
    {
        $this->post('/password/two-factor')->assertRedirect('/login');
        $this->get('/password')->assertRedirect('/login');
        $this->get('/login/two-factor')->assertRedirect('/login');
    }

    public function test_each_permission_can_open_its_page_and_account_after_app_code(): void
    {
        foreach (Access::paths() as $permission => $path) {
            $user = User::factory()->create([
                'is_admin' => false,
                'permissions' => [$permission],
            ]);
            $secret = $this->enableTwoFactor($user);

            $this->post('/login', [
                'username' => $user->username,
                'password' => 'password',
            ]);
            $this->post('/login/two-factor', [
                'code' => app(Google2FA::class)->getCurrentOtp($secret),
            ])->assertRedirect($path);

            $this->get($path)->assertOk();
            $this->get('/password')->assertOk();
            $this->post('/logout');
        }
    }

    public function test_user_without_permissions_opens_account_not_admin_pages(): void
    {
        $user = User::factory()->create([
            'username' => 'limited',
            'is_admin' => false,
            'permissions' => [],
        ]);
        $secret = $this->enableTwoFactor($user);

        $this->post('/login', ['username' => 'limited', 'password' => 'password']);
        $this->post('/login/two-factor', [
            'code' => app(Google2FA::class)->getCurrentOtp($secret),
        ])->assertRedirect('/password');

        $this->get('/password')->assertOk();
        $this->get('/users')->assertForbidden();
        $this->get('/activity-logs')->assertForbidden();
        $this->get('/approvals')->assertForbidden();
        $this->get('/property-types')->assertForbidden();
    }

    public function test_admin_keeps_admin_pages_after_app_code(): void
    {
        $admin = User::factory()->create(['username' => 'boss', 'is_admin' => true]);
        $secret = $this->enableTwoFactor($admin);

        $this->post('/login', ['username' => 'boss', 'password' => 'password']);
        $this->post('/login/two-factor', [
            'code' => app(Google2FA::class)->getCurrentOtp($secret),
        ])->assertRedirect('/');

        $this->get('/users')->assertOk();
        $this->get('/approvals')->assertOk();
        $this->get('/activity-logs')->assertOk();
        $this->get('/property-types')->assertOk();
        $this->get('/password')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('can_change_password', true));
    }

    public function test_disabling_app_code_returns_password_only_login(): void
    {
        $user = User::factory()->create(['username' => 'temp', 'is_admin' => true]);
        $secret = $this->enableTwoFactor($user);

        $this->actingAs($user)->delete('/password/two-factor', [
            'current_password' => 'password',
            'code' => app(Google2FA::class)->getCurrentOtp($secret),
        ]);

        $this->post('/logout');
        $this->post('/login', [
            'username' => 'temp',
            'password' => 'password',
        ])->assertRedirect('/');
        $this->assertAuthenticated();
    }

    public function test_recovery_code_can_complete_login(): void
    {
        $user = User::factory()->create(['username' => 'clerk', 'is_admin' => false, 'permissions' => ['receipts']]);
        $codes = app(TwoFactorService::class)->confirm($user, app(TwoFactorService::class)->makeSecret());

        $this->post('/login', [
            'username' => 'clerk',
            'password' => 'password',
        ])->assertRedirect('/login/two-factor');

        $this->post('/login/two-factor', [
            'code' => $codes[0],
        ])->assertRedirect('/receipts');

        $this->assertAuthenticatedAs($user);

        $this->post('/logout');
        $this->post('/login', [
            'username' => 'clerk',
            'password' => 'password',
        ]);
        $this->post('/login/two-factor', [
            'code' => $codes[0],
        ])->assertSessionHasErrors('code');
    }

    public function test_admin_can_disable_another_users_app_code(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $user = User::factory()->create();
        $this->enableTwoFactor($user);

        $this->actingAs($admin)
            ->post('/users/'.$user->id.'/two-factor/disable')
            ->assertRedirect();

        $this->assertFalse(app(TwoFactorService::class)->enabled($user->fresh()));
    }

    private function enableTwoFactor(User $user): string
    {
        $secret = app(TwoFactorService::class)->makeSecret();
        app(TwoFactorService::class)->confirm($user, $secret);

        return $secret;
    }
}
