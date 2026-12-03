<?php

namespace Tests\Feature;

use App\Models\PointWallet;
use App\Models\RfidCard;
use App\Models\StudentProfile;
use App\Models\User;
use App\RfidCardEventType;
use App\RfidCardStatus;
use App\Services\RfidLookup;
use App\UserRole;
use Illuminate\Database\UniqueConstraintViolationException;
use Tests\TestCase;

class RfidManagementTest extends TestCase
{
    private User $teacher;

    private User $student;

    private User $otherTeacher;

    private User $otherStudent;

    protected function setUp(): void
    {
        parent::setUp();

        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        $this->artisan('migrate', ['--no-interaction' => true])->assertSuccessful();
        $this->withoutVite();

        $this->teacher = User::factory()->create(['role' => UserRole::Teacher]);
        $this->student = User::factory()->create(['role' => UserRole::Student, 'name' => 'Roster Student', 'password' => 'FixturePassword']);
        $this->otherTeacher = User::factory()->create(['role' => UserRole::Teacher]);
        $this->otherStudent = User::factory()->create(['role' => UserRole::Student, 'name' => 'Unrelated Student']);
        $this->teacher->students()->attach($this->student);
        $this->otherTeacher->students()->attach($this->otherStudent);
        StudentProfile::factory()->for($this->student)->create(['student_number' => '000712']);
        PointWallet::factory()->for($this->student, 'student')->create(['balance' => 185]);
    }

    public function test_a_teacher_registers_a_canonical_pending_uid_and_can_find_it_in_their_roster(): void
    {
        $outside = RfidCard::factory()->for($this->otherStudent, 'student')->for($this->otherTeacher, 'registrar')
            ->active()->create(['uid' => '0D1A0001']);

        $this->actingAs($this->teacher)->get(route('teacher.rfid.create', ['student' => $this->student->id]))
            ->assertOk()->assertViewHas('selected', $this->student->id)->assertDontSee('Unrelated Student');
        $card = $this->requestCard('00:ab:12:34');

        $this->assertSame('00AB1234', $card->uid);
        $this->assertSame(RfidCardStatus::Pending, $card->status);
        $this->assertSame(RfidCardEventType::Requested, $card->events()->sole()->type);
        $this->assertNull(app(RfidLookup::class)->resolve($card->uid));
        $this->assertNull(app(RfidLookup::class)->resolve($outside->uid.'ZZ'));
        $this->assertNull(app(RfidLookup::class)->resolve('00000000'));
        $this->get(route('teacher.rfid.show', $card))->assertOk()->assertSee('Registration requested');

        foreach (['00 AB 12 34', '000712', 'Roster Student'] as $search) {
            $this->get(route('teacher.rfid.index', ['search' => $search, 'status' => 'pending']))
                ->assertOk()->assertSee('00AB1234')->assertDontSee($outside->uid)
                ->assertViewHas('counts', ['registered' => 1, 'pending' => 1, 'active' => 0, 'rejected' => 0, 'revoked' => 0]);
        }
    }

    public function test_invalid_and_duplicate_uids_are_rejected_without_disclosing_other_card_owners(): void
    {
        $original = RfidCard::factory()->for($this->otherStudent, 'student')->for($this->otherTeacher, 'registrar')
            ->create(['uid' => '00AB1234', 'status' => RfidCardStatus::Rejected]);
        $this->actingAs($this->teacher);

        foreach (['00:AB:1:234', '00ABXY34', '123456'] as $invalid) {
            $this->post(route('teacher.rfid.store'), ['student_id' => $this->student->id, 'uid' => $invalid])
                ->assertSessionHasErrors('uid');
        }

        $this->postJson(route('teacher.rfid.store'), ['student_id' => $this->student->id, 'uid' => '00 ab 12 34'])
            ->assertUnprocessable()->assertJsonValidationErrors(['uid'])
            ->assertJsonPath('errors.uid.0', 'This RFID UID is unavailable. Use a different card.')
            ->assertDontSee('Unrelated Student');

        $this->assertDatabaseCount('rfid_cards', 1);
        $this->assertSame($this->otherStudent->id, $original->refresh()->student_id);
    }

    public function test_registration_validation_can_redisplay_the_form_with_malformed_student_input(): void
    {
        $this->actingAs($this->teacher)->from(route('teacher.rfid.create'))
            ->post(route('teacher.rfid.store'), ['student_id' => [$this->student->id], 'uid' => '00AB1234'])
            ->assertRedirect(route('teacher.rfid.create'))->assertSessionHasErrors('student_id');
        $this->withSession(['_old_input' => ['student_id' => [$this->student->id]]])
            ->get(route('teacher.rfid.create'))->assertOk()->assertSee('Choose a student');
        $this->assertDatabaseCount('rfid_cards', 0);
    }

