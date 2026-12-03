@extends('layouts.app')

@section('content')
<div class="container">

    {{-- Header --}}
    <div class="d-flex justify-content-between align-items-center mb-5 mt-5">
        <div class="d-flex align-items-start gap-3">
            <div class="report-title-icon"><i class="bx bx-edit-alt" aria-hidden="true"></i></div>
            <div><h1 class="report-page-title mb-1 text-uppercase">Reading Adjustments</h1><p class="report-page-subtitle mb-0">Review and correct meter reading records.</p></div>
        </div>
        <div class="d-flex justify-content-between mb-3">
            <button class="btn btn-dark" data-bs-toggle="modal" data-bs-target="#globalHistoryModal">
                View Adjustment History
            </button>
            <button class="btn btn-outline-danger ms-2" data-bs-toggle="modal" data-bs-target="#deletedReadingHistoryModal">
                Deleted Reading History
            </button>
        </div>
    </div>

    {{-- Filters --}}
    <form method="GET" class="card shadow-sm p-3 mb-3">
        <div class="row">

            <div class="col-md-4">
                <label class="form-label">Search</label>
                <input type="text" name="search" value="{{ request('search') }}"
                       class="form-control" placeholder="Account No / Name">
            </div>

            <div class="col-md-3">
                <label class="form-label">Month</label>
                <input type="month" name="month"
                       value="{{ request('month', $month ?? '') }}"
                       class="form-control">
            </div>

            <div class="col-md-5 d-flex align-items-end">
                <button class="btn btn-primary me-2">Apply</button>
                <a href="{{ route('admins.reading-adjustments.index') }}"
                   class="btn btn-outline-secondary">Reset</a>

            </div>

        </div>
    </form>

    {{-- Success --}}
    @if(session('success'))
        <div class="alert alert-success shadow-sm">{{ session('success') }}</div>
    @endif

    {{-- Table --}}
    <div class="card shadow-sm">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">

                <thead class="table-light">
                    <tr>
                        <th>#</th>
                        <th>Account</th>
                        <th>Name</th>
                        <th>Previous</th>
                        <th>Present</th>
                        <th>Consumption</th>
                        <th width="120">Action</th>
                    </tr>
                </thead>

                <tbody>
                    @forelse($readings as $reading)
                        <tr>
                            <td>{{ $loop->iteration }}</td>
                            <td class="fw-semibold">{{ $reading->account_no }}</td>
                            <td>{{ $reading->concessioner_name ?? '-' }}</td>
                            <td>{{ $reading->previous_reading }}</td>
                            <td>{{ $reading->present_reading }}</td>
                            <td>{{ $reading->consumption }}</td>
                            <td>
                                <div class="d-flex gap-2">
                                    <button
                                        class="btn btn-sm btn-primary open-adjust-modal"
                                        data-id="{{ $reading->id }}"
                                        data-action="{{ route('admins.reading-adjustments.update', $reading->id) }}"
                                        data-account="{{ $reading->account_no }}"
                                        data-previous="{{ $reading->previous_reading }}"
                                        data-present="{{ $reading->present_reading }}"
                                        data-created-at="{{ $reading->created_at ? $reading->created_at->format('Y-m-d') : '' }}"
                                    >
                                        Adjust
                                    </button>
                                    <form method="POST" class="delete-reading-form" action="{{ route('admins.reading-adjustments.destroy', $reading->id) }}">
                                        @csrf
                                        @method('DELETE')
                                        <input type="hidden" name="reason">
                                        <button type="submit" class="btn btn-sm btn-danger">Delete</button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="text-center text-muted py-4">
                                No records found
                            </td>
                        </tr>
                    @endforelse
                </tbody>

            </table>
        </div>
    </div>

    <div class="mt-3">
        {{ $readings->links() }}
    </div>

    @if(request('search') && $missingAccounts->isNotEmpty())
        <div class="card shadow-sm mt-4">
            <div class="card-header fw-semibold">
                Concessionaires Without Readings
            </div>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>Account</th>
                            <th>Name</th>
                            <th>Sequence No.</th>
                            <th>Address</th>
                            <th width="150">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($missingAccounts as $account)
                            <tr>
                                <td class="fw-semibold">{{ $account->account_no }}</td>
                                <td>{{ $account->user->name ?? '-' }}</td>
                                <td>{{ $account->sequence_no ?? '-' }}</td>
                                <td>{{ $account->address ?? '-' }}</td>
                                <td>
                                    <button
                                        type="button"
                                        class="btn btn-sm btn-success open-create-reading-modal"
                                        data-account="{{ $account->account_no }}"
                                        data-name="{{ $account->user->name ?? '-' }}"
                                    >
                                        Create Reading
                                    </button>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endif

