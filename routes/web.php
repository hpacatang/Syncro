<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\UserController;
use App\Http\Controllers\MainController;
use App\Http\Controllers\SubmissionController;
use App\Http\Controllers\SubmissionReviewController;
use App\Http\Controllers\AuditLogController;
use App\Http\Controllers\UserManagementController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\StaffToolsController;
use App\Http\Controllers\SubmissionLifecycleController;
use App\Http\Controllers\SubmissionMediaController;
use App\Http\Controllers\DepartmentController;
use App\Http\Controllers\ResolutionLetterController;
use App\Http\Controllers\AccountVerificationDocumentController;

Route::get('/', function () {
    return redirect('login');
});

Route::get('/login', [UserController::class, 'login'])->name('login');
Route::get('authenticate', fn () => redirect()->route('login'));
Route::post('authenticate', [UserController::class, 'authenticate'])->name('authenticate');
Route::get('/register', [UserController::class, 'register'])->name('register');
Route::get('store', fn () => redirect()->route('register'));
Route::post('store', [UserController::class, 'store'])->name('store');
Route::post('/logout', [UserController::class, 'logout'])->name('logout');

Route::middleware('auth')->group(function () {
    Route::get('/profile', [UserController::class, 'profile'])->name('profile');
    Route::put('/profile', [UserController::class, 'updateProfile'])->name('profile.update');
    Route::get('/dashboard/media-gallery', [StaffToolsController::class, 'mediaGallery'])
        ->middleware('role:super_admin,admin,pair,department,org')
        ->name('staff.media-gallery');

    Route::get('/submission-media/{path}', [SubmissionMediaController::class, 'show'])
        ->where('path', '.*')
        ->name('submission.media');

    Route::get('/notifications/unread-count', [NotificationController::class, 'unreadCount'])->name('notifications.unread-count');
    Route::get('/notifications/recent', [NotificationController::class, 'recent'])->name('notifications.recent');
    Route::post('/notifications/read-all', [NotificationController::class, 'markAllRead'])->name('notifications.read-all');
    Route::post('/notifications/{id}/read', [NotificationController::class, 'markAsRead'])->name('notifications.read');

    Route::middleware('role:super_admin,admin,pair,department')->group(function () {
        Route::get('/dashboard', [MainController::class, 'index'])->name('dashboard');
        Route::get('/dashboard/submissions', [MainController::class, 'submissions'])->name('dashboard.submissions');
        Route::get('/dashboard/submissions/{submission}/review', [SubmissionReviewController::class, 'show'])
            ->name('dashboard.submissions.review');
        Route::get('/dashboard/submissions/{submission}/evaluate', [SubmissionReviewController::class, 'evaluate'])
            ->name('dashboard.submissions.evaluate');
        Route::get('/dashboard/notifications', [NotificationController::class, 'index'])->name('dashboard.notifications');
        Route::get('/dashboard/submissions/{submission}/resolution-letter', [ResolutionLetterController::class, 'show'])
            ->name('dashboard.submissions.resolution-letter');
    });

    Route::middleware('role:super_admin')->group(function () {
        Route::get('/audit-logs', [AuditLogController::class, 'index'])->name('audit-logs.index');
        Route::get('/audit-logs/{auditLog}', [AuditLogController::class, 'show'])->name('audit-logs.show');

        Route::resource('users', UserManagementController::class);
    });

    Route::middleware('role:super_admin,admin')->prefix('account-requests')->name('account-requests.')->group(function () {
        Route::get('/pending-count', [UserManagementController::class, 'pendingAccountRequestCount'])->name('pending-count');
        Route::get('/', [UserManagementController::class, 'accountRequests'])->name('index');
        Route::get('/{user}/verification-document', [AccountVerificationDocumentController::class, 'show'])->name('verification-document');
        Route::post('/{user}/approve', [UserManagementController::class, 'approveAccountRequest'])->name('approve');
        Route::post('/{user}/reject', [UserManagementController::class, 'rejectAccountRequest'])->name('reject');
    });

    Route::middleware('role:department')->prefix('department')->name('department.')->group(function () {
        Route::resource('users', UserManagementController::class)->names('users');
    });

    Route::middleware('role:org')->group(function () {
        Route::get('/org/dashboard', [MainController::class, 'orgDashboard'])->name('org.dashboard');
        Route::get('/org/submit', function () {
            return view('Submission.OrgSubmit', [
                'configuredProviders' => [
                    'openai' => (bool) config('services.openai.key'),
                    'gemini' => (bool) config('services.gemini.key'),
                    'deepseek' => (bool) config('services.deepseek.key'),
                    'ollama' => filled(config('services.ollama.model'))
                        && filled(config('services.ollama.base_url')),
                ],
            ]);
        })->name('org.submit');
        Route::get('/org/submissions', [MainController::class, 'submissions'])->name('org.submissions');
        Route::get('/org/submissions/{submission}/review', [SubmissionReviewController::class, 'show'])
            ->name('org.submissions.review');
        Route::get('/org/notifications', [NotificationController::class, 'index'])->name('org.notifications');
    });

    Route::middleware(['role:department', 'dept.approved'])->group(function () {
        Route::get('/department/submit', function () {
            return view('Submission.OrgSubmit', [
                'configuredProviders' => [
                    'openai' => (bool) config('services.openai.key'),
                    'gemini' => (bool) config('services.gemini.key'),
                    'deepseek' => (bool) config('services.deepseek.key'),
                    'ollama' => filled(config('services.ollama.model'))
                        && filled(config('services.ollama.base_url')),
                ],
            ]);
        })->name('department.submit');
    });

    Route::middleware('isAdmin')->group(function () {
        Route::get('/dashboard/caption-assist', [StaffToolsController::class, 'captionAssist'])->name('staff.caption-assist');
        Route::post('/api/pair/caption-from-media', [StaffToolsController::class, 'captionFromMedia'])->name('api.pair.caption-from-media');
    });

    Route::prefix('api')->group(function () {
        Route::middleware(['role:org,department', 'dept.approved'])->group(function () {
            Route::post('/submissions/generate-draft', [SubmissionController::class, 'generateSubmissionDraft'])
                ->middleware('throttle:10,1');
            Route::get('/submissions/generate-draft/{requestId}', [SubmissionController::class, 'submissionDraftStatus'])
                ->middleware('throttle:40,1');
            Route::post('/submissions', [SubmissionController::class, 'store']);
            Route::post('/submissions/{id}/org-review/approve', [SubmissionController::class, 'orgApproveEnhancement']);
            Route::post('/submissions/{id}/org-review/reject', [SubmissionController::class, 'orgRejectEnhancement']);
            Route::post('/submissions/{submission}/revision', [SubmissionController::class, 'resubmitRevision'])
                ->name('api.submissions.revision');
        });

        Route::middleware('role:super_admin,admin,pair,department')->group(function () {
            Route::post('/submissions/{id}/enhance', [SubmissionController::class, 'enhance']);
            Route::post('/submissions/{id}/save-manual-caption', [SubmissionController::class, 'saveManualCaption']);
            Route::put('/submissions/{id}/approve', [SubmissionController::class, 'approve']);
            Route::post('/submissions/{submission}/transition', [SubmissionLifecycleController::class, 'transition']);
        });

        Route::get('/submissions', [SubmissionController::class, 'index']);
        Route::get('/submissions/pending', [SubmissionController::class, 'index']);
        Route::get('/submissions/lifecycle-updates', [SubmissionLifecycleController::class, 'updates']);
        Route::get('/submissions/calendar', [SubmissionLifecycleController::class, 'calendarMonth'])->name('api.submissions.calendar.month');
        Route::get('/submissions/calendar/day', [SubmissionLifecycleController::class, 'calendarDay'])->name('api.submissions.calendar.day');
        Route::get('/submissions/{submission}/lifecycle', [SubmissionLifecycleController::class, 'show']);
        Route::get('/submissions/{id}', [SubmissionController::class, 'show']);
        Route::put('/submissions/{id}', [SubmissionController::class, 'update']);
        Route::delete('/submissions/{id}', [SubmissionController::class, 'destroy']);
    });

    Route::prefix('departments')->middleware('role:super_admin')->group(function () {
        Route::get('/', [DepartmentController::class, 'index'])->name('departments.index');
        Route::get('/create', [DepartmentController::class, 'create'])->name('departments.create');
        Route::post('/', [DepartmentController::class, 'store'])->name('departments.store');
        Route::get('/{department}', [DepartmentController::class, 'show'])->name('departments.show');
        Route::get('/{department}/edit', [DepartmentController::class, 'edit'])->name('departments.edit');
        Route::put('/{department}', [DepartmentController::class, 'update'])->name('departments.update');
        Route::delete('/{department}', [DepartmentController::class, 'destroy'])->name('departments.destroy');
        Route::get('/{department}/users', [DepartmentController::class, 'users'])->name('departments.users');
    });
});
