<?php

use App\Http\Controllers\AccountController;
use App\Http\Controllers\GymController;
use App\Http\Controllers\ReminderController;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->controller(AccountController::class)->group(function () {
    Route::get('/login', 'loginForm')->name('login');
    Route::post('/login', 'login')->middleware('throttle:5,1');
    Route::get('/forgot-password', 'forgotForm')->name('password.request');
    Route::post('/forgot-password', 'forgot')->middleware('throttle:5,1')->name('password.email');
    Route::get('/reset-password/{token}', 'resetForm')->name('password.reset');
    Route::post('/reset-password', 'reset')->middleware('throttle:5,1')->name('password.update');
});

Route::middleware(['auth', 'auth.session', \App\Http\Middleware\GymTimezone::class])->group(function () {
    Route::post('/logout', [AccountController::class, 'logout'])->name('logout');
    Route::put('/account', [AccountController::class, 'update'])->name('account.update');
    Route::controller(GymController::class)->group(function () {
        Route::get('/', 'dashboard')->name('dashboard');
        Route::get('/members', 'members')->name('members.index');
        Route::get('/members/create', 'memberForm')->name('members.create');
        Route::post('/members', 'storeMember')->name('members.store');
        Route::get('/members/{member}', 'member')->name('members.show');
        Route::get('/members/{member}/edit', 'editMember')->name('members.edit');
        Route::put('/members/{member}', 'updateMember')->name('members.update');
        Route::post('/members/{member}/archive', 'archive')->name('members.archive');
        Route::get('/members/{member}/renew', 'renewForm')->name('members.renew');
        Route::post('/members/{member}/renew', 'renew')->name('members.renew.store');
        Route::get('/plans', 'plans')->name('plans.index');
        Route::get('/plans/create', 'planForm')->name('plans.create');
        Route::post('/plans', 'savePlan')->name('plans.store');
        Route::get('/plans/{plan}', 'planForm')->name('plans.show');
        Route::put('/plans/{plan}', 'savePlan')->name('plans.update');
        Route::get('/payments', 'payments')->name('payments.index');
        Route::get('/payments/create', 'paymentForm')->name('payments.create');
        Route::post('/payments', 'recordPayment')->name('payments.store');
        Route::post('/payments/{payment}/void', 'void')->name('payments.void');
        Route::get('/renewals', 'renewals')->name('renewals.index');
        Route::get('/reports', 'reports')->name('reports.index');
        Route::get('/settings', 'settings')->name('settings.index');
        Route::put('/settings', 'saveSettings')->name('settings.update');
    });
    Route::controller(ReminderController::class)->group(function () {
        Route::get('/reminders', 'index')->name('reminders.index');
        Route::get('/reminders/{reminder}', 'show')->name('reminders.show');
        Route::post('/reminders/{reminder}/retry', 'retry')->name('reminders.retry');
        Route::post('/members/{member}/reminder', 'manual')->name('reminders.manual');
    });
});

Route::get('/webhooks/whatsapp', [ReminderController::class, 'verify']);
Route::post('/webhooks/whatsapp', [ReminderController::class, 'webhook'])
    ->withoutMiddleware(\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class);