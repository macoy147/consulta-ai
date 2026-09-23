<?php

use App\Http\Controllers\SchedulingSettingsController;
use Illuminate\Support\Facades\Route;

Route::get('/scheduling-settings', [SchedulingSettingsController::class, 'index'])->name('settings');
Route::put('/scheduling-settings', [SchedulingSettingsController::class, 'update'])->name('settings.update');
