<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\RfidCardStatus;
use App\TaskStatus;
use App\UserRole;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

#[Fillable(['name', 'email', 'password'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'role' => UserRole::class,
            'must_change_password' => 'boolean',
            'can_manage_inventory' => 'boolean',
        ];
    }

    public function landingRoute(): string
    {
        if ($this->role === UserRole::Student && $this->must_change_password) {
            return 'student.password.edit';
        }

        return $this->role->dashboardRoute();
    }

    /** @return HasOne<StudentProfile, $this> */
    public function studentProfile(): HasOne
    {
        return $this->hasOne(StudentProfile::class);
    }

    /** @return BelongsToMany<User, $this> */
    public function students(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'teacher_student', 'teacher_id', 'student_id')
            ->withTimestamps()
            ->where('users.role', UserRole::Student->value);
    }

    /** @return BelongsToMany<User, $this> */
    public function teachers(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'teacher_student', 'student_id', 'teacher_id')
            ->withTimestamps()
            ->where('users.role', UserRole::Teacher->value);
    }

    /** @return HasMany<Task, $this> */
    public function tasks(): HasMany
    {
        return $this->hasMany(Task::class, 'teacher_id');
    }

    /** @return BelongsToMany<Task, $this> */
    public function assignedTasks(): BelongsToMany
    {
        return $this->belongsToMany(Task::class, 'task_assignments', 'student_id', 'task_id')
            ->whereIn('tasks.status', [TaskStatus::Published->value, TaskStatus::Closed->value]);
    }

    /** @return HasMany<TaskAssignment, $this> */
    public function taskAssignments(): HasMany
    {
        return $this->hasMany(TaskAssignment::class, 'student_id');
    }

    /** @return HasOne<PointWallet, $this> */
    public function pointWallet(): HasOne
    {
        return $this->hasOne(PointWallet::class, 'student_id');
    }

    /** @return HasMany<RfidCard, $this> */
    public function rfidCards(): HasMany
    {
        return $this->hasMany(RfidCard::class, 'student_id');
    }

    /** @return HasOne<RfidCard, $this> */
    public function activeRfidCard(): HasOne
    {
        return $this->hasOne(RfidCard::class, 'student_id')->where('status', RfidCardStatus::Active);
    }

    /** @return HasMany<Redemption, $this> */
    public function redemptions(): HasMany
    {
        return $this->hasMany(Redemption::class, 'student_id');
    }
}
