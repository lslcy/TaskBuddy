<?php

namespace Tests\Feature;

use App\Models\StudentProfile;
use App\Models\User;
use App\UserRole;
use Database\Seeders\TaskBuddyDevelopmentSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

class StudentManagementTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->assertSame('sqlite', DB::getDefaultConnection());
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        $this->artisan('migrate', ['--no-interaction' => true])->assertSuccessful();
        $this->withoutVite();
    }

    public function test_teacher_registers_a_student_with_a_hashed_temporary_password(): void
    {
        $teacher = $this->teacher();
        $input = $this->studentInput();
        $this->actingAs($teacher)
            ->get(route('teacher.students.create'))
            ->assertOk()
            ->assertSee('maxlength="6"', false)
            ->assertSee('Temporary password');

        $response = $this->post(route('teacher.students.store'), array_replace($input, [
            'email' => 'NEW.Student@Example.test',
            'role' => UserRole::Teacher->value,
            'must_change_password' => false,
        ]));

        $student = User::query()->where('email', $input['email'])->sole();
        $response->assertRedirect(route('teacher.students.show', $student));
        $this->assertSame(UserRole::Student, $student->role);
        $this->assertTrue($student->must_change_password);
        $this->assertNotSame($input['password'], $student->password);
        $this->assertTrue(Hash::check($input['password'], $student->password));
        $this->assertSame('000421', $student->studentProfile->student_number);
        $this->assertTrue($teacher->students()->findOrFail($student->id)->is($student));
        $this->assertTrue($student->teachers()->firstOrFail()->is($teacher));

        $this->get(route('teacher.students.show', $student))->assertOk()
            ->assertSee('Student added to your roster.')
            ->assertSee($input['student_number'])
            ->assertSee($input['email'])
            ->assertDontSee($input['password'])
            ->assertDontSee($student->password);
    }

    public function test_new_student_changes_temporary_password_before_accessing_student_features(): void
    {
        $input = $this->studentInput();
        $this->actingAs($this->teacher())->post(route('teacher.students.store'), $input)->assertRedirect();
        $student = User::query()->where('email', $input['email'])->sole();
        $this->post(route('logout'))->assertRedirect(route('login'));

        $login = ['email' => $student->email, 'role' => 'student'];
        $this->post(route('login.store'), $login + ['password' => $input['password']])
            ->assertRedirect(route('student.password.edit'));
        $this->assertAuthenticatedAs($student);
        $this->get(route('student.dashboard'))->assertRedirect(route('student.password.edit'));
        $this->get(route('login'))->assertRedirect(route('student.password.edit'));
        $this->get(route('student.password.edit'))->assertOk()->assertSee('Change your temporary password');

        $temporarySessionHash = session('password_hash_web');
        $sessionId = session()->getId();
        $password = 'New-Student-Pass!274';
        $this->put(route('student.password.update'), [
            'current_password' => $input['password'],
            'password' => $password,
            'password_confirmation' => $password,
        ])->assertRedirect(route('student.dashboard'));

        $student->refresh();
        $this->assertFalse($student->must_change_password);
        $this->assertTrue(Hash::check($password, $student->password));
        $this->assertFalse(Hash::check($input['password'], $student->password));
        $this->assertNotSame($sessionId, session()->getId());
        $this->get(route('student.dashboard'))->assertOk()->assertSee('Your password was updated.');
        $this->get(route('student.password.edit'))->assertRedirect(route('student.dashboard'));

        $this->withSession(['password_hash_web' => $temporarySessionHash])
            ->get(route('student.dashboard'))->assertRedirect(route('login'));
        $this->assertGuest();

        $this->from(route('login'))->post(route('login.store'), $login + ['password' => $input['password']])
            ->assertSessionHasErrors('email');
        $this->post(route('login.store'), $login + ['password' => $password])
            ->assertRedirect(route('student.dashboard'));
    }

    public function test_password_change_rejects_an_incorrect_temporary_password_or_password_reuse(): void
    {
        $student = User::factory()->create(['role' => UserRole::Student, 'must_change_password' => true]);
        $oldHash = $student->password;
        $this->actingAs($student)->from(route('student.password.edit'))
            ->put(route('student.password.update'), [
                'current_password' => 'incorrect',
                'password' => 'Valid-New-Password',
                'password_confirmation' => 'Valid-New-Password',
            ])
            ->assertSessionHasErrors('current_password')
            ->assertSessionMissing('_old_input.current_password')
            ->assertSessionMissing('_old_input.password');

        $this->put(route('student.password.update'), [
            'current_password' => 'password',
            'password' => 'password',
            'password_confirmation' => 'password',
        ])->assertSessionHasErrors('password');

        $student->refresh();
        $this->assertTrue($student->must_change_password);
        $this->assertSame($oldHash, $student->password);
    }

    public function test_registration_requires_matching_passwords_and_a_string_student_number(): void
    {
        $teacher = $this->teacher();
        $input = $this->studentInput();

        $this->actingAs($teacher)->from(route('teacher.students.create'))
            ->post(route('teacher.students.store'), array_replace($input, [
                'student_number' => 421,
                'password_confirmation' => 'different-password',
            ]))
            ->assertRedirect(route('teacher.students.create'))
            ->assertSessionHasErrors(['student_number', 'password'])
            ->assertSessionMissing('_old_input.password')
            ->assertSessionMissing('_old_input.password_confirmation');

        $this->assertDatabaseMissing('users', ['email' => $input['email']]);
    }

    public function test_registration_rejects_student_numbers_over_six_digits_or_with_letters(): void
    {
        $this->actingAs($this->teacher())->from(route('teacher.students.create'));

        foreach (['0000421', '0042A1'] as $number) {
            $input = $this->studentInput(['student_number' => $number]);
            $this->post(route('teacher.students.store'), $input)
                ->assertRedirect(route('teacher.students.create'))
                ->assertSessionHasErrors(['student_number' => 'Use up to six digits for the student number.']);

            $this->assertDatabaseMissing('users', ['email' => $input['email']]);
        }
    }

    public function test_registration_rejects_duplicate_email_and_student_number_without_enrolling_existing_accounts(): void
    {
        $teacher = $this->teacher();
        $otherTeacher = $this->teacher();
        $profile = StudentProfile::factory()->create(['student_number' => '000421']);
        $otherTeacher->students()->attach($profile->user);
        $originalPassword = $profile->user->password;

        $this->actingAs($teacher)->from(route('teacher.students.create'))
            ->post(route('teacher.students.store'), $this->studentInput([
                'email' => strtoupper($profile->user->email),
                'student_number' => '000714',
            ]))->assertSessionHasErrors('email');

        $input = $this->studentInput();
        $this->post(route('teacher.students.store'), $input)->assertSessionHasErrors('student_number');

        $this->assertSame($originalPassword, $profile->user->fresh()->password);
        $this->assertSame('000421', $profile->fresh()->student_number);
        $this->assertDatabaseMissing('users', ['email' => $input['email']]);
        $this->assertDatabaseMissing('teacher_student', ['teacher_id' => $teacher->id]);
        $this->assertDatabaseHas('teacher_student', [
            'teacher_id' => $otherTeacher->id,
            'student_id' => $profile->user_id,
        ]);
    }

    public function test_registration_rolls_back_the_account_if_profile_creation_fails(): void
    {
        $teacher = $this->teacher();
        $input = $this->studentInput();
        Event::listen('eloquent.creating: '.StudentProfile::class, fn () => throw new RuntimeException('Profile write failed.'));
        $this->withoutExceptionHandling();

        try {
            $this->actingAs($teacher)->post(route('teacher.students.store'), $input);
            $this->fail('The profile write should have failed.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Profile write failed.', $exception->getMessage());
        }

        $this->assertDatabaseMissing('users', ['email' => $input['email']]);
        $this->assertDatabaseCount('student_profiles', 0);
        $this->assertDatabaseCount('teacher_student', 0);
    }

    public function test_teacher_can_search_only_their_roster_and_see_the_actual_total(): void
    {
        $teacher = $this->teacher();
        $alice = User::factory()->create(['role' => UserRole::Student, 'name' => 'Alice Rivera', 'email' => 'alice@school.test']);
        StudentProfile::factory()->for($alice)->create(['student_number' => '000041']);
        $ben = User::factory()->create(['role' => UserRole::Student, 'name' => 'Ben Santos', 'email' => 'ben@school.test']);
        StudentProfile::factory()->for($ben)->create(['student_number' => '000072']);
        $outsider = User::factory()->create(['role' => UserRole::Student, 'name' => 'Alice Overseas', 'email' => 'hidden@school.test']);
        StudentProfile::factory()->for($outsider)->create(['student_number' => '9000041']);
        $this->teacher()->students()->attach($outsider);
        $teacher->students()->attach([$alice->id, $ben->id]);

        $this->actingAs($teacher)->get(route('teacher.students.index'))
            ->assertOk()
            ->assertViewHas('total', 2)
            ->assertSee($alice->name)
            ->assertSee($ben->name)
            ->assertDontSee($outsider->name);

        foreach (['Rivera', 'alice@school', '000041'] as $search) {
            $this->get(route('teacher.students.index', ['search' => $search]))
                ->assertOk()
                ->assertViewHas('total', 2)
                ->assertViewHas('students', fn ($students) => $students->total() === 1)
                ->assertSee($alice->name)
                ->assertDontSee($ben->name)
                ->assertDontSee($outsider->name);
        }

        $this->get(route('teacher.students.index', ['search' => '%']))->assertSee('No students match your search.');
        $this->actingAs($this->teacher())->get(route('teacher.students.index'))->assertSee('No students on your roster yet.');
    }

    public function test_teacher_cannot_view_or_remove_another_teachers_student_by_id(): void
    {
        $teacher = $this->teacher();
        $otherTeacher = $this->teacher();
        $student = StudentProfile::factory()->create()->user;
        $otherTeacher->students()->attach($student);

        $this->actingAs($teacher)
            ->get(route('teacher.students.show', $student))
            ->assertNotFound();
        $this->delete(route('teacher.students.destroy', $student))->assertNotFound();

        $this->assertDatabaseHas('teacher_student', [
            'teacher_id' => $otherTeacher->id,
            'student_id' => $student->id,
        ]);
    }

    public function test_removing_a_shared_student_preserves_the_account_profile_and_other_roster(): void
    {
        $teacher = $this->teacher();
        $otherTeacher = $this->teacher();
        $profile = StudentProfile::factory()->create();
        $teacher->students()->attach($profile->user);
        $otherTeacher->students()->attach($profile->user);

        $this->actingAs($teacher)
            ->get(route('teacher.students.show', $profile->user))
            ->assertOk()
            ->assertSee('Confirm removal');
        $this->delete(route('teacher.students.destroy', $profile->user))
            ->assertRedirect(route('teacher.students.index'));
        $this->get(route('teacher.students.index'))->assertSee('Student removed from your roster.')->assertViewHas('total', 0);

        $this->assertDatabaseMissing('teacher_student', ['teacher_id' => $teacher->id, 'student_id' => $profile->user_id]);
        $this->assertDatabaseHas('users', ['id' => $profile->user_id]);
        $this->assertDatabaseHas('student_profiles', ['id' => $profile->id]);
        $this->actingAs($otherTeacher)->get(route('teacher.students.show', $profile->user))->assertOk();
    }

    /** @return array<string, array{string, string}> */
    public static function rosterRoutes(): array
    {
        return [
            'list' => ['GET', 'index'],
            'add form' => ['GET', 'create'],
            'register' => ['POST', 'store'],
            'detail' => ['GET', 'show'],
            'remove' => ['DELETE', 'destroy'],
        ];
    }

    #[DataProvider('rosterRoutes')]
    public function test_roster_routes_require_teacher_authentication(string $method, string $name): void
    {
        $parameters = in_array($name, ['show', 'destroy'], true) ? ['student' => 1] : [];
        $url = route('teacher.students.'.$name, $parameters);
        $this->call($method, $url)->assertRedirect(route('login'));

        $this->actingAs(User::factory()->create(['role' => UserRole::Student]))
            ->call($method, $url)->assertForbidden();
    }

    public function test_teachers_cannot_use_the_student_password_change_endpoint(): void
    {
        $this->actingAs($this->teacher())->get(route('student.password.edit'))->assertForbidden();
        $this->put(route('student.password.update'))->assertForbidden();
    }

    public function test_roster_mutations_require_csrf_tokens(): void
    {
        $this->app->detectEnvironment(fn (): string => 'local');
        $teacher = $this->teacher();
        $student = StudentProfile::factory()->create()->user;
        $teacher->students()->attach($student);

        $this->actingAs($teacher)->post(route('teacher.students.store'), $this->studentInput())->assertStatus(419);
        $this->delete(route('teacher.students.destroy', $student))->assertStatus(419);
        $this->assertDatabaseHas('teacher_student', ['teacher_id' => $teacher->id, 'student_id' => $student->id]);
    }

    public function test_development_seeder_preserves_existing_credentials_and_seeds_one_membership(): void
    {
        $teacher = User::factory()->create(['role' => UserRole::Teacher, 'email' => 'teacher@taskbuddy.test']);
        $student = User::factory()->create(['role' => UserRole::Student, 'email' => 'student@taskbuddy.test']);
        $this->app->detectEnvironment(fn (): string => 'local');

        for ($run = 0; $run < 2; $run++) {
            $this->artisan('db:seed', ['--class' => TaskBuddyDevelopmentSeeder::class, '--no-interaction' => true])->assertSuccessful();
        }

        $this->assertSame($teacher->password, $teacher->fresh()->password);
        $this->assertSame($student->password, $student->fresh()->password);
        $this->assertSame('000001', $student->studentProfile->student_number);
        $this->assertDatabaseCount('users', 2);
        $this->assertDatabaseCount('student_profiles', 1);
        $this->assertDatabaseCount('teacher_student', 1);
        $this->assertDatabaseHas('teacher_student', ['teacher_id' => $teacher->id, 'student_id' => $student->id]);
    }

    private function teacher(): User
    {
        return User::factory()->create(['role' => UserRole::Teacher]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function studentInput(array $overrides = []): array
    {
        return array_replace([
            'name' => 'New Student',
            'student_number' => '000421',
            'email' => 'new.student@example.test',
            'password' => 'Temporary-Student!421',
            'password_confirmation' => 'Temporary-Student!421',
        ], $overrides);
    }
}
