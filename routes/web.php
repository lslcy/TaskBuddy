<?php

use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\Auth\StudentPasswordController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\RewardImageController;
use App\Http\Controllers\Student\PointsController;
use App\Http\Controllers\Student\RedemptionController as StudentRedemptionController;
use App\Http\Controllers\Student\RewardsController;
use App\Http\Controllers\Student\RfidController as StudentRfidController;
use App\Http\Controllers\Student\SubmissionController;
use App\Http\Controllers\Student\TaskController as StudentTaskController;
use App\Http\Controllers\SubmissionAttachmentController;
use App\Http\Controllers\Teacher\ApprovalController;
use App\Http\Controllers\Teacher\CompartmentController;
use App\Http\Controllers\Teacher\DispenserController;
use App\Http\Controllers\Teacher\RedemptionController as TeacherRedemptionController;
use App\Http\Controllers\Teacher\RewardController;
use App\Http\Controllers\Teacher\RfidController as TeacherRfidController;
use App\Http\Controllers\Teacher\StudentController;
use App\Http\Controllers\Teacher\TaskController as TeacherTaskController;
use App\Http\Middleware\RequirePermanentPassword;
use App\Services\RewardImages;
use Illuminate\Auth\Middleware\RequirePassword;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/login');
Route::get('/reward-images/{image}', RewardImageController::class)->where('image', RewardImages::FILE_PATTERN)->name('rewards.image');

Route::middleware('guest')->group(function (): void {
    Route::get('/login', [AuthenticatedSessionController::class, 'create'])->name('login');
    Route::post('/login', [AuthenticatedSessionController::class, 'store'])->name('login.store');
});

Route::middleware('auth')->group(function (): void {
    Route::post('/logout', [AuthenticatedSessionController::class, 'destroy'])->name('logout');

    Route::middleware('role:teacher')->prefix('teacher')->name('teacher.')->group(function (): void {
        Route::get('/dashboard', [DashboardController::class, 'teacher'])->name('dashboard');
        Route::get('/dispenser', DispenserController::class)->middleware('can:manage-inventory')->name('dispenser.index');
        Route::get('/dispenser/status', [DispenserController::class, 'status'])->middleware('can:manage-inventory')->name('dispenser.status');

        Route::prefix('redemptions')->name('redemptions.')->controller(TeacherRedemptionController::class)->group(function (): void {
            Route::get('/', 'index')->name('index');
            Route::get('/{reference}', 'show')->whereUuid('reference')->name('show');
            Route::post('/{reference}/reconcile', 'reconcile')->whereUuid('reference')
                ->middleware(['can:manage-inventory', 'throttle:redemption-change'])->name('reconcile');
        });

        Route::prefix('rewards')->name('rewards.')->group(function (): void {
            Route::get('/', [RewardController::class, 'index'])->name('index');
            Route::get('/history', [RewardController::class, 'history'])->name('history');

            Route::middleware('can:manage-inventory')->group(function (): void {
                Route::get('/create', [RewardController::class, 'create'])->name('create');
                Route::post('/', [RewardController::class, 'store'])->name('store');
                Route::get('/{reward}/edit', [RewardController::class, 'edit'])->whereNumber('reward')->name('edit');
                Route::put('/{reward}', [RewardController::class, 'update'])->whereNumber('reward')->name('update');

                Route::prefix('compartments/{code}')->where(['code' => '[A-D]'])
                    ->name('compartments.')->controller(CompartmentController::class)->group(function (): void {
                        Route::get('/configure', 'edit')->name('edit');
                        Route::put('/configure', 'update')->name('update');
                        Route::get('/stock', 'stock')->name('stock');
                        Route::post('/stock', 'record')->name('record');
                    });
            });
        });

        Route::prefix('rfid')->name('rfid.')->controller(TeacherRfidController::class)->group(function (): void {
            Route::get('/', 'index')->name('index');
            Route::get('/create', 'create')->name('create');
            Route::post('/', 'store')->middleware('throttle:rfid-registration')->name('store');
            Route::get('/{card}', 'show')->whereNumber('card')->name('show');
            Route::delete('/{card}', 'destroy')->whereNumber('card')->middleware('throttle:rfid-registration')->name('destroy');
        });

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
            Route::get('/rewards', RewardsController::class)->name('rewards.index');
            Route::get('/rewards/{code}/reserve', [StudentRedemptionController::class, 'create'])
                ->where('code', '[A-D]')->name('redemptions.create');
            Route::post('/rewards/{code}/reserve', [StudentRedemptionController::class, 'store'])
                ->where('code', '[A-D]')->middleware('throttle:redemption-change')->name('redemptions.store');
            Route::prefix('redemptions')->name('redemptions.')->controller(StudentRedemptionController::class)->group(function (): void {
                Route::get('/', 'index')->name('index');
                Route::get('/{reference}', 'show')->whereUuid('reference')->name('show');
                Route::post('/{reference}/cancel', 'cancel')->whereUuid('reference')
                    ->middleware('throttle:redemption-change')->name('cancel');
            });

            Route::prefix('rfid')->name('rfid.')->controller(StudentRfidController::class)->group(function (): void {
                Route::get('/', 'index')->name('index');
                Route::get('/confirm-password', 'password')->name('password.confirm');
                Route::post('/confirm-password', 'verifyPassword')->middleware('throttle:rfid-password')->name('password.verify');

                Route::middleware([
                    RequirePassword::using('student.rfid.password.confirm', StudentRfidController::PASSWORD_TIMEOUT),
                    'throttle:rfid-card-change',
                ])->group(function (): void {
                    Route::post('/{card}/confirm', 'confirm')->whereNumber('card')->name('confirm');
                    Route::post('/{card}/reject', 'reject')->whereNumber('card')->name('reject');
                    Route::post('/{card}/revoke', 'revoke')->whereNumber('card')->name('revoke');
                });
            });

            Route::get('/tasks', [StudentTaskController::class, 'index'])->name('tasks.index');
            Route::get('/tasks/{task}', [StudentTaskController::class, 'show'])->whereNumber('task')->name('tasks.show');
            Route::post('/tasks/{task}/submissions', [SubmissionController::class, 'store'])->whereNumber('task')->name('tasks.submissions.store');
            Route::get('/submissions/{submission}/attachment', SubmissionAttachmentController::class)->whereNumber('submission')->name('submissions.attachment');
        });
    });
});
