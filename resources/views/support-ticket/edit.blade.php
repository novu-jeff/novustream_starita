@extends('layouts.app')
@section('content')
    @php
        $prefix = Auth::guard('admins')->check() ? 'admin' : 'client';
        $isOpenTicket = $data->status == 'open';
    @endphp
    <main class="main ticket-page">
        <div class="responsive-wrapper">
            <div class="main-header d-flex justify-content-between align-items-start gap-3">
                <div class="d-flex align-items-start gap-3">
                    <div class="report-title-icon"><i class="bx bx-support" aria-hidden="true"></i></div>
                    <div>
                        <h1 class="report-page-title mb-1">Resolve Ticket</h1>
                        <p class="report-page-subtitle mb-0">Review the concern and send a closing response.</p>
                    </div>
                </div>
                <a href="{{ route($prefix . '.support-ticket.create') }}" class="btn btn-outline-primary px-4 py-2 fw-bold">Go Back</a>
            </div>
            <div class="inner-content mt-4 pb-5">
                <form method="POST" action="{{ route($prefix.'.support-ticket.update', ['ticket' => $data->id]) }}" class="ticket-resolve-grid">
                    @csrf
                    @method('PUT')
                    <section class="ticket-card">
                        <div class="ticket-card-head">
                            <small>Ticket details</small>
                            <h2>{{ $data->ticket_no }}</h2>
                        </div>
                        <div class="ticket-meta">
                            <div>
                                <span>Status</span>
                                <strong class="ticket-status {{ $isOpenTicket ? 'is-open' : 'is-closed' }}">{{ $isOpenTicket ? 'Open' : 'Closed' }}</strong>
                            </div>
                            <div>
                                <span>Submitted by</span>
                                <strong>{{ $data->user->name }} · {{ strtoupper($data->user->user_type) }}</strong>
                            </div>
                            <div>
                                <span>Category</span>
                                <strong>{{ $data->ticket_category->category }} · {{ $data->ticket_category->name }}</strong>
                            </div>
                        </div>
                        <label class="form-label">Issues and concerns</label>
                        <textarea name="message" id="message" rows="7" class="form-control restricted" readonly>{{ $data->message }}</textarea>
                    </section>
                    <section class="ticket-card">
                        <div class="ticket-card-head">
                            <small>Response</small>
                            <h2>{{ $data->feedback ? 'Closing remarks' : 'Send a response' }}</h2>
                        </div>
                        @if ($data->feedback)
                            <label class="form-label d-flex justify-content-between gap-3">Feedback <span class="text-muted">{{ $data->updated_at ? \Carbon\Carbon::parse($data->updated_at)->format('F d, Y') : '' }}</span></label>
                            <div class="ticket-feedback">{{ $data->feedback }}</div>
                        @else
                            <div class="mb-3">
                                <label for="feedback" class="form-label">Resolved message or remarks <span class="text-danger">*</span></label>
                                <textarea name="feedback" id="feedback" rows="7" class="form-control" placeholder="Write the response the concessionaire will see."></textarea>
                                <div class="error-field"></div>
                            </div>
                            <p class="ticket-note">Once this form is submitted, the ticket status will be closed.</p>
                            @if ($data->status !== 'close')
                                <div class="ticket-form-actions">
                                    <button type="submit" class="btn btn-primary px-4 py-2 fw-bold">Close ticket</button>
                                </div>
                            @endif
                        @endif
                    </section>
                </form>
            </div>
        </div>
    </main>
    <style>
        .ticket-page .ticket-resolve-grid { display: grid; grid-template-columns: minmax(0, 1.15fr) minmax(0, .85fr); gap: 14px; }
        .ticket-page .ticket-card { padding: 20px; border: 1px solid #e6eef3; border-radius: 18px; background: rgba(255,255,255,.94); box-shadow: 0 10px 28px rgba(36,74,96,.06); }
        .ticket-page .ticket-card-head { margin-bottom: 16px; }
        .ticket-page .ticket-card-head small { color: #32667e; font-size: 11px; font-weight: 800; letter-spacing: .06em; text-transform: uppercase; }
        .ticket-page .ticket-card-head h2 { margin: 4px 0 0; color: #173643; font: 700 20px 'Plus Jakarta Sans', sans-serif; }
        .ticket-page .ticket-meta { display: grid; gap: 10px; margin-bottom: 16px; }
        .ticket-page .ticket-meta > div { display: flex; justify-content: space-between; gap: 12px; padding-bottom: 10px; border-bottom: 1px solid #e6eef3; }
        .ticket-page .ticket-meta span { color: #5d7380; font-size: 13px; font-weight: 600; }
        .ticket-page .ticket-meta strong { color: #173643; font-size: 13px; text-align: right; }
        .ticket-page .ticket-status { display: inline-flex; padding: 3px 10px; border-radius: 999px; font-size: 12px; }
        .ticket-page .ticket-status.is-open { background: #fff1f0; color: #c24545; }
        .ticket-page .ticket-status.is-closed { background: #eaf7f0; color: #267750; }
        .ticket-page .form-label { color: #415563; font-size: 13px; font-weight: 700; }
        .ticket-page .form-control { border-color: #d5e6ee; border-radius: 10px; }
        .ticket-page textarea.form-control { min-height: 160px; }
        .ticket-page .form-control:focus { border-color: #32667e; box-shadow: 0 0 0 3px rgba(50,102,126,.14); }
        .ticket-page .ticket-feedback { padding: 14px; border-radius: 12px; background: #e8f4f8; color: #173643; line-height: 1.55; }
        .ticket-page .ticket-note { margin: 0 0 16px; color: #5d7380; font-size: 13px; }
        .ticket-page .ticket-form-actions { display: flex; justify-content: flex-end; }
        .ticket-page .ticket-form-actions .btn-primary { background: #3771c1; border-color: #3771c1; }
        @media (max-width: 860px) {
            .ticket-page .ticket-resolve-grid { grid-template-columns: 1fr; }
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

        $(document).on('click', '.btn-view', function() {

            const id = $(this).data('id');
            const prefix = @json(Auth::guard('admins')->check() ? 'admin' : 'client');
            const url = `{{ url('${prefix}/support-ticket') }}/${id}`;

            show(url)
            .then(function(response) {
                if(response.status == 'success') {
                view(response.data)
                }
            })
            .catch(function(error) {
                Swal.fire({
                title: 'Error occurred',
                text: error.responseJSON?.message || 'An unexpected error occurred.',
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

        });
</script>
@endsection
