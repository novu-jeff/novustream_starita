@extends('layouts.app')

@section('content')
    <main class="main dashboard-water">
        <div class="dashboard-water-scene" aria-hidden="true">
            <span class="dash-bubble" style="--b-left: 6%; --b-size: 8px; --b-dur: 16s; --b-delay: 0s;"></span>
            <span class="dash-bubble" style="--b-left: 18%; --b-size: 12px; --b-dur: 19s; --b-delay: 3s;"></span>
            <span class="dash-bubble" style="--b-left: 78%; --b-size: 9px; --b-dur: 14s; --b-delay: 1s;"></span>
            <span class="dash-bubble" style="--b-left: 90%; --b-size: 14px; --b-dur: 21s; --b-delay: 5s;"></span>
            <div class="dash-waves dash-waves-top">
                <svg class="dash-wave" viewBox="0 0 2880 120" preserveAspectRatio="none" focusable="false"><path d="M0 64C240 96 480 32 720 64s480 32 720 0 480-32 720 0 480 32 720 0V120H0Z" /></svg>
                <svg class="dash-wave dash-wave-2" viewBox="0 0 2880 120" preserveAspectRatio="none" focusable="false"><path d="M0 78C240 46 480 104 720 78s480-26 720 0 480 26 720 0 480-26 720 0V120H0Z" /></svg>
            </div>
            <div class="dash-waves">
                <svg class="dash-wave" viewBox="0 0 2880 120" preserveAspectRatio="none" focusable="false"><path d="M0 64C240 96 480 32 720 64s480 32 720 0 480-32 720 0 480 32 720 0V120H0Z" /></svg>
                <svg class="dash-wave dash-wave-2" viewBox="0 0 2880 120" preserveAspectRatio="none" focusable="false"><path d="M0 78C240 46 480 104 720 78s480-26 720 0 480 26 720 0 480-26 720 0V120H0Z" /></svg>
            </div>
        </div>
        <div class="responsive-wrapper pt-0">
            <div class="main-header dashboard-water-enter">
                <div>
                    <span class="dashboard-kicker"><i class="bx bx-water" aria-hidden="true"></i> Sta. Rita Water District</span>
                    <h1>Dashboard</h1>
                </div>
                <span class="dashboard-badge">{{ \Carbon\Carbon::now()->format('M d, Y \a\t h:i A') }}</span>
            </div>

            @php
                $filters = $filters ?? ['date_from' => '', 'date_to' => '', 'zone' => '', 'payment_method' => ''];
                $hasFilters = $filters['date_from'] !== '' || $filters['date_to'] !== '' || $filters['zone'] !== '' || $filters['payment_method'] !== '';
            @endphp
            <form method="GET" action="{{ route('dashboard') }}" class="dashboard-filters" id="dashboardFilters">
                <div class="dashboard-filters__top">
                    <h2 class="dashboard-filters__title">Filters</h2>
                    <div class="dashboard-filters__top-actions">
                        @if($hasFilters)
                            <a href="{{ route('dashboard') }}" class="dashboard-filters__clear">Clear</a>
                        @endif
                        <button type="button" class="dashboard-filters__toggle" data-bs-toggle="collapse" data-bs-target="#dashboardFilterFields" aria-expanded="false" aria-controls="dashboardFilterFields">
                            <span>Show filters</span><i class="bx bx-chevron-down" aria-hidden="true"></i>
                        </button>
                    </div>
                </div>
                <div class="collapse" id="dashboardFilterFields">
                    <div class="dashboard-filters__grid">
                        <div>
                            <label for="date_from">Date from</label>
                            <input type="date" id="date_from" name="date_from" value="{{ $filters['date_from'] }}">
                        </div>
                        <div>
                            <label for="date_to">Date to</label>
                            <input type="date" id="date_to" name="date_to" value="{{ $filters['date_to'] }}">
                        </div>
                        <div>
                            <label for="zone">Zone</label>
                            <select id="zone" name="zone">
                                <option value="">All zones</option>
                                @foreach($zones ?? [] as $zone)
                                    <option value="{{ $zone->zone }}" {{ $filters['zone'] === $zone->zone ? 'selected' : '' }}>
                                        {{ $zone->zone }} — {{ $zone->area }}
                                    </option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label for="payment_method">Payment method</label>
                            <select id="payment_method" name="payment_method">
                                <option value="">All methods</option>
                                <option value="cash" {{ $filters['payment_method'] === 'cash' ? 'selected' : '' }}>Cash</option>
                                <option value="online" {{ $filters['payment_method'] === 'online' ? 'selected' : '' }}>Online</option>
                            </select>
                        </div>
                        <div class="dashboard-filters__actions">
                            <button type="submit" class="dashboard-filters__apply">Apply</button>
                        </div>
                    </div>
                    <div class="dashboard-filters__presets">
                        <button type="button" class="dashboard-filters__preset" data-range="today">Today</button>
                        <button type="button" class="dashboard-filters__preset" data-range="month">This month</button>
                        <button type="button" class="dashboard-filters__preset" data-range="30">Last 30 days</button>
                        <button type="button" class="dashboard-filters__preset" data-range="365">Last 12 months</button>
                    </div>
                    <p class="dashboard-filters__hint">Collections use payment date. Unpaid bills and readings use the reading date. Staff and account totals stay unfiltered.</p>
                </div>
            </form>

            @php
                $collectionRate = min(100, max(0, (float) ($data['collection_rate'] ?? 0)));
                $overdueCount = (int) ($data['overdue_count'] ?? 0);
                $disconnectedCount = (int) ($data['disconnected_count'] ?? 0);
            @endphp
            <div class="dash-layout">
                <div class="dash-layout__side">
                    <section class="dash-panel dash-share" aria-label="Collected share">
                        <div class="dash-meter" style="--rate: {{ $collectionRate }};" aria-hidden="true">
                            <span class="dash-meter__fill"></span>
                            <span class="dash-meter__wave"></span>
                        </div>
                        <div>
                            <p class="dash-hero__kicker">Collected share</p>
                            <p class="dash-hero__rate">{{ number_format($collectionRate, 1) }}%</p>
                            <p class="dash-hero__note">₱{{ number_format($data['total_paid'] ?? 0, 2) }} collected · ₱{{ number_format($data['total_unpaid'] ?? 0, 2) }} still open.</p>
                        </div>
                    </section>

                    <div class="dash-kpis">
                        <article class="dash-kpi">
                            <i class="bx bx-wallet" aria-hidden="true"></i>
                            @if($filters['date_from'] !== '' || $filters['date_to'] !== '')
                                <span>Paid bills</span>
                                <strong>{{ number_format($data['total_transactions_count'] ?? 0) }}</strong>
                                <small>Bills paid in this period</small>
                            @else
                                <span>{{ $data['collection_label'] ?? "Today's Collection" }}</span>
                                <strong>₱{{ number_format($data['today_paid'] ?? 0, 2) }}</strong>
                                <small>{{ $data['collection_meta'] ?? '' }}</small>
                            @endif
                        </article>
                        <article class="dash-kpi">
                            <i class="bx bx-receipt" aria-hidden="true"></i>
                            <span>Average payment</span>
                            <strong>₱{{ number_format($data['average_payment'] ?? 0, 2) }}</strong>
                            <small>Per paid bill</small>
                        </article>
                        <article class="dash-kpi">
                            <i class="bx bx-file" aria-hidden="true"></i>
                            <span>Open bills</span>
                            <strong>{{ number_format($data['unpaid_count'] ?? 0) }}</strong>
                            <small>Count of unpaid bills</small>
                        </article>
                        <article class="dash-kpi">
                            <i class="bx bx-droplet" aria-hidden="true"></i>
                            <span>Readings</span>
                            <strong>{{ number_format($data['total_readings'] ?? 0) }}</strong>
                            <small>{{ $data['readings_sub'] ?: 'All readings' }}</small>
                        </article>
                    </div>

                    <section class="dash-panel">
                        <header class="dash-panel__head">
                            <h3>Payment method</h3>
                            <p>{{ $data['method_sub'] ?? 'Cash vs online' }}</p>
                        </header>
                        <div id="chartPaymentMethod"></div>
                    </section>
                </div>

                <div class="dash-layout__main">
                    <section class="dash-panel">
                        <header class="dash-panel__head">
                            <h3>{{ $data['zone_title'] ?? 'Readings by zone' }}</h3>
                            <p>{{ $data['zone_sub'] ?? 'This month' }}</p>
                        </header>
                        <div id="chartZone"></div>
                    </section>
                    <section class="dash-panel">
                        <header class="dash-panel__head">
                            <h3>Collection trend</h3>
                            <p>{{ $data['revenue_sub'] ?? 'Last 12 months' }}</p>
                        </header>
                        <div id="chartRevenue"></div>
                    </section>
                    <section class="dash-panel">
                        <header class="dash-panel__head">
                            <h3>Billing activity</h3>
                            <p>Open bills, accounts, and today's readings</p>
                        </header>
                        <div class="dash-table-wrap">
                            <table class="dash-table">
                                <thead>
                                    <tr>
                                        <th>Item</th>
                                        <th>Detail</th>
                                        <th>Status</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr>
                                        <td>Overdue bills</td>
                                        <td>{{ number_format($overdueCount) }}</td>
                                        <td><span class="dash-status {{ $overdueCount > 0 ? 'is-watch' : 'is-clear' }}">{{ $overdueCount > 0 ? 'Needs attention' : 'Clear' }}</span></td>
                                    </tr>
                                    <tr>
                                        <td>Partial payments</td>
                                        <td>{{ number_format($data['partial_count'] ?? 0) }}</td>
                                        <td><span class="dash-status is-open">Open</span></td>
                                    </tr>
                                    <tr>
                                        <td>Penalties on open bills</td>
                                        <td>₱{{ number_format($data['unpaid_penalty'] ?? 0, 2) }}</td>
                                        <td><span class="dash-status is-open">Open</span></td>
                                    </tr>
                                    <tr>
                                        <td>Disconnected with a balance</td>
                                        <td>{{ number_format($disconnectedCount) }}</td>
                                        <td><span class="dash-status {{ $disconnectedCount > 0 ? 'is-watch' : 'is-clear' }}">{{ $disconnectedCount > 0 ? 'Needs attention' : 'Clear' }}</span></td>
                                    </tr>
                                    <tr>
                                        <td>Active concessionaires</td>
                                        <td>{{ number_format($data['active_concessionaires'] ?? 0) }} of {{ number_format($data['concessionaires'] ?? 0) }}</td>
                                        <td><span class="dash-status is-clear">Active</span></td>
                                    </tr>
                                    <tr>
                                        <td>Readings entered today</td>
                                        <td>{{ number_format($data['readings_today'] ?? 0) }}</td>
                                        <td><span class="dash-status is-open">Today</span></td>
                                    </tr>
                                    <tr>
                                        <td>Portal-ready accounts</td>
                                        <td>{{ number_format($data['concessionaire_accounts'] ?? 0) }}</td>
                                        <td><span class="dash-status is-clear">Ready</span></td>
                                    </tr>
                                    <tr>
                                        <td>Staff</td>
                                        <td>{{ number_format($data['admins'] ?? 0) }} admins · {{ number_format($data['technicians'] ?? 0) }} technicians</td>
                                        <td><span class="dash-status is-clear">On record</span></td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </section>
                </div>
            </div>
        </div>
    </main>
