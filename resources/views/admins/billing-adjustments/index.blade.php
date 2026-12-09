@extends('layouts.app')

@section('content')
<div class="container">

    <div class="d-flex flex-column flex-sm-row align-items-sm-center justify-content-between gap-2 mb-5 mt-5">
        <div class="d-flex align-items-start gap-3">
            <div class="report-title-icon"><i class="bx bx-edit-alt" aria-hidden="true"></i></div>
            <div>
                <h1 class=" mb-1 report-page-title text-uppercase">Billing Adjustments</h1>
                <p class="report-page-subtitle mb-0">Review and update bill records, or view adjustment history.</p>
            </div>
        </div>
        <div class="d-flex flex-column flex-sm-row gap-2 mb-3 mb-sm-0">
            <button class="btn btn-dark" data-bs-toggle="modal" data-bs-target="#billHistoryModal">
                View Adjustment History
            </button>
            <button class="btn btn-outline-danger" data-bs-toggle="modal" data-bs-target="#deletedBillHistoryModal">
                Deleted Bill History
            </button>
        </div>
    </div>

    @if(session('success'))
        <div class="alert alert-success shadow-sm">{{ session('success') }}</div>
    @endif

    @if($errors->any())
        <div class="alert alert-danger shadow-sm">
            <ul class="mb-0">
                @foreach($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    @if(empty($penaltyBreakdown))
        <div class="alert alert-warning shadow-sm">No penalty breakdown yet.</div>
    @endif

    <div class="card">
        <div class="table-responsive">
            <form method="GET" id="filterForm" class="card p-3 mb-3">
                <div class="row g-3">

                    <div class="col-md-4">
                        <label>Search</label>
                        <input type="text" name="search" value="{{ request('search') }}"
                            class="form-control"
                            placeholder="Account No / Name / Reference No">
                    </div>

                    <div class="col-md-3">
                        <label>Month</label>
                        <input type="month" name="month"
                            id="monthFilter"
                            value="{{ request('month', $month ?? '') }}"
                            class="form-control">
                    </div>

                    <div class="col-md-5 d-flex align-items-end gap-2 mt-3 mt-md-0">
                        <button class="btn btn-primary">Search</button>
                        <a href="{{ route('admins.billing-adjustments.index') }}" class="btn btn-secondary">Reset</a>
                    </div>

                </div>
            </form>
            <table class="table table-bordered">

                <thead>
                    <tr>
                        <th>#</th>
                        <th>Account</th>
                        <th>Name</th>
                        <th>Reference Number</th>
                        <th>Amount</th>
                        <th>Total</th>
                        <th>Status</th>
                        <th>Action</th>
                    </tr>
                </thead>

                <tbody>
                    @foreach($bills as $bill)
                        <tr>
                            <td>{{ $loop->iteration }}</td>
                            <td>{{ $bill->account_no }}</td>
                            <td>{{ $bill->concessioner_name ?? '-' }}</td>
                            <td>{{ $bill->reference_no }}</td>
                            <td>{{ $bill->amount }}</td>
                            <td>{{ $bill->total }}</td>
                            <td>
                                @if($bill->isPaid)
                                    <span class="badge bg-success">Paid</span>
                                @else
                                    <span class="badge bg-secondary">Unpaid</span>
                                @endif
                            </td>
                            <td>
                                <div class="d-flex gap-2">
                                    <button
                                        class="btn btn-sm btn-primary open-bill-modal"
                                        data-action="{{ route('admins.billing-adjustments.update', $bill->id) }}"
                                    data-bill-from="{{ $bill->bill_period_from }}"
                                    data-bill-to="{{ $bill->bill_period_to }}"
                                    data-prev="{{ $bill->previous_unpaid }}"
                                    data-basic-charge="{{ number_format(($bill->total ?? 0) - ($bill->previous_unpaid ?? 0), 2, '.', '') }}"
                                    data-total="{{ $bill->total }}"
                                    data-discount="{{ $bill->discount }}"
                                    data-penalty="{{ $bill->penalty }}"
                                    data-amount="{{ $bill->amount }}"
                                    data-after-due="{{ $bill->amount_after_due }}"
                                    data-amount-paid="{{ $bill->amount_paid }}"
                                    data-change="{{ $bill->change }}"
                                    data-partial="{{ $bill->partial_payment }}"
                                    data-advances="{{ $bill->advances }}"
                                    data-date-paid="{{ $bill->date_paid }}"
                                    data-created-at="{{ $bill->created_at ? \Carbon\Carbon::parse($bill->created_at)->format('Y-m-d') : '' }}"
                                    data-due="{{ $bill->due_date }}"
                                    data-is-paid="{{ $bill->isPaid ? 1 : 0 }}"
                                    data-is-partial="{{ $bill->isPartial ? 1 : 0 }}"
                                    data-change-adv="{{ $bill->isChangeForAdvancePayment ? 1 : 0 }}"
                                    >
                                        Edit
                                    </button>
                                    <form method="POST" class="delete-bill-form" action="{{ route('admins.billing-adjustments.destroy', $bill->id) }}">
                                        @csrf
                                        @method('DELETE')
                                        <input type="hidden" name="reason">
                                        <button type="submit" class="btn btn-sm btn-danger">Delete</button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>

            </table>
        </div>
    </div>

    {{ $bills->links() }}

</div>

<div class="modal fade" id="billModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <form method="POST" id="billForm" class="modal-content">
            @csrf
            @method('PUT')

            <div class="modal-header">
                <h5>Edit Bill</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>

            <div class="modal-body">

                <div class="mb-3">
                    <div class="row gx-2">
                        <div class="col-md-6 mb-2">
                            <label>Bill From</label>
                            <input type="text" name="bill_period_from" id="f_bill_from" class="form-control">
                        </div>

                        <div class="col-md-6 mb-2">
                            <label>Bill To</label>
                            <input type="text" name="bill_period_to" id="f_bill_to" class="form-control">
                        </div>
                    </div>
                </div>

                <div class="border rounded p-3 mb-3 bg-white shadow-sm">
                    <div class="row gx-2 mb-3">
                        <div class="col-6">
                            <label class="form-label">Previous Unpaid</label>
                            <input type="number" step="0.01" name="previous_unpaid" id="f_prev" class="form-control">
                        </div>

                        <div class="col-6">
                            <label class="form-label">Basic Charge</label>
                            <input type="number" step="0.01" name="basic_charge" id="f_basic_charge" class="form-control">
                        </div>
                    </div>

                    <div class="row gx-2 mb-3">
                        <div class="col-6">
                            <label class="form-label">Total</label>
                            <input type="number" step="0.01" name="total" id="f_total" class="form-control" readonly>
                        </div>

                        <div class="col-6">
                            <label class="form-label">Penalty</label>
                            <input type="number" step="0.01" name="penalty" id="f_penalty" class="form-control">
                            <small id="penalty-breakdown-notice" class="text-danger {{ empty($penaltyBreakdown) ? '' : 'd-none' }}">No penalty breakdown yet.</small>
                        </div>
                    </div>

                    <div class="row gx-2">
                        <div class="col-6 mb-2">
                            <label class="form-label">Amount</label>
                            <input type="number" step="0.01" name="amount" id="f_amount" class="form-control">
                        </div>

                        <div class="col-6 mb-2">
                            <label class="form-label">Amount After Due</label>
                            <input type="number" step="0.01" name="amount_after_due" id="f_after_due" class="form-control">
                        </div>
                    </div>
                </div>

                <div class="row gx-2">
                    <div class="col-md-4 mb-2">
                        <label>Bill Date</label>
                        <input type="date" name="created_at" id="f_created_at" class="form-control" required>
                    </div>

                    <div class="col-md-4 mb-2">
                        <label>Discount</label>
                        <input type="number" step="0.01" name="discount" id="f_discount" class="form-control">
                    </div>

                    <div class="col-md-4 mb-2">
                        <label>Amount Paid</label>
                        <input type="number" step="0.01" name="amount_paid" id="f_paid" class="form-control">
                    </div>

                    <div class="col-md-4 mb-2">
                        <label>Change</label>
                        <input type="number" step="0.01" name="change" id="f_change" class="form-control">
                    </div>

                    <div class="col-md-4 mb-2">
                        <label>Partial Payment</label>
                        <input type="number" step="0.01" name="partial_payment" id="f_partial" class="form-control">
                    </div>

                    <div class="col-md-4 mb-2">
                        <label>Advances</label>
                        <input type="number" step="0.01" name="advances" id="f_advances" class="form-control">
                    </div>

                    <div class="col-md-4 mb-2">
                        <label>Date Paid</label>
                        <input type="date" name="date_paid" id="f_date_paid" class="form-control">
                    </div>

                    <div class="col-md-4 mb-2">
                        <label>Due Date</label>
                        <input type="date" name="due_date" id="f_due" class="form-control">
                    </div>

                    <div class="col-md-4 mb-2">
                        <label>Is Paid</label>
                        <select name="isPaid" id="f_paid_status" class="form-control" required>
                            <option value="0" selected>No</option>
                            <option value="1">Yes</option>
                        </select>
                    </div>

                    <div class="col-md-4 mb-2">
                        <label>Is Partial</label>
                        <select name="isPartial" id="f_is_partial" class="form-control">
                            <option value="0" selected>No</option>
                            <option value="1">Yes</option>
                        </select>
                    </div>

                    <div class="col-md-4 mb-2">
                        <label>Change for Advance</label>
                        <select name="isChangeForAdvancePayment" id="f_change_adv" class="form-control">
                            <option value="0" selected>No</option>
                            <option value="1">Yes</option>
                        </select>
                        <small id="change-advance-reminder" class="text-muted d-none">Change stays with the customer unless you mark it as an advance.</small>
                    </div>

                    <div class="col-md-12">
                        <label>Reason</label>
                        <textarea name="reason" class="form-control" required></textarea>
                    </div>
                </div>

            </div>

            <div class="modal-footer">
                <button type="submit" class="btn btn-success">Save</button>
            </div>

        </form>
    </div>
</div>

<div class="modal fade" id="billHistoryModal" tabindex="-1">
    <div class="modal-dialog modal-xl modal-dialog-scrollable">
        <div class="modal-content">

            <div class="modal-header">
                <h5 class="modal-title">Bill Adjustment History</h5>
                <div class="d-flex align-items-center gap-2 ms-auto">
                    <form id="deleteSelectedBillAdjustmentsForm" method="POST" action="{{ route('admins.billing-adjustments.adjustment-history.delete-selected') }}">
                        @csrf
                        @method('DELETE')
                        <input type="hidden" name="bill_adjustments_open" value="1">
                        <input type="hidden" name="search" value="{{ request('search') }}">
                        <input type="hidden" name="month" value="{{ request('month', $month ?? '') }}">
                        <input type="hidden" name="bill_adjustment_search" value="{{ request('bill_adjustment_search') }}">
                        <input type="hidden" name="bill_adjustment_date" value="{{ request('bill_adjustment_date') }}">
                        <button type="button" id="toggleBillAdjustmentsSelection" class="btn btn-outline-danger btn-sm" title="Select bill adjustments to delete" aria-label="Select bill adjustments to delete">
                            <i class="bx bx-trash" aria-hidden="true"></i>
                        </button>
                    </form>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
            </div>

            <div class="modal-body">
                <form method="GET" action="{{ route('admins.billing-adjustments.index') }}" class="row g-2 align-items-end mb-3">
                    <input type="hidden" name="bill_adjustments_open" value="1">
                    <input type="hidden" name="search" value="{{ request('search') }}">
                    <input type="hidden" name="month" value="{{ request('month', $month ?? '') }}">
                    <div class="col-md-7">
                        <label for="billAdjustmentSearch" class="form-label">Account No. or Name</label>
                        <input id="billAdjustmentSearch" type="search" name="bill_adjustment_search" value="{{ request('bill_adjustment_search') }}" class="form-control" placeholder="Search account or name">
                    </div>
                    <div class="col-md-3">
                        <label for="billAdjustmentDate" class="form-label">Created Date</label>
                        <input id="billAdjustmentDate" type="date" name="bill_adjustment_date" value="{{ request('bill_adjustment_date') }}" class="form-control">
                    </div>
                    <div class="col-12 d-flex gap-2">
                        <button type="submit" class="btn btn-primary btn-sm">Filter</button>
                        <a href="{{ route('admins.billing-adjustments.index', ['bill_adjustments_open' => 1, 'search' => request('search'), 'month' => request('month', $month ?? '')]) }}" class="btn btn-outline-secondary btn-sm">Clear filters</a>
                    </div>
                </form>
                <div id="billAdjustmentsSelectAllToolbar" class="d-none mb-2">
                    <label for="selectAllBillAdjustments" class="d-inline-flex align-items-center gap-2 small text-muted mb-0">
                        <input type="checkbox" class="form-check-input m-0" id="selectAllBillAdjustments" aria-label="Select all bill adjustments on this page">
                        <span>Select all on this page</span>
                    </label>
                </div>

                <div class="table-responsive">
                    <table class="table table-bordered table-hover table-sm">

                        <thead class="table-light">

                        </thead>

                        <tbody>
                        @forelse($billAdjustments as $a)

                            @php
                                $old = json_decode($a->old_data, true) ?? [];
                                $new = json_decode($a->new_data, true) ?? [];

                                // get all keys
                                $keys = array_unique(array_merge(array_keys($old), array_keys($new)));
                            @endphp

                            <tr class="table-secondary adjustment-header" style="cursor: pointer;" data-adjustment-id="{{ $a->id }}">
                                <td class="bill-adjustment-selection-column d-none text-center" style="width: 42px; min-width: 42px;">
                                    <input type="checkbox" class="form-check-input bill-adjustment-row-checkbox m-0" name="selected_ids[]" value="{{ $a->id }}" form="deleteSelectedBillAdjustmentsForm" aria-label="Select bill adjustment for {{ $a->account_no }}">
                                </td>
                                <td colspan="7">
                                    <span class="toggle-icon">▼</span>
                                    <strong>{{ $a->created_at }}</strong> |
                                    {{ $a->account_no }} |
                                    {{ $a->concessioner_name ?? '-' }} |
                                    Ref: {{ $a->reference_no }}
                                    <br>
                                    <small class="text-muted">Reason: {{ $a->reason }}</small>
                                </td>
                            </tr>

                            @foreach($keys as $key)

                                @php
                                    $oldVal = $old[$key] ?? null;
                                    $newVal = $new[$key] ?? null;
                                @endphp

                                @if($oldVal != $newVal)
                                    <tr class="adjustment-detail" data-adjustment-id="{{ $a->id }}" style="display: none;">
                                        <td class="bill-adjustment-selection-column d-none"></td>
                                        <td></td>
                                        <td colspan="2"><strong>{{ $key }}</strong></td>

                                        <td class="text-danger">
                                            {{ is_array($oldVal) ? json_encode($oldVal) : $oldVal }}
                                        </td>

                                        <td class="text-success">
                                            {{ is_array($newVal) ? json_encode($newVal) : $newVal }}
                                        </td>

                                        <td colspan="2"></td>
                                    </tr>
                                @endif

                            @endforeach

                        @empty
                            <tr>
                                <td colspan="8" class="text-center text-muted">
                                    No adjustment history found
                                </td>
                            </tr>
                        @endforelse
                        </tbody>

                    </table>
                </div>

                <div class="d-flex justify-content-between align-items-center gap-3 flex-wrap">
                    <small class="text-muted">Showing {{ $billAdjustments->firstItem() ?? 0 }}–{{ $billAdjustments->lastItem() ?? 0 }} of {{ $billAdjustments->total() }} entries</small>
                    {{ $billAdjustments->appends(['bill_adjustments_open' => 1])->links() }}
                </div>

            </div>

        </div>
    </div>
</div>

<div class="modal fade" id="deletedBillHistoryModal" tabindex="-1">
    <div class="modal-dialog modal-xl modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Deleted Bill History</h5>
                <div class="d-flex align-items-center gap-2 ms-auto">
                    <form id="deleteSelectedBillHistoryForm" method="POST" action="{{ route('admins.billing-adjustments.deletion-history.delete-selected') }}">
                        @csrf
                        @method('DELETE')
                        <input type="hidden" name="bill_history_open" value="1">
                        <input type="hidden" name="search" value="{{ request('search') }}">
                        <input type="hidden" name="month" value="{{ request('month', $month ?? '') }}">
                        <input type="hidden" name="bill_history_search" value="{{ request('bill_history_search') }}">
                        <input type="hidden" name="bill_history_deleted_date" value="{{ request('bill_history_deleted_date') }}">
                        <button type="button" id="toggleBillHistorySelection" class="btn btn-outline-danger btn-sm" title="Select bill history records to delete" aria-label="Select bill history records to delete">
                            <i class="bx bx-trash" aria-hidden="true"></i>
                        </button>
                    </form>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
            </div>
            <div class="modal-body">
                <form method="GET" action="{{ route('admins.billing-adjustments.index') }}" class="row g-2 align-items-end mb-3">
                    <input type="hidden" name="bill_history_open" value="1">
                    <input type="hidden" name="search" value="{{ request('search') }}">
                    <input type="hidden" name="month" value="{{ request('month', $month ?? '') }}">
                    <div class="col-md-8">
                        <label for="billHistorySearch" class="form-label">Account No. or Name</label>
                        <input id="billHistorySearch" type="search" name="bill_history_search" value="{{ request('bill_history_search') }}" class="form-control" placeholder="Search account or name">
                    </div>
                    <div class="col-md-3">
                        <label for="billHistoryDeletedDate" class="form-label">Deletion Date</label>
                        <input id="billHistoryDeletedDate" type="date" name="bill_history_deleted_date" value="{{ request('bill_history_deleted_date') }}" class="form-control">
                    </div>
                    <div class="col-12 d-flex gap-2">
                        <button type="submit" class="btn btn-primary btn-sm">Filter</button>
                        <a href="{{ route('admins.billing-adjustments.index', ['bill_history_open' => 1, 'search' => request('search'), 'month' => request('month', $month ?? '')]) }}" class="btn btn-outline-secondary btn-sm">Clear filters</a>
                    </div>
                </form>
                <div id="billHistorySelectAllToolbar" class="d-none mb-2">
                    <label for="selectAllBillHistory" class="d-inline-flex align-items-center gap-2 small text-muted mb-0">
                        <input type="checkbox" class="form-check-input m-0" id="selectAllBillHistory" aria-label="Select all bill history on this page">
                        <span>Select all on this page</span>
                    </label>
                </div>
                <div class="table-responsive">
                    <table class="table table-bordered table-hover">
                        <thead class="table-light">
                            <tr>
                                <th class="bill-history-selection-column d-none" style="width: 42px; min-width: 42px;"></th>
                                <th>Date</th>
                                <th>Reference No.</th>
                                <th>Account No.</th>
                                <th>Name</th>
                                <th>Deletion Date</th>
                                <th>Reason</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($deletionHistories as $deleted)
                                <tr>
                                    <td class="bill-history-selection-column d-none text-center" style="width: 42px; min-width: 42px;"><input type="checkbox" class="form-check-input bill-history-row-checkbox m-0" name="selected_ids[]" value="{{ $deleted->id }}" form="deleteSelectedBillHistoryForm" aria-label="Select bill deletion history for {{ $deleted->account_no ?? 'unknown account' }}"></td>
                                    <td>{{ $deleted->bill_date ?? '-' }}</td>
                                    <td>{{ $deleted->reference_no }}</td>
                                    <td>{{ $deleted->account_no ?? '-' }}</td>
                                    <td>{{ $deleted->name ?? '-' }}</td>
                                    <td>{{ $deleted->created_at }}</td>
                                    <td>{{ $deleted->reason }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="7" class="text-center text-muted">No deleted bills found.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                <div class="d-flex justify-content-between align-items-center gap-3 flex-wrap">
                    <small class="text-muted">Showing {{ $deletionHistories->firstItem() ?? 0 }}–{{ $deletionHistories->lastItem() ?? 0 }} of {{ $deletionHistories->total() }} entries</small>
                    {{ $deletionHistories->appends(['bill_history_open' => 1])->links() }}
                </div>
            </div>
        </div>
    </div>
</div>

<script>
const billAdjustmentCheckboxes = Array.from(document.querySelectorAll('.bill-adjustment-row-checkbox'));
const deleteSelectedBillAdjustmentsForm = document.getElementById('deleteSelectedBillAdjustmentsForm');
const selectAllBillAdjustments = document.getElementById('selectAllBillAdjustments');
const toggleBillAdjustmentsSelection = document.getElementById('toggleBillAdjustmentsSelection');
const billAdjustmentSelectionColumns = document.querySelectorAll('.bill-adjustment-selection-column');
const billAdjustmentsSelectAllToolbar = document.getElementById('billAdjustmentsSelectAllToolbar');
let billAdjustmentsSelectionMode = false;

function updateBillAdjustmentsSelection() {
    const selectedCount = billAdjustmentCheckboxes.filter(function (checkbox) { return checkbox.checked; }).length;
    selectAllBillAdjustments.checked = billAdjustmentCheckboxes.length > 0 && selectedCount === billAdjustmentCheckboxes.length;
    selectAllBillAdjustments.indeterminate = selectedCount > 0 && selectedCount < billAdjustmentCheckboxes.length;
    toggleBillAdjustmentsSelection.title = selectedCount > 0
        ? 'Click again to delete selected bill adjustments'
        : (billAdjustmentsSelectionMode ? 'Cancel bill adjustment selection' : 'Select bill adjustments to delete');
}

toggleBillAdjustmentsSelection.addEventListener('click', function () {
    const selectedCount = billAdjustmentCheckboxes.filter(function (checkbox) { return checkbox.checked; }).length;

    if (!billAdjustmentsSelectionMode) {
        billAdjustmentsSelectionMode = true;
        billAdjustmentsSelectAllToolbar.classList.remove('d-none');
        billAdjustmentSelectionColumns.forEach(function (column) { column.classList.remove('d-none'); });
        updateBillAdjustmentsSelection();
        return;
    }

    if (selectedCount > 0) {
        deleteSelectedBillAdjustmentsForm.requestSubmit();
        return;
    }

    billAdjustmentsSelectionMode = false;
    billAdjustmentsSelectAllToolbar.classList.add('d-none');
    billAdjustmentCheckboxes.forEach(function (checkbox) { checkbox.checked = false; });
    billAdjustmentSelectionColumns.forEach(function (column) { column.classList.add('d-none'); });
    selectAllBillAdjustments.checked = false;
    selectAllBillAdjustments.indeterminate = false;
    updateBillAdjustmentsSelection();
});

selectAllBillAdjustments.addEventListener('change', function () {
    billAdjustmentCheckboxes.forEach(function (checkbox) { checkbox.checked = this.checked; }, this);
    updateBillAdjustmentsSelection();
});

billAdjustmentCheckboxes.forEach(function (checkbox) {
    checkbox.addEventListener('change', updateBillAdjustmentsSelection);
});

deleteSelectedBillAdjustmentsForm.addEventListener('submit', function (event) {
    event.preventDefault();
    const form = this;
    const selectedCount = billAdjustmentCheckboxes.filter(function (checkbox) { return checkbox.checked; }).length;

    Swal.fire({
        title: 'Delete selected bill adjustments?',
        text: 'Permanently delete ' + selectedCount + ' selected adjustment record(s)? The bills themselves will not be deleted.',
        icon: 'warning',
        showCancelButton: true,
        confirmButtonText: 'Delete selected',
        confirmButtonColor: '#dc3545',
    }).then(function (result) {
        if (result.isConfirmed) HTMLFormElement.prototype.submit.call(form);
    });
});

@if(request()->boolean('bill_adjustments_open'))
const openBillAdjustmentsModal = function () {
    new bootstrap.Modal(document.getElementById('billHistoryModal')).show();
};
if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', openBillAdjustmentsModal, { once: true });
} else {
    openBillAdjustmentsModal();
}
@endif

const billHistoryCheckboxes = Array.from(document.querySelectorAll('.bill-history-row-checkbox'));
const deleteSelectedBillHistoryForm = document.getElementById('deleteSelectedBillHistoryForm');
const selectAllBillHistory = document.getElementById('selectAllBillHistory');
const toggleBillHistorySelection = document.getElementById('toggleBillHistorySelection');
const billHistorySelectionColumns = document.querySelectorAll('.bill-history-selection-column');
const billHistorySelectAllToolbar = document.getElementById('billHistorySelectAllToolbar');
let billHistorySelectionMode = false;

function updateBillHistorySelection() {
    const selectedCount = billHistoryCheckboxes.filter(function (checkbox) { return checkbox.checked; }).length;
    selectAllBillHistory.checked = billHistoryCheckboxes.length > 0 && selectedCount === billHistoryCheckboxes.length;
    selectAllBillHistory.indeterminate = selectedCount > 0 && selectedCount < billHistoryCheckboxes.length;
    toggleBillHistorySelection.title = selectedCount > 0
        ? 'Click again to delete selected bill history records'
        : (billHistorySelectionMode ? 'Cancel bill history selection' : 'Select bill history records to delete');
}

toggleBillHistorySelection.addEventListener('click', function () {
    const selectedCount = billHistoryCheckboxes.filter(function (checkbox) { return checkbox.checked; }).length;

    if (!billHistorySelectionMode) {
        billHistorySelectionMode = true;
        billHistorySelectAllToolbar.classList.remove('d-none');
        billHistorySelectionColumns.forEach(function (column) { column.classList.remove('d-none'); });
        updateBillHistorySelection();
        return;
    }

    if (selectedCount > 0) {
        deleteSelectedBillHistoryForm.requestSubmit();
        return;
    }

    billHistorySelectionMode = false;
    billHistorySelectAllToolbar.classList.add('d-none');
    billHistoryCheckboxes.forEach(function (checkbox) { checkbox.checked = false; });
    billHistorySelectionColumns.forEach(function (column) { column.classList.add('d-none'); });
    selectAllBillHistory.checked = false;
    selectAllBillHistory.indeterminate = false;
    updateBillHistorySelection();
});

selectAllBillHistory.addEventListener('change', function () {
    billHistoryCheckboxes.forEach(function (checkbox) { checkbox.checked = this.checked; }, this);
    updateBillHistorySelection();
});

billHistoryCheckboxes.forEach(function (checkbox) {
    checkbox.addEventListener('change', updateBillHistorySelection);
});

deleteSelectedBillHistoryForm.addEventListener('submit', function (event) {
    event.preventDefault();
    const form = this;
    const selectedCount = billHistoryCheckboxes.filter(function (checkbox) { return checkbox.checked; }).length;

    Swal.fire({
        title: 'Delete selected bill history?',
        text: 'Permanently delete ' + selectedCount + ' selected record(s)? This cannot be undone.',
        icon: 'warning',
        showCancelButton: true,
        confirmButtonText: 'Delete selected',
        confirmButtonColor: '#dc3545',
    }).then(function (result) {
        if (result.isConfirmed) HTMLFormElement.prototype.submit.call(form);
    });
});

@if(request()->boolean('bill_history_open'))
const openBillHistoryModal = function () {
    new bootstrap.Modal(document.getElementById('deletedBillHistoryModal')).show();
};
if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', openBillHistoryModal, { once: true });
} else {
    openBillHistoryModal();
}
@endif

