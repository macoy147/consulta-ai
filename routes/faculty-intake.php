<?php

use App\Http\Controllers\FacultyIntakeController;
use Illuminate\Support\Facades\Route;

// Include inside the authenticated Faculty group, before /requests/{consultationRequest}.
Route::get('/requests/create', [FacultyIntakeController::class, 'create'])->name('requests.create');
Route::get('/requests/selection', [FacultyIntakeController::class, 'selection'])->name('requests.selection');
Route::post('/requests', [FacultyIntakeController::class, 'store'])->middleware('throttle:20,1')->name('requests.store');