@endsection

@section('script')
<script src="https://cdn.jsdelivr.net/npm/apexcharts"></script>
<script>
document.addEventListener('DOMContentLoaded', function() {
    const revenueOptions = { series: [{ name: 'Collection (₱)', data: @json($data['chart_monthly_data'] ?? []) }], chart: { type: 'area', height: 260, fontFamily: 'Be Vietnam Pro, sans-serif', toolbar: { show: false }, animations: { easing: 'easeinout', speed: 700 } }, colors: ['#32667e'], fill: { type: 'gradient', gradient: { shadeIntensity: 1, opacityFrom: 0.28, opacityTo: 0.02 } }, dataLabels: { enabled: false }, stroke: { curve: 'smooth', width: 2.5 }, xaxis: { categories: @json($data['chart_monthly_labels'] ?? []), labels: { style: { fontSize: '11px', colors: '#7b8d98' } } }, yaxis: { labels: { style: { colors: '#7b8d98' }, formatter: function (value) { return '₱' + Math.round(Number(value) || 0).toLocaleString('en-PH'); } } }, grid: { borderColor: '#eef3f6', strokeDashArray: 4 }, tooltip: { y: { formatter: function(v) { return '₱' + v.toLocaleString('en-PH', {minimumFractionDigits: 2}); } } } };
    new ApexCharts(document.querySelector('#chartRevenue'), revenueOptions).render();
    const cashAmount = {{ json_encode((float) ($data['cash_amount'] ?? 0)) }};
    const onlineAmount = {{ json_encode((float) ($data['online_amount'] ?? 0)) }};
    const paymentSeries = [];
    const paymentLabels = [];
    const paymentColors = [];
    if (cashAmount > 0) { paymentSeries.push(cashAmount); paymentLabels.push('Cash'); paymentColors.push('#9fd4ea'); }
    if (onlineAmount > 0) { paymentSeries.push(onlineAmount); paymentLabels.push('Online'); paymentColors.push('#32667e'); }
    const peso = function (value) { return '₱' + Number(value).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 }); };
    if (paymentSeries.length > 0) { new ApexCharts(document.querySelector('#chartPaymentMethod'), { series: paymentSeries, chart: { type: 'donut', height: 250, fontFamily: 'Be Vietnam Pro, sans-serif' }, labels: paymentLabels, colors: paymentColors, legend: { position: 'bottom', fontSize: '12px' }, dataLabels: { enabled: true, formatter: function (value) { return Math.round(value) + '%'; } }, tooltip: { y: { formatter: peso } }, plotOptions: { pie: { donut: { size: '68%' } } } }).render(); } else { document.querySelector('#chartPaymentMethod').innerHTML = '<div class="chart-empty"><span>No paid transactions yet</span></div>'; }
    const zoneData = @json($data['chart_zone_data'] ?? []);
    const zoneHorizontal = @json($data['chart_zone_horizontal'] ?? true);
    const zoneColors = ['#d7eef6', '#b7dff0', '#7ec3e0', '#4aa3c8', '#32667e', '#234b5b', '#8ecae6', '#5fa8c7'];
    if (zoneData.length > 0) { new ApexCharts(document.querySelector('#chartZone'), { series: [{ name: 'Readings', data: zoneData }], chart: { type: 'bar', height: 260, toolbar: { show: false }, animations: { easing: 'easeinout', speed: 700 }, fontFamily: 'Be Vietnam Pro, sans-serif' }, colors: zoneColors, plotOptions: { bar: { distributed: true, borderRadius: 8, horizontal: zoneHorizontal, barHeight: '62%', columnWidth: '48%' } }, dataLabels: { enabled: false }, legend: { show: false }, xaxis: { categories: @json($data['chart_zone_labels'] ?? []), labels: { style: { fontSize: '11px', colors: '#7b8d98' } } }, yaxis: { labels: { style: { colors: '#7b8d98' } } }, grid: { borderColor: '#eef3f6', strokeDashArray: 4 }, tooltip: { y: { formatter: function (value) { return Number(value).toLocaleString('en-PH') + ' readings'; } } } }).render(); } else { document.querySelector('#chartZone').innerHTML = '<div class="chart-empty"><span>No readings for this period</span></div>'; }

    const filterForm = document.getElementById('dashboardFilters');
    const filterFields = document.getElementById('dashboardFilterFields');
    const filterToggle = document.querySelector('.dashboard-filters__toggle');
    const fromInput = document.getElementById('date_from');
    const toInput = document.getElementById('date_to');
    filterFields.addEventListener('show.bs.collapse', function () {
        document.querySelector('.dashboard-filters__top').classList.add('is-open');
        filterToggle.querySelector('span').textContent = 'Hide filters';
        filterToggle.querySelector('i').classList.replace('bx-chevron-down', 'bx-chevron-up');
    });
    filterFields.addEventListener('hide.bs.collapse', function () {
        document.querySelector('.dashboard-filters__top').classList.remove('is-open');
        filterToggle.querySelector('span').textContent = 'Show filters';
        filterToggle.querySelector('i').classList.replace('bx-chevron-up', 'bx-chevron-down');
    });
    const formatDate = function (date) {
        const month = String(date.getMonth() + 1).padStart(2, '0');
        const day = String(date.getDate()).padStart(2, '0');
        return date.getFullYear() + '-' + month + '-' + day;
    };
    document.querySelectorAll('.dashboard-filters__preset').forEach(function (button) {
        button.addEventListener('click', function () {
            const today = new Date();
            let from = new Date(today.getFullYear(), today.getMonth(), today.getDate());
            if (button.dataset.range === 'month') {
                from = new Date(today.getFullYear(), today.getMonth(), 1);
            } else if (button.dataset.range === '30') {
                from.setDate(from.getDate() - 29);
            } else if (button.dataset.range === '365') {
                from = new Date(today.getFullYear(), today.getMonth() - 11, 1);
            }
            fromInput.value = formatDate(from);
            toInput.value = formatDate(today);
            filterForm.submit();
        });
    });
});
</script>
@endsection
