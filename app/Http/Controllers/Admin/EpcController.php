<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Jobs\EpcBatchDispatcherJob;
use App\Jobs\FetchEpcDataJob;
use App\Models\ImportRecord;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\View\View;

class EpcController extends Controller
{
    private const QUEUE_NAME = 'FlexiDb';

    /**
     * Show EPC records page: only pending or null epc_status, paginated.
     * Pass progress stats so we can show "Processing EPC jobs" when jobs are running.
     */
    public function index(): View
    {
        $records = ImportRecord::query()
            ->where(function ($q) {
                $q->whereNull('epc_status')->orWhere('epc_status', 'pending');
            })
            ->orderBy('id')
            ->paginate(20);

        $pending = ImportRecord::where(function ($q) {
            $q->whereNull('epc_status')->orWhere('epc_status', 'pending');
        })->count();
        $processing = ImportRecord::where('epc_status', 'processing')->count();
        $completed = ImportRecord::where('epc_status', 'completed')->count();
        $failed = ImportRecord::where('epc_status', 'failed')->count();
        $total = ImportRecord::count();
        $remaining = $pending + $processing;
        $jobsInProgress = $remaining > 0;
        $progressPercent = $total > 0 ? round((($total - $pending - $processing) / $total) * 100, 1) : 100;

        return view('admin.epc-records.index', compact(
            'records',
            'jobsInProgress',
            'progressPercent',
            'pending',
            'processing',
            'completed',
            'failed',
            'remaining'
        ));
    }

    /**
     * Dispatch job to fetch EPC for a single record.
     */
    public function fetchSingle(int $id): RedirectResponse
    {
        $record = ImportRecord::find($id);
        if (! $record) {
            return redirect()->route('admin.epc-records.index')
                ->with('error', 'Record not found.');
        }

        if ($record->epc_status === 'completed' || $record->epc_data !== null) {
            return redirect()->route('admin.epc-records.index')
                ->with('info', 'Record already has EPC data.');
        }

        FetchEpcDataJob::dispatch($id)->onQueue(self::QUEUE_NAME);
        $this->runQueueWorkerSync(1);

        return redirect()->route('admin.epc-records.index')
            ->with('success', 'EPC fetch job dispatched for record #' . $id);
    }

    /**
     * Start batch dispatcher (one job) and worker in background. Returns immediately;
     * dispatcher pushes fetch jobs in chunks so progress updates right away.
     */
    public function fetchAll(Request $request): JsonResponse|RedirectResponse
    {
        $totalPending = ImportRecord::query()
            ->where(function ($q) {
                $q->whereNull('epc_status')->orWhere('epc_status', 'pending');
            })
            ->whereNull('epc_data')
            ->count();

        if ($totalPending > 0) {
            EpcBatchDispatcherJob::dispatch()->onQueue(self::QUEUE_NAME);
            $this->startWorkerInBackground();
        }

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json([
                'success' => true,
                'dispatched' => $totalPending,
                'message' => $totalPending > 0
                    ? 'Worker started. Batches will run immediately – progress updates below.'
                    : 'No pending records to process.',
            ]);
        }

        return redirect()->route('admin.epc-records.index')
            ->with('success', $totalPending > 0 ? 'Worker started. EPC jobs running in background.' : 'No pending records.');
    }

    /**
     * Start queue worker as a separate CLI process (not HTTP) so web workers stay free.
     * New tabs load normally; progress is shown via polling.
     */
    private function startWorkerInBackground(): void
    {
        $php = (defined('PHP_BINARY') && PHP_BINARY !== '') ? PHP_BINARY : 'php';
        $artisan = base_path('artisan');
        $connection = config('queue.default', 'database');
        $cwd = base_path();

        $command = sprintf(
            '%s %s queue:work %s --queue=%s --stop-when-empty --no-interaction',
            escapeshellarg($php),
            escapeshellarg($artisan),
            $connection,
            self::QUEUE_NAME
        );

        if (PHP_OS_FAMILY === 'Windows') {
            $run = 'cd /d ' . escapeshellarg($cwd) . ' && ' . $command . ' > NUL 2>&1';
            pclose(popen('start /B cmd /c "' . $run . '"', 'r'));
        } else {
            $run = 'cd ' . escapeshellarg($cwd) . ' && ' . $command . ' > /dev/null 2>&1 &';
            exec($run);
        }
    }

    /**
     * Run the queue worker via Artisan::call so no command line is needed.
     * Runs until queue is empty (or --max-jobs if given).
     */
    public function runWorker(Request $request): JsonResponse
    {
        set_time_limit(0);
        ignore_user_abort(true);

        $connection = config('queue.default', 'database');
        $maxJobs = $request->integer('max_jobs', 0); // 0 = no limit, process all

        $params = [
            'connection' => $connection,
            '--queue' => self::QUEUE_NAME,
            '--stop-when-empty' => true,
        ];
        if ($maxJobs > 0) {
            $params['--max-jobs'] = $maxJobs;
        }

        Artisan::call('queue:work', $params);

        return response()->json([
            'success' => true,
            'message' => 'Queue worker finished.',
        ]);
    }

    /**
     * Progress for AJAX polling: counts by epc_status and percentage.
     */
    public function progress(): JsonResponse
    {
        $total = ImportRecord::count();
        $pending = ImportRecord::where(function ($q) {
            $q->whereNull('epc_status')->orWhere('epc_status', 'pending');
        })->count();
        $processing = ImportRecord::where('epc_status', 'processing')->count();
        $completed = ImportRecord::where('epc_status', 'completed')->count();
        $failed = ImportRecord::where('epc_status', 'failed')->count();

        $done = $completed + $failed;
        $remaining = $pending + $processing;
        $percentage = $total > 0 ? round((($total - $pending - $processing) / $total) * 100, 1) : 100;

        return response()->json([
            'success' => true,
            'total' => $total,
            'pending' => $pending,
            'processing' => $processing,
            'completed' => $completed,
            'failed' => $failed,
            'done' => $done,
            'remaining' => $remaining,
            'percentage' => min(100, $percentage),
        ]);
    }

    /**
     * Run queue worker synchronously via Artisan::call (e.g. for single job after "Fetch EPC" on one row).
     */
    private function runQueueWorkerSync(int $maxJobs = 1): void
    {
        set_time_limit(120);
        Artisan::call('queue:work', [
            'connection' => config('queue.default', 'database'),
            '--queue' => self::QUEUE_NAME,
            '--stop-when-empty' => true,
            '--max-jobs' => $maxJobs,
        ]);
    }
}
