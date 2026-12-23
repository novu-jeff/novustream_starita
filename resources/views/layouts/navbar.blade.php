<header class="header header-water">
	<div class="nav-water-wave" aria-hidden="true">
		<svg class="nav-wave" viewBox="0 0 2880 120" preserveAspectRatio="none" focusable="false"><path d="M0 64C240 96 480 32 720 64s480 32 720 0 480-32 720 0 480 32 720 0V120H0Z" /></svg>
		<svg class="nav-wave nav-wave-2" viewBox="0 0 2880 120" preserveAspectRatio="none" focusable="false"><path d="M0 78C240 46 480 104 720 78s480-26 720 0 480 26 720 0 480-26 720 0V120H0Z" /></svg>
	</div>
	<div class="header-content responsive-wrapper">
		<div class="header-logo">
			<a href="#" class="nav-link text-uppercase fw-bold">
				<img src="{{ asset(config('app.product') === 'novustream' ? 'images/novustreamlogo.png' : 'images/novusurgelogo.png') }}" alt="" style="width: 100px;">
			</a>
		</div>
		<div class="header-navigation">
			<div class="close-icon">
				<i class='bx bx-x'></i>
			</div>
			<nav class="header-navigation-links d-flex gap-4">
				@canany(['admin', 'cashier'])
					<a href="{{route('dashboard')}}"> Dashboard </a>
				@endcan
				@can('concessionaire')
					<a href="{{route('account-overview.index')}}"> Account Overview </a>
					<a href="{{route('account-overview.bills')}}"> Bills & Payment </a>
					<a href="{{route('guide.concessionaire')}}"> User Guide </a>
				@endcan
				@canany(['admin', 'technician'])
					<div class="dropdown px-0 mx-0">
						<button class="border-0 bg-transparent dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false">
							Meter Reading
						</button>
						<ul class="dropdown-menu mt-3">
							<li><a class="dropdown-item" href="{{route('reading.index')}}">Meter Reading</a></li>
                            <li><a class="dropdown-item" href="{{route('reading.report')}}">Reading Report</a></li>
                            <li><a class="dropdown-item" href="{{route('admins.reading-adjustments.index')}}">Change Readings</a></li>
                            <li><a class="dropdown-item" href="{{route('offline-readings.index')}}">Offline Readings</a></li>
                            <li><a class="dropdown-item" href="{{route('reading-dates.index')}}">Reading Dates</a></li>
						</ul>
					</div>
				@endcan
				@canany(['technician'])
				<div class="dropdown px-0 mx-0">
					<button class="border-0 bg-transparent dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false">
						Offline Mode
					</button>
					<ul class="dropdown-menu mt-3">
						<li><button id="downloadOfflineData" class="btn btn-success">
								<i class="bx bx-download"></i> Download Offline Data
							</button>
						</li>
						<li><button id="installAppBtn" style="display:block;">📲 Install App</button></li>
					</ul>
				</div>
				@endcanany

				@canany(['admin', 'cashier'])
                    <div class="dropdown px-0 mx-0">
						<button class="border-0 bg-transparent dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false">
							Payments
						</button>
						<ul class="dropdown-menu mt-3">
                            <li><a class="dropdown-item" href="{{route('payments.index')}}"> Payments </a></li>
							<li><a class="dropdown-item" href="{{route('payments.consolidation.index')}}">Consolidation</a></li>
                            <li><a class="dropdown-item" href="{{route('installment.index')}}">Installment</a></li>
                            <li><a class="dropdown-item" href="{{route('admins.billing-adjustments.index')}}">Billing Adjustment</a></li>
                            <li><a class="dropdown-item" href="{{route('penalty-exemption.index')}}">Penalty Exemption</a></li>
                            <li><a class="dropdown-item" href="{{route('online-payments.index')}}">Online Payments</a></li>
						</ul>
                    </div>
                    <a href="{{route('reports.download-index')}}"> Files </a>
				@endcanany
                @can('cashier')
                <a class="dropdown-item" href="{{route('concessionaires.index')}}">Concessionaires</a>
                @endcan
				@can('admin')
					<div class="dropdown px-0 mx-0">
						<button class="border-0 bg-transparent dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false">
							Users
						</button>
						<ul class="dropdown-menu mt-3">
							<li><a class="dropdown-item" href="{{route('roles.index')}}">Roles</a></li>
							<li><a class="dropdown-item" href="{{route('concessionaires.index')}}">Concessionaires</a></li>
							<li>
								<a class="dropdown-item d-flex align-items-center justify-content-between gap-3" href="{{route('registrants.index')}}">
									<span>Registrants</span>
									@if($pendingRegistrationTotal > 0)
										<span class="badge rounded-pill bg-danger" style="min-width: 1.25rem;" aria-label="{{ $pendingRegistrationTotal }} pending registrants and linked accounts">
											{{ $pendingRegistrationTotal }}
										</span>
									@endif
								</a>
							</li>
							@can('superadmin')
							<li><a class="dropdown-item" href="{{route('admins.index')}}">Personnels</a></li>
							@endcan
						</ul>
					</div>
					<div class="dropdown px-0 mx-0">
						<button class="border-0 bg-transparent dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false">
							Import
						</button>
						<ul class="dropdown-menu mt-3">
							<li><a class="dropdown-item" href="{{route('import')}}">Global Informations</a></li>
							<li><a class="dropdown-item" href="{{route('previous-billing.upload')}}">Previous Billing</a></li>
						</ul>
					</div>
					<div class="dropdown px-0 mx-0">
						<button class="border-0 bg-transparent dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false">
							Settings
						</button>
						<ul class="dropdown-menu mt-3">
							<li><a class="dropdown-item" href="{{route('property-types.index')}}">Property Types</a></li>
							<li><a class="dropdown-item" href="{{route('base-rate.index')}}">Base Rate</a></li>

							@can('app-novustream')
								<li><a class="dropdown-item" href="{{route('rates.index')}}">Water Rates</a></li>
								<li><a class="dropdown-item" href="{{route('guide.index')}}"> Guide </a></li>
							@endcan
							<li><a class="dropdown-item" href="{{route('payment-breakdown.index')}}">Payment Breakdown</a></li>
						</ul>
					</div>
				@endcan
			</nav>
			<div class="header-navigation-links d-flex gap-4">
				@can('concessionaire')
					<a href="{{route('client.support-ticket.create')}}" class="d-inline-flex align-items-center gap-2">
						<span>Submit Ticket</span>
						@if(($openTicketCount ?? 0) > 0)
							<span class="badge rounded-pill bg-danger" style="min-width: 1.25rem;" aria-label="{{ $openTicketCount }} open tickets">{{ $openTicketCount }}</span>
						@endif
					</a>
					<a href="{{route('profile.index', ['user_type' => 'concessionaire'])}}">
						Profile
					</a>
				@elsecan('admin')
				<a href="{{route('admin.support-ticket.create')}}" class="d-inline-flex align-items-center gap-2">
					<span>Submit Ticket</span>
					@if(($openTicketCount ?? 0) > 0)
						<span class="badge rounded-pill bg-danger" style="min-width: 1.25rem;" aria-label="{{ $openTicketCount }} open tickets">{{ $openTicketCount }}</span>
					@endif
				</a>
				<a href="{{route('profile.index', ['user_type' => 'admin'])}}">
					Profile
				</a>
				@endcan
				<a href="javascript:void(0)" onclick="document.getElementById('logout-form').submit();">Logout</a>
                <form id="logout-form" action="{{ route('auth.logout') }}" method="POST" style="display: none;">
                    @csrf
                </form>
			</div>
		</div>
		<a href="javascript:void(0)" class="button btn-navigate">
			<i class="ph-list-bold"></i>
			<span>Menu</span>
		</a>
	</div>
</header>

<script>
	let deferredPrompt;
	const installAppBtn = document.getElementById('installAppBtn');
	if (installAppBtn) {
		window.addEventListener('beforeinstallprompt', (e) => {
			e.preventDefault();
			deferredPrompt = e;
			installAppBtn.style.display = 'block';
		});
		installAppBtn.addEventListener('click', async () => {
			if (deferredPrompt) {
				deferredPrompt.prompt();
				const choice = await deferredPrompt.userChoice;
				console.log('User choice:', choice);
				deferredPrompt = null;
			}
		});
	}
</script>
