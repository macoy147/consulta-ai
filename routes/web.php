<?php

use App\Http\Controllers\AdminController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\FacultyController;
use App\Http\Controllers\StudentController;
use Illuminate\Support\Facades\Route;

Route::get('/', [AuthController::class, 'landing'])->name('landing');

Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->name('login.submit');

    Route::get('/register', [AuthController::class, 'showRegister'])->name('register');
    Route::post('/register', [AuthController::class, 'register'])->name('register.submit');
});

Route::post('/logout', [AuthController::class, 'logout'])->middleware('auth')->name('logout');

Route::middleware('auth')->group(function () {
    Route::get('/dashboard', [AuthController::class, 'redirectAfterLogin'])->name('dashboard.redirect');

    Route::prefix('admin')->name('admin.')->group(function () {
        Route::get('/dashboard', [AdminController::class, 'dashboard'])->name('dashboard');
        Route::get('/faculty', [AdminController::class, 'facultyIndex'])->name('faculty.index');
        Route::get('/faculty/create', [AdminController::class, 'facultyCreate'])->name('faculty.create');
        Route::post('/faculty', [AdminController::class, 'facultyStore'])->name('faculty.store');
        Route::post('/faculty/{user}/toggle', [AdminController::class, 'facultyToggle'])->name('faculty.toggle');
    });

    Route::prefix('student')->name('student.')->group(function () {
        Route::get('/dashboard', [StudentController::class, 'dashboard'])->name('dashboard');
        Route::get('/requests', [StudentController::class, 'requests'])->name('requests.index');
        Route::get('/requests/create', [StudentController::class, 'createRequest'])->name('requests.create');
        Route::post('/requests', [StudentController::class, 'storeRequest'])->name('requests.store');
        Route::get('/requests/{consultationRequest}', [StudentController::class, 'showRequest'])->name('requests.show');
        Route::get('/appointments', [StudentController::class, 'appointments'])->name('appointments.index');
    });

    Route::prefix('faculty')->name('faculty.')->group(function () {
        Route::get('/dashboard', [FacultyController::class, 'dashboard'])->name('dashboard');

        Route::get('/availability', [FacultyController::class, 'availability'])->name('availability.index');
        Route::post('/availability', [FacultyController::class, 'storeAvailability'])->name('availability.store');
        Route::put('/availability/{facultyAvailability}', [FacultyController::class, 'updateAvailability'])->name('availability.update');
        Route::delete('/availability/{facultyAvailability}', [FacultyController::class, 'destroyAvailability'])->name('availability.destroy');

        Route::get('/queue', [FacultyController::class, 'queue'])->name('queue.index');
        Route::get('/requests/{consultationRequest}', [FacultyController::class, 'showRequest'])->name('requests.show');
        Route::post('/requests/{consultationRequest}/approve', [FacultyController::class, 'approveRequest'])->name('requests.approve');
        Route::post('/requests/{consultationRequest}/reschedule', [FacultyController::class, 'rescheduleRequest'])->name('requests.reschedule');

        Route::get('/appointments', [FacultyController::class, 'appointments'])->name('appointments.index');
        Route::post('/appointments/{appointmentSchedule}/complete', [FacultyController::class, 'completeAppointment'])->name('appointments.complete');
    });
});
