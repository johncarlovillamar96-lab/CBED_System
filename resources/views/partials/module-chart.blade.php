<article class="dash-card min-w-0 overflow-hidden" data-module-chart data-type="{{ $type }}" data-unit="{{ $unit }}" @if($navy ?? false) data-chart-navy @endif>
    <x-breeding-panel-heading :title="$title" :icon="$type === 'line' ? 'fa-regular fa-calendar' : 'fa-solid fa-chart-simple'" :tone="$type === 'line' && !($navy ?? false) ? 'green' : 'blue'">{{ $unit }}</x-breeding-panel-heading>
    <div class="p-5">
    <div class="module-chart-plot dash-chart {{ $type === 'line' ? 'dash-chart-area' : 'dash-chart-bars' }}" hidden><canvas role="img" aria-label="{{ $title }}. See chart values for the underlying data."></canvas></div>
    @php($chartValues = array_filter($values ?? [], fn ($value) => $value !== null && (float) $value > 0))
    <p class="module-chart-empty rounded-lg bg-slate-50 px-4 py-6 text-center text-sm text-slate-500" @if(!empty($chartValues)) hidden @endif>{{ $emptyMessage ?? 'No matching data for this chart.' }}</p>
    <details class="dash-muted mt-3" @if(empty($chartValues)) hidden @endif>
        <summary class="cursor-pointer">Chart values</summary>
        <dl class="dash-legend">
            @foreach($chartValues as $label => $value)
                @continue($value === null)
                <div><dt>{{ $label }}</dt><dd data-value="{{ $value }}">{{ number_format((float) $value, 2) }} {{ $unit }}</dd></div>
            @endforeach
        </dl>
    </details>
    </div>
</article>
