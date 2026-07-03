<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ProposalDemoController;
use Illuminate\Support\Facades\Route;

Route::get('/', [AuthController::class, 'landing'])->name('landing');
Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->name('login.submit');
    Route::get('/register', [AuthController::class, 'showRegister'])->name('register');
    Route::post('/register', [AuthController::class, 'register'])->name('register.submit');
});

Route::middleware(['auth','active'])->group(function () {
    Route::post('/logout',[AuthController::class,'logout'])->name('logout');
    Route::get('/dashboard',[AuthController::class,'redirectAfterLogin'])->name('dashboard.redirect');
    Route::get('/profile',[ProfileController::class,'edit'])->name('profile.edit');
    Route::put('/profile',[ProfileController::class,'update'])->name('profile.update');
    Route::put('/profile/password',[ProfileController::class,'updatePassword'])->name('profile.password.update');

    Route::prefix('student')->name('student.')->middleware('role:student')->group(function () {
        Route::get('/dashboard',[ProposalDemoController::class,'dashboard'])->name('dashboard');
        Route::get('/study-load',[ProposalDemoController::class,'studyLoad'])->name('study-load');
        Route::get('/requests',[ProposalDemoController::class,'requests'])->name('requests.index');
        Route::get('/requests/create',[ProposalDemoController::class,'createRequest'])->name('requests.create');
        Route::post('/requests',[ProposalDemoController::class,'storeRequest'])->name('requests.store');
        Route::get('/requests/{consultationRequest}',[ProposalDemoController::class,'studentShow'])->name('requests.show');
        Route::get('/appointments',[ProposalDemoController::class,'studentAppointments'])->name('appointments.index');
        Route::get('/notifications',[ProposalDemoController::class,'transactionNotifications'])->name('notifications.index');
        Route::post('/appointments/{appointment}/confirm',[ProposalDemoController::class,'confirm'])->name('appointments.confirm');
        Route::post('/appointments/{appointment}/reschedule',[ProposalDemoController::class,'requestReschedule'])->name('appointments.reschedule');
        Route::post('/appointments/{appointment}/cancel',[ProposalDemoController::class,'cancelAppointment'])->name('appointments.cancel');
    });

    Route::prefix('faculty')->name('faculty.')->middleware('role:faculty')->group(function () {
        Route::get('/dashboard',[ProposalDemoController::class,'dashboard'])->name('dashboard');
        Route::get('/queue',[ProposalDemoController::class,'facultyQueue'])->name('queue.index');
        Route::get('/requests/{consultationRequest}',[ProposalDemoController::class,'facultyShow'])->name('requests.show');
        Route::post('/requests/{consultationRequest}/accept',[ProposalDemoController::class,'acceptSuggestion'])->name('requests.accept');
        Route::post('/requests/{consultationRequest}/review',[ProposalDemoController::class,'review'])->name('requests.review');
        Route::post('/requests/{consultationRequest}/propose',[ProposalDemoController::class,'propose'])->name('requests.propose');
        Route::post('/requests/{consultationRequest}/reject',[ProposalDemoController::class,'rejectRequest'])->name('requests.reject');
        Route::get('/appointments',[ProposalDemoController::class,'facultyAppointments'])->name('appointments.index');
        Route::get('/notifications',[ProposalDemoController::class,'transactionNotifications'])->name('notifications.index');
        Route::post('/appointments/{appointment}/reject-reschedule',[ProposalDemoController::class,'rejectReschedule'])->name('appointments.reject-reschedule');
        Route::get('/availability',[ProposalDemoController::class,'availability'])->name('availability.index');
        Route::post('/availability',[ProposalDemoController::class,'storeAvailability'])->name('availability.store');
        Route::delete('/availability/{availability}',[ProposalDemoController::class,'deleteAvailability'])->name('availability.destroy');
    });

    foreach (['dean'=> 'dean', 'guidance-sao'=>'guidance', 'admin'=>'admin'] as $prefix=>$name) {
        Route::get("/{$prefix}/dashboard",[ProposalDemoController::class,'dashboard'])->middleware('role:'.($name==='guidance'?'guidance_sao':$name))->name("{$name}.dashboard");
    }

    Route::prefix('admin')->name('admin.')->middleware('role:admin')->group(function () {
        Route::get('/users',[ProposalDemoController::class,'adminUsers'])->name('users.index');
        Route::post('/users',[ProposalDemoController::class,'storeAdminUser'])->name('users.store');
        Route::post('/users/{user}/toggle',[ProposalDemoController::class,'toggleAdminUser'])->name('users.toggle');
        Route::delete('/users/{user}',[ProposalDemoController::class,'deleteAdminUser'])->name('users.destroy');
        Route::get('/academic-routing',[ProposalDemoController::class,'adminSection'])->defaults('section','academic')->name('academic.index');
        Route::get('/reports',[ProposalDemoController::class,'adminSection'])->defaults('section','reports')->name('reports.index');
        Route::get('/audit-logs',[ProposalDemoController::class,'adminSection'])->defaults('section','audit')->name('audit.index');
        Route::get('/scheduling-settings',[ProposalDemoController::class,'adminSection'])->defaults('section','scheduling')->name('settings');
        Route::get('/notifications',[ProposalDemoController::class,'adminSection'])->defaults('section','notifications')->name('notifications.index');
    });

    Route::prefix('dean')->name('dean.')->middleware('role:dean')->group(function () {
        Route::get('/cases',[ProposalDemoController::class,'roleSection'])->defaults('section','cases')->name('cases.index');
        Route::get('/referrals',[ProposalDemoController::class,'roleSection'])->defaults('section','referrals')->name('referrals.index');
        Route::get('/reports',[ProposalDemoController::class,'roleSection'])->defaults('section','reports')->name('reports.index');
        Route::get('/notifications',[ProposalDemoController::class,'roleSection'])->defaults('section','notifications')->name('notifications.index');
    });

    Route::prefix('guidance-sao')->name('guidance.')->middleware('role:guidance_sao')->group(function () {
        Route::get('/cases',[ProposalDemoController::class,'roleSection'])->defaults('section','cases')->name('cases.index');
        Route::get('/referrals',[ProposalDemoController::class,'roleSection'])->defaults('section','referrals')->name('referrals.index');
        Route::get('/reports',[ProposalDemoController::class,'roleSection'])->defaults('section','reports')->name('reports.index');
        Route::get('/notifications',[ProposalDemoController::class,'roleSection'])->defaults('section','notifications')->name('notifications.index');
    });
});
