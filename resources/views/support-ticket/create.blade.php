@extends('layouts.app')

@section('content')
    @php
        $isAdminTicketPage = Auth::guard('admins')->check();
        $isClientTicketPage = request()->routeIs('client.support-ticket.*');
        $prefix = $isAdminTicketPage ? 'admin' : 'client';
        $ticketOpenCount = $isAdminTicketPage
            ? \App\Models\SupportTicket::where('status', 'open')->count()
            : \App\Models\SupportTicket::where('status', 'open')->where('user_id', Auth::id())->count();
    @endphp
    <main class="main-conce {{ $isClientTicketPage ? 'portal-dashboard' : '' }} ticket-page">
        @if($isClientTicketPage)
            @include('account-overview.partials.portal-scene')
        @endif
        <div class="responsive-wrapper-conce">
            @if($isClientTicketPage)
                @include('account-overview.partials.portal-navigation')
            @endif
            <div class="main-header d-flex justify-content-between">
                <div class="d-flex align-items-start gap-3">
                    <div class="report-title-icon"><i class="bx bx-support" aria-hidden="true"></i></div>
                    <div>
                        <h1 class="report-page-title mb-1">{{ $isAdminTicketPage ? 'Support Tickets' : 'Submit Ticket' }}</h1>
                        <p class="report-page-subtitle mb-0">{{ $isAdminTicketPage ? 'Review open concerns and send a response.' : 'Tell our support team about an issue or request.' }}</p>
                    </div>
                </div>
            </div>
            <div class="inner-content mt-4 pb-5">
                <div class="ticket-bento {{ $isAdminTicketPage ? 'is-admin' : '' }}">
                    @if(!$isAdminTicketPage)
                        <section class="ticket-card ticket-form-card">
                            <div class="ticket-card-head">
                                <small>New concern</small>
                                <h2>Describe what happened</h2>
                            </div>
                            <form action="{{ route($prefix.'.support-ticket.store') }}" method="POST">
                                @csrf
                                @method('POST')
                                <div class="mb-3">
                                    <label for="category" class="form-label">Category <span class="text-danger">*</span></label>
                                    <select name="category" id="category" class="form-select @error('category') is-invalid @enderror">
                                        <option value="">Select a category</option>
                                        @foreach ($categories->groupBy('category') as $categoryName => $categoryGroup)
                                            <optgroup label="{{ $categoryName }}">
                                                @foreach ($categoryGroup as $category)
                                                    <option value="{{ $category->id }}" {{ old('category') == $category->id ? 'selected' : '' }}>
                                                        {{ $category->name }}
                                                    </option>
                                                @endforeach
                                            </optgroup>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="mb-3">
                                    <label for="message" class="form-label">Tell us exactly your concerns <span class="text-danger">*</span></label>
                                    <textarea name="message" id="message" rows="6" class="form-control" placeholder="Include the account number, location, and what you need help with.">{{ old('message') }}</textarea>
                                </div>
                                <div class="ticket-form-actions">
                                    <button class="btn btn-primary px-4 py-2 fw-bold">Submit ticket</button>
                                </div>
                            </form>
                        </section>
                    @endif
                    <aside class="ticket-card ticket-summary-card">
                        <small>{{ $isAdminTicketPage ? 'Queue' : 'Your tickets' }}</small>
                        <strong>{{ $ticketOpenCount }}</strong>
                        <span>Open {{ \Illuminate\Support\Str::plural('ticket', $ticketOpenCount) }}</span>
                        <p>{{ $isAdminTicketPage ? 'Open tickets stay in this count until a response closes them.' : 'You can keep up to 3 open tickets at a time. Closed tickets stay in the list below.' }}</p>
                    </aside>
                </div>

                <section class="ticket-card ticket-list-card">
                    <div class="ticket-card-head">
                        <small>{{ $isAdminTicketPage ? 'All submitted tickets' : 'Submitted tickets' }}</small>
                        <h2>{{ $isAdminTicketPage ? 'Ticket list' : 'Your ticket history' }}</h2>
                    </div>
                    <div class="table-responsive">
                        <table class="table table-hover app-data-table w-100" id="myTable">
                            <thead>
                                <tr>
                                    <th>Ticket No</th>
                                    <th>Concessionnaire</th>
                                    <th>Status</th>
                                    <th>Date Submitted</th>
                                    <th>Action</th>
                                </tr>
                            </thead>
                            <tbody>
                            </tbody>
                        </table>
                    </div>
                </section>
            </div>
        </div>
    </main>
    <style>
        .ticket-page .ticket-bento { display: grid; grid-template-columns: minmax(0, 1.6fr) minmax(220px, .7fr); gap: 14px; margin-bottom: 14px; }
        .ticket-page .ticket-bento.is-admin { grid-template-columns: minmax(220px, 280px); }
        .ticket-page .ticket-card { padding: 20px; border: 1px solid #e6eef3; border-radius: 18px; background: rgba(255,255,255,.94); box-shadow: 0 10px 28px rgba(36,74,96,.06); }
        .ticket-page .ticket-card-head { margin-bottom: 16px; }
        .ticket-page .ticket-card-head small,
        .ticket-page .ticket-summary-card small { color: #32667e; font-size: 11px; font-weight: 800; letter-spacing: .06em; text-transform: uppercase; }
        .ticket-page .ticket-card-head h2 { margin: 4px 0 0; color: #173643; font: 700 20px 'Plus Jakarta Sans', sans-serif; }
        .ticket-page .ticket-summary-card { display: flex; flex-direction: column; justify-content: center; gap: 6px; background: linear-gradient(165deg, #ffffff 0%, #e8f4f8 100%); }
        .ticket-page .ticket-summary-card strong { color: #173643; font: 800 42px/1 'Plus Jakarta Sans', sans-serif; }
        .ticket-page .ticket-summary-card span { color: #234b5b; font-weight: 700; }
        .ticket-page .ticket-summary-card p { margin: 8px 0 0; color: #5d7380; font-size: 13px; line-height: 1.5; }
        .ticket-page .form-label { color: #415563; font-size: 13px; font-weight: 700; }
        .ticket-page .form-control,
        .ticket-page .form-select { min-height: 46px; border-color: #d5e6ee; border-radius: 10px; }
        .ticket-page textarea.form-control { min-height: 140px; }
        .ticket-page .form-control:focus,
        .ticket-page .form-select:focus { border-color: #32667e; box-shadow: 0 0 0 3px rgba(50,102,126,.14); }
        .ticket-page .ticket-form-actions { display: flex; justify-content: flex-end; }
        .ticket-page .ticket-form-actions .btn-primary { background: #3771c1; border-color: #3771c1; }
        .ticket-page .ticket-list-card .alert { display: inline-flex; align-items: center; justify-content: center; min-width: 74px; margin: 0; padding: 4px 10px; border: 0; border-radius: 999px; font-size: 11px; }
        .ticket-page .ticket-list-card .btn { min-height: 34px; padding: .35rem .8rem; border-radius: 8px; font-size: 12px; }
        @media (max-width: 860px) {
            .ticket-page .ticket-bento,
            .ticket-page .ticket-bento.is-admin { grid-template-columns: 1fr; }
        }
    </style>
@endsection

@section('script')
<script>

    $(function() {

        @if (session('alert'))
            setTimeout(() => {
                let alertData = @json(session('alert'));

                alert(alertData.status, alertData.message);
            }, 100);
        @endif

        const url = '{{ route(Route::currentRouteName()) }}';
        const prefix = @json(Auth::guard('admins')->check() ? 'admin' : 'concessionaire');

        let table = $('table').DataTable({
            processing: true,
            serverSide: true,
            ajax: url,
            columns: [
                { data: 'ticket_no', name: 'ticket_no' },
                { data: 'concessionnaire_name', name: 'concessionnaire_name' }, // New column
                { data: 'status', name: 'status' },
                { data: 'created_at', name: 'created_at'},
                { data: 'actions', name: 'actions', orderable: false, searchable: false }
            ],
            responsive: true,
            order: [[0, 'asc']],
            scrollX: true
        });

        $(document).on('click', '.btn-delete', function() {
            const id = $(this).data('id');
            const token = '{{ csrf_token() }}';

            const url = `/${prefix}/support/ticket/submit/${id}`;

            remove(table, url, token);
        });

        $(document).on('click', '.btn-view', function() {
            const id = $(this).data('id');

            const url = `/${prefix}/support/ticket/submit/${id}`;

            show(url)
                .then(function(response) {
                    if (response.status === 'success') {
                        view(response.data);
                    }
                })
                .catch(function(error) {
                    Swal.fire({
                        title: 'Error Occurred',
                        text: error.message || 'An unknown error occurred.',
                        icon: 'error',
                    });
                });
        });


        function show(url) {
            return new Promise(function(resolve, reject) {
                $.ajax({
                    url: url,
                    type: 'GET',
                    dataType: 'json',
                    success: function(response) {
                        resolve(response);
                    },
                    error: function(xhr) {
                        reject(xhr);
                    }
                });
            });
        }

        function view(data) {
            let div = `
                <div class="modal fade" id="viewInfo" tabindex="-1">
                    <div class="modal-dialog modal-md modal-dialog-scrollable">
                        <div class="modal-content">
                            <div class="modal-header d-block pb-0">
                                <div class="d-flex align-items-center pt-1 pb-2">
                                    <h5 class="modal-title text-uppercase">Full Information</h5>
                                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                                </div>
                            </div>
                            <div class="modal-body pb-5">
                                <div class="row">
                                    `;
                                if(data.status === 'open') {
                                    div += `
                                    <div class="col-12 col-md-12 mb-3">
                                        <label style="font-size:12px; font-weight: 500" class="mb-1">Ticket Status</label>
                                        <div class="alert alert-primary py-2 mb-0 text-uppercase text-center">Open</div>
                                    </div>
                                    `;
                                } else if(data.status === 'close') {
                                    div += `
                                    <div class="col-12 col-md-12 mb-3">
                                        <label style="font-size:12px; font-weight: 500" class="mb-1">Ticket Status</label>
                                        <div class="alert alert-danger py-2 mb-0 text-uppercase text-center">Closed</div>
                                    </div>
                                    `;
                                }
                                div += `
                                    <div class="col-12 col-md-12 mb-3">
                                        <label style="font-size:12px; font-weight: 500" class="mb-1">Category</label>
                                        <input type="text" class="form-control restricted" value="${data.ticket_category.category + ' - ' + data.ticket_category.name}" readonly>
                                    </div>
                                    <div class="col-12 col-md-12 mb-3">
                                        <label style="font-size:12px; font-weight: 500" class="mb-1">Your concerns</label>
                                        <textarea name="message" id="message" cols="30" rows="6" class="form-control restricted" readonly>${data.message}</textarea>
                                    </div>
                                `;
                                if(data.feedback) {
                                    div += `
                                    <div class="col-12 col-md-12 mb-3">
                                        <label style="font-size:12px; font-weight: 500" class="mb-2">Feedback</label>
                                        <div class="alert alert-primary py-2 mb-0 text-uppercase text-center">${data.feedback}</div>
                                    </div>
                                    `;
                                }
                            div += `</div>
                            </div>
                        </div>
                    </div>
                </div>
            `;

            $('body').append(div);
            $('#viewInfo').modal('show');
            $('#viewInfo').on('hidden.bs.modal', function (e) {
                $(this).remove();
            });

        }

    })
</script>
@endsection
