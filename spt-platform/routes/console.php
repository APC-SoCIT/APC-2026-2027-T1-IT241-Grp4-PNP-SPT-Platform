<?php

use App\Models\User;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Erase accounts deleted more than DELETED_ACCOUNT_DAYS ago (User::prunable()).
Schedule::command('model:prune', ['--model' => [User::class]])->daily();

// Weekly reminders to trainees with unfinished courses. Runs daily, but each
// course is only reminded once a week (TrainingReminders::EVERY_DAYS).
Artisan::command('training:send-reminders', function (App\Services\TrainingReminders $reminders) {
    $this->info('Reminded '.$reminders->sendDue().' trainee(s).');
})->purpose('Remind trainees with unfinished courses (weekly per course)');

Schedule::command('training:send-reminders')->dailyAt('08:00')->timezone('Asia/Manila');
