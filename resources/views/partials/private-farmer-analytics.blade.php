<section class="border-y border-slate-200 bg-slate-50 px-5 py-5" aria-labelledby="private-analytics-heading">
    <h4 id="private-analytics-heading" class="mb-4 text-base font-bold text-[#12345a]">{{ $analytics['title'] ?? $tabTitle.' Analytics' }}</h4>
    @if ($analytics)
        <dl class="grid grid-cols-2 gap-3 lg:grid-cols-4">
            @foreach ($analytics['cards'] as $label => $value)
                <div class="rounded-xl border border-slate-200 border-t-4 border-t-[#0786a5] bg-white p-4">
                    <dt class="text-xs font-semibold text-slate-600">{{ $label }}</dt>
                    <dd class="mt-2 break-words text-lg font-bold tabular-nums text-[#12345a] sm:text-2xl">{{ $value }}</dd>
                </div>
            @endforeach
        </dl>

        <figure class="mt-4 rounded-xl border border-slate-200 bg-white p-4 sm:p-5">
            <figcaption>
                <h5 class="font-semibold text-[#12345a]">{{ $analytics['chartTitle'] }}</h5>
                <p class="mt-1 text-xs text-slate-600">{{ $analytics['chartNote'] }}</p>
            </figcaption>
            @if ($analytics['series'] !== [])
                @php($peak = max(1, max($analytics['series'])))
                <ol class="mt-4 grid gap-3">
                    @foreach ($analytics['series'] as $period => $value)
                        <li class="grid grid-cols-[4.75rem_1fr_minmax(3rem,auto)] items-center gap-2 text-xs sm:grid-cols-[5.5rem_1fr_minmax(4rem,auto)] sm:gap-3 sm:text-sm">
                            <span class="font-medium text-slate-700">{{ $analytics['unit'] ? \Illuminate\Support\Carbon::createFromFormat('!Y-m', $period)->format('M Y') : $period }}</span>
                            <div class="h-3 overflow-hidden rounded-full bg-slate-100" aria-hidden="true">
                                <div class="h-full rounded-full bg-gradient-to-r from-[#0b5e8b] to-[#0786a5]" style="width: {{ $value / $peak * 100 }}%"></div>
                            </div>
                            <span class="text-right font-semibold tabular-nums text-[#12345a]">{{ number_format($value, $analytics['unit'] ? 2 : 0) }}{{ $analytics['unit'] ? ' '.$analytics['unit'] : '' }}</span>
                        </li>
                    @endforeach
                </ol>
            @else
                <p class="mt-4 text-sm text-slate-600">No dated records to chart.</p>
            @endif
        </figure>
    @else
        <p class="text-sm text-slate-600">Analytics will appear when this worksheet has records.</p>
    @endif
</section>