</div>

{{-- MODAL --}}
<div class="modal fade" id="adjustModal" tabindex="-1">
    <div class="modal-dialog">
        <form method="POST" id="adjustForm" class="modal-content">
            @csrf
            @method('PUT')

            <div class="modal-header">
                <h5 class="modal-title">Adjust Reading</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>

            <div class="modal-body">

                <div class="mb-2">
                    <label>Account No</label>
                    <input type="text" id="modal_account" class="form-control" disabled>
                </div>

                <div class="mb-2">
                    <label>Previous Reading</label>
                    <div class="input-group">
                        <input type="text" id="modal_previous" class="form-control" disabled>
                        <div class="input-group-text">
                            <input type="checkbox" id="check_edit_previous" title="Check to edit previous reading">
                        </div>
                    </div>
                </div>

                <div class="mb-2" id="edit_previous_section" style="display: none;">
                    <label>New Previous Reading</label>
                    <input type="number" step="0.01" name="new_previous_reading"
                           id="modal_new_previous" class="form-control">
                </div>

                <div class="mb-2">
                    <label>Current Present</label>
                    <input type="text" id="modal_current" class="form-control" disabled>
                </div>

                <div class="mb-2">
                    <label>New Present Reading</label>
                    <input type="number" step="0.01" name="present_reading"
                           id="modal_present" class="form-control" required>
                </div>

                <div class="mb-2">
                    <label>Consumption</label>
                    <input type="text" id="modal_consumption"
                           class="form-control bg-light" readonly>
                </div>

                <div class="mb-3 d-flex justify-content-center">
                    <button
                        type="button"
                        class="btn border border-danger text-danger bg-danger-subtle w-50 mt-2 fw-bold"
                        id="btn_reset_readings">
                        <i class="bi bi-exclamation-triangle me-2"></i>
                        Reset Both Readings to 0
                    </button>
                </div>

                <div class="mb-2">
                    <label>Date & Time</label>
                    <input
                        type="date"
                        name="reading_datetime"
                        id="modal_reading_datetime"
                        class="form-control"
                        required
                    >
                </div>

                <div class="mb-2">
                    <label>Reason</label>
                    <textarea name="reason" class="form-control" required></textarea>
                </div>

            </div>

            <div class="modal-footer">
                <button class="btn btn-success">Save Adjustment</button>
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
            </div>

        </form>
    </div>
</div>

<div class="modal fade" id="createReadingModal" tabindex="-1">
    <div class="modal-dialog">
        <form method="POST" action="{{ route('admins.reading-adjustments.create-initial') }}" class="modal-content">
            @csrf

            <div class="modal-header">
                <h5 class="modal-title">Create Initial Reading</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>

            <div class="modal-body">
                <input type="hidden" name="account_no" id="create_account_no">

                <div class="mb-2">
                    <label>Account No</label>
                    <input type="text" id="create_account_display" class="form-control" disabled>
                </div>

                <div class="mb-2">
                    <label>Name</label>
                    <input type="text" id="create_name_display" class="form-control" disabled>
                </div>

                <div class="mb-2">
                    <label>Reading Date</label>
                    <input type="date" name="reading_date" class="form-control" value="{{ now()->format('Y-m-d') }}" required>
                </div>

                <div class="alert alert-info mb-0">
                    This will create a paid zero bill with previous, present, consumption, total, penalty, discount, amount, and amount after due set to 0.
                </div>
            </div>

            <div class="modal-footer">
                <button class="btn btn-success">Create Reading</button>
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
            </div>
        </form>
    </div>
</div>

