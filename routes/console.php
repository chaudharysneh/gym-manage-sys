<?php

use App\Services\ReminderService;
use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\Validator;

Artisan::command('gym:admin {email} {--name=Gym Owner}', function () {
    $data = Validator::make([
        'email' => $this->argument('email'),
        'name' => $this->option('name'),
        'password' => $this->secret('Admin password'),
        'password_confirmation' => $this->secret('Confirm password'),
    ], [
        'email' => 'required|email|max:255|unique:users,email',
        'name' => 'required|string|max:120',
        'password' => 'required|string|min:12|confirmed',
    ])->validate();

    User::create(['name' => $data['name'], 'email' => $data['email'], 'password' => Hash::make($data['password'])]);
    $this->info('Administrator created.');
})->purpose('Create an administrator account');

Artisan::command('gym:reminders', function (ReminderService $service) {
    $this->info($service->schedule().' reminder(s) created.');
})->purpose('Queue eligible gym membership reminders');

Schedule::command('gym:reminders')->everyMinute()->withoutOverlapping();
