<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

/*
|--------------------------------------------------------------------------
| EPC queue: "Fetch EPC for All" dispatches jobs and starts worker via CLI.
| If background worker cannot start (e.g. exec disabled), run this every minute:
|   php artisan schedule:run
| Or run worker manually: php artisan queue:work database --queue=FlexiDb --stop-when-empty
*/
Schedule::command('queue:work', [
    'connection' => config('queue.default', 'database'),
    '--queue' => 'FlexiDb',
    '--stop-when-empty' => true,
    '--max-jobs' => 500,
])->everyMinute()->withoutOverlapping(10)->runInBackground();