<div class="modal fade" id="globalHistoryModal" tabindex="-1">
    <div class="modal-dialog modal-xl modal-dialog-scrollable">
        <div class="modal-content">

            <div class="modal-header">
                <h5 class="modal-title">All Reading Adjustments</h5>
                <div class="d-flex align-items-center gap-2 ms-auto">
                    <form id="deleteSelectedReadingAdjustmentsForm" method="POST" action="{{ route('admins.reading-adjustments.adjustment-history.delete-selected') }}">
                        @csrf
                        @method('DELETE')
                        <input type="hidden" name="reading_adjustments_open" value="1">
                        <input type="hidden" name="search" value="{{ request('search') }}">
                        <input type="hidden" name="month" value="{{ request('month', $month ?? '') }}">
                        <input type="hidden" name="reading_adjustment_search" value="{{ request('reading_adjustment_search') }}">
                        <input type="hidden" name="reading_adjustment_date" value="{{ request('reading_adjustment_date') }}">
                        <button type="button" id="toggleReadingAdjustmentsSelection" class="btn btn-outline-danger btn-sm" title="Select reading adjustments to delete" aria-label="Select reading adjustments to delete">
                            <i class="bx bx-trash" aria-hidden="true"></i>
                        </button>
                    </form>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
            </div>

            <div class="modal-body">
                <form method="GET" action="{{ route('admins.reading-adjustments.index') }}" class="row g-2 align-items-end mb-3">
                    <input type="hidden" name="reading_adjustments_open" value="1">
                    <input type="hidden" name="search" value="{{ request('search') }}">
                    <input type="hidden" name="month" value="{{ request('month', $month ?? '') }}">
                    <div class="col-md-7">
                        <label for="readingAdjustmentSearch" class="form-label">Account No. or Name</label>
                        <input id="readingAdjustmentSearch" type="search" name="reading_adjustment_search" value="{{ request('reading_adjustment_search') }}" class="form-control" placeholder="Search account or name">
                    </div>
                    <div class="col-md-3">
                        <label for="readingAdjustmentDate" class="form-label">Created Date</label>
                        <input id="readingAdjustmentDate" type="date" name="reading_adjustment_date" value="{{ request('reading_adjustment_date') }}" class="form-control">
                    </div>
                    <div class="col-12 d-flex gap-2">
                        <button type="submit" class="btn btn-primary btn-sm">Filter</button>
                        <a href="{{ route('admins.reading-adjustments.index', ['reading_adjustments_open' => 1, 'search' => request('search'), 'month' => request('month', $month ?? '')]) }}" class="btn btn-outline-secondary btn-sm">Clear filters</a>
                    </div>
                </form>
                <div id="readingAdjustmentsSelectAllToolbar" class="d-none mb-2">
                    <label for="selectAllReadingAdjustments" class="d-inline-flex align-items-center gap-2 small text-muted mb-0">
                        <input type="checkbox" class="form-check-input m-0" id="selectAllReadingAdjustments" aria-label="Select all reading adjustments on this page">
                        <span>Select all on this page</span>
                    </label>
                </div>

                <div class="table-responsive">
                    <table class="table table-bordered table-hover table-sm">

                        <thead class="table-light">
                            <tr>
                                <th class="reading-adjustment-selection-column d-none" style="width: 42px; min-width: 42px;"></th>
                                <th>Date</th>
                                <th>Account</th>
                                <th>Name</th>
                                <th>Reading Change</th>
                                <th>Consumption Change</th>
                                <th>Reason</th>
                            </tr>
                        </thead>

                        <tbody>
                            @forelse($allAdjustments as $a)
                                <tr>
                                    <td class="reading-adjustment-selection-column d-none text-center" style="width: 42px; min-width: 42px;"><input type="checkbox" class="form-check-input reading-adjustment-row-checkbox m-0" name="selected_ids[]" value="{{ $a->id }}" form="deleteSelectedReadingAdjustmentsForm" aria-label="Select reading adjustment for {{ $a->account_no }}"></td>
                                    <td>{{ $a->created_at }}</td>
                                    <td>{{ $a->account_no }}</td>
                                    <td>{{ $a->concessioner_name ?? '-' }}</td>

                                    <td>
                                        <span class="text-danger">
                                            {{ $a->old_present_reading }}
                                        </span>
                                        →
                                        <span class="text-success">
                                            {{ $a->new_present_reading }}
                                        </span>
                                    </td>

                                    <td>
                                        {{ $a->old_consumption }}
                                        →
                                        {{ $a->new_consumption }}
                                    </td>

                                    <td>{{ $a->reason }}</td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="7" class="text-center text-muted">
                                        No adjustment records
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>

                    </table>
                </div>

                <div class="d-flex justify-content-between align-items-center gap-3 flex-wrap">
                    <small class="text-muted">Showing {{ $allAdjustments->firstItem() ?? 0 }}–{{ $allAdjustments->lastItem() ?? 0 }} of {{ $allAdjustments->total() }} entries</small>
                    {{ $allAdjustments->appends(['reading_adjustments_open' => 1])->links() }}
                </div>

            </div>

        </div>
    </div>
