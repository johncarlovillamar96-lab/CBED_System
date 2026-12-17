@extends('layouts.admin')

@section('title', 'Animal Management Dashboard')
@section('dataSource', 'database')
@section('page-heading', 'Dashboard')
@section('workspaceBodyClass', 'dashboard-workspace')

@push('styles')
<link rel="stylesheet" href="{{ asset('css/dashboard.css') }}">
@endpush

@section('content')
@php
    $kpis = [
        ['Total Farmers', $counts['farmers'], 'Registered farmers', 'fa-users', 0, ''],
        ['Cooperatives', $counts['cooperatives'], 'Partner organizations', 'fa-people-group', 0, ''],
        ['Total Carabaos', $animalSummary['animals'], 'Animal inventory', 'fa-cow', 0, ''],
        ['Milk Production', $milkTotal, 'Recorded production in '.$milkYear, 'fa-droplet', 1, ' L'],
    ];
    $parities = ['Parity 0' => $animalSummary['parity_0'], 'Parity 1' => $animalSummary['parity_1'],
        'Parity 2' => $animalSummary['parity_2'], 'Parity 3' => $animalSummary['parity_3'], 'Parity 4+' => $animalSummary['parity_4_plus']];
    $statuses = [
        'Live' => $animalSummary['live'], 'Out Animals' => $animalSummary['out'], 'Pregnant' => $animalSummary['pregnant'],
        'Breedable' => $animalSummary['breedable'], 'Lactating' => $animalSummary['lactating'], 'Cow Dry' => $animalSummary['dry'],
        'Parity 1+' => array_sum(array_slice($parities, 1)),
    ];
    $provinceColumns = ['province' => 'Province', 'live' => 'Live', 'dead_or_out' => 'Dead or Out',
        'breedable' => 'Breedable', 'pregnant' => 'Pregnant', 'lactating' => 'Lactating'];
    $liveInventory = array_sum(array_column($provincialSummary, 'live'));
    $pregnantTotal = $animalSummary['pregnant'];
    $pregnancy = ['AI · Artificial insemination' => $pregnancyMethods['AI'], 'NM · Natural mating' => $pregnancyMethods['NM'],
        'Method unknown' => $pregnancyMethods['Unknown']];
    $pregnancyColors = ['#002366', '#F5B800', '#7d8aa1'];
    $classifications = ['female' => $classificationSummary['female'] ?? [], 'male' => $classificationSummary['male'] ?? []];
    $unrecordedClassifications = $classificationSummary['unknown'] ?? [];
    $months = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
@endphp

