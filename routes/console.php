<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

/*
|--------------------------------------------------------------------------
| EPC queue: jobs run only when you click "Fetch EPC for All" in admin.
| No automatic queue processing (no schedule here).
| That button creates jobs for remaining data and starts the worker via run-worker.
*/
