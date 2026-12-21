@extends('layouts.app')

@section('content')
    <main class="main">
      <div class="container-fluid my-4">
        <div id="zones-container" class="row row-cols-3 row-cols-md-4 row-cols-lg-auto g-3 justify-content-center">
            @foreach($zones as $zone)
                <div class="col">
                    <div class="card h-100 shadow-sm text-center border border-primary-subtle">
                        <div class="card-body d-flex flex-column justify-content-center py-3 px-2">
                            <div class="fw-bold text-primary fs-6">
                                {{ $zone->read_count ?? 0 }} / {{ $zone->total_accounts }}
                            </div>
                            <div class="text-uppercase text-muted mt-1 small">
                                {{ $zone->zone }} - {{ $zone->area }}
                            </div>
                        </div>
                    </div>
                </div>
            @endforeach
        </div>

        <div class="responsive-wrapper">
            <div class="main-header d-flex justify-content-between">
                <h1>All Meter Readings</h1>
            </div>
            <div class="inner-content mt-5 pb-5 mb-5">
                <div class="row align-items-end gy-2 gx-3 mb-4">
                    <div class="col-md-1">
                        <label class="form-label mb-1">Show Entries</label>
                        <select name="entries" id="entries" class="form-select text-uppercase">
                            @foreach([10, 25, 50, 100, 200, 250, 350, 400, 450, 500] as $entry)
                                <option value="{{ $entry }}" {{ $entries == $entry ? 'selected' : '' }}>
                                    {{ $entry }}
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <div class="col-md-2">
                        <label class="form-label mb-1">Zone</label>
                        <select name="zone_no" id="zone_no" class="form-select text-uppercase">
                            <option value="all" {{ $zone === 'all' ? 'selected' : '' }}>All Zones</option>
                            @foreach($zones as $targetedZone)
                                <option value="{{ $targetedZone->zone }}" {{ $zone === $targetedZone->zone ? 'selected' : '' }}>
                                    {{ $targetedZone->zone }} - {{ $targetedZone->area ?? '' }}
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <div class="col-md-3">
                        <label class="form-label mb-1">Reading Month</label>
                        <input type="month" name="month" id="date" class="form-control" value="{{$date}}">
                    </div>

                   <div class="col-md-4">
                        <label class="form-label mb-1">Search
                            <span class="text-muted ms-1">[name | account no]</span>
                        </label>

                        <div class="position-relative">
                            <input
                                type="text"
                                name="search"
                                id="search"
                                class="form-control pe-5"
                                value="{{ $toSearch }}"
                                placeholder="Search..."
                            >

                            <button
                                type="button"
                                id="clear-search"
                                class="btn position-absolute top-50 end-0 translate-middle-y me-2 p-0 text-muted d-none"
                                style="border: none; background: none; font-size: 1.2rem;"
                                aria-label="Clear search"
                            >&times;</button>
                        </div>
                    </div>
                    <div class="col-md-2">
                        <button type="button" id="apply-reading-filters" class="btn btn-primary">
                            <i class="bx bx-filter-alt" aria-hidden="true"></i> Apply Filters
                        </button>
                    </div>
                </div>
                <div class="table-responsive mt-4">
                <table class="w-100 table table-hover app-data-table mb-0">
                    <thead>
                        <tr>
                            <th>Reference No</th>
                            <th>Account No</th>
                            <th>Name</th>
                            <th>Previous Reading</th>
                            <th>Present Reading</th>
                            <th>Consumption</th>
                            <th>Reading Date</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($data as $index => $row)
                             <tr>
                                <td>{{ optional($row->bill)->reference_no ?? 'N/A' }}</td>
                                <td>{{ $row->account_no }}</td>
                                <td>{{ $row->concessionaire->user->name ?? 'N/A' }}</td>
                                <td>{{ $row->previous_reading }}</td>
                                <td>{{ $row->present_reading }}</td>
                                <td>{{ $row->consumption }} m³</td>
                                <td>{{ \Carbon\Carbon::parse(optional($row->bill)->bill_period_to)->format('F d, Y') }}</td>
                                <td>
                                    <div class="d-flex align-items-center gap-2">
                                        <a href="{{ optional($row->bill) ? route('reading.show', optional($row->bill)->reference_no) : '#' }}"
                                        class="btn btn-primary text-white text-uppercase fw-bold"
                                        id="show-btn" data-id="{{ $row->id }}"
                                        {{ optional($row->bill) ? '' : 'disabled' }}>
                                            <i class="bx bx-receipt"></i>
                                        </a>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="12" class="text-center text-muted">No records found.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
                </div>
                <div id="pagination-wrapper" class="d-flex w-100 mt-4 justify-content-between align-items-center">
                    <div id="pagination-info" class="text-muted"></div>
                    <div id="pagination-links"></div>
                </div>
            </div>
        </div>
    </main>