    public function test_rfid_routes_respect_roles_roster_ownership_and_temporary_passwords(): void
    {
        $card = $this->requestCard('00AB1234');

        $this->actingAs($this->otherTeacher)->get(route('teacher.rfid.show', $card))->assertNotFound();
        $this->delete(route('teacher.rfid.destroy', $card))->assertNotFound();
        $this->post(route('teacher.rfid.store'), ['student_id' => $this->student->id, 'uid' => '01020304'])->assertNotFound();
        $this->post(route('student.rfid.confirm', $card))->assertForbidden();

        $this->otherTeacher->students()->attach($this->student);
        $this->get(route('teacher.rfid.show', $card))->assertOk()->assertDontSee('Cancel request');
        $this->delete(route('teacher.rfid.destroy', $card))->assertNotFound();

        $this->actingAs($this->otherStudent);
        $this->withRecentPassword();
        $this->get(route('teacher.rfid.index'))->assertForbidden();
        $this->get(route('student.rfid.index'))->assertOk()->assertDontSee($card->uid);
        foreach (['confirm', 'reject', 'revoke'] as $action) {
            $this->post(route('student.rfid.'.$action, $card))->assertNotFound();
        }

        $this->student->forceFill(['must_change_password' => true])->save();
        $this->flushSession()->actingAs($this->student)->get(route('student.rfid.index'))->assertRedirect(route('student.password.edit'));
        $this->assertSame(RfidCardStatus::Pending, $card->refresh()->status);
    }

    public function test_only_recent_password_confirmation_unlocks_activation_and_rejection(): void
    {
        $pending = $this->requestCard('00AB1234');
        $rejected = $this->requestCard('01020304');

        $this->actingAs($this->student)->get(route('student.rfid.index'))
            ->assertOk()->assertSee('Blue test card')->assertSee('Confirm password')->assertSee('185')->assertDontSee('Activate card');

        $this->post(route('student.rfid.confirm', $pending))->assertRedirect(route('student.rfid.password.confirm'));
        $this->postJson(route('student.rfid.reject', $rejected))->assertStatus(423);
        $this->post(route('student.rfid.password.verify'), ['password' => 'WrongPassword'])->assertSessionHasErrors('password');
        $this->post(route('student.rfid.password.verify'), ['password' => 'FixturePassword'])->assertRedirect(route('student.rfid.index'))
            ->assertSessionHas('auth.password_confirmed_at');

        $this->post(route('student.rfid.reject', $rejected))->assertRedirect(route('student.rfid.index'));
        $this->assertSame(RfidCardStatus::Rejected, $rejected->refresh()->status);
        $this->assertSame(RfidCardEventType::Rejected, $rejected->events()->latest('id')->firstOrFail()->type);
        $this->assertNull(app(RfidLookup::class)->resolve($rejected->uid));

        $this->post(route('student.rfid.confirm', $pending))->assertRedirect(route('student.rfid.index'));
        $this->assertSame(RfidCardStatus::Active, $pending->refresh()->status);
        $this->assertNotNull($pending->confirmed_at);
        $resolved = app(RfidLookup::class)->resolve('00:ab:12:34');
        $this->assertTrue($resolved->student->is($this->student));
        $this->assertSame(185, $resolved->student->pointWallet->balance);

        $this->travel(6)->minutes();
        $this->post(route('student.rfid.revoke', $pending))->assertRedirect(route('student.rfid.password.confirm'));
        $this->assertSame(RfidCardStatus::Active, $pending->refresh()->status);
    }

    public function test_replacing_and_revoking_cards_preserves_the_wallet_and_records_events(): void
    {
        $old = $this->requestCard('00AB1234');
        $walletId = $this->student->pointWallet->id;
        $this->actingAs($this->student);
        $this->withRecentPassword();
        $this->post(route('student.rfid.confirm', $old))->assertRedirect(route('student.rfid.index'));

        $new = $this->requestCard('00CE1234');
        $otherPending = $this->requestCard('04050607');

        $this->actingAs($this->student);
        $this->withRecentPassword();
        $this->post(route('student.rfid.confirm', $new))->assertRedirect(route('student.rfid.index'));

        $this->assertSame(RfidCardStatus::Revoked, $old->refresh()->status);
        $this->assertSame('replaced', $old->revocation_reason);
        $this->assertNotNull($old->revoked_at);
        $this->assertSame(RfidCardEventType::Replaced, $old->events()->latest('id')->firstOrFail()->type);
        $this->assertSame($old->id, $new->events()->latest('id')->firstOrFail()->metadata['previous_card_id']);
        $this->assertSame(RfidCardStatus::Rejected, $otherPending->refresh()->status);
        $this->assertSame('another_card_confirmed', $otherPending->events()->latest('id')->firstOrFail()->metadata['reason']);
        $this->assertNull(app(RfidLookup::class)->resolve($old->uid));
        $this->assertSame($new->id, app(RfidLookup::class)->resolve($new->uid)?->id);

        $this->post(route('student.rfid.revoke', $new))->assertRedirect(route('student.rfid.index'));
        $this->assertSame(RfidCardStatus::Revoked, $new->refresh()->status);
        $this->assertSame('lost', $new->revocation_reason);
        $this->assertSame(RfidCardEventType::Revoked, $new->events()->latest('id')->firstOrFail()->type);
        $this->assertNull(app(RfidLookup::class)->resolve($new->uid));
        $this->assertSame($walletId, $this->student->fresh()->pointWallet->id);
        $this->assertSame(185, $this->student->fresh()->pointWallet->balance);
        $this->assertDatabaseCount('point_transactions', 0);
    }

