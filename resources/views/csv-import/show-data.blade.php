@extends('layouts.app')

@section('title', 'Show data')

@section('content')
<div class="max-w-6xl mx-auto">
    <h1 class="text-2xl font-semibold text-slate-800 mb-6">Imported data</h1>

    <div id="alert" class="hidden mb-4 p-4 rounded-lg"></div>

    <div class="bg-white rounded-xl shadow-sm border border-slate-200 overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-sm text-left text-slate-700">
                <thead class="bg-slate-100 text-slate-600 uppercase">
                    <tr>
                        <th class="px-4 py-3">#</th>
                        <th class="px-4 py-3">title</th>
                        <th class="px-4 py-3">first_name</th>
                        <th class="px-4 py-3">last_name</th>
                        <th class="px-4 py-3">add1</th>
                        <th class="px-4 py-3">add2</th>
                        <th class="px-4 py-3">postcode</th>
                        <th class="px-4 py-3">phone</th>
                        <th class="px-4 py-3">email</th>
                        <th class="px-4 py-3">dob</th>
                        <th class="px-4 py-3">EPC Status</th>
                        <th class="px-4 py-3">EPC Response</th>
                    </tr>
                </thead>
                <tbody id="tableBody">
                    <tr><td colspan="12" class="px-4 py-8 text-center text-slate-500">Loading…</td></tr>
                </tbody>
            </table>
        </div>
        <div id="pagination" class="px-4 py-3 border-t border-slate-200 flex items-center justify-between flex-wrap gap-2"></div>
    </div>
</div>

{{-- Modal for EPC response --}}
<div id="epcModal" class="fixed inset-0 z-50 hidden overflow-y-auto" aria-hidden="true">
    <div class="flex min-h-screen items-center justify-center p-4">
        <div class="fixed inset-0 bg-black/50" data-dismiss="epcModal"></div>
        <div class="relative bg-white rounded-xl shadow-xl max-w-3xl w-full max-h-[80vh] flex flex-col">
            <div class="flex items-center justify-between p-4 border-b border-slate-200">
                <h3 class="text-lg font-semibold">EPC Response</h3>
                <button type="button" id="epcModalClose" class="text-slate-500 hover:text-slate-700">✕</button>
            </div>
            <div class="p-4 overflow-auto flex-1">
                <pre id="epcModalBody" class="text-sm bg-slate-50 p-4 rounded-lg overflow-x-auto whitespace-pre-wrap break-words"></pre>
            </div>
        </div>
    </div>
</div>

