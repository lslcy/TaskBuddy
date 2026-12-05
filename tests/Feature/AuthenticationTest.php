<?php

namespace Tests\Feature;

use App\Models\User;
use App\UserRole;
use Database\Seeders\TaskBuddyDevelopmentSeeder;
use Illuminate\Support\Facades\DB;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->assertSame('sqlite', DB::getDefaultConnection());
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        $this->artisan('migrate', ['--no-interaction' => true])->assertSuccessful();
        $this->withoutVite();
    }

    /** @return array<string, array{UserRole, UserRole}> */
    public static function dashboardRoles(): array
    {
        return [
            'teacher' => [UserRole::Teacher, UserRole::Student],
            'student' => [UserRole::Student, UserRole::Teacher],
        ];
    }

    #[DataProvider('dashboardRoles')]
    public function test_each_role_can_sign_in_to_its_dashboard(UserRole $role, UserRole $otherRole): void
    {
        $user = User::factory()->create(['role' => $role]);
        $this->get(route($otherRole->dashboardRoute()))->assertRedirect(route('login'));
        $this->get(route('login'))->assertOk()->assertSee('Complete. Earn. Redeem.');
        $this->withSession(['_token' => 'guest-token']);
        $sessionId = session()->getId();

        $this->post(route('login.store'), [
            'email' => $user->email,
            'password' => 'password',
            'role' => $role->value,
        ])->assertRedirect(route($role->dashboardRoute()));

        $this->assertAuthenticatedAs($user);
        $this->assertNotSame($sessionId, session()->getId());
        $this->assertNotSame('guest-token', session()->token());
        $this->get(route($role->dashboardRoute()))
            ->assertOk()
            ->assertSee($user->name)
            ->assertSeeText(ucfirst($role->value).' dashboard')
            ->assertDontSeeText('Your classroom at a glance.')
            ->assertDontSeeText('Your tasks, progress, and points in one place.');
        $this->get(route('login'))->assertRedirect(route($role->dashboardRoute()));
    }

    public function test_invalid_credentials_are_rejected(): void
    {
        $user = User::factory()->create(['role' => UserRole::Student]);

        $this->from(route('login'))->post(route('login.store'), [
            'email' => $user->email,
            'password' => 'incorrect-password',
            'role' => 'student',
        ])->assertRedirect(route('login'))
            ->assertSessionHasErrors(['email' => 'The email, password, or role is incorrect.'])
            ->assertSessionMissing('_old_input.password');

        $this->assertGuest();
    }

    #[DataProvider('dashboardRoles')]
    public function test_correct_credentials_cannot_sign_in_under_the_wrong_role(UserRole $role, UserRole $otherRole): void
    {
        $user = User::factory()->create(['role' => $role]);

        $this->from(route('login'))->post(route('login.store'), [
            'email' => $user->email,
            'password' => 'password',
            'role' => $otherRole->value,
        ])->assertRedirect(route('login'))
            ->assertSessionHasErrors(['email' => 'The email, password, or role is incorrect.']);

        $this->assertGuest();
    }

    public function test_invalid_login_input_is_rejected(): void
    {
        $this->from(route('login'))->post(route('login.store'), [
            'email' => 'invalid-email',
            'role' => 'admin',
        ])->assertRedirect(route('login'))
            ->assertSessionHasErrors(['email', 'password', 'role']);

        $this->assertGuest();
    }

    #[DataProvider('dashboardRoles')]
    public function test_signed_in_users_cannot_open_the_other_dashboard(UserRole $role, UserRole $otherRole): void
    {
        $this->actingAs(User::factory()->create(['role' => $role]))
            ->get(route($otherRole->dashboardRoute()))
            ->assertForbidden();
    }

    public function test_guests_are_redirected_from_both_dashboards(): void
    {
        $this->get(route('teacher.dashboard'))->assertRedirect(route('login'));
        $this->get(route('student.dashboard'))->assertRedirect(route('login'));
    }

    public function test_five_failures_temporarily_block_login(): void
    {
        $user = User::factory()->create(['role' => UserRole::Student]);
        $login = ['email' => $user->email, 'role' => 'student'];

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->from(route('login'))->post(route('login.store'), $login + ['password' => 'wrong'])
                ->assertSessionHasErrors(['email' => 'The email, password, or role is incorrect.']);
        }

        $this->post(route('login.store'), $login + ['password' => 'password'])
            ->assertSessionHasErrors('email');
        $this->assertStringContainsString('Too many sign-in attempts.', session('errors')->first('email'));
        $this->assertGuest();

        $this->travel(61)->seconds();
        $this->post(route('login.store'), $login + ['password' => 'password'])
            ->assertRedirect(route('student.dashboard'));
        $this->assertAuthenticatedAs($user);
    }

    public function test_logout_requires_post_and_invalidates_the_session(): void
    {
        $user = User::factory()->create(['role' => UserRole::Student]);
        $this->actingAs($user)->withSession(['_token' => 'signed-in-token', 'private-value' => true]);
        $sessionId = session()->getId();

        $this->get(route('logout'))->assertMethodNotAllowed();
        $this->post(route('logout'))->assertRedirect(route('login'))->assertSessionMissing('private-value');

        $this->assertGuest();
        $this->assertNotSame($sessionId, session()->getId());
        $this->assertNotSame('signed-in-token', session()->token());
        $this->get(route('student.dashboard'))->assertRedirect(route('login'));
    }

    public function test_login_and_logout_reject_requests_without_a_csrf_token(): void
    {
        $this->app->detectEnvironment(fn (): string => 'local');

        $this->post(route('login.store'))->assertStatus(419);
        $this->actingAs(User::factory()->create())
            ->post(route('logout'))
            ->assertStatus(419);

        $this->assertAuthenticated();
    }

    public function test_public_registration_is_unavailable(): void
    {
        $this->post('/register', ['role' => 'teacher'])->assertNotFound();
    }

    public function test_new_users_default_to_student(): void
    {
        $user = User::factory()->create()->refresh();

        $this->assertSame(UserRole::Student, $user->role);
    }

    public function test_demo_accounts_can_only_be_seeded_locally(): void
    {
        $this->expectException(LogicException::class);

        $this->app->make(TaskBuddyDevelopmentSeeder::class)->run();
    }
}