const round2 = (value) => Number.isFinite(value) ? Math.round(value * 100) / 100 : 0;
const formatMoney = (value) => round2(value).toFixed(2);
const penaltyBreakdown = @json($penaltyBreakdown);

let manualPenalty = false;
let manualAmount = false;
let manualAfterDue = false;

const refreshBillingCalculations = () => {
    const prev = parseFloat(document.getElementById('f_prev').value) || 0;
    const basicCharge = parseFloat(document.getElementById('f_basic_charge').value) || 0;
    const discount = parseFloat(document.getElementById('f_discount').value) || 0;
    const total = round2(prev + basicCharge);

    document.getElementById('f_total').value = formatMoney(total);

    if (!manualPenalty) {
        const penaltyNotice = document.getElementById('penalty-breakdown-notice');

        if (!penaltyBreakdown || penaltyBreakdown.amount === null || penaltyBreakdown.amount === undefined) {
            if (penaltyNotice) {
                penaltyNotice.classList.remove('d-none');
                penaltyNotice.textContent = 'No penalty breakdown yet.';
            }
        } else {
            if (penaltyNotice) {
                penaltyNotice.classList.add('d-none');
            }

            const rate = Number(penaltyBreakdown.amount) || 0;
            const penalty = String(penaltyBreakdown.amount_type).toLowerCase() === 'fixed'
                ? round2(Math.max(0, rate))
                : round2(Math.max(0, basicCharge) * rate);

            document.getElementById('f_penalty').value = formatMoney(penalty);
        }
    }

    const penalty = parseFloat(document.getElementById('f_penalty').value) || 0;

    if (!manualAmount) {
        const amount = round2(
            total + penalty - discount
        );

        document.getElementById('f_amount').value =
            formatMoney(amount);
    }

    if (!manualAfterDue) {
        const amount = parseFloat(document.getElementById('f_amount').value) || 0;

        document.getElementById('f_after_due').value = formatMoney(amount);
    }

    syncPaymentStatus();
};

