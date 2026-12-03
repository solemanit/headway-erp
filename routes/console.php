<?php

use Illuminate\Support\Facades\Schedule;

/*
|--------------------------------------------------------------------------
| Scheduled tasks
|--------------------------------------------------------------------------
| Production runs `php artisan schedule:run` every minute (cron) and a queue
| worker (`php artisan queue:work`). Module-specific schedules (installment
| reminders, overdue marking) are added below by their modules.
*/

// Housekeeping: expired API tokens and prunable models (e.g. old login activity).
Schedule::command('sanctum:prune-expired --hours=24')->daily()->at('01:00');
Schedule::command('model:prune')->daily()->at('01:15');
