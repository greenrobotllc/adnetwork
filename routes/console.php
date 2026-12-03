<?php

use Illuminate\Support\Facades\Schedule;

/*
| Run the scheduler from cron: * * * * * php artisan schedule:run
*/

// Replaces the old unauthenticated GET /refresh endpoint.
Schedule::command('adnetwork:recalculate-weights')->hourly()->withoutOverlapping();

// Daily budgets reset at midnight: re-activate campaigns that hit yesterday's budget.
Schedule::command('adnetwork:refresh-campaign-statuses')->dailyAt('00:01')->withoutOverlapping();