const moneyEquals = (left, right) => Math.abs(left - right) < 0.01;

const syncPaymentStatus = () => {
    const form = document.getElementById('billForm');
    if (form) {
        delete form.dataset.advanceConfirmed;
    }

    const basicCharge = parseFloat(document.getElementById('f_basic_charge').value) || 0;
    const amount = parseFloat(document.getElementById('f_amount').value) || 0;
    const paidRaw = document.getElementById('f_paid').value;
    const partialRaw = document.getElementById('f_partial').value;
    const dueValue = document.getElementById('f_due').value;
    const paid = parseFloat(paidRaw);
    const partial = parseFloat(partialRaw);
    const hasPaid = paidRaw !== '' && Number.isFinite(paid);
    const hasPartial = partialRaw !== '' && Number.isFinite(partial) && partial > 0;

    let pastDue = false;
    if (dueValue) {
        const due = new Date(dueValue + 'T00:00:00');
        const today = new Date();
        today.setHours(0, 0, 0, 0);
        pastDue = today > due;
    }

    const collectible = pastDue ? amount : basicCharge;
    let change = 0;
    let isPaid = false;

    if (hasPaid && paid > 0) {
        if (paid > collectible + 0.009) {
            change = round2(paid - collectible);
            isPaid = true;
        } else if (moneyEquals(paid, amount) || moneyEquals(paid, basicCharge) || moneyEquals(paid, collectible)) {
            isPaid = true;
        }
    }

    document.getElementById('f_paid_status').value = isPaid ? '1' : '0';
    document.getElementById('f_change').value = hasPaid ? formatMoney(change) : '';

    const belowPayable = hasPartial && (partial + 0.009 < amount || partial + 0.009 < basicCharge);
    document.getElementById('f_is_partial').value = (!isPaid && belowPayable) ? '1' : '0';

    const reminder = document.getElementById('change-advance-reminder');
    if (reminder) {
        reminder.classList.toggle('d-none', change <= 0);
    }

    if (change <= 0) {
        document.getElementById('f_change_adv').value = '0';
    }
};