    public function test_membership_removal_invalidates_the_teachers_requests_and_preserves_active_history(): void
    {
        $active = $this->requestCard('00AB1234');
        $this->actingAs($this->student);
        $this->withRecentPassword();
        $this->post(route('student.rfid.confirm', $active))->assertRedirect(route('student.rfid.index'));
        $pending = $this->requestCard('00CE1234');
        $this->otherTeacher->students()->attach($this->student);
        $outsideRequest = RfidCard::factory()->for($this->student, 'student')->for($this->otherTeacher, 'registrar')->create();

        $this->delete(route('teacher.students.destroy', $this->student))->assertRedirect(route('teacher.students.index'));
        $this->get(route('teacher.rfid.show', $active))->assertNotFound();
        $this->assertSame(RfidCardStatus::Active, $active->refresh()->status);
        $this->assertSame(2, $active->events()->count());
        $this->assertSame(RfidCardStatus::Pending, $outsideRequest->refresh()->status);
        $this->assertSame(RfidCardStatus::Rejected, $pending->refresh()->status);
        $this->assertSame('roster_removed', $pending->events()->latest('id')->firstOrFail()->metadata['reason']);

        $this->otherTeacher->students()->detach($this->student);
        $this->actingAs($this->student);
        $this->withRecentPassword();
        $this->post(route('student.rfid.confirm', $pending))->assertSessionHasErrors('card');
        $this->post(route('student.rfid.confirm', $outsideRequest))->assertRedirect(route('student.rfid.index'))->assertSessionHasErrors('card');
        $this->assertSame(RfidCardStatus::Rejected, $outsideRequest->refresh()->status);
        $this->assertSame('roster_removed', $outsideRequest->events()->sole()->metadata['reason']);
        $this->assertSame($active->id, app(RfidLookup::class)->resolve($active->uid)?->id);
    }

    public function test_a_teacher_can_cancel_their_pending_request_only_once(): void
    {
        $card = $this->requestCard('00AB1234');
        $this->delete(route('teacher.rfid.destroy', $card))->assertRedirect(route('teacher.rfid.show', $card));
        $this->delete(route('teacher.rfid.destroy', $card))->assertSessionHasErrors('card');

        $this->assertSame(RfidCardStatus::Rejected, $card->refresh()->status);
        $this->assertSame(RfidCardEventType::Cancelled, $card->events()->latest('id')->firstOrFail()->type);
        $this->assertSame(2, $card->events()->count());
    }

    public function test_the_database_rejects_a_second_active_card_even_outside_the_service(): void
    {
        RfidCard::factory()->for($this->student, 'student')->active()->create();
        RfidCard::factory()->for($this->student, 'student')->count(2)->create();

        $this->expectException(UniqueConstraintViolationException::class);
        RfidCard::factory()->for($this->student, 'student')->active()->create();
    }

    public function test_password_confirmations_and_teacher_requests_are_rate_limited(): void
    {
        $this->actingAs($this->student);
        for ($index = 0; $index < 5; $index++) {
            $this->postJson(route('student.rfid.password.verify'), ['password' => 'WrongPassword'])->assertUnprocessable();
        }
        $this->postJson(route('student.rfid.password.verify'), ['password' => 'FixturePassword'])->assertTooManyRequests();

        $this->actingAs($this->teacher);
        for ($index = 0; $index < 8; $index++) {
            $this->postJson(route('teacher.rfid.store'), ['student_id' => $this->student->id, 'uid' => 'Invalid'])->assertUnprocessable();
        }
        $this->postJson(route('teacher.rfid.store'), ['student_id' => $this->student->id, 'uid' => '00AB1234'])->assertTooManyRequests();

        $this->assertDatabaseCount('rfid_cards', 0);
    }

    private function requestCard(string $uid): RfidCard
    {
        $this->actingAs($this->teacher)->post(route('teacher.rfid.store'), [
            'student_id' => $this->student->id,
            'uid' => $uid,
            'label' => 'Blue test card',
        ])->assertRedirect()->assertSessionHasNoErrors();

        return $this->student->rfidCards()->latest('id')->firstOrFail();
    }

    private function withRecentPassword(): void
    {
        $this->withSession(['auth.password_confirmed_at' => now()->timestamp]);
    }
}