</div>

<div class="modal fade" id="deletedReadingHistoryModal" tabindex="-1">
    <div class="modal-dialog modal-xl modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Deleted Reading History</h5>
                <div class="d-flex align-items-center gap-2 ms-auto">
                    <form id="deleteSelectedReadingHistoryForm" method="POST" action="{{ route('admins.reading-adjustments.deletion-history.delete-selected') }}">
                        @csrf
                        @method('DELETE')
                        <input type="hidden" name="reading_history_open" value="1">
                        <input type="hidden" name="search" value="{{ request('search') }}">
                        <input type="hidden" name="month" value="{{ request('month', $month ?? '') }}">
                        <input type="hidden" name="reading_history_search" value="{{ request('reading_history_search') }}">
                        <input type="hidden" name="reading_history_deleted_date" value="{{ request('reading_history_deleted_date') }}">
                        <button type="button" id="toggleReadingHistorySelection" class="btn btn-outline-danger btn-sm" title="Select reading history records to delete" aria-label="Select reading history records to delete">
                            <i class="bx bx-trash" aria-hidden="true"></i>
                        </button>
                    </form>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
            </div>
            <div class="modal-body">
                <form method="GET" action="{{ route('admins.reading-adjustments.index') }}" class="row g-2 align-items-end mb-3">
                    <input type="hidden" name="reading_history_open" value="1">
                    <input type="hidden" name="search" value="{{ request('search') }}">
                    <input type="hidden" name="month" value="{{ request('month', $month ?? '') }}">
                    <div class="col-md-8">
                        <label for="readingHistorySearch" class="form-label">Account No. or Name</label>
                        <input id="readingHistorySearch" type="search" name="reading_history_search" value="{{ request('reading_history_search') }}" class="form-control" placeholder="Search account or name">
                    </div>
                    <div class="col-md-3">
                        <label for="readingHistoryDeletedDate" class="form-label">Deletion Date</label>
                        <input id="readingHistoryDeletedDate" type="date" name="reading_history_deleted_date" value="{{ request('reading_history_deleted_date') }}" class="form-control">
                    </div>
                    <div class="col-12 d-flex gap-2">
                        <button type="submit" class="btn btn-primary btn-sm">Filter</button>
                        <a href="{{ route('admins.reading-adjustments.index', ['reading_history_open' => 1, 'search' => request('search'), 'month' => request('month', $month ?? '')]) }}" class="btn btn-outline-secondary btn-sm">Clear filters</a>
                    </div>
                </form>
                <div id="readingHistorySelectAllToolbar" class="d-none mb-2">
                    <label for="selectAllReadingHistory" class="d-inline-flex align-items-center gap-2 small text-muted mb-0">
                        <input type="checkbox" class="form-check-input m-0" id="selectAllReadingHistory" aria-label="Select all reading history on this page">
                        <span>Select all on this page</span>
                    </label>
                </div>
                <div class="table-responsive">
                    <table class="table table-bordered table-hover">
                        <thead class="table-light">
                            <tr>
                                <th class="reading-history-selection-column d-none" style="width: 42px; min-width: 42px;"></th>
                                <th>Date</th>
                                <th>Account No.</th>
                                <th>Name</th>
                                <th>Deletion Date</th>
                                <th>Reason</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($deletionHistories as $deleted)
                                <tr>
                                    <td class="reading-history-selection-column d-none text-center" style="width: 42px; min-width: 42px;"><input type="checkbox" class="form-check-input reading-history-row-checkbox m-0" name="selected_ids[]" value="{{ $deleted->id }}" form="deleteSelectedReadingHistoryForm" aria-label="Select reading deletion history for {{ $deleted->account_no }}"></td>
                                    <td>{{ $deleted->reading_date ?? '-' }}</td>
                                    <td>{{ $deleted->account_no }}</td>
                                    <td>{{ $deleted->name ?? '-' }}</td>
                                    <td>{{ $deleted->created_at }}</td>
                                    <td>{{ $deleted->reason }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="6" class="text-center text-muted">No deleted readings found.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                <div class="d-flex justify-content-between align-items-center gap-3 flex-wrap">
                    <small class="text-muted">Showing {{ $deletionHistories->firstItem() ?? 0 }}–{{ $deletionHistories->lastItem() ?? 0 }} of {{ $deletionHistories->total() }} entries</small>
                    {{ $deletionHistories->appends(['reading_history_open' => 1])->links() }}
                </div>
            </div>
        </div>
    </div>
</div>

{{-- SCRIPT --}}
<script>
const readingAdjustmentCheckboxes = Array.from(document.querySelectorAll('.reading-adjustment-row-checkbox'));
const deleteSelectedReadingAdjustmentsForm = document.getElementById('deleteSelectedReadingAdjustmentsForm');
const selectAllReadingAdjustments = document.getElementById('selectAllReadingAdjustments');
const toggleReadingAdjustmentsSelection = document.getElementById('toggleReadingAdjustmentsSelection');
const readingAdjustmentSelectionColumns = document.querySelectorAll('.reading-adjustment-selection-column');
const readingAdjustmentsSelectAllToolbar = document.getElementById('readingAdjustmentsSelectAllToolbar');
let readingAdjustmentsSelectionMode = false;

function updateReadingAdjustmentsSelection() {
    const selectedCount = readingAdjustmentCheckboxes.filter(function (checkbox) { return checkbox.checked; }).length;
    selectAllReadingAdjustments.checked = readingAdjustmentCheckboxes.length > 0 && selectedCount === readingAdjustmentCheckboxes.length;
    selectAllReadingAdjustments.indeterminate = selectedCount > 0 && selectedCount < readingAdjustmentCheckboxes.length;
    toggleReadingAdjustmentsSelection.title = selectedCount > 0
        ? 'Click again to delete selected reading adjustments'
        : (readingAdjustmentsSelectionMode ? 'Cancel reading adjustment selection' : 'Select reading adjustments to delete');
}

toggleReadingAdjustmentsSelection.addEventListener('click', function () {
    const selectedCount = readingAdjustmentCheckboxes.filter(function (checkbox) { return checkbox.checked; }).length;

    if (!readingAdjustmentsSelectionMode) {
        readingAdjustmentsSelectionMode = true;
        readingAdjustmentsSelectAllToolbar.classList.remove('d-none');
        readingAdjustmentSelectionColumns.forEach(function (column) { column.classList.remove('d-none'); });
        updateReadingAdjustmentsSelection();
        return;
    }

    if (selectedCount > 0) {
        deleteSelectedReadingAdjustmentsForm.requestSubmit();
        return;
    }

    readingAdjustmentsSelectionMode = false;
    readingAdjustmentsSelectAllToolbar.classList.add('d-none');
    readingAdjustmentCheckboxes.forEach(function (checkbox) { checkbox.checked = false; });
    readingAdjustmentSelectionColumns.forEach(function (column) { column.classList.add('d-none'); });
    selectAllReadingAdjustments.checked = false;
    selectAllReadingAdjustments.indeterminate = false;
    updateReadingAdjustmentsSelection();
});

selectAllReadingAdjustments.addEventListener('change', function () {
    readingAdjustmentCheckboxes.forEach(function (checkbox) { checkbox.checked = this.checked; }, this);
    updateReadingAdjustmentsSelection();
});

readingAdjustmentCheckboxes.forEach(function (checkbox) {
    checkbox.addEventListener('change', updateReadingAdjustmentsSelection);
});

deleteSelectedReadingAdjustmentsForm.addEventListener('submit', function (event) {
    event.preventDefault();
    const form = this;
    const selectedCount = readingAdjustmentCheckboxes.filter(function (checkbox) { return checkbox.checked; }).length;

    Swal.fire({
        title: 'Delete selected reading adjustments?',
        text: 'Permanently delete ' + selectedCount + ' selected adjustment record(s)? The readings themselves will not be deleted.',
        icon: 'warning',
        showCancelButton: true,
        confirmButtonText: 'Delete selected',
        confirmButtonColor: '#dc3545',
    }).then(function (result) {
        if (result.isConfirmed) HTMLFormElement.prototype.submit.call(form);
    });
});

@if(request()->boolean('reading_adjustments_open'))
const openReadingAdjustmentsModal = function () {
    new bootstrap.Modal(document.getElementById('globalHistoryModal')).show();
};
if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', openReadingAdjustmentsModal, { once: true });
} else {
    openReadingAdjustmentsModal();
}
@endif

