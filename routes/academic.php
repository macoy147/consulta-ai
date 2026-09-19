<?php

use App\Http\Controllers\AcademicRoutingController;
use Illuminate\Support\Facades\Route;

// Loaded within the authenticated, active-account admin route group.
Route::get('/academic-routing', [AcademicRoutingController::class, 'index'])->name('academic.index');
Route::post('/academic-routing/terms', [AcademicRoutingController::class, 'storeTerm'])->name('academic.terms.store');
Route::patch('/academic-routing/terms/{term}', [AcademicRoutingController::class, 'updateTerm'])->name('academic.terms.update');
Route::post('/academic-routing/subjects', [AcademicRoutingController::class, 'storeSubject'])->name('academic.subjects.store');
Route::patch('/academic-routing/subjects/{subject}', [AcademicRoutingController::class, 'updateSubject'])->name('academic.subjects.update');
Route::post('/academic-routing/offerings', [AcademicRoutingController::class, 'storeOffering'])->name('academic.offerings.store');
Route::patch('/academic-routing/offerings/{offering}', [AcademicRoutingController::class, 'updateOffering'])->name('academic.offerings.update');
Route::put('/academic-routing/offerings/{offering}/instructor', [AcademicRoutingController::class, 'assignInstructor'])->name('academic.offerings.instructor');
Route::post('/academic-routing/enrollments', [AcademicRoutingController::class, 'storeEnrollment'])->name('academic.enrollments.store');
Route::patch('/academic-routing/enrollments/{enrollment}', [AcademicRoutingController::class, 'updateEnrollment'])->name('academic.enrollments.update');
