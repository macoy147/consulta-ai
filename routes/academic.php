<?php

use App\Http\Controllers\AcademicRoutingController;
use App\Http\Controllers\StudyLoadImportController;
use App\Http\Controllers\StudentAdviserController;
use Illuminate\Support\Facades\Route;

// Loaded within the authenticated, active-account admin route group.
Route::get('/student-advisers', [StudentAdviserController::class, 'index'])->name('advisers.index');
Route::post('/student-advisers/{student}/{term}', [StudentAdviserController::class, 'save'])->whereNumber('student')->whereNumber('term')->name('advisers.save');
Route::get('/academic-routing', [AcademicRoutingController::class, 'index'])->name('academic.index');
Route::get('/study-load/submissions', [\App\Http\Controllers\StudyLoadSubmissionController::class, 'indexAdmin'])->name('study-load.submissions.index');
Route::get('/study-load/submissions/{studyLoad}', [\App\Http\Controllers\StudyLoadSubmissionController::class, 'showAdmin'])->name('study-load.submissions.show');
Route::post('/study-load/submissions/{studyLoad}/approve', [\App\Http\Controllers\StudyLoadSubmissionController::class, 'approve'])->middleware('throttle:10,1')->block(20,20)->name('study-load.submissions.approve');
Route::post('/study-load/submissions/{studyLoad}/return', [\App\Http\Controllers\StudyLoadSubmissionController::class, 'returnForCorrection'])->middleware('throttle:10,1')->block(20,20)->name('study-load.submissions.return');
Route::get('/academic-routing/import', [StudyLoadImportController::class, 'index'])->name('academic.import');
Route::post('/academic-routing/import/draft', [StudyLoadImportController::class, 'loadReviewedDraft'])->middleware('throttle:10,1')->block(20,20)->name('academic.import.draft');
Route::post('/academic-routing/import/parse', [StudyLoadImportController::class, 'parse'])->middleware('throttle:30,1')->name('academic.import.parse');
Route::post('/academic-routing/import/recognize', [StudyLoadImportController::class, 'recognize'])->middleware('throttle:10,1')->name('academic.import.recognize');
Route::post('/academic-routing/import/preview', [StudyLoadImportController::class, 'preview'])->block(20,20)->name('academic.import.preview');
Route::post('/academic-routing/import/commit', [StudyLoadImportController::class, 'commit'])->block(20,20)->name('academic.import.commit');
Route::post('/academic-routing/import/cancel', [StudyLoadImportController::class, 'cancel'])->block(20,20)->name('academic.import.cancel');
Route::post('/academic-routing/terms', [AcademicRoutingController::class, 'storeTerm'])->name('academic.terms.store');
Route::patch('/academic-routing/terms/{term}', [AcademicRoutingController::class, 'updateTerm'])->name('academic.terms.update');
Route::post('/academic-routing/subjects', [AcademicRoutingController::class, 'storeSubject'])->name('academic.subjects.store');
Route::patch('/academic-routing/subjects/{subject}', [AcademicRoutingController::class, 'updateSubject'])->name('academic.subjects.update');
Route::post('/academic-routing/offerings', [AcademicRoutingController::class, 'storeOffering'])->name('academic.offerings.store');
Route::patch('/academic-routing/offerings/{offering}', [AcademicRoutingController::class, 'updateOffering'])->name('academic.offerings.update');
Route::put('/academic-routing/offerings/{offering}/instructor', [AcademicRoutingController::class, 'assignInstructor'])->name('academic.offerings.instructor');
Route::post('/academic-routing/enrollments', [AcademicRoutingController::class, 'storeEnrollment'])->name('academic.enrollments.store');
Route::patch('/academic-routing/enrollments/{enrollment}', [AcademicRoutingController::class, 'updateEnrollment'])->name('academic.enrollments.update');

require __DIR__.'/teaching-load-import.php';
