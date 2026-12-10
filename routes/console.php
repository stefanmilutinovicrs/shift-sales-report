<?php

declare(strict_types=1);

use App\Domain\Sync\Models\SyncRun;
use Illuminate\Support\Facades\Schedule;

Schedule::command('sales:sync')->everyFifteenMinutes();
Schedule::command('horizon:snapshot')->everyFiveMinutes();
Schedule::command('model:prune', ['--model' => [SyncRun::class]])->daily();