const readingHistoryCheckboxes = Array.from(document.querySelectorAll('.reading-history-row-checkbox'));
const deleteSelectedReadingHistoryForm = document.getElementById('deleteSelectedReadingHistoryForm');
const selectAllReadingHistory = document.getElementById('selectAllReadingHistory');
const toggleReadingHistorySelection = document.getElementById('toggleReadingHistorySelection');
const readingHistorySelectionColumns = document.querySelectorAll('.reading-history-selection-column');
const readingHistorySelectAllToolbar = document.getElementById('readingHistorySelectAllToolbar');
let readingHistorySelectionMode = false;

function updateReadingHistorySelection() {
    const selectedCount = readingHistoryCheckboxes.filter(function (checkbox) { return checkbox.checked; }).length;
    selectAllReadingHistory.checked = readingHistoryCheckboxes.length > 0 && selectedCount === readingHistoryCheckboxes.length;
    selectAllReadingHistory.indeterminate = selectedCount > 0 && selectedCount < readingHistoryCheckboxes.length;
    toggleReadingHistorySelection.title = selectedCount > 0
        ? 'Click again to delete selected reading history records'
        : (readingHistorySelectionMode ? 'Cancel reading history selection' : 'Select reading history records to delete');
}

toggleReadingHistorySelection.addEventListener('click', function () {
    const selectedCount = readingHistoryCheckboxes.filter(function (checkbox) { return checkbox.checked; }).length;

    if (!readingHistorySelectionMode) {
        readingHistorySelectionMode = true;
        readingHistorySelectAllToolbar.classList.remove('d-none');
        readingHistorySelectionColumns.forEach(function (column) { column.classList.remove('d-none'); });
        updateReadingHistorySelection();
        return;
    }

    if (selectedCount > 0) {
        deleteSelectedReadingHistoryForm.requestSubmit();
        return;
    }

    readingHistorySelectionMode = false;
    readingHistorySelectAllToolbar.classList.add('d-none');
    readingHistoryCheckboxes.forEach(function (checkbox) { checkbox.checked = false; });
    readingHistorySelectionColumns.forEach(function (column) { column.classList.add('d-none'); });
    selectAllReadingHistory.checked = false;
    selectAllReadingHistory.indeterminate = false;
    updateReadingHistorySelection();
});