document.addEventListener('input', function(e) {

    if (['f_prev', 'f_basic_charge', 'f_discount'].includes(e.target.id)) {
        refreshBillingCalculations();
    }

    if (['f_paid', 'f_partial', 'f_due', 'f_amount', 'f_basic_charge'].includes(e.target.id)) {
        syncPaymentStatus();
    }

    if (e.target.id === 'f_penalty') {
        manualPenalty = true;

        if (!manualAmount) {
            const prev = parseFloat(document.getElementById('f_prev').value) || 0;
            const basicCharge = parseFloat(document.getElementById('f_basic_charge').value) || 0;
            const penalty = parseFloat(e.target.value) || 0;
            const total = round2(prev + basicCharge);
            const amount = round2(total + penalty);

            document.getElementById('f_total').value = formatMoney(total);
            document.getElementById('f_amount').value = formatMoney(amount);

            if (!manualAfterDue) {
                document.getElementById('f_after_due').value = formatMoney(amount);
            }
        }
    }

    if (e.target.id === 'f_amount') {
        manualAmount = true;

        if (!manualAfterDue) {
            document.getElementById('f_after_due').value =
                formatMoney(parseFloat(e.target.value) || 0);
        }
    }

    if (e.target.id === 'f_after_due') {
        manualAfterDue = true;
    }
});