<div class="livestock-dashboard">
    <header class="dash-header">
        <div class="min-w-0">
            <p class="dash-breadcrumb">Workspace <span aria-hidden="true">/</span> Dashboard</p>
            <h1>Animal Management Dashboard</h1>
        </div>
        <span class="dash-year"><span aria-hidden="true"></span>{{ $currentYear }} overview</span>
    </header>

    <section class="dash-kpis" aria-label="Key performance indicators">
        @foreach ($kpis as [$label, $value, $description, $icon, $decimals, $suffix])
            <article class="dash-card dash-kpi">
                <div class="flex items-center justify-between gap-2">
                    <h2>{{ $label }}</h2><i class="fa-solid {{ $icon }}" aria-hidden="true"></i>
                </div>
                <p class="dash-kpi-value">
                    <span class="sr-only">{{ number_format($value, $decimals).$suffix }}</span>
                    <span data-count="{{ $value }}" data-decimals="{{ $decimals }}" aria-hidden="true">{{ number_format($value, $decimals) }}</span><span class="dash-kpi-unit" aria-hidden="true">{{ $suffix }}</span>
                </p>
                <p class="dash-muted">{{ $description }}</p>
            </article>
        @endforeach
    </section>

    <section class="dash-card dash-status" aria-labelledby="status-title">
        <h2 id="status-title">Animal status summary</h2>
        <dl>
            @foreach ($statuses as $label => $value)
                <div>
                    <dt>{{ $label }}</dt>
                    <dd>
                        {{ number_format($value) }}
                        @if ($label === 'Out Animals')
                            <small class="dash-status-breakdown">Dead {{ number_format($animalSummary['dead']) }} · Culled {{ number_format($animalSummary['culled']) }} · Transfer {{ number_format($animalSummary['transfer']) }}</small>
                        @endif
                    </dd>
                </div>
            @endforeach
        </dl>
    </section>

    <div class="dash-charts-primary">
        <section id="dashboard-milk-production" class="dash-card dash-panel" aria-labelledby="milk-trend-title">
            <div class="dash-panel-heading">
                <div><h2 id="milk-trend-title">Milk production</h2><p class="dash-muted">Monthly recorded volume in liters</p></div>
                <form method="get" action="{{ url()->current() }}#dashboard-milk-production" data-auto-filters>
                    <label class="dash-filter">
                        <span>Year</span>
                        <select name="milk_year">
                            @foreach ($milkYears as $year)
                                <option value="{{ $year }}" @selected($year === $milkYear)>{{ $year }}</option>
                            @endforeach
                        </select>
                    </label>
                    <noscript><button class="dash-button" type="submit">Apply</button></noscript>
                </form>
            </div>
            @if (count(array_filter($monthlyMilk, fn ($value) => $value !== null)))
                <div class="dash-chart dash-chart-area"><canvas id="dashboard-milk-chart" role="img" aria-label="Monthly milk production in {{ $milkYear }}" aria-describedby="milk-monthly-data"></canvas></div>
                <details id="milk-monthly-data" class="dash-chart-data">
                    <summary>Monthly totals</summary>
                    <dl>
                        @foreach ($months as $index => $month)
                            <div><dt>{{ $month }}</dt><dd>{{ $monthlyMilk[$index] === null ? 'No records' : number_format($monthlyMilk[$index], 2).' L' }}</dd></div>
                        @endforeach
                    </dl>
                </details>
            @else
                <p class="dash-empty">No milk production recorded for {{ $milkYear }}.</p>
            @endif
            <dl class="dash-quarters" aria-label="Quarterly production">
                @foreach (array_chunk($monthlyMilk, 3) as $quarter => $values)
                    <div><dt>Q{{ $quarter + 1 }}</dt><dd>{{ count(array_filter($values, fn ($value) => $value !== null)) ? number_format(array_sum($values), 1).' L' : '—' }}</dd></div>
                @endforeach
            </dl>
        </section>

        <section class="dash-card dash-panel" aria-labelledby="pregnancy-title">
            <div class="dash-panel-heading"><div><h2 id="pregnancy-title">Pregnancy distribution</h2><p class="dash-muted">Share of pregnant animals by recorded breeding method</p></div></div>
            @if ($pregnantTotal)
                <div class="dash-donut">
                    <canvas id="dashboard-pregnancy-chart" role="img" aria-label="Pregnant animals by breeding method" aria-describedby="pregnancy-values"></canvas>
                    <div class="dash-donut-label" aria-hidden="true"><strong>{{ number_format($pregnantTotal) }}</strong><span>Pregnant animals</span></div>
                </div>
                <dl id="pregnancy-values" class="dash-legend">
                    @foreach ($pregnancy as $label => $value)
                        <div>
                            <dt><span class="dash-dot" style="background-color: {{ $pregnancyColors[$loop->index] }}" aria-hidden="true"></span>{{ $label }}</dt>
                            <dd class="whitespace-nowrap"><span class="dash-muted mr-2">{{ number_format($value) }} animals</span>{{ number_format($value / $pregnantTotal * 100, 1) }}%</dd>
                        </div>
                    @endforeach
                </dl>
            @else
                <p class="dash-empty">No pregnant animals to summarize.</p>
            @endif
            @if ($liveInventory)
                <p class="dash-muted mt-3">
                    Overall pregnancy rate <strong>{{ number_format($pregnantTotal / $liveInventory * 100, 1) }}%</strong>
                    ({{ number_format($pregnantTotal) }} of {{ number_format($liveInventory) }} live animals).
                </p>
            @endif
        </section>
    </div>

    <div class="dash-charts-secondary">
        <section class="dash-card dash-panel" aria-labelledby="parity-title">
            <div class="dash-panel-heading"><div><h2 id="parity-title">Parity distribution</h2><p class="dash-muted">Animals with a recorded parity</p></div></div>
            @if (array_sum($parities))
                <div class="dash-chart dash-chart-bars"><canvas id="dashboard-parity-chart" role="img" aria-label="Animal counts by parity" aria-describedby="parity-values"></canvas></div>
            @else
                <p class="dash-empty">No parity recorded in the inventory.</p>
            @endif
            <dl id="parity-values" class="dash-parities">
                @foreach ($parities as $label => $count)
                    <div><dt>{{ $label }}</dt><dd>{{ number_format($count) }}</dd></div>
                @endforeach
            </dl>
        </section>

        <section class="dash-card dash-panel" aria-labelledby="classification-title">
            <div class="dash-panel-heading"><div><h2 id="classification-title">Animal classification</h2><p class="dash-muted">Counts by recorded inventory classification</p></div></div>
            <div class="dash-classification-groups">
                @foreach ($classifications as $sex => $group)
                    <section aria-labelledby="classification-{{ $sex }}-title">
                        <div class="dash-classification-heading">
                            <h3 id="classification-{{ $sex }}-title">{{ ucfirst($sex) }} Classification</h3>
                            <strong>{{ number_format(array_sum(array_column($group, 'total'))) }}</strong>
                        </div>
                        @if ($group !== [])
                            <div class="dash-chart dash-chart-classification" style="--classification-height: {{ max(100, count($group) * 30) }}px">
                                <canvas id="dashboard-classification-{{ $sex }}-chart" role="img" aria-label="{{ ucfirst($sex) }} animal counts by classification"
                                        aria-describedby="classification-{{ $sex }}-values"></canvas>
                            </div>
                            <details id="classification-{{ $sex }}-values" class="dash-chart-data">
                                <summary>{{ ucfirst($sex) }} classification counts</summary>
                                <dl>
                                    @foreach ($group as $classification)
                                        <div><dt>{{ $classification['classification'] }}</dt><dd>{{ number_format($classification['total']) }}</dd></div>
                                    @endforeach
                                </dl>
                            </details>
                        @else
                            <p class="dash-empty">No classified {{ $sex }} animals in the inventory.</p>
                        @endif
                    </section>
                @endforeach
            </div>
            @if ($unrecordedClassifications !== [])
                <details class="dash-chart-data">
                    <summary>{{ number_format(array_sum(array_column($unrecordedClassifications, 'total'))) }} classified animals with sex unrecorded</summary>
                    <dl>
                        @foreach ($unrecordedClassifications as $classification)
                            <div><dt>{{ $classification['classification'] }}</dt><dd>{{ number_format($classification['total']) }}</dd></div>
                        @endforeach
                    </dl>
                </details>
            @endif
        </section>
    </div>

    <section class="dash-card dash-panel dash-provinces" aria-labelledby="province-title"
             x-data="{ search: '', column: 'province', descending: false,
                sort(key) {
                    this.descending = this.column === key ? !this.descending : key !== 'province';
                    this.column = key;
                    const rows = Array.from(this.$refs.provinceRows.querySelectorAll('[data-province]'));
                    rows.sort((a, b) => {
                        const first = a.dataset[key], second = b.dataset[key];
                        const comparison = key === 'province' ? first.localeCompare(second) : Number(first) - Number(second);
                        return (this.descending ? -comparison : comparison) || a.dataset.province.localeCompare(b.dataset.province);
                    });
                    this.$refs.provinceRows.append(...rows);
                },
                matches(name) { return name.toLowerCase().includes(this.search.trim().toLowerCase()); },
                get hasMatches() { return Array.from(this.$refs.provinceRows.querySelectorAll('[data-province]')).some(row => this.matches(row.dataset.province)); }
             }">
        <div class="dash-panel-heading">
            <div><h2 id="province-title">Provincial inventory</h2><p class="dash-muted">Live, exited, breedable, pregnant and lactating animals by province</p></div>
            <label class="dash-filter"><span class="sr-only">Search provinces</span><input type="search" x-model="search" placeholder="Search provinces"></label>
        </div>
        <div class="dash-table-wrap">
            <table class="dash-table">
                <thead><tr>
                    @foreach ($provinceColumns as $key => $label)
                        @php($dataKey = \Illuminate\Support\Str::camel($key))
                        <th scope="col" @if ($loop->first) aria-sort="ascending" @endif
                            :aria-sort="column === '{{ $dataKey }}' ? (descending ? 'descending' : 'ascending') : null">
                            <button type="button" @click="sort('{{ $dataKey }}')">
                                {{ $label }}<i class="fa-solid" :class="column === '{{ $dataKey }}' ? (descending ? 'fa-arrow-down' : 'fa-arrow-up') : 'fa-sort'" aria-hidden="true"></i>
                            </button>
                        </th>
                    @endforeach
                </tr></thead>
                <tbody x-ref="provinceRows">
                    @forelse ($provincialSummary as $province)
                        <tr data-province="{{ $province['province'] }}" data-live="{{ $province['live'] }}" data-dead-or-out="{{ $province['dead_or_out'] }}"
                            data-breedable="{{ $province['breedable'] }}" data-pregnant="{{ $province['pregnant'] }}" data-lactating="{{ $province['lactating'] }}"
                            x-show="matches($el.dataset.province)">
                            <th scope="row">{{ $province['province'] }}</th>
                            @foreach (array_keys(array_slice($provinceColumns, 1, null, true)) as $key)
                                <td>{{ number_format($province[$key]) }}</td>
                            @endforeach
                        </tr>
                    @empty
                        <tr><td colspan="6" class="dash-table-empty">No animal records to summarize by province.</td></tr>
                    @endforelse
                </tbody>
            </table>
            <p x-cloak x-show="search.trim() && !hasMatches" role="status" class="dash-empty">No provinces match your search.</p>
        </div>
    </section>

    <div class="dash-charts-primary">
        <section class="dash-card dash-panel" aria-labelledby="cooperative-milk-title">
            <div class="dash-panel-heading"><div><h2 id="cooperative-milk-title">Milk production by cooperative</h2><p class="dash-muted">Annual totals for {{ $milkYear }}</p></div></div>
            <div class="dash-table-wrap overflow-x-auto">
                <table @if ($cooperativeMilk->count() > \App\Support\TablePagination::DEFAULT_SIZE) data-table-pagination @endif class="dash-table">
                    <thead><tr><th scope="col">Cooperative</th><th scope="col">{{ $milkYear }} Total (L)</th></tr></thead>
                    <tbody>
                        @forelse ($cooperativeMilk as $cooperative)
                            <tr><th scope="row">{{ $cooperative->cooperative_name ?: 'Cooperative not assigned' }}</th><td>{{ number_format($cooperative->total_liters, 2) }}</td></tr>
                        @empty
                            <tr><td colspan="2" class="dash-table-empty">No milk production recorded for {{ $milkYear }}.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>
        <section class="dash-card dash-panel" aria-labelledby="quick-actions-title">
            <div class="dash-panel-heading"><div><h2 id="quick-actions-title">Quick Actions</h2><p class="dash-muted">Navigate to a management page</p></div></div>
            <div class="dash-quick-actions">
                @foreach (auth()->user()->role === \App\Models\User::TECHNICIAN ? [
                    [route('ui.monitoring'), 'Monitoring', 'View animal monitoring reports', 'fa-clipboard-list'],
                ] : [
                    [url('/farmers'), 'Farmer Management', 'View farmer records', 'fa-user-plus'],
                    [url('/cooperatives'), 'Cooperatives', 'Manage organizations', 'fa-people-group'],
                    [route('admin.carabao-inventory'), 'Carabao Inventory', 'Manage animal records', 'fa-cow'],
                    [url('/milk'), 'Milk Production', 'View production records', 'fa-droplet'],
                ] as [$url, $label, $description, $icon])
                    <a href="{{ $url }}"><i class="fa-solid {{ $icon }}" aria-hidden="true"></i><span><strong>{{ $label }}</strong><small>{{ $description }}</small></span><i class="fa-solid fa-chevron-right" aria-hidden="true"></i></a>
                @endforeach
            </div>
        </section>
    </div>
</div>

<script type="application/json" id="dashboard-chart-data">{!! \Illuminate\Support\Js::encode([
    'months' => $months, 'milk' => $monthlyMilk, 'pregnancy' => $pregnancy, 'pregnancyColors' => $pregnancyColors, 'parity' => $parities,
    'classifications' => $classifications,
]) !!}</script>
<script defer src="{{ asset('js/chart.umd.min.js') }}"></script>
<script defer src="{{ asset('js/dashboard.js') }}"></script>
@endsection
