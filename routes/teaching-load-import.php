<?php

use App\Http\Controllers\TeachingLoadImportController;
use Illuminate\Support\Facades\Route;

// Include within the existing authenticated, active-account Admin group.
Route::get('/academic-routing/teaching-load-import', [TeachingLoadImportController::class, 'index'])->block(20, 20)->name('academic.teaching-import');
Route::post('/academic-routing/teaching-load-import/parse', [TeachingLoadImportController::class, 'parse'])->middleware('throttle:30,1')->block(20, 20)->name('academic.teaching-import.parse');
Route::post('/academic-routing/teaching-load-import/recognize', [TeachingLoadImportController::class, 'recognize'])->middleware('throttle:10,1')->block(120, 20)->name('academic.teaching-import.recognize');
Route::post('/academic-routing/teaching-load-import/preview', [TeachingLoadImportController::class, 'preview'])->block(20, 20)->name('academic.teaching-import.preview');
Route::post('/academic-routing/teaching-load-import/commit', [TeachingLoadImportController::class, 'commit'])->block(20, 20)->name('academic.teaching-import.commit');
Route::post('/academic-routing/teaching-load-import/cancel', [TeachingLoadImportController::class, 'cancel'])->block(20, 20)->name('academic.teaching-import.cancel');