selectAllReadingHistory.addEventListener('change', function () {
    readingHistoryCheckboxes.forEach(function (checkbox) { checkbox.checked = this.checked; }, this);
    updateReadingHistorySelection();
});

readingHistoryCheckboxes.forEach(function (checkbox) {
    checkbox.addEventListener('change', updateReadingHistorySelection);
});

deleteSelectedReadingHistoryForm.addEventListener('submit', function (event) {
    event.preventDefault();
    const form = this;
    const selectedCount = readingHistoryCheckboxes.filter(function (checkbox) { return checkbox.checked; }).length;

    Swal.fire({
        title: 'Delete selected reading history?',
        text: 'Permanently delete ' + selectedCount + ' selected record(s)? This cannot be undone.',
        icon: 'warning',
        showCancelButton: true,
        confirmButtonText: 'Delete selected',
        confirmButtonColor: '#dc3545',
    }).then(function (result) {
        if (result.isConfirmed) HTMLFormElement.prototype.submit.call(form);
    });
});

@if(request()->boolean('reading_history_open'))
const openReadingHistoryModal = function () {
    new bootstrap.Modal(document.getElementById('deletedReadingHistoryModal')).show();
};
if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', openReadingHistoryModal, { once: true });
} else {
    openReadingHistoryModal();
}
@endif

