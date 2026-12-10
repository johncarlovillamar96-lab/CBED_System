<dl class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
    @foreach ([
        'Collection records' => [number_format($milkTotals->records ?? 0), null, null],
        'Milk produced' => [number_format($milkTotals->production ?? 0, 2), 'kg', null],
        'Milk traded' => [number_format($milkTotals->traded ?? 0, 2), 'kg', null],
        'Total Value of Milk Production' => ['₱'.number_format($milkTotals->total_value ?? 0, 2), null, 'Production × average price per kilogram'],
    ] as $label => [$value, $unit, $description])
        <div class="dash-card dash-kpi">
            <dt class="text-sm font-semibold text-slate-600">{{ $label }}</dt>
            <dd>
                <p @class(['dash-kpi-value', '!text-3xl' => mb_strlen($value) > 8])>{{ $value }} @if($unit)<span class="dash-kpi-unit">{{ $unit }}</span>@endif</p>
                @if($description)<p class="dash-muted">{{ $description }}</p>@endif
            </dd>
        </div>
    @endforeach
</dl>
