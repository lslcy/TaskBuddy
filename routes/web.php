<?php

use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\Auth\StudentPasswordController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\Student\PointsController;
use App\Http\Controllers\Student\SubmissionController;
use App\Http\Controllers\Student\TaskController as StudentTaskController;
use App\Http\Controllers\SubmissionAttachmentController;
use App\Http\Controllers\Teacher\ApprovalController;
use App\Http\Controllers\Teacher\StudentController;
use App\Http\Controllers\Teacher\TaskController as TeacherTaskController;
use App\Http\Middleware\RequirePermanentPassword;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/login');

Route::middleware('guest')->group(function (): void {
    Route::get('/login', [AuthenticatedSessionController::class, 'create'])->name('login');
    Route::post('/login', [AuthenticatedSessionController::class, 'store'])->name('login.store');
});

Route::middleware('auth')->group(function (): void {
    Route::post('/logout', [AuthenticatedSessionController::class, 'destroy'])->name('logout');

    Route::middleware('role:teacher')->prefix('teacher')->name('teacher.')->group(function (): void {
        Route::get('/dashboard', [DashboardController::class, 'teacher'])->name('dashboard');

        Route::prefix('approvals')->name('approvals.')->group(function (): void {
            Route::get('/', [ApprovalController::class, 'index'])->name('index');
            Route::get('/{submission}', [ApprovalController::class, 'show'])->whereNumber('submission')->name('show');
            Route::patch('/{submission}', [ApprovalController::class, 'update'])->whereNumber('submission')->name('update');
            Route::get('/{submission}/attachment', SubmissionAttachmentController::class)->whereNumber('submission')->name('attachment');
        });

        Route::prefix('students')->name('students.')->controller(StudentController::class)->group(function (): void {
            Route::get('/', 'index')->name('index');
            Route::get('/create', 'create')->name('create');
            Route::post('/', 'store')->name('store');
            Route::get('/{student}', 'show')->whereNumber('student')->name('show');
            Route::delete('/{student}', 'destroy')->whereNumber('student')->name('destroy');
        });

        Route::prefix('tasks')->name('tasks.')->controller(TeacherTaskController::class)->group(function (): void {
            Route::get('/', 'index')->name('index');
            Route::get('/create', 'create')->name('create');
            Route::post('/', 'store')->name('store');
            Route::get('/{task}', 'show')->whereNumber('task')->name('show');
            Route::get('/{task}/edit', 'edit')->whereNumber('task')->name('edit');
            Route::put('/{task}', 'update')->whereNumber('task')->name('update');
            Route::post('/{task}/publish', 'publish')->whereNumber('task')->name('publish');
            Route::post('/{task}/close', 'close')->whereNumber('task')->name('close');
            Route::delete('/{task}', 'destroy')->whereNumber('task')->name('destroy');
        });
    });

    Route::middleware(['role:student', 'auth.session'])->prefix('student')->name('student.')->group(function (): void {
        Route::get('/change-password', [StudentPasswordController::class, 'edit'])->name('password.edit');
        Route::put('/change-password', [StudentPasswordController::class, 'update'])
            ->middleware('throttle:6,1')
            ->name('password.update');

        Route::middleware(RequirePermanentPassword::class)->group(function (): void {
            Route::get('/dashboard', [DashboardController::class, 'student'])->name('dashboard');
            Route::get('/points', PointsController::class)->name('points.index');

            Route::get('/tasks', [StudentTaskController::class, 'index'])->name('tasks.index');
            Route::get('/tasks/{task}', [StudentTaskController::class, 'show'])->whereNumber('task')->name('tasks.show');
            Route::post('/tasks/{task}/submissions', [SubmissionController::class, 'store'])->whereNumber('task')->name('tasks.submissions.store');
            Route::get('/submissions/{submission}/attachment', SubmissionAttachmentController::class)->whereNumber('submission')->name('submissions.attachment');
        });
    });
});
