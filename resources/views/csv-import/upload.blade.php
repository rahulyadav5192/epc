@extends('layouts.app')

@section('title', 'Upload data')

@section('content')
<div class="max-w-4xl mx-auto">
    <h1 class="text-2xl font-semibold text-slate-800 mb-6">Upload CSV & map columns</h1>

    <div id="alert" class="hidden mb-4 p-4 rounded-lg"></div>

    {{-- Step 1: File upload --}}
    <div class="bg-white rounded-xl shadow-sm border border-slate-200 p-6 mb-6">
        <h2 class="text-lg font-medium text-slate-800 mb-3">1. Choose CSV file</h2>
        <input type="file" id="csvFile" accept=".csv,.txt" class="block w-full text-sm text-slate-600 file:mr-4 file:py-2 file:px-4 file:rounded-lg file:border-0 file:bg-slate-100 file:text-slate-700 hover:file:bg-slate-200">
        <button type="button" id="btnParse" class="mt-3 px-4 py-2 bg-slate-700 text-white rounded-lg hover:bg-slate-600 disabled:opacity-50 disabled:cursor-not-allowed" disabled>Parse CSV</button>
    </div>

    {{-- Step 2: Mapping (shown after parse) --}}
    <div id="mappingSection" class="hidden bg-white rounded-xl shadow-sm border border-slate-200 p-6 mb-6">
        <h2 class="text-lg font-medium text-slate-800 mb-3">2. Map CSV columns to our fields</h2>
        <p class="text-sm text-slate-500 mb-4">Select which CSV column corresponds to each field. Leave "Do not import" to skip a column.</p>
        <div id="mappingRows" class="space-y-3"></div>
        <div class="mt-4 flex items-center gap-4">
            <button type="button" id="btnImport" class="px-4 py-2 bg-emerald-600 text-white rounded-lg hover:bg-emerald-700 disabled:opacity-50 disabled:cursor-not-allowed">Import data</button>
            <span id="previewInfo" class="text-sm text-slate-500"></span>
        </div>
    </div>
</div>

@push('scripts')
<script>
(function() {
    const csrfToken = document.querySelector('meta[name="csrf-token"]').getAttribute('content');
    const alertEl = document.getElementById('alert');
    const csvFile = document.getElementById('csvFile');
    const btnParse = document.getElementById('btnParse');
    const mappingSection = document.getElementById('mappingSection');
    const mappingRows = document.getElementById('mappingRows');
    const btnImport = document.getElementById('btnImport');
    const previewInfo = document.getElementById('previewInfo');

    const targetFields = @json(array_keys(\App\Models\ImportRecord::targetFields()));
    const targetLabels = @json(\App\Models\ImportRecord::targetFields());

    let parsedHeaders = [];
    let totalRows = 0;
    let fileForImport = null;

    function showAlert(message, isError = true) {
        alertEl.textContent = message;
        alertEl.className = 'mb-4 p-4 rounded-lg ' + (isError ? 'bg-red-50 text-red-800 border border-red-200' : 'bg-emerald-50 text-emerald-800 border border-emerald-200');
        alertEl.classList.remove('hidden');
    }

    function hideAlert() {
        alertEl.classList.add('hidden');
    }

    csvFile.addEventListener('change', function() {
        btnParse.disabled = !this.files || this.files.length === 0;
        mappingSection.classList.add('hidden');
        hideAlert();
    });

    btnParse.addEventListener('click', function() {
        if (!csvFile.files || !csvFile.files[0]) {
            showAlert('Please select a CSV file.');
            return;
        }
        const formData = new FormData();
        formData.append('file', csvFile.files[0]);
        formData.append('_token', csrfToken);
        btnParse.disabled = true;
        btnParse.textContent = 'Parsing…';
        hideAlert();

        fetch('{{ route("csv-import.parse") }}', {
            method: 'POST',
            body: formData,
            headers: {
                'X-Requested-With': 'XMLHttpRequest',
                'Accept': 'application/json',
            },
        })
        .then(r => r.json())
        .then(data => {
            btnParse.disabled = false;
            btnParse.textContent = 'Parse CSV';
            if (!data.success) {
                showAlert(data.message || 'Failed to parse CSV.');
                if (data.errors) {
                    const msgs = Object.values(data.errors).flat();
                    showAlert((data.message || 'Validation failed.') + ' ' + msgs.join(' '));
                }
                return;
            }
            parsedHeaders = data.headers;
            totalRows = data.total_rows;
            fileForImport = csvFile.files[0];
            previewInfo.textContent = totalRows + ' row(s) will be imported. Preview below.';
            renderMapping(data.headers);
            mappingSection.classList.remove('hidden');
        })
        .catch(err => {
            btnParse.disabled = false;
            btnParse.textContent = 'Parse CSV';
            showAlert('Request failed: ' + (err.message || 'Network error'));
        });
    });

    function renderMapping(headers) {
        mappingRows.innerHTML = '';
        headers.forEach((h, i) => {
            const row = document.createElement('div');
            row.className = 'flex flex-wrap items-center gap-2';
            row.innerHTML = '<label class="w-40 text-sm font-medium text-slate-600">' + escapeHtml(h) + '</label>' +
                '<span class="text-slate-400">→</span>' +
                '<select class="map-select rounded-lg border border-slate-300 text-sm py-1.5 px-2 min-w-[180px]" data-index="' + i + '">' +
                '<option value="">Do not import</option>' +
                targetFields.map(f => '<option value="' + f + '">' + escapeHtml(targetLabels[f]) + '</option>').join('') +
                '</select>';
            mappingRows.appendChild(row);
        });
    }

    function escapeHtml(s) {
        const div = document.createElement('div');
        div.textContent = s;
        return div.innerHTML;
    }

    btnImport.addEventListener('click', function() {
        if (!fileForImport) {
            showAlert('Please parse a CSV file first.');
            return;
        }
        const mapping = {};
        mappingRows.querySelectorAll('.map-select').forEach(sel => {
            const idx = sel.getAttribute('data-index');
            if (sel.value) mapping[idx] = sel.value;
        });
        const formData = new FormData();
        formData.append('file', fileForImport);
        formData.append('_token', csrfToken);
        Object.entries(mapping).forEach(([k, v]) => formData.append('mapping[' + k + ']', v));

        btnImport.disabled = true;
        btnImport.textContent = 'Importing…';
        hideAlert();

        fetch('{{ route("csv-import.store") }}', {
            method: 'POST',
            body: formData,
            headers: {
                'X-Requested-With': 'XMLHttpRequest',
                'Accept': 'application/json',
            },
        })
        .then(r => r.json())
        .then(data => {
            btnImport.disabled = false;
            btnImport.textContent = 'Import data';
            if (!data.success) {
                showAlert(data.message || 'Import failed.');
                if (data.errors) {
                    const msgs = Object.values(data.errors).flat();
                    showAlert((data.message || 'Validation failed.') + ' ' + msgs.join(' '));
                }
                return;
            }
            showAlert(data.message + (data.errors && data.errors.length ? ' Some rows had errors: ' + data.errors.slice(0, 3).join('; ') : ''), false);
            if (data.inserted > 0) {
                csvFile.value = '';
                fileForImport = null;
                mappingSection.classList.add('hidden');
                btnParse.disabled = true;
            }
        })
        .catch(err => {
            btnImport.disabled = false;
            btnImport.textContent = 'Import data';
            showAlert('Request failed: ' + (err.message || 'Network error'));
        });
    });
})();
</script>
@endpush
@endsection
