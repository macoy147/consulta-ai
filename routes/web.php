<?php

use App\Http\Controllers\ActionPlanController;
use App\Http\Controllers\AuditLogController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\ClarificationController;
use App\Http\Controllers\ConcernAnalysisController;
use App\Http\Controllers\DeanIntakeReviewController;
use App\Http\Controllers\GoogleAuthController;
use App\Http\Controllers\GuidanceIntakeReviewController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\OfficeRecordController;
use App\Http\Controllers\PriorityAiController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ProposalDemoController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\SessionSummaryController;
use App\Http\Controllers\SessionTranscriptionController;
use App\Http\Controllers\StudentSlotPreferenceController;
use App\Http\Controllers\StudyLoadOcrController;
use App\Http\Controllers\StudyLoadSubmissionController;
use App\Http\Controllers\TeachingLoadOcrController;
use App\Http\Controllers\WorkflowExtensionController;
use App\Http\Middleware\EnsureConfiguredEmailIsVerified;
use Illuminate\Support\Facades\Route;

Route::get('/', [AuthController::class, 'landing'])->name('landing');

Route::middleware('guest')->group(function () {
    Route::get('/student/login', [AuthController::class, 'showLogin'])->name('student.login');
    Route::get('/staff/login', [AuthController::class, 'showLogin'])->name('staff.login');
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->name('login.submit');
    Route::get('/register', [AuthController::class, 'showRegister'])->name('register');
    Route::post('/register', [AuthController::class, 'register'])->name('register.submit');

    Route::get('/auth/google/redirect', [GoogleAuthController::class, 'redirect'])
        ->middleware('throttle:20,1')
        ->name('auth.google.redirect');
    Route::get('/auth/google/callback', [GoogleAuthController::class, 'callback'])
        ->middleware('throttle:20,1')
        ->name('auth.google.callback');
    Route::get('/auth/google/complete-profile', [GoogleAuthController::class, 'showOnboarding'])
        ->name('auth.google.onboarding');
    Route::post('/auth/google/complete-profile', [GoogleAuthController::class, 'storeOnboarding'])
        ->middleware('throttle:10,1')
        ->name('auth.google.onboarding.store');
    Route::post('/auth/google/complete-profile/cancel', [GoogleAuthController::class, 'cancelOnboarding'])
        ->name('auth.google.onboarding.cancel');
});