document.addEventListener('click', function(e) {
    const header = e.target.closest('.adjustment-header');
    if (header) {
        const adjustmentId = header.dataset.adjustmentId;
        const details = document.querySelectorAll('.adjustment-detail[data-adjustment-id="' + adjustmentId + '"]');
        const isHidden = details.length === 0 || details[0].style.display === 'none';

        details.forEach(function (detail) {
            detail.style.display = isHidden ? 'table-row' : 'none';
        });

        const icon = header.querySelector('.toggle-icon');
        if (icon) {
            icon.textContent = isHidden ? '▲' : '▼';
        }
        return;
    }

    if (e.target.classList.contains('open-bill-modal')) {
        let b = e.target.dataset;

        manualPenalty = false;
        manualAmount = false;
        manualAfterDue = false;

        document.getElementById('f_bill_from').value = b.billFrom || '';
        document.getElementById('f_bill_to').value = b.billTo || '';
        document.getElementById('f_prev').value = b.prev || 0;
        document.getElementById('f_basic_charge').value = b.basicCharge || 0;

        document.getElementById('f_total').value = b.total || 0;
        document.getElementById('f_discount').value = b.discount || 0;

        document.getElementById('f_penalty').value = b.penalty || 0;
        document.getElementById('f_amount').value = b.amount || 0;
        document.getElementById('f_after_due').value = b.afterDue || 0;

        document.getElementById('f_paid').value = b.amountPaid || '';
        document.getElementById('f_change').value = b.change || '';
        document.getElementById('f_partial').value = b.partial || '';
        document.getElementById('f_advances').value = b.advances || 0;
        document.getElementById('f_date_paid').value = b.datePaid || '';
        document.getElementById('f_created_at').value = b.createdAt || '';

        document.getElementById('f_due').value = b.due ? new Date(b.due).toISOString().split('T')[0] : '';

        document.getElementById('f_paid_status').value = String(b.isPaid) === '1' ? '1' : '0';
        document.getElementById('f_is_partial').value = '0';
        document.getElementById('f_change_adv').value = String(b.changeAdv) === '1' ? '1' : '0';
        syncPaymentStatus();
        if (String(b.changeAdv) === '1' && (parseFloat(document.getElementById('f_change').value) || 0) > 0) {
            document.getElementById('f_change_adv').value = '1';
        }

        document.getElementById('billForm').action = b.action;

        new bootstrap.Modal(
            document.getElementById('billModal')
        ).show();
    }
});