@push('scripts')
<script>
(function() {
    const alertEl = document.getElementById('alert');
    const tableBody = document.getElementById('tableBody');
    const pagination = document.getElementById('pagination');
    let currentPage = 1;

    function showAlert(message, isError = true) {
        alertEl.textContent = message;
        alertEl.className = 'mb-4 p-4 rounded-lg ' + (isError ? 'bg-red-50 text-red-800 border border-red-200' : 'bg-emerald-50 text-emerald-800 border border-emerald-200');
        alertEl.classList.remove('hidden');
    }

    function loadPage(page) {
        currentPage = page;
        tableBody.innerHTML = '<tr><td colspan="12" class="px-4 py-8 text-center text-slate-500">Loading…</td></tr>';
        fetch('{{ route("csv-import.list") }}?page=' + page + '&per_page=15', {
            headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
        })
        .then(r => r.json())
        .then(data => {
            if (!data.success) {
                tableBody.innerHTML = '<tr><td colspan="12" class="px-4 py-8 text-center text-red-500">Failed to load data.</td></tr>';
                return;
            }
            const rows = data.data;
            if (rows.length === 0) {
                tableBody.innerHTML = '<tr><td colspan="12" class="px-4 py-8 text-center text-slate-500">No records yet. Upload a CSV from the Upload data page.</td></tr>';
            } else {
                tableBody.innerHTML = rows.map((r, i) => {
                    const num = (data.current_page - 1) * data.per_page + i + 1;
                    const epcStatus = r.epc_status || '—';
                    const epcBadge = epcStatus === 'completed' ? '<span class="inline-block px-2 py-0.5 rounded text-xs font-medium bg-green-100 text-green-800">completed</span>' :
                        epcStatus === 'failed' ? '<span class="inline-block px-2 py-0.5 rounded text-xs font-medium bg-red-100 text-red-800">failed</span>' :
                        epcStatus === 'processing' ? '<span class="inline-block px-2 py-0.5 rounded text-xs font-medium bg-blue-100 text-blue-800">processing</span>' :
                        epcStatus === 'pending' ? '<span class="inline-block px-2 py-0.5 rounded text-xs font-medium bg-yellow-100 text-yellow-800">pending</span>' :
                        '<span class="text-slate-400">—</span>';
                    const epcAction = epcStatus === 'completed' ?
                        '<button type="button" class="epc-show-btn px-2 py-1 text-sm rounded bg-slate-200 hover:bg-slate-300" data-id="' + r.id + '">Show</button>' :
                        '<span class="text-slate-400">—</span>';
                    return '<tr class="border-t border-slate-100 hover:bg-slate-50">' +
                        '<td class="px-4 py-2">' + num + '</td>' +
                        '<td class="px-4 py-2">' + escapeHtml(r.title || '') + '</td>' +
                        '<td class="px-4 py-2">' + escapeHtml(r.first_name || '') + '</td>' +
                        '<td class="px-4 py-2">' + escapeHtml(r.last_name || '') + '</td>' +
                        '<td class="px-4 py-2">' + escapeHtml(r.add1 || '') + '</td>' +
                        '<td class="px-4 py-2">' + escapeHtml(r.add2 || '') + '</td>' +
                        '<td class="px-4 py-2">' + escapeHtml(r.postcode || '') + '</td>' +
                        '<td class="px-4 py-2">' + escapeHtml(r.phone || '') + '</td>' +
                        '<td class="px-4 py-2">' + escapeHtml(r.email || '') + '</td>' +
                        '<td class="px-4 py-2">' + escapeHtml(r.dob || '') + '</td>' +
                        '<td class="px-4 py-2">' + epcBadge + '</td>' +
                        '<td class="px-4 py-2">' + epcAction + '</td>' +
                        '</tr>';
                }).join('');
            }
            tableBody.querySelectorAll('.epc-show-btn').forEach(btn => {
                btn.addEventListener('click', () => showEpcModal(parseInt(btn.getAttribute('data-id'), 10)));
            });
            renderPagination(data);
        })
        .catch(() => {
            tableBody.innerHTML = '<tr><td colspan="12" class="px-4 py-8 text-center text-red-500">Failed to load data.</td></tr>';
        });
    }

    function escapeHtml(s) {
        const div = document.createElement('div');
        div.textContent = s == null ? '' : String(s);
        return div.innerHTML;
    }

    const epcModal = document.getElementById('epcModal');
    const epcModalBody = document.getElementById('epcModalBody');
    const epcModalClose = document.getElementById('epcModalClose');
    function showEpcModal(id) {
        epcModalBody.textContent = 'Loading…';
        epcModal.classList.remove('hidden');
        var url = '{{ route("csv-import.epc-data", ["id" => "__ID__"]) }}'.replace('__ID__', id);
        fetch(url, { headers: { 'Accept': 'application/json' } })
            .then(r => r.json())
            .then(data => {
                if (!data.success || data.epc_data == null) {
                    epcModalBody.textContent = data.message || 'No EPC data.';
                    return;
                }
                epcModalBody.textContent = JSON.stringify(data.epc_data, null, 2);
            })
            .catch(() => { epcModalBody.textContent = 'Failed to load.'; });
    }
    function closeEpcModal() {
        epcModal.classList.add('hidden');
    }
    epcModalClose.addEventListener('click', closeEpcModal);
    epcModal.querySelector('[data-dismiss="epcModal"]').addEventListener('click', closeEpcModal);

    function renderPagination(data) {
        if (data.last_page <= 1) {
            pagination.innerHTML = '<span class="text-slate-500 text-sm">Total: ' + data.total + ' record(s)</span>';
            return;
        }
        let html = '<span class="text-slate-500 text-sm">Page ' + data.current_page + ' of ' + data.last_page + ' (' + data.total + ' total)</span>';
        html += '<div class="flex gap-1">';
        if (data.current_page > 1) {
            html += '<button type="button" class="px-3 py-1 rounded border border-slate-300 hover:bg-slate-100" data-page="' + (data.current_page - 1) + '">Previous</button>';
        }
        if (data.current_page < data.last_page) {
            html += '<button type="button" class="px-3 py-1 rounded border border-slate-300 hover:bg-slate-100" data-page="' + (data.current_page + 1) + '">Next</button>';
        }
        html += '</div>';
        pagination.innerHTML = html;
        pagination.querySelectorAll('button[data-page]').forEach(btn => {
            btn.addEventListener('click', () => loadPage(parseInt(btn.getAttribute('data-page'), 10)));
        });
    }

    loadPage(1);
})();
</script>
@endpush
@endsection
