<?php

namespace App\Jobs;

use App\Models\ImportRecord;
use App\Services\EpcService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;

class FetchEpcDataJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 120;

    /**
     * Create a new job instance.
     */
    public function __construct(
        public int $importRecordId
    ) {}

    /**
     * Execute the job.
     */
    public function handle(EpcService $epcService): void
    {
        $record = ImportRecord::find($this->importRecordId);
        if (! $record) {
            return;
        }

        if ($record->epc_status === 'completed' || $record->epc_status === 'processing' || $record->epc_data !== null) {
            return;
        }

        DB::table('import_records')->where('id', $record->id)->update([
            'epc_status' => 'processing',
            'updated_at' => now(),
        ]);

        $postcode = $record->postcode ? trim((string) $record->postcode) : '';
        $address = $this->resolveAddress($record);

        if ($postcode === '') {
            $this->markFailed($record->id);
            return;
        }

        $result = $epcService->search($postcode, $address);

        if ($result['success']) {
            DB::table('import_records')->where('id', $record->id)->update([
                'epc_data' => json_encode($result['body']),
                'epc_status' => 'completed',
                'epc_fetched_at' => now(),
                'updated_at' => now(),
            ]);
        } else {
            $this->markFailed($record->id);
        }
    }

    private function resolveAddress(ImportRecord $record): ?string
    {
        if (! empty(trim((string) $record->add1))) {
            return trim((string) $record->add1);
        }
        if (! empty(trim((string) $record->add2))) {
            return trim((string) $record->add2);
        }
        return null;
    }

    private function markFailed(int $id): void
    {
        DB::table('import_records')->where('id', $id)->update([
            'epc_status' => 'failed',
            'updated_at' => now(),
        ]);
    }
}