document.addEventListener('click', function(e) {
    if (e.target.classList.contains('open-create-reading-modal')) {
        let btn = e.target;

        document.getElementById('create_account_no').value = btn.dataset.account;
        document.getElementById('create_account_display').value = btn.dataset.account;
        document.getElementById('create_name_display').value = btn.dataset.name;

        let modal = new bootstrap.Modal(document.getElementById('createReadingModal'));
        modal.show();
    }

    if (e.target.classList.contains('open-adjust-modal')) {

        let btn = e.target;

        let id = btn.dataset.id;
        let account = btn.dataset.account;
        let previous = parseFloat(btn.dataset.previous);
        let present = btn.dataset.present;

        document.getElementById('modal_account').value = account;
        document.getElementById('modal_previous').value = previous;
        document.getElementById('modal_current').value = present;

        document.getElementById('modal_present').value = '';
        document.getElementById('modal_new_previous').value = '';
        document.getElementById('modal_consumption').value = '';
        document.getElementById('check_edit_previous').checked = false;
        document.getElementById('edit_previous_section').style.display = 'none';
        document.getElementById('modal_reading_datetime').value = btn.dataset.createdAt || '';

        document.getElementById('adjustForm').action = btn.dataset.action;

        let modal = new bootstrap.Modal(document.getElementById('adjustModal'));
        modal.show();

        // Calculate consumption based on current settings
        const updateConsumption = () => {
            let newPresent = parseFloat(document.getElementById('modal_present').value) || 0;
            let newPrevious = parseFloat(document.getElementById('modal_new_previous').value);
            let usePrevious = newPrevious !== null && !isNaN(newPrevious) ? newPrevious : previous;

            let consumption = newPresent - usePrevious;

            document.getElementById('modal_consumption').value =
                consumption >= 0 ? consumption : 0;
        };

        document.getElementById('modal_present').oninput = updateConsumption;
        document.getElementById('modal_new_previous').oninput = updateConsumption;

        // Toggle previous reading edit field
        document.getElementById('check_edit_previous').onchange = function() {
            document.getElementById('edit_previous_section').style.display =
                this.checked ? 'block' : 'none';
            if (!this.checked) {
                document.getElementById('modal_new_previous').value = '';
            }
            updateConsumption();
        };

        // Reset both readings to 0
        document.getElementById('btn_reset_readings').onclick = function() {
            document.getElementById('modal_present').value = '0';
            document.getElementById('modal_new_previous').value = '0';
            document.getElementById('check_edit_previous').checked = true;
            document.getElementById('edit_previous_section').style.display = 'block';
            updateConsumption();
        };
    }
});

document.querySelectorAll('.delete-reading-form').forEach(function (form) {
    form.addEventListener('submit', function (event) {
        event.preventDefault();

        Swal.fire({
            title: 'Delete reading?',
            text: 'This will also delete the related bill and breakdown records.',
            icon: 'warning',
            input: 'textarea',
            inputPlaceholder: 'Enter deletion reason',
            inputValidator: value => !value || !value.trim() ? 'A reason is required.' : undefined,
            showCancelButton: true,
            confirmButtonText: 'Delete',
            confirmButtonColor: '#dc3545',
        }).then(function (result) {
            if (result.isConfirmed) {
                form.querySelector('input[name="reason"]').value = result.value.trim();
                form.submit();
            }
        });
    });
});

document.addEventListener('click', function(e) {

    if (e.target.classList.contains('open-history-modal')) {

        let id = e.target.dataset.id;
        let rows = adjustmentsData[id] || [];

        let tbody = document.getElementById('historyBody');
        tbody.innerHTML = '';

        if (!rows.length) {
            tbody.innerHTML = `
                <tr>
                    <td colspan="4" class="text-center text-muted">
                        No adjustment history
                    </td>
                </tr>
            `;
        } else {
            rows.forEach(r => {
                tbody.innerHTML += `
                    <tr>
                        <td>${r.created_at}</td>
                        <td>
                            <span class="text-danger">${r.old_present_reading}</span>
                            →
                            <span class="text-success">${r.new_present_reading}</span>
                        </td>
                        <td>
                            ${r.old_consumption} → ${r.new_consumption}
                        </td>
                        <td>${r.reason}</td>
                    </tr>
                `;
            });
        }

        let modal = new bootstrap.Modal(document.getElementById('historyModal'));
        modal.show();
    }

});
</script>

@endsection