document.getElementById('billForm').addEventListener('submit', function (event) {
    const form = this;
    if (form.dataset.advanceConfirmed === '1') {
        return;
    }

    syncPaymentStatus();
    form.dataset.advanceConfirmed = '1';

    const change = parseFloat(document.getElementById('f_change').value) || 0;
    if (change <= 0) {
        return;
    }

    event.preventDefault();
    delete form.dataset.advanceConfirmed;

    Swal.fire({
        title: 'Is the change for advance payment?',
        text: 'Change is ₱' + change.toFixed(2) + '. Choose Yes only if it should be saved as an advance. Choose No if the change is given to the customer.',
        icon: 'question',
        showCancelButton: true,
        confirmButtonText: 'Yes, save as advance',
        cancelButtonText: 'No, give change to customer',
        reverseButtons: true,
    }).then(function (result) {
        if (result.isDismissed && result.dismiss !== Swal.DismissReason.cancel) {
            return;
        }

        document.getElementById('f_change_adv').value = result.isConfirmed ? '1' : '0';
        form.dataset.advanceConfirmed = '1';
        form.submit();
    });
});

document.addEventListener('change', function (e) {
    if (e.target.id === 'f_due') {
        syncPaymentStatus();
    }
});

document.querySelectorAll('.delete-bill-form').forEach(function (form) {
    form.addEventListener('submit', function (event) {
        event.preventDefault();

        Swal.fire({
            title: 'Delete bill?',
            text: 'This will delete the bill and its related breakdown records.',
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

</script>

@endsection