@endsection

@section('script')
    <script>
$(function () {

    /* ------------------------------
       Toggle clear button visibility
    ------------------------------ */
    function toggleClearButton() {
        if ($('#search').val().trim() !== '') {
            $('#clear-search').removeClass('d-none');
        } else {
            $('#clear-search').addClass('d-none');
        }
    }

    /* ------------------------------
       AJAX filter updater
    ------------------------------ */
    function updateFilters(page = 1) {
        let searchValue = appliedFilters.search;
        if (searchValue === '') searchValue = null; // normalize empty strings

        const data = {
            search: searchValue,
            entries: appliedFilters.entries,
            zone: appliedFilters.zone,
            date: appliedFilters.date,
            page
        };

        $.ajax({
            url: "{{ route('reading.report') }}",
            type: "GET",
            data,
            success: function(res) {
                renderTable(res.data, res.pagination);
                window.latestZones = res.zones;
                renderZones(window.latestZones, parseInt($('#entries').val()), 1);
            },
            error: function(err) {
                console.log(err);
                alert('Failed to fetch readings.');
            }
        });
    }

    /* ------------------------------
       Render Table
    ------------------------------ */
    function renderTable(rows, pagination) {
        const tbody = $('table tbody');
        tbody.empty();

        if (!rows.length) {
            tbody.append('<tr><td colspan="12" class="text-center text-muted">No records found.</td></tr>');
        } else {
            rows.forEach(row => {
                const referenceNo = row.bill?.reference_no ?? null;
                const readingDate = row.bill?.bill_period_to ?? row.created_at;
                const formattedReadingDate = readingDate
                    ? new Date(`${String(readingDate).slice(0, 10)}T00:00:00`).toLocaleDateString('en-US', { month:'long', day:'numeric', year:'numeric' })
                    : 'N/A';
                const link = referenceNo
                    ? `{{ route('reading.show', ':reference_no') }}`.replace(':reference_no', referenceNo)
                    : '#';
                const disabled = referenceNo ? '' : 'disabled';

                tbody.append(`
                    <tr>
                        <td>${referenceNo ?? 'N/A'}</td>
                        <td>${row.account_no}</td>
                        <td>${row.concessionaire?.user?.name ?? 'N/A'}</td>
                        <td>${row.previous_reading}</td>
                        <td>${row.present_reading}</td>
                        <td>${row.consumption} m³</td>
                        <td>${formattedReadingDate}</td>
                        <td>
                            <div class="d-flex align-items-center gap-2">
                                <a href="${link}"
                                   class="btn btn-primary text-white text-uppercase fw-bold"
                                   id="show-btn"
                                   data-id="${row.id}"
                                   ${disabled}>
                                    <i class="bx bx-receipt"></i>
                                </a>
                            </div>
                        </td>
                    </tr>
                `);
            });
        }
        renderPagination(pagination);
    }

    /* ------------------------------
       Render Zones
    ------------------------------ */
    function renderZones(zones) {
        const container = $('#zones-container');
        container.empty();

        zones.forEach(zone => {
            container.append(`
                <div class="col">
                    <div class="card h-100 shadow-sm text-center border border-primary-subtle">
                        <div class="card-body d-flex flex-column justify-content-center py-3 px-2">
                            <div class="fw-bold text-primary fs-6">
                                ${zone.read_count ?? 0} / ${zone.total_accounts}
                            </div>
                            <div class="text-uppercase text-muted mt-1 small">
                                ${zone.zone} - ${zone.area ?? ''}
                            </div>
                        </div>
                    </div>
                </div>
            `);
        });
    }

    /* ------------------------------
       Render Pagination
    ------------------------------ */
    function renderPagination(pagination) {
        const wrapper = $('#pagination-wrapper');
        wrapper.empty();

        if (!pagination || pagination.last_page <= 1) return;

        const totalPages = pagination.last_page;
        const currentPage = pagination.current_page;
        const perPage = pagination.per_page;
        const total = pagination.total;

        const start = (currentPage - 1) * perPage + 1;
        const end = Math.min(start + perPage - 1, total);
        wrapper.append(`<div class="mb-2 text-center text-muted">Showing ${start} to ${end} of ${total} results</div>`);

        let html = '<nav><ul class="pagination justify-content-center">';

        // Previous button
        html += `
            <li class="page-item ${currentPage === 1 ? 'disabled' : ''}">
                <a href="#" class="page-link" data-page="${currentPage - 1}">&lsaquo;</a>
            </li>`;

        const delta = 4;
        const range = [];
        const rangeWithDots = [];
        let l;

        // Build page range
        for (let i = 1; i <= totalPages; i++) {
            if (
                i === 1 ||
                i === 2 ||
                i === totalPages ||
                (i >= currentPage - delta && i <= currentPage + delta)
            ) {
                range.push(i);
            }
        }

        // Add missing parts
        for (let i of range) {
            if (l) {
                if (i - l === 2) {
                    rangeWithDots.push(l + 1);
                } else if (i - l !== 1) {
                    rangeWithDots.push('...');
                }
            }
            rangeWithDots.push(i);
            l = i;
        }

        rangeWithDots.forEach(i => {
            if (i === '...') {
                html += `<li class="page-item disabled"><span class="page-link">...</span></li>`;
            } else {
                html += `<li class="page-item ${i === currentPage ? 'active' : ''}">
                            <a href="#" class="page-link" data-page="${i}">${i}</a>
                        </li>`;
            }
        });

        html += `
            <li class="page-item ${currentPage === totalPages ? 'disabled' : ''}">
                <a href="#" class="page-link" data-page="${currentPage + 1}">&rsaquo;</a>
            </li>
        `;

        html += '</ul></nav>';
        wrapper.append(html);
    }

    /* ------------------------------
       Event Listeners
    ------------------------------ */

    let appliedFilters = {
        search: $('#search').val().trim(),
        entries: $('#entries').val(),
        zone: $('#zone_no').val(),
        date: $('#date').val()
    };

    $('#search').on('input', function() {
        toggleClearButton();
    });

    $('#clear-search').on('click', function() {
        $('#search').val('');
        toggleClearButton();
        $('#search').trigger('focus');
    });

    function applyFilters() {
        appliedFilters = {
            search: $('#search').val().trim(),
            entries: $('#entries').val(),
            zone: $('#zone_no').val(),
            date: $('#date').val()
        };
        updateFilters(1);
    }

    $('#apply-reading-filters').on('click', applyFilters);
    $('#search').on('keydown', function(event) {
        if (event.key === 'Enter') {
            event.preventDefault();
            applyFilters();
        }
    });

    // Pagination click
    $(document).on('click', '#pagination-wrapper .page-link', function(e) {
        e.preventDefault();
        const page = $(this).data('page');
        if (page > 0) updateFilters(page);
    });

    // Initial load
    toggleClearButton();
    updateFilters();
});
</script>
@endsection
