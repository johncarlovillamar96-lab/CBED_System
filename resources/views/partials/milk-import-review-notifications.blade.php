@php
    $reviewGroups = $milkReviews->groupBy(fn ($row) => $row['company'] ?: 'Unassigned cooperative / farm')->sortKeys(SORT_NATURAL | SORT_FLAG_CASE);
@endphp
<details class="relative z-40">
    <summary aria-label="Milk import review notifications, {{ $milkReviews->count() }} rows need review" title="Milk import review notifications"
             class="flex cursor-pointer list-none items-center gap-2 rounded-xl border border-amber-200 bg-amber-50 px-4 py-2 text-sm font-semibold text-amber-900 shadow-sm">
        <i class="fa-solid fa-bell" aria-hidden="true"></i>
        <span class="rounded-full bg-white px-2 py-0.5 tabular-nums">{{ number_format($milkReviews->count()) }}</span>
    </summary>
    <div class="absolute right-0 mt-2 max-h-[70vh] w-[min(90vw,28rem)] overflow-auto rounded-xl border border-slate-200 bg-white p-4 shadow-xl">
        <h2 class="font-bold text-slate-900">Milk import rows awaiting review</h2>
        <a class="text-sm font-semibold text-blue-800 hover:underline" href="{{ route('milk.cbed-import.reviews') }}">View review queue</a>
        @foreach($reviewGroups as $company => $rows)
            <div class="mt-3 rounded-lg border border-amber-100 bg-amber-50 p-3">
                <h3 class="font-semibold text-slate-900">{{ $company }}</h3>
                <p class="mt-1 text-xs font-semibold text-amber-900">{{ $rows->count() }} {{ Str::plural('row', $rows->count()) }} awaiting review</p>
                <ul class="mt-2 space-y-1 text-xs text-slate-700">
                    @foreach($rows as $row)
                        <li>
                            <a class="font-semibold text-blue-800 hover:underline" href="{{ route('milk.cbed-import.reviews', $row['id']) }}">Workbook row {{ $row['row'] }}</a>
                            · {{ $row['farmer'] ?: 'Farmer unavailable' }}@if($row['animal']) · {{ $row['animal'] }}@endif
                        </li>
                    @endforeach
                </ul>
            </div>
        @endforeach
    </div>
</details>
