<?php

use Illuminate\Support\Facades\Schedule;

Schedule::command('auto-rules:run')->everyFiveMinutes()->withoutOverlapping();
Schedule::command('summaries:close-day')->dailyAt('00:05')->timezone('Asia/Tehran');
Schedule::command('programs:rollover')->dailyAt('00:10')->timezone('Asia/Tehran');
Schedule::command('articles:publish-scheduled')->everyFiveMinutes();
Schedule::command('sms:release-held')->everyFiveMinutes();
Schedule::command('sms:sync-status')->everyTenMinutes();
Schedule::command('payments:reconcile')->everyFifteenMinutes();
Schedule::command('dashboard:warm-cache')->everyFiveMinutes();
Schedule::command('backup:run')->dailyAt('03:00')->timezone('Asia/Tehran');
Schedule::command('followups:run')->everyFiveMinutes()->withoutOverlapping();
