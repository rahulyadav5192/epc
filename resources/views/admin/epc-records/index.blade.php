@extends('layouts.admin')

@section('title', 'EPC Records')

@section('content')
<div class="d-flex justify-content-between align-items-center mb-4">
    <h1 class="h2 mb-0">EPC Records</h1>
    <button type="button" id="btnFetchAll" class="btn btn-primary">Fetch EPC for All Pending Records</button>
</div>

<div id="progressSection" class="card mb-4" style="display: {{ $jobsInProgress ? 'block' : 'none' }};">
    <div class="card-body">
        <h6 class="card-title">Processing EPC jobs</h6>
        <div class="progress mb-2" style="height: 24px;">
            <div id="progressBar" class="progress-bar progress-bar-striped progress-bar-animated" role="progressbar" style="width: {{ min(100, $progressPercent) }}%;">{{ min(100, $progressPercent) }}%</div>
        </div>
        <p id="progressText" class="mb-0 small text-muted">Done: {{ $completed + $failed }}, Remaining: {{ $remaining }} (Completed: {{ $completed }}, Failed: {{ $failed }})</p>
    </div>
</div>

<div id="successMessage" class="alert alert-success alert-dismissible fade show" role="alert" style="display: none;">
    <span id="successMessageText"></span>
    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
</div>

<p class="text-muted">Showing records where EPC status is pending or not set.</p>

<div class="card">
    <div class="table-responsive">
        <table class="table table-hover table-striped mb-0">
            <thead class="table-dark">
                <tr>
                    <th>ID</th>
                    <th>Address</th>
                    <th>Postcode</th>
                    <th>Status</th>
                    <th>Action</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($records as $record)
                    <tr>
                        <td>{{ $record->id }}</td>
                        <td>
                            @if ($record->add1 || $record->add2)
                                {{ trim($record->add1 ?? '') }}{{ $record->add1 && $record->add2 ? ', ' : '' }}{{ trim($record->add2 ?? '') }}
                            @else
                                <span class="text-muted">—</span>
                            @endif
                        </td>
                        <td>{{ $record->postcode }}</td>
                        <td>
                            @php
                                $status = $record->epc_status ?? 'pending';
                            @endphp
                            @if ($status === 'pending')
                                <span class="badge bg-warning text-dark">pending</span>
                            @elseif ($status === 'processing')
                                <span class="badge bg-primary">processing</span>
                            @elseif ($status === 'completed')
                                <span class="badge bg-success">completed</span>
                            @elseif ($status === 'failed')
                                <span class="badge bg-danger">failed</span>
                            @else
                                <span class="badge bg-secondary">{{ $status }}</span>
                            @endif
                        </td>
                        <td>
                            @if ($status === 'completed' || $record->epc_data !== null)
                                <span class="text-muted small">Already fetched</span>
                            @else
                                <form action="{{ route('admin.epc-records.fetch', $record->id) }}" method="POST" class="d-inline">
                                    @csrf
                                    <button type="submit" class="btn btn-sm btn-outline-primary">Fetch EPC</button>
                                </form>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="5" class="text-center py-4 text-muted">No pending records.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if ($records->hasPages())
        <div class="card-footer">
            {{ $records->links() }}
        </div>
    @endif
</div>

@push('scripts')
<script>
(function() {
    const btnFetchAll = document.getElementById('btnFetchAll');
    const progressSection = document.getElementById('progressSection');
    const progressBar = document.getElementById('progressBar');
    const progressText = document.getElementById('progressText');
    const successMessage = document.getElementById('successMessage');
    const successMessageText = document.getElementById('successMessageText');
    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content');

    btnFetchAll.addEventListener('click', function() {
        if (!confirm('Fetch EPC for all pending records? Jobs will run in the background – you can open other tabs.')) return;
        btnFetchAll.disabled = true;
        successMessage.style.display = 'none';
        progressSection.style.display = 'block';
        progressBar.style.width = '0%';
        progressBar.textContent = '0%';
        progressBar.classList.remove('bg-success');
        progressBar.classList.add('progress-bar-animated');
        progressText.textContent = 'Queuing jobs…';

        fetch('{{ route("admin.epc-records.fetch-all") }}', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': csrfToken,
                'X-Requested-With': 'XMLHttpRequest',
            },
            body: JSON.stringify({}),
        })
        .then(function(r) {
            if (!r.ok) throw new Error('Server returned ' + r.status);
            return r.json();
        })
        .then(function(data) {
            if (!data.success) {
                progressText.textContent = data.message || 'Failed.';
                btnFetchAll.disabled = false;
                return;
            }
            progressText.textContent = (data.dispatched ? data.dispatched + ' job(s) queued. ' : '') + 'Updating live…';
            startProgressPolling();
            if (data.dispatched === 0) {
                progressBar.style.width = '100%';
                progressBar.textContent = '100%';
                progressBar.classList.remove('progress-bar-animated');
                progressBar.classList.add('bg-success');
                btnFetchAll.disabled = false;
            }
        })
        .catch(function(err) {
            progressSection.style.display = 'none';
            btnFetchAll.disabled = false;
            alert('Request failed. ' + (err.message || ''));
        });
    });

    let progressPollInterval = null;
    function startProgressPolling() {
        if (progressPollInterval) clearInterval(progressPollInterval);
        progressPollInterval = setInterval(function() {
            fetch('{{ route("admin.epc-records.progress") }}', {
                headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            })
            .then(r => r.json())
            .then(data => {
                if (!data.success) return;
                const pct = data.percentage || 0;
                const done = (data.completed || 0) + (data.failed || 0);
                const remaining = (data.pending || 0) + (data.processing || 0);
                progressBar.style.width = pct + '%';
                progressBar.textContent = pct + '%';
                progressText.textContent = 'Done: ' + done + ', Remaining: ' + remaining + ' (Completed: ' + (data.completed || 0) + ', Failed: ' + (data.failed || 0) + ')';

                if (remaining === 0) {
                    clearInterval(progressPollInterval);
                    progressPollInterval = null;
                    progressBar.classList.remove('progress-bar-animated');
                    progressBar.classList.add('bg-success');
                    progressBar.style.width = '100%';
                    progressBar.textContent = '100%';
                    successMessageText.textContent = 'All EPC jobs finished. Completed: ' + (data.completed || 0) + ', Failed: ' + (data.failed || 0) + '.';
                    successMessage.style.display = 'block';
                    btnFetchAll.disabled = false;
                    setTimeout(function() { location.reload(); }, 2000);
                }
            })
            .catch(() => {});
        }, 1500);
    }

    @if ($jobsInProgress)
    progressSection.style.display = 'block';
    progressBar.style.width = '{{ min(100, $progressPercent) }}%';
    progressBar.textContent = '{{ min(100, $progressPercent) }}%';
    progressText.textContent = 'Done: {{ $completed + $failed }}, Remaining: {{ $remaining }} (Completed: {{ $completed }}, Failed: {{ $failed }})';
    startProgressPolling();
    @endif
})();
</script>
@endpush
@endsection