Route::middleware(['auth', 'active', 'auth.session', EnsureConfiguredEmailIsVerified::class])->group(function () {
    Route::get('/notifications/summary', [NotificationController::class, 'summary'])->name('notifications.summary');
    Route::post('/notifications/read-all', [NotificationController::class, 'readAll'])->name('notifications.read-all');
    Route::post('/notifications/{notification}/read', [NotificationController::class, 'read'])->name('notifications.read');

    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
    Route::get('/dashboard', [AuthController::class, 'redirectAfterLogin'])->name('dashboard.redirect');
    Route::get('/study-load/submissions/{studyLoad}/{submissionId}/document', [StudyLoadSubmissionController::class, 'document'])->name('study-load.submissions.document');
    Route::get('/settings', [ProfileController::class, 'settings'])->name('settings.index');
    Route::put('/settings/preferences', [ProfileController::class, 'updatePreferences'])->name('settings.preferences.update');
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::put('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::put('/profile/password', [ProfileController::class, 'updatePassword'])->name('profile.password.update');

    Route::post('/workflow/cases/{consultationCase}/notes', [WorkflowExtensionController::class, 'storeNote'])->name('workflow.cases.notes.store');
    Route::post('/workflow/cases/{consultationCase}/transcription-preview', SessionTranscriptionController::class)->middleware('throttle:6,1')->name('workflow.cases.transcription.preview');
    Route::post('/workflow/cases/{consultationCase}/summary-preview', SessionSummaryController::class)->middleware('throttle:6,1')->name('workflow.cases.summary.preview');
    Route::post('/workflow/cases/{consultationCase}/action-plans', [ActionPlanController::class, 'store'])->name('workflow.action-plans.store');
    Route::patch('/workflow/action-plans/{caseActionPlan}', [ActionPlanController::class, 'update'])->name('workflow.action-plans.update');
    Route::post('/workflow/action-plans/{caseActionPlan}/publish', [ActionPlanController::class, 'publish'])->name('workflow.action-plans.publish');
    Route::post('/workflow/action-plans/{caseActionPlan}/acknowledge', [ActionPlanController::class, 'acknowledge'])->name('workflow.action-plans.acknowledge');
    Route::post('/workflow/action-plans/{caseActionPlan}/retire', [ActionPlanController::class, 'retire'])->name('workflow.action-plans.retire');
    Route::patch('/workflow/action-plan-items/{caseActionPlanItem}', [ActionPlanController::class, 'updateItem'])->name('workflow.action-plan-items.update');
    Route::post('/workflow/cases/{consultationCase}/office-records', [OfficeRecordController::class, 'store'])->name('workflow.office-records.store');
    Route::patch('/workflow/office-records/{officeCaseRecord}', [OfficeRecordController::class, 'update'])->name('workflow.office-records.update');
    Route::post('/workflow/office-records/{officeCaseRecord}/publish', [OfficeRecordController::class, 'publish'])->name('workflow.office-records.publish');
    Route::post('/workflow/office-records/{officeCaseRecord}/complete', [OfficeRecordController::class, 'complete'])->name('workflow.office-records.complete');
    Route::post('/workflow/office-records/{officeCaseRecord}/cancel', [OfficeRecordController::class, 'cancel'])->name('workflow.office-records.cancel');
    Route::patch('/workflow/cases/{consultationCase}', [WorkflowExtensionController::class, 'updateCase'])->name('workflow.cases.update');
    Route::post('/workflow/cases/{consultationCase}/reopen', [WorkflowExtensionController::class, 'reopen'])->name('workflow.cases.reopen');
    Route::post('/workflow/appointments/{appointment}/attendance', [WorkflowExtensionController::class, 'attendance'])->name('workflow.appointments.attendance');
    Route::post('/workflow/cases/{consultationCase}/referrals', [WorkflowExtensionController::class, 'storeReferral'])->name('workflow.cases.referrals.store');
    Route::patch('/workflow/referrals/{referral}', [WorkflowExtensionController::class, 'updateReferral'])->name('workflow.referrals.update');

    Route::prefix('student')->name('student.')->middleware('role:student')->group(function () {
        Route::get('/dashboard', [ProposalDemoController::class, 'dashboard'])->name('dashboard');
        Route::get('/study-load', [StudyLoadSubmissionController::class, 'indexStudent'])->name('study-load');
        Route::post('/study-load/submissions', [StudyLoadSubmissionController::class, 'storeStudent'])->middleware('throttle:10,1')->block(20, 20)->name('study-load.submissions.store');
        Route::get('/study-load/ocr', [StudyLoadOcrController::class, 'index'])->name('study-load.ocr');
        Route::post('/study-load/ocr/recognize', [StudyLoadOcrController::class, 'recognize'])->middleware('throttle:6,1')->name('study-load.ocr.recognize');
        Route::post('/study-load/ocr/parse', [StudyLoadOcrController::class, 'parse'])->middleware('throttle:30,1')->name('study-load.ocr.parse');
        Route::post('/study-load/ocr/draft', [StudyLoadOcrController::class, 'saveDraft'])->middleware('throttle:20,1')->name('study-load.ocr.draft');
        Route::get('/requests', [ProposalDemoController::class, 'requests'])->name('requests.index');
        Route::get('/requests/create', [ProposalDemoController::class, 'createRequest'])->name('requests.create');
        Route::get('/requests/open-times', StudentSlotPreferenceController::class)->middleware('throttle:30,1')->name('requests.open-times');
        Route::post('/requests', [ProposalDemoController::class, 'storeRequest'])->name('requests.store');
        Route::get('/requests/{consultationRequest}', [ProposalDemoController::class, 'studentShow'])->name('requests.show');
        Route::post('/requests/{consultationRequest}/clarifications/{clarification}/reply', [ClarificationController::class, 'reply'])->middleware('throttle:20,1')->name('requests.clarifications.reply');
        Route::get('/appointments', [ProposalDemoController::class, 'studentAppointments'])->name('appointments.index');
        Route::get('/cases', [WorkflowExtensionController::class, 'cases'])->name('cases.index');
        Route::get('/cases/{consultationCase}', [WorkflowExtensionController::class, 'showCase'])->name('cases.show');
        Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications.index');
        Route::post('/appointments/{appointment}/confirm', [ProposalDemoController::class, 'confirm'])->name('appointments.confirm');
        Route::post('/appointments/{appointment}/reschedule', [ProposalDemoController::class, 'requestReschedule'])->name('appointments.reschedule');
        Route::post('/appointments/{appointment}/cancel', [ProposalDemoController::class, 'cancelAppointment'])->name('appointments.cancel');
    });

    Route::prefix('faculty')->name('faculty.')->middleware('role:faculty')->group(function () {
        Route::get('/teaching-load/ocr', [TeachingLoadOcrController::class, 'index'])->name('teaching-load.ocr');
        Route::post('/teaching-load/ocr/recognize', [TeachingLoadOcrController::class, 'recognize'])->middleware('throttle:6,1')->name('teaching-load.ocr.recognize');
        Route::post('/teaching-load/ocr/parse', [TeachingLoadOcrController::class, 'parse'])->middleware('throttle:30,1')->name('teaching-load.ocr.parse');
        Route::post('/teaching-load/ocr/draft', [TeachingLoadOcrController::class, 'saveDraft'])->middleware('throttle:20,1')->name('teaching-load.ocr.draft');
        Route::get('/dashboard', [ProposalDemoController::class, 'dashboard'])->name('dashboard');
        Route::get('/queue', [ProposalDemoController::class, 'facultyQueue'])->name('queue.index');
        require __DIR__.'/faculty-intake.php';
        Route::get('/requests/{consultationRequest}', [ProposalDemoController::class, 'facultyShow'])->name('requests.show');
        Route::post('/requests/{consultationRequest}/clarifications', [ClarificationController::class, 'ask'])->middleware('throttle:20,1')->name('requests.clarifications.ask');
        Route::post('/requests/{consultationRequest}/clarifications/{clarification}/cancel', [ClarificationController::class, 'cancel'])->middleware('throttle:20,1')->name('requests.clarifications.cancel');
        Route::post('/requests/{consultationRequest}/analyze', ConcernAnalysisController::class)->middleware('throttle:6,1')->name('requests.analyze');
        Route::get('/requests/{consultationRequest}/priority-analysis', [PriorityAiController::class, 'show'])->name('requests.priority.show');
        Route::post('/requests/{consultationRequest}/priority-analysis', [PriorityAiController::class, 'analyze'])->middleware('throttle:6,1')->name('requests.priority.analyze');
        Route::post('/requests/{consultationRequest}/priority-review', [PriorityAiController::class, 'review'])->middleware('throttle:10,1')->name('requests.priority.review');
        Route::post('/requests/{consultationRequest}/accept', [ProposalDemoController::class, 'acceptSuggestion'])->name('requests.accept');
        Route::post('/requests/{consultationRequest}/review', [ProposalDemoController::class, 'review'])->name('requests.review');
        Route::post('/requests/{consultationRequest}/propose', [ProposalDemoController::class, 'propose'])->name('requests.propose');
        Route::post('/requests/{consultationRequest}/reject', [ProposalDemoController::class, 'rejectRequest'])->name('requests.reject');
        Route::get('/appointments', [ProposalDemoController::class, 'facultyAppointments'])->name('appointments.index');
        Route::get('/cases', [WorkflowExtensionController::class, 'cases'])->name('cases.index');
        Route::get('/cases/{consultationCase}', [WorkflowExtensionController::class, 'showCase'])->name('cases.show');
        Route::get('/referrals', [WorkflowExtensionController::class, 'referrals'])->name('referrals.index');
        Route::post('/cases/{consultationCase}/appointments', [WorkflowExtensionController::class, 'proposeFollowUp'])->name('cases.appointments.store');
        Route::get('/reports', [ReportController::class, 'index'])->name('reports.index');
        Route::get('/reports/export', [ReportController::class, 'export'])->name('reports.export');
        Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications.index');
        Route::post('/appointments/{appointment}/reject-reschedule', [ProposalDemoController::class, 'rejectReschedule'])->name('appointments.reject-reschedule');
        Route::get('/availability', [ProposalDemoController::class, 'availability'])->name('availability.index');
        Route::post('/availability', [ProposalDemoController::class, 'storeAvailability'])->name('availability.store');
        Route::delete('/availability/{availability}', [ProposalDemoController::class, 'deleteAvailability'])->name('availability.destroy');
    });

    foreach (['dean' => 'dean', 'guidance-sao' => 'guidance', 'admin' => 'admin'] as $prefix => $name) {
        Route::get("/{$prefix}/dashboard", [ProposalDemoController::class, 'dashboard'])
            ->middleware('role:'.($name === 'guidance' ? 'guidance_sao' : $name))
            ->name("{$name}.dashboard");
    }

    Route::prefix('admin')->name('admin.')->middleware('role:admin')->group(function () {
        require __DIR__.'/accounts.php';
        require __DIR__.'/academic.php';
        require __DIR__.'/intake.php';
        Route::get('/reports', [ReportController::class, 'index'])->name('reports.index');
        Route::get('/reports/export', [ReportController::class, 'export'])->name('reports.export');
        Route::get('/audit-logs', [AuditLogController::class, 'index'])->name('audit.index');
        require __DIR__.'/scheduling-settings.php';
        Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications.index');
    });

    Route::prefix('dean')->name('dean.')->middleware('role:dean')->group(function () {
        Route::post('/cases/{consultationCase}/assessment-review', [DeanIntakeReviewController::class, 'store'])->name('cases.assessment.review');
        Route::get('/cases', [WorkflowExtensionController::class, 'cases'])->name('cases.index');
        Route::get('/cases/{consultationCase}', [WorkflowExtensionController::class, 'showCase'])->name('cases.show');
        Route::get('/referrals', [WorkflowExtensionController::class, 'referrals'])->name('referrals.index');
        Route::get('/reports', [ReportController::class, 'index'])->name('reports.index');
        Route::get('/reports/export', [ReportController::class, 'export'])->name('reports.export');
        Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications.index');
    });

    Route::prefix('guidance-sao')->name('guidance.')->middleware('role:guidance_sao')->group(function () {
        Route::post('/cases/{consultationCase}/assessment-review', [GuidanceIntakeReviewController::class, 'store'])->name('cases.assessment.review');
        Route::get('/cases', [WorkflowExtensionController::class, 'cases'])->name('cases.index');
        Route::get('/cases/{consultationCase}', [WorkflowExtensionController::class, 'showCase'])->name('cases.show');
        Route::get('/referrals', [WorkflowExtensionController::class, 'referrals'])->name('referrals.index');
        Route::get('/reports', [ReportController::class, 'index'])->name('reports.index');
        Route::get('/reports/export', [ReportController::class, 'export'])->name('reports.export');
        Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications.index');
    });
});

require __DIR__.'/auth.php';
