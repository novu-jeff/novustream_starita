@extends('layouts.app')

@section('content')
    @php
        $isConcessionaireProfile = request()->route('user_type') === 'concessionaire';
        $prefix = Auth::guard('admins')->check() ? 'admin' : 'concessionaire';
        $profileName = $data->name ?? 'Account Holder';
        $profileInitials = collect(preg_split('/\s+/', trim($profileName)))
            ->filter()
            ->take(2)
            ->map(fn ($part) => mb_substr($part, 0, 1))
            ->implode('');
    @endphp
    <main class="main-conce {{ $isConcessionaireProfile ? 'portal-dashboard' : '' }}">
        @if($isConcessionaireProfile)
            @include('account-overview.partials.portal-scene')
        @endif
        <div class="responsive-wrapper-conce">
            @include('account-overview.partials.portal-navigation')
            <div id="profilePageData" data-alert="{{ e(json_encode(session('alert'))) }}"></div>
            @if(session('status'))
                <div class="alert alert-success">{{ session('status') }}</div>
            @endif
            @if(session('error'))
                <div class="alert alert-danger">{{ session('error') }}</div>
            @endif

            @if($isConcessionaireProfile)
                <div class="inner-content mt-4 pb-5">
                    <form class="portal-profile-bento" action="{{ route('profile.update', ['user_type' => $prefix, 'profile' => $data->id]) }}" method="POST">
                        @csrf
                        @method('PUT')
                        <aside class="portal-profile-identity">
                            <span class="portal-profile-avatar">{{ $profileInitials ?: 'A' }}</span>
                            <small>Concessionaire Profile</small>
                            <h1>{{ $profileName }}</h1>
                            <p>{{ $data->email ?? 'No email on file' }}</p>
                        </aside>
                        <section class="portal-profile-card">
                            <small>Account Information</small>
                            <h2>Name and email</h2>
                            <div class="portal-profile-fields">
                                <div>
                                    <label for="name" class="form-label">Full Name</label>
                                    <input type="text" class="form-control @error('name') is-invalid @enderror" id="name" name="name" value="{{ old('name', $data->name ?? '') }}">
                                    @error('name')
                                        <div class="invalid-feedback">{{ $message }}</div>
                                    @enderror
                                </div>
                                <div>
                                    <label for="email" class="form-label">Email</label>
                                    <input type="email" class="form-control @error('email') is-invalid @enderror" id="email" name="email" value="{{ old('email', $data->email ?? '') }}">
                                    @error('email')
                                        <div class="invalid-feedback">{{ $message }}</div>
                                    @enderror
                                </div>
                            </div>
                        </section>
                        <section class="portal-profile-card">
                            <small>Security</small>
                            <h2>Password</h2>
                            <p class="portal-profile-note">Leave these blank to keep your current password.</p>
                            <div class="portal-profile-fields">
                                <div>
                                    <label for="password" class="form-label">Password</label>
                                    <input type="password" class="form-control @error('password') is-invalid @enderror" id="password" name="password">
                                    @error('password')
                                        <div class="invalid-feedback">{{ $message }}</div>
                                    @enderror
                                </div>
                                <div>
                                    <label for="confirm_password" class="form-label">Confirm Password</label>
                                    <input type="password" class="form-control @error('confirm_password') is-invalid @enderror" id="confirm_password" name="confirm_password">
                                    @error('confirm_password')
                                        <div class="invalid-feedback">{{ $message }}</div>
                                    @enderror
                                </div>
                            </div>
                        </section>
                        <div class="portal-profile-actions">
                            <button type="submit" class="btn btn-primary px-5 py-3 fw-bold">Save Changes</button>
                        </div>
                    </form>
                </div>
                <style>
                    .portal-dashboard .portal-profile-bento { display: grid; grid-template-columns: minmax(220px, 280px) minmax(0, 1fr); gap: 14px; align-items: stretch; }
                    .portal-dashboard .portal-profile-identity { grid-column: 1; grid-row: 1 / span 2; }
                    .portal-dashboard .portal-profile-identity,
                    .portal-dashboard .portal-profile-card,
                    .portal-dashboard .portal-profile-actions { border: 1px solid #e6eef3; border-radius: 18px; background: rgba(255,255,255,.94); box-shadow: 0 10px 28px rgba(36,74,96,.06); }
                    .portal-dashboard .portal-profile-identity { display: flex; flex-direction: column; justify-content: center; gap: 8px; min-height: 100%; padding: 28px 22px; background: linear-gradient(165deg, #ffffff 0%, #e8f4f8 100%); }
                    .portal-dashboard .portal-profile-avatar { display: grid; place-items: center; width: 64px; height: 64px; border-radius: 50%; background: linear-gradient(145deg, #234b5b, #4b8494); color: #fff; font: 800 22px 'Plus Jakarta Sans', sans-serif; }
                    .portal-dashboard .portal-profile-identity small,
                    .portal-dashboard .portal-profile-card small { color: #32667e; font-size: 11px; font-weight: 800; letter-spacing: .06em; text-transform: uppercase; }
                    .portal-dashboard .portal-profile-identity h1 { margin: 0; color: #173643; font: 800 24px/1.2 'Plus Jakarta Sans', sans-serif; }
                    .portal-dashboard .portal-profile-identity p { margin: 0; color: #5d7380; overflow-wrap: anywhere; }
                    .portal-dashboard .portal-profile-card { grid-column: 2; padding: 22px; }
                    .portal-dashboard .portal-profile-card h2 { margin: 4px 0 16px; color: #173643; font: 700 18px 'Plus Jakarta Sans', sans-serif; }
                    .portal-dashboard .portal-profile-note { margin: -8px 0 16px; color: #5d7380; font-size: 13px; }
                    .portal-dashboard .portal-profile-fields { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 14px; }
                    .portal-dashboard .portal-profile-card .form-label { color: #415563; font-size: 13px; font-weight: 700; }
                    .portal-dashboard .portal-profile-card .form-control { min-height: 46px; border-color: #d5e6ee; border-radius: 10px; }
                    .portal-dashboard .portal-profile-card .form-control:focus { border-color: #32667e; box-shadow: 0 0 0 3px rgba(50,102,126,.14); }
                    .portal-dashboard .portal-profile-actions { grid-column: 2; display: flex; justify-content: flex-end; padding: 16px 18px; }
                    .portal-dashboard .portal-profile-actions .btn-primary { background: #3771c1; border-color: #3771c1; }
                    @media (max-width: 860px) {
                        .portal-dashboard .portal-profile-bento,
                        .portal-dashboard .portal-profile-fields { grid-template-columns: 1fr; }
                        .portal-dashboard .portal-profile-identity,
                        .portal-dashboard .portal-profile-card,
                        .portal-dashboard .portal-profile-actions { grid-column: 1; grid-row: auto; }
                    }
                </style>
            @else
                <div class="main-header d-flex justify-content-between">
                    <div class="d-flex align-items-start gap-3">
                        <div class="report-title-icon"><i class="bx bx-user" aria-hidden="true"></i></div>
                        <div><h1 class="report-page-title mb-1">Update My Profile</h1><p class="report-page-subtitle mb-0">Review and update your account information.</p></div>
                    </div>
                </div>

                <div class="inner-content mt-5 pb-5">
                    <form action="{{route('profile.update', ['user_type' => $prefix, 'profile' => $data->id],)}}" method="POST">
                        @csrf
                        @method('PUT')
                        <div class="row">
                            <div class="col-12 col-md-12 mb-3">
                                <div class="card shadow border-0 p-2">
                                    <div class="card-header border-0 bg-transparent">
                                        <div class="text-uppercase fw-bold">Account Information</div>
                                    </div>
                                    <div class="card-body">
                                        <div class="row mb-3">
                                            <div class="col-md-6 mb-3">
                                                <label for="name" class="form-label">Full Name</label>
                                                <input type="text" class="form-control @error('name') is-invalid @enderror" id="name" name="name" value="{{ old('name', $data->name ?? '') }}">
                                                @error('name')
                                                    <div class="invalid-feedback">{{ $message }}</div>
                                                @enderror
                                            </div>
                                            <div class="col-md-6 mb-3">
                                                <label for="email" class="form-label">Email</label>
                                                <input type="email" class="form-control @error('email') is-invalid @enderror" id="email" name="email" value="{{ old('email', $data->email ?? '') }}">
                                                @error('email')
                                                    <div class="invalid-feedback">{{ $message }}</div>
                                                @enderror
                                            </div>
                                            <div class="col-md-12 mb-3">
                                                <label for="password" class="form-label">Password</label>
                                                <input type="password" class="form-control @error('password') is-invalid @enderror" id="password" name="password">
                                                @error('password')
                                                    <div class="invalid-feedback">{{ $message }}</div>
                                                @enderror
                                            </div>
                                            <div class="col-md-12 mb-3">
                                                <label for="confirm_password" class="form-label">Confirm Password</label>
                                                <input type="password" class="form-control @error('confirm_password') is-invalid @enderror" id="confirm_password" name="confirm_password">
                                                @error('confirm_password')
                                                    <div class="invalid-feedback">{{ $message }}</div>
                                                @enderror
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="d-flex justify-content-end my-5">
                            <button type="submit" class="btn btn-primary px-5 py-3 text-uppercase fw-bold">Submit</button>
                        </div>
                    </form>
                </div>
            @endif
        </div>
    </main>
@endsection

@section('script')
    <script>
        $(function () {
            const pageDataEl = document.getElementById('profilePageData');
            const rawAlert = pageDataEl ? pageDataEl.dataset.alert : null;

            if (rawAlert && rawAlert !== 'null') {
                try {
                    const alertData = JSON.parse(rawAlert);
                    setTimeout(() => {
                        alert(alertData.status, alertData.message);
                    }, 100);
                } catch (error) {
                    console.error('Invalid alert payload', error);
                }
            }

            const syncNowBtn = document.getElementById('syncNowBtn');
            if (syncNowBtn && typeof window.syncOfflineReadings === 'function') {
                syncNowBtn.addEventListener('click', window.syncOfflineReadings);
            }
        });
    </script>
@endsection
