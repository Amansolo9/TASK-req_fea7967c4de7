<?php

use App\Console\Commands\BackupCommand;
use App\Console\Commands\ExpireDisciplineCommand;
use App\Console\Commands\PopularityAggregateCommand;
use App\Console\Commands\PreferenceRecomputeCommand;
use Illuminate\Support\Facades\Schedule;

Schedule::command(BackupCommand::class)->dailyAt('02:00');
Schedule::command(PopularityAggregateCommand::class)->hourly();
Schedule::command(PreferenceRecomputeCommand::class)->hourly();
Schedule::command(ExpireDisciplineCommand::class)->dailyAt('03:00');
