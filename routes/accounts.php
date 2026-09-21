<?php

use App\Http\Controllers\AdminAccountController;
use Illuminate\Support\Facades\Route;

// Loaded inside the existing authenticated, active-account administrator group.
Route::get('/users', [AdminAccountController::class, 'index'])->name('users.index');
Route::post('/users', [AdminAccountController::class, 'store'])->name('users.store');
Route::get('/users/{user}/edit', [AdminAccountController::class, 'edit'])->name('users.edit');
Route::put('/users/{user}', [AdminAccountController::class, 'update'])->name('users.update');
Route::post('/users/{user}/toggle', [AdminAccountController::class, 'toggle'])->name('users.toggle');
Route::delete('/users/{user}', [AdminAccountController::class, 'destroy'])->name('users.destroy');
