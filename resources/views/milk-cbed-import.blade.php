    @php
        $sourceLabels = ['cooperative' => 'Cooperative', 'private-farmers' => 'Private Farmer', 'milk-contacts' => 'Milk Collector / Producer'];
    @endphp
    <dialog id="milk-cbed-import-dialog" aria-labelledby="milk-cbed-import-title"
            @class(['m-auto max-h-[92vh] w-[calc(100%-2rem)] overflow-auto breeding-pane rounded-xl bg-white p-0 shadow-xl backdrop:bg-slate-950/60', 'max-w-7xl' => $preview, 'max-w-xl' => !$preview])
            x-data @if($token || request()->boolean('cbed_import') || $errors->milkCbed->any()) x-init="$el.showModal()" @endif
            @if($token || request()->boolean('cbed_import')) @close="window.location.replace(@js(request()->fullUrlWithoutQuery(['cbed_import', 'cbed_preview', 'cbed_page'])))" @endif>
        <header class="flex items-center justify-between gap-3 border-b p-5">
            <h2 id="milk-cbed-import-title" class="text-xl font-bold text-[#12345a]">Import Milk CBED Excel</h2>
            <button type="button" onclick="this.closest('dialog').close()" class="cbed-close-button" aria-label="Close Excel import">&times;</button>
        </header>
        <div class="space-y-4 p-5">
        @if($errors->milkCbed->any())
            <ul role="alert" class="rounded-lg bg-rose-50 p-4 text-sm text-rose-800">
                @foreach($errors->milkCbed->all() as $error)<li>{{ $error }}</li>@endforeach
            </ul>
        @endif

        <form method="post" enctype="multipart/form-data" action="{{ route('milk.cbed-import.preview') }}" class="dash-card dash-panel">
            @csrf
            <label for="milk-cbed-file" class="block font-semibold text-[#002366]">Excel workbook</label>
            <p class="dash-muted mt-1">Use a workbook with the Milk CBED 2026 or CBED_MILK worksheet.</p>
            <div class="mt-3 flex flex-wrap items-center gap-3">
                <input id="milk-cbed-file" name="file" type="file" accept=".xlsx" required class="max-w-full text-sm">
                <button type="submit" class="dash-button pf-primary">Preview workbook</button>
            </div>
        </form>

        @if($token && !$preview)
            <p class="dash-muted" role="status">This preview has expired. Upload the workbook again.</p>
        @endif

        @if($preview)
            <section id="milk-import-rows" class="dash-card overflow-hidden" aria-labelledby="milk-import-preview-title">
                <div class="dash-panel-heading pf-section-heading">
                    <div>
                        <h2 id="milk-import-preview-title">{{ $preview['sheet'] }} preview</h2>
                        <p class="dash-muted">{{ $preview['name'] }} · {{ number_format($counts['Ready'] ?? 0) }} ready · {{ number_format($counts['Review'] ?? 0) }} need review · {{ number_format($counts['Duplicate'] ?? 0) }} duplicates</p>
                    </div>
                    @if(($counts['Ready'] ?? 0) || ($counts['Review'] ?? 0))
                        <form method="post" action="{{ route('milk.cbed-import.store') }}">
                            @csrf
                            <input type="hidden" name="preview" value="{{ $token }}">
                            <button type="submit" class="dash-button pf-primary">{{ ($counts['Ready'] ?? 0) ? 'Import '.number_format($counts['Ready']).' ready records' : 'Save rows for review' }}</button>
                        </form>
                    @endif
                </div>
                <div class="border-b border-slate-200 px-5 pb-3 text-sm text-slate-600">
                    <p>Column A sets the collection date. All rows use AM, and Milk Traded equals Total Milk Production.</p>
                    @foreach($readyBySource as $source => $entries)
                        <p>{{ $sourceLabels[$source] }} · {{ number_format($entries->count()) }} records · {{ number_format($entries->sum('volume'), 2) }} kg</p>
                    @endforeach
                    <p>Ready rows go into Milk Production. Flagged rows are saved to the review queue and stay out of production totals until approved.</p>
                </div>
                <div class="pf-table-scroll" role="region" aria-label="Milk workbook rows" tabindex="0">
                    <table class="pf-table w-full text-left text-sm">
                        <thead><tr>
                            @foreach(['Row', 'Record Source', 'Cooperative Name', 'Farmer Name', 'Animal ID', 'Collection Date', 'Workbook Period', 'Year', 'AM / PM', 'Production (kg)', 'Cows', 'Price / kg', 'Traded (kg)', 'Value', 'Status'] as $label)
                                <th scope="col" class="pf-table-heading">{{ $label }}</th>
                            @endforeach
                        </tr></thead>
                        <tbody>
                            @forelse($rows as $row)
                                <tr>
                                    <td class="px-3 py-2">{{ $row['line'] }}</td>
                                    <td class="px-3 py-2">{{ $row['source'] === 'milk-contacts' ? ($row['role'] === 'milk-collectors' ? 'Milk Collector' : 'Milk Producer') : ($sourceLabels[$row['source']] ?? '—') }}</td>
                                    <td class="px-3 py-2">{{ $row['company'] ?: '—' }}</td>
                                    <td class="px-3 py-2">{{ $row['name'] ?: '—' }}</td>
                                    <td class="px-3 py-2">{{ $row['animal'] ?: '—' }}</td>
                                    <td class="whitespace-nowrap px-3 py-2">{{ $row['date'] ? \App\Support\PrivateFarmerWorkbook::displayDate($row['date']) : '—' }}</td>
                                    <td class="whitespace-nowrap px-3 py-2">{{ $row['period'] ?: '—' }}</td>
                                    <td class="px-3 py-2">{{ $row['date'] ? substr($row['date'], 0, 4) : '—' }}</td>
                                    <td class="px-3 py-2">AM</td>
                                    <td class="px-3 py-2">{{ $row['volume'] === null ? '—' : number_format($row['volume'], 2) }}</td>
                                    <td class="px-3 py-2">{{ $row['heads'] ?? '—' }}</td>
                                    <td class="px-3 py-2">{{ $row['price'] === null ? '—' : '₱'.number_format($row['price'], 2) }}</td>
                                    <td class="px-3 py-2">{{ $row['volume'] === null ? '—' : number_format($row['volume'], 2) }}</td>
                                    <td class="px-3 py-2">{{ $row['volume'] === null || $row['price'] === null ? '—' : '₱'.number_format($row['volume'] * $row['price'], 2) }}</td>
                                    <td class="min-w-44 px-3 py-2"><strong>{{ $row['status'] }}</strong>@if($row['note'])<p class="text-xs text-slate-600">{{ $row['note'] }}</p>@endif</td>
                                </tr>
                            @empty
                                <tr><td colspan="15" class="px-4 py-6">The worksheet has no milk records.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                <div class="flex flex-wrap items-center justify-between gap-2 border-t px-5 py-3">
                    <span class="text-sm text-slate-600">Page {{ $rows->currentPage() }} of {{ $rows->lastPage() }}</span>
                    <div class="flex gap-2">
                        @if($rows->previousPageUrl())<a class="dash-button" href="{{ $rows->previousPageUrl() }}">Previous</a>@endif
                        @if($rows->nextPageUrl())<a class="dash-button" href="{{ $rows->nextPageUrl() }}">Next</a>@endif
                    </div>
                </div>
            </section>
        @endif
        </div>
    </dialog>
