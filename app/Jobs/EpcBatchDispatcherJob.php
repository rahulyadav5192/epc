<?php

namespace App\Jobs;

use App\Models\ImportRecord;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Pushes FetchEpcDataJob in batches so the HTTP request returns immediately.
 * Runs on the queue: fetches next 500 pending, dispatches fetch jobs, re-dispatches self if more remain.
 */
class EpcBatchDispatcherJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 60;

    private const BATCH_SIZE = 500;

    private const QUEUE_NAME = 'FlexiDb';

    public function __construct() {}

    public function handle(): void
    {
        $ids = ImportRecord::query()
            ->where(function ($q) {
                $q->whereNull('epc_status')->orWhere('epc_status', 'pending');
            })
            ->whereNull('epc_data')
            ->orderBy('id')
            ->limit(self::BATCH_SIZE)
            ->pluck('id');

        foreach ($ids as $id) {
            FetchEpcDataJob::dispatch($id)->onQueue(self::QUEUE_NAME);
        }

        if ($ids->count() >= self::BATCH_SIZE) {
            self::dispatch()->onQueue(self::QUEUE_NAME);
        }
    }
}
