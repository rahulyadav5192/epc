<?php

namespace App\Http\Controllers;

use App\Models\ImportRecord;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\View\View;

class CsvImportController extends Controller
{
    /** Max file size in KB (100 MB) for large imports e.g. 100k rows. */
    private const MAX_FILE_SIZE_KB = 102400;

    /** Chunk size for bulk insert (reduces memory and round-trips). */
    private const INSERT_CHUNK_SIZE = 2000;

    /**
     * Upload page (default) and Show Data page.
     */
    public function index(): View
    {
        return view('csv-import.upload');
    }

    public function showData(): View
    {
        return view('csv-import.show-data');
    }

    /**
     * Parse uploaded CSV by streaming: read headers + preview rows and count total rows without loading full file.
     */
    public function parseCsv(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'file' => [
                'required',
                'file',
                'mimes:csv,txt',
                'max:' . self::MAX_FILE_SIZE_KB,
            ],
        ], [
            'file.required' => 'Please select a CSV file.',
            'file.mimes' => 'The file must be a CSV.',
            'file.max' => 'The file may not be greater than 100 MB.',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed.',
                'errors' => $validator->errors(),
            ], 422);
        }

        $file = $request->file('file');

        try {
            $path = $file->getRealPath();
            $handle = fopen($path, 'r');
            if ($handle === false) {
                return response()->json([
                    'success' => false,
                    'message' => 'Could not open the file.',
                ], 422);
            }

            $headers = fgetcsv($handle);
            if ($headers === false || empty(array_filter($headers))) {
                fclose($handle);
                return response()->json([
                    'success' => false,
                    'message' => 'The CSV file is empty or has no header row.',
                ], 422);
            }
            $headers = array_map('trim', $headers);

            $preview = [];
            $totalRows = 0;
            while (($row = fgetcsv($handle)) !== false) {
                $totalRows++;
                if (count($preview) < 5) {
                    $preview[] = $row;
                }
            }
            fclose($handle);

            return response()->json([
                'success' => true,
                'headers' => $headers,
                'preview' => $preview,
                'total_rows' => $totalRows,
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => 'Could not read CSV: ' . $e->getMessage(),
            ], 422);
        }
    }

    /**
     * Store CSV data using streaming and chunked bulk inserts. Handles 100k+ rows.
     */
    public function store(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'file' => [
                'required',
                'file',
                'mimes:csv,txt',
                'max:' . self::MAX_FILE_SIZE_KB,
            ],
            'mapping' => ['required', 'array'],
            'mapping.*' => ['nullable', 'string', 'in:' . implode(',', array_keys(ImportRecord::targetFields()))],
        ], [
            'file.required' => 'Please upload a CSV file again.',
            'mapping.required' => 'Column mapping is required.',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed.',
                'errors' => $validator->errors(),
            ], 422);
        }

        set_time_limit(600);
        ini_set('memory_limit', '256M');

        $file = $request->file('file');
        $mapping = $request->input('mapping');
        $targetColumns = array_keys(ImportRecord::targetFields());

        try {
            $path = $file->getRealPath();
            $handle = fopen($path, 'r');
            if ($handle === false) {
                return response()->json([
                    'success' => false,
                    'message' => 'Could not open the file.',
                ], 422);
            }

            $headerRow = fgetcsv($handle);
            if ($headerRow === false) {
                fclose($handle);
                return response()->json([
                    'success' => false,
                    'message' => 'The CSV file is empty.',
                ], 422);
            }

            $inserted = 0;
            $skipped = 0;
            $chunk = [];
            $now = now();
            $required = ImportRecord::requiredFields();

            while (($row = fgetcsv($handle)) !== false) {
                $record = array_fill_keys($targetColumns, null);
                foreach ($mapping as $csvIndex => $ourField) {
                    if ($ourField && in_array($ourField, $targetColumns, true)) {
                        $value = isset($row[$csvIndex]) ? trim((string) $row[$csvIndex]) : null;
                        $record[$ourField] = $value === '' ? null : $value;
                    }
                }

                foreach ($required as $field) {
                    if (empty($record[$field])) {
                        $skipped++;
                        continue 2;
                    }
                }

                if (! empty($record['dob'])) {
                    try {
                        $record['dob'] = Carbon::parse($record['dob'])->format('Y-m-d');
                    } catch (\Throwable $e) {
                        $record['dob'] = null;
                    }
                } else {
                    $record['dob'] = null;
                }

                $record['created_at'] = $now;
                $record['updated_at'] = $now;
                $chunk[] = $record;

                if (count($chunk) >= self::INSERT_CHUNK_SIZE) {
                    DB::table('import_records')->insert($chunk);
                    $inserted += count($chunk);
                    $chunk = [];
                }
            }
            fclose($handle);

            if (! empty($chunk)) {
                DB::table('import_records')->insert($chunk);
                $inserted += count($chunk);
            }

            $message = $inserted . ' record(s) imported successfully.';
            if ($skipped > 0) {
                $message .= ' ' . $skipped . ' row(s) skipped (postcode is required).';
            }

            return response()->json([
                'success' => true,
                'message' => $message,
                'inserted' => $inserted,
                'skipped' => $skipped,
                'errors' => [],
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => 'Import failed: ' . $e->getMessage(),
            ], 422);
        }
    }

    /**
     * Get paginated import records for Show Data page.
     */
    public function list(Request $request): JsonResponse
    {
        $perPage = (int) $request->get('per_page', 15);
        $perPage = min(max($perPage, 5), 100);

        $records = ImportRecord::orderByDesc('id')->paginate($perPage);
        $items = collect($records->items())->map(fn ($r) => $r->makeHidden('epc_data')->toArray())->all();

        return response()->json([
            'success' => true,
            'data' => $items,
            'current_page' => $records->currentPage(),
            'last_page' => $records->lastPage(),
            'per_page' => $records->perPage(),
            'total' => $records->total(),
        ]);
    }

    /**
     * Get EPC data for a record (for modal on Show Data page).
     */
    public function epcData(int $id): JsonResponse
    {
        $record = ImportRecord::find($id);
        if (! $record) {
            return response()->json(['success' => false, 'message' => 'Record not found.'], 404);
        }
        return response()->json([
            'success' => true,
            'epc_data' => $record->epc_data,
            'epc_status' => $record->epc_status,
            'epc_fetched_at' => $record->epc_fetched_at?->toIso8601String(),
        ]);
    }
}
