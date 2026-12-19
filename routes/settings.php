<?php

use App\Http\Controllers\Settings\ProfileController;
use App\Http\Controllers\Settings\SecurityController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth'])->group(function () {
    Route::get('settings', fn () => to_route(config('billing.demo') ? 'appearance.edit' : 'profile.edit'));

    Route::get('settings/profile', [ProfileController::class, 'edit'])->middleware('can:manage-account')->name('profile.edit');
    Route::patch('settings/profile', [ProfileController::class, 'update'])->middleware('can:manage-account')->name('profile.update');
});

Route::middleware(['auth', 'verified'])->group(function () {
    Route::delete('settings/profile', [ProfileController::class, 'destroy'])->middleware(['can:manage-account', 'can:delete-self'])->name('profile.destroy');

    Route::get('settings/security', [SecurityController::class, 'edit'])
        ->middleware('can:manage-account')
        ->name('security.edit');

    Route::put('settings/password', [SecurityController::class, 'update'])
        ->middleware(['can:manage-account', 'throttle:6,1'])
        ->name('user-password.update');

    Route::inertia('settings/appearance', 'settings/appearance')->name('appearance.edit');
});
