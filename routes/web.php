<?php

use App\Http\Controllers\Admin\EpcController as AdminEpcController;
use App\Http\Controllers\CsvImportController;
use Illuminate\Support\Facades\Route;

Route::get('/', fn () => redirect()->route('csv-import.index'));

Route::prefix('import')->name('csv-import.')->group(function () {
    Route::get('/', [CsvImportController::class, 'index'])->name('index');
    Route::get('/data', [CsvImportController::class, 'showData'])->name('show-data');
    Route::post('/parse', [CsvImportController::class, 'parseCsv'])->name('parse');
    Route::post('/store', [CsvImportController::class, 'store'])->name('store');
    Route::get('/list', [CsvImportController::class, 'list'])->name('list');
    Route::get('/record/{id}/epc-data', [CsvImportController::class, 'epcData'])->name('epc-data');
});

Route::prefix('admin')->name('admin.')->group(function () {
    Route::get('/epc-records', [AdminEpcController::class, 'index'])->name('epc-records.index');
    Route::post('/epc-records/fetch/{id}', [AdminEpcController::class, 'fetchSingle'])->name('epc-records.fetch');
    Route::post('/epc-records/fetch-all', [AdminEpcController::class, 'fetchAll'])->name('epc-records.fetch-all');
    Route::get('/epc-records/progress', [AdminEpcController::class, 'progress'])->name('epc-records.progress');
    Route::get('/epc-records/run-worker', [AdminEpcController::class, 'runWorker'])->name('epc-records.run-worker');
});
