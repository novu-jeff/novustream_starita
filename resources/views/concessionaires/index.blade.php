@extends('layouts.app')

@section('content')
    <main class="main">
        <div class="responsive-wrapper">
            <div class="main-header d-flex justify-content-between">
                <div class="d-flex align-items-start gap-3">
                    <div class="report-title-icon"><i class="bx bx-group" aria-hidden="true"></i></div>
                    <div><h1 class="report-page-title mb-1">Concessionaires List</h1><p class="report-page-subtitle mb-0">Search and manage concessionaire accounts and service details.</p></div>
                </div>
                <div class="d-flex align-items-center gap-3">
                    <div class="dropdown">
                        <a href="{{ route('import') }}" class="btn btn-outline-primary px-5 py-3 text-uppercase">
                            Import
                        </a>
                    </div>
                    <a href="{{ route('concessionaires.create') }}" class="btn btn-primary px-5 py-3 text-uppercase">
                        Add New
                    </a>
                </div>
            </div>
            <div class="inner-content mt-5 pb-5">
                <div class="row mb-4">
                    <div class="col-12 col-md-2 mb-3">
                        <label class="mb-1">Show Entries</label>
                        <select name="entries" id="entries" class="form-select text-uppercase dropdown-toggle">
                            @foreach([10, 25, 50, 100, 200, 250, 350, 400, 450, 500] as $entry)
                                <option value="{{ $entry }}" {{ $entries == $entry ? 'selected' : '' }}>
                                    {{ $entry }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-12 col-md-3 mb-3">
                        <label class="mb-1">Zone</label>
                        <select name="zone_no" id="zone_no" class="form-select text-uppercase dropdown-toggle">
                            <option value="all">All</option>
                            @foreach($zones as $code => $area)
                                <option value="{{ $code }}" {{ $code == $zone ? 'selected' : '' }}>
                                    {{ $code }} - {{ $area }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-12 col-md-3 mb-3">
                        <label class="mb-1">List Filter</label>
                        <select name="list_filter" id="list_filter" class="form-select text-uppercase dropdown-toggle">
                            <option value="all" {{ $listFilter === 'all' ? 'selected' : '' }}>All</option>
                            <option value="seniors" {{ $listFilter === 'seniors' ? 'selected' : '' }}>Seniors</option>
                            <option value="inactive" {{ $listFilter === 'inactive' ? 'selected' : '' }}>Inactive</option>
                            <option value="sequence" {{ $listFilter === 'sequence' ? 'selected' : '' }}>Sequence</option>
                        </select>
                    </div>
                    <div class="col-12 col-md-4 mb-3">
                        <label class="mb-1">Search</label>
                        <div class="position-relative">
                            <input
                                type="text"
                                name="search"
                                id="search"
                                class="form-control pe-5"
                                value="{{ $toSearch }}"
                                placeholder=""
                            >

                            @if(!empty($toSearch))
                                <button
                                    type="button"
                                    id="clear-search"
                                    class="btn position-absolute top-50 end-0 translate-middle-y me-2 p-0 text-muted"
                                    style="border: none; background: none; font-size: 1.2rem;"
                                    aria-label="Clear search"
                                >
                                    &times;
                                </button>
                            @endif
                        </div>
                    </div>
                    <div class="col-12 d-flex justify-content-end mb-3">
                        <button type="button" id="apply-filters" class="btn btn-primary">
                            <i class="bx bx-filter-alt" aria-hidden="true"></i> Apply Filters
                        </button>
                    </div>
                </div>
                <div class="table-responsive mt-4">
                <table class="table table-hover app-data-table w-100 mb-0">
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Sequence No.</th>
                            <th>Full Name</th>
                            <th>Account No.</th>
                            <th>Address</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($data as $user)
                            <tr>
                                <td>{{ $user->id }}</td>
                                <td>{{ optional($user->accounts->first())->sequence_no }}</td>
                                <td>{{ $user->name }}</td>
                                <td>{{ $user->accounts->pluck('account_no')->implode(', ') }}</td>
                                <td>{{ $user->accounts->pluck('address')->implode(', ') }}</td>
                                <td>
                                    <div class="d-flex align-items-center gap-2">
                                        <a href="{{ route('concessionaires.ledger', $user->id) }}"
                                        class="btn btn-success text-uppercase fw-bold">
                                            <i class="bx bx-book"></i>
                                        </a>
                                        <a href="{{ route('concessionaires.edit', ['concessionaire' => $user->id]) }}"
                                        class="btn btn-primary text-uppercase fw-bold">
                                            <i class="bx bx-edit"></i>
                                        </a>

                                        <button type="button"
                                            class="btn btn-danger btn-delete"
                                            data-id="{{ $user->id }}">
                                            <i class="bx bx-trash"></i>
                                        </button>

                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="12" class="text-center">No records found.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
                </div>
                <div class="w-100 mt-4">
                    {{ $data->links() }}
                </div>
            </div>
        </div>
    </main>
@endsection

@section('script')
<script>
    $(function () {
        function updateUrl() {
            const params = new URLSearchParams(window.location.search);

            ['search', 'entries', 'zone_no', 'list_filter'].forEach(id => {
                const val = $('#' + id).val();
                const key = id === 'zone_no' ? 'zone' : id;

                val ? params.set(key, val) : params.delete(key);
            });

            params.delete('page');
            window.location.href = window.location.pathname + '?' + params.toString();
        }

        $('#apply-filters').on('click', updateUrl);
        $('#search').on('keydown', function (event) {
            if (event.key === 'Enter') {
                event.preventDefault();
                updateUrl();
            }
        });

        $('#clear-search').on('click', function () {
            $('#search').val('');
            $('#search').trigger('focus');
        });

        $(document).on('click', '.btn-delete', function() {
            const id = $(this).data('id');
            const token = '{{csrf_token()}}';
            const url = '{{route("concessionaires.destroy", ["concessionaire" => "__ID__"])}}'.replace('__ID__', id);
            remove(null, url, token)
        });
    });
</script>
@endsection
