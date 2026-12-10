@extends('layouts.admin')
@section('title', 'Milk CBED Import Review')
@section('workspaceBodyClass', 'dashboard-workspace')
@include('partials.breeding-directory-assets')

@section('content')
    <div class="livestock-dashboard private-farmer-workspace">
        <x-breeding-page-header title="Milk CBED Import Review" breadcrumb="Milk Production">
            <a class="dash-button" href="{{ isset($row) ? route('milk.cbed-import.reviews') : route('ui.milk') }}">{{ isset($row) ? 'Back to review queue' : 'Back to Milk Production' }}</a>
        </x-breeding-page-header>

        @if(session('success'))
            <p role="status" class="rounded-lg bg-emerald-50 p-4 text-sm text-emerald-800">{{ session('success') }}</p>
        @endif
        @if($errors->any())
            <ul role="alert" class="rounded-lg bg-rose-50 p-4 text-sm text-rose-800">
                @foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach
            </ul>
        @endif

        @if(isset($pending))
            <section class="dash-card overflow-hidden" aria-labelledby="milk-review-queue">
                <div class="dash-panel-heading pf-section-heading">
                    <div>
                        <h2 id="milk-review-queue">Rows awaiting review</h2>
                        <p class="dash-muted">{{ number_format($pending->total()) }} pending. These rows are excluded from Milk Production totals until approved.</p>
                    </div>
                </div>
                <div class="pf-table-scroll" role="region" aria-label="Milk import review queue" tabindex="0">
                    <table class="pf-table w-full text-left text-sm">
                        <thead><tr>
                            @foreach(['Workbook row', 'Cooperative / Farm', 'Farmer', 'Animal ID', 'Collection date', 'Production (kg)', 'Review reason', 'Action'] as $label)
                                <th scope="col" class="pf-table-heading">{{ $label }}</th>
                            @endforeach
                        </tr></thead>
                        <tbody>
                            @forelse($pending as $review)
                                @php
                                    $item = json_decode($review->entry, true, 512, JSON_THROW_ON_ERROR);
                                @endphp
                                <tr>
                                    <td class="px-3 py-2"><strong>{{ $review->source_row }}</strong><span class="block text-xs text-slate-500">{{ $review->workbook }}</span></td>
                                    <td class="px-3 py-2">{{ $item['company'] ?: '—' }}</td>
                                    <td class="px-3 py-2">{{ $item['name'] ?: '—' }}</td>
                                    <td class="px-3 py-2">{{ $item['animal'] ?: '—' }}</td>
                                    <td class="whitespace-nowrap px-3 py-2">{{ \App\Support\PrivateFarmerWorkbook::displayDate($item['date']) }}</td>
                                    <td class="px-3 py-2 text-right tabular-nums">{{ $item['volume'] === null ? '—' : number_format($item['volume'], 2) }}</td>
                                    <td class="px-3 py-2">{{ $item['note'] }}</td>
                                    <td class="px-3 py-2"><a class="dash-button pf-action" href="{{ route('milk.cbed-import.reviews', $review->id) }}">Review row</a></td>
                                </tr>
                            @empty
                                <tr><td colspan="8" class="px-5 py-6">No rows are waiting for review.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                @if($pending->hasPages())
                    <div class="flex items-center justify-between gap-3 border-t px-5 py-3">
                        <span class="dash-muted">Page {{ $pending->currentPage() }} of {{ $pending->lastPage() }}</span>
                        <div class="flex gap-2">
                            @if($pending->previousPageUrl())<a class="dash-button" href="{{ $pending->previousPageUrl() }}">Previous</a>@endif
                            @if($pending->nextPageUrl())<a class="dash-button" href="{{ $pending->nextPageUrl() }}">Next</a>@endif
                        </div>
                    </div>
                @endif
            </section>
        @else
            <section class="dash-card dash-panel" aria-labelledby="milk-review-row">
                <div class="dash-panel-heading">
                    <div>
                        <h2 id="milk-review-row">Workbook row {{ $row->source_row }}</h2>
                        <p class="dash-muted">{{ $row->workbook }} · {{ $row->worksheet }}</p>
                    </div>
                </div>
                <p class="rounded-lg bg-amber-50 p-3 text-sm text-amber-900">{{ $entry['note'] }}</p>

                @if($existing || $related->isNotEmpty())
                    <div class="mt-4 dash-table-wrap">
                        <table class="dash-table" aria-label="Related milk entries">
                            <thead><tr><th scope="col">Related entry</th><th scope="col">Production (kg)</th><th scope="col">Cows</th><th scope="col">Price / kg</th></tr></thead>
                            <tbody>
                                @if($existing)
                                    <tr><th scope="row">Already imported</th><td>{{ number_format($existing->total_liters, 2) }}</td><td>{{ $existing->number_of_cows ?? '—' }}</td><td>₱{{ number_format($existing->price_per_kg, 2) }}</td></tr>
                                @endif
                                @foreach($related as $match)
                                    @php
                                        $item = json_decode($match->entry, true, 512, JSON_THROW_ON_ERROR);
                                    @endphp
                                    <tr>
                                        <th scope="row">
                                            @if($match->status === 'pending')
                                                <a class="pf-profile-link" href="{{ route('milk.cbed-import.reviews', $match->id) }}">Workbook row {{ $match->source_row }}</a>
                                            @else
                                                Workbook row {{ $match->source_row }} ({{ $match->status }})
                                            @endif
                                        </th>
                                        <td>{{ number_format($item['volume'], 2) }}</td><td>{{ $item['heads'] ?? '—' }}</td><td>₱{{ number_format($item['price'], 2) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif

                <form class="mt-4" method="post" action="{{ route('milk.cbed-import.resolve', $row->id) }}">
                    @csrf
                    <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
                        @foreach(['company' => 'Cooperative / Farm', 'name' => 'Farmer Name', 'animal' => 'Animal ID', 'period' => 'Workbook Period'] as $field => $label)
                            <label class="pf-label">{{ $label }}<input class="pf-input" name="{{ $field }}" value="{{ old($field, $entry[$field]) }}" @if($field === 'name') required maxlength="160" @else maxlength="255" @endif></label>
                        @endforeach
                        <label class="pf-label">Workbook Category
                            <select class="pf-input" name="category">
                                <option value="">Select category</option>
                                <option value="Milk Producer" @selected(old('category', $entry['original'][1] ?? '') === 'Milk Producer')>Milk Producer</option>
                                <option value="Milk Collector" @selected(old('category', $entry['original'][1] ?? '') === 'Milk Collector')>Milk Collector</option>
                            </select>
                        </label>
                        <label class="pf-label">Collection Date<input class="pf-input" name="date" type="date" value="{{ old('date', $entry['date']) }}" required></label>
                        <label class="pf-label">Production (kg)<input class="pf-input" name="volume" type="number" min="0" max="999999.99" step="0.01" value="{{ old('volume', $entry['volume']) }}" required></label>
                        <label class="pf-label">Number of Cows<input class="pf-input" name="heads" type="number" min="0" max="4294967295" step="1" value="{{ old('heads', $entry['heads']) }}"></label>
                        <label class="pf-label">Price per kg (₱)<input class="pf-input" name="price" type="number" min="0" max="99999999.99" step="0.01" value="{{ old('price', $entry['price']) }}" required></label>
                    </div>
                    <div class="mt-4 flex flex-wrap gap-2">
                        <button type="submit" name="action" value="import" class="dash-button pf-primary">Approve and import</button>
                        @if($existing)
                            <button type="submit" name="action" value="duplicate" class="dash-button" formnovalidate>Mark as duplicate</button>
                        @endif
                    </div>
                </form>
            </section>
        @endif
    </div>
@endsection
