<?php

use App\Http\Controllers\IntakeRoutingController;
use Illuminate\Support\Facades\Route;

// Loaded inside the authenticated, active-account administrator group.
Route::get('/academic-routing/intake', [IntakeRoutingController::class, 'index'])->name('intake.index');
Route::put('/academic-routing/intake/{intakeRoute}', [IntakeRoutingController::class, 'update'])->name('intake.update');
