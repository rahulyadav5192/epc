<?php

namespace App\Console\Commands;

use App\Jobs\FetchEpcDataJob;
use App\Models\ImportRecord;
use Illuminate\Console\Command;

class FetchPendingEpcCommand extends Command
{
    protected $signature = 'epc:fetch-pending';

    protected $description = 'Dispatch EPC fetch jobs for all pending import records (chunked by 100)';

    public function handle(): int
    {
        $count = 0;
        ImportRecord::query()
            ->where(function ($q) {
                $q->whereNull('epc_status')->orWhere('epc_status', 'pending');
            })
            ->chunk(100, function ($records) use (&$count) {
                foreach ($records as $record) {
                    if ($record->epc_status !== 'completed' && $record->epc_data === null) {
                        FetchEpcDataJob::dispatch($record->id)->onQueue('FlexiDb');
                        $count++;
                    }
                }
            });

        $this->info("Dispatched {$count} EPC fetch job(s).");

        return self::SUCCESS;
    }
}
