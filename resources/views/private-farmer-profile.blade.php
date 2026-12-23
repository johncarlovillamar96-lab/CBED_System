@extends('layouts.admin')
@section('title', 'Private Farmer Profile | CBED')
@section('page-heading', 'Private Farmer Profile')
@section('inlineCalfDropNotifications', '1')
@section('workspaceBodyClass', 'dashboard-workspace')

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/dashboard.css') }}">
    <link rel="stylesheet" href="{{ asset('css/private-farmers.css') }}">
@endpush

@if ($tab === 'dashboard')
    @include('partials.module-dashboard-assets')
@endif

@section('content')
    @if ($tab !== 'dashboard' && !($databaseMilk ?? false))
    @php
        $worksheetUrl = [
            'contact' => $farmer->id, 'tab' => $tab,
            'sheet' => $sheetIndex, 'per_page' => $records->perPage(),
        ] + ($tab === 'milk' ? ['milk_view' => 'workbook'] : []);
        $tableUrl = $worksheetUrl + ['q' => $search, 'column' => $searchColumn, 'sort' => $sort, 'direction' => $direction];
        $returnUrl = route('ui.private-farmers.profile', $tableUrl + ['page' => $records->currentPage()]).'#private-worksheet';
        $editing = $selectedRow !== null && $mode === 'edit';
        $recordAction = route('ui.private-farmers.records.store', ['contact' => $farmer->id, 'tab' => $tab]);
        $ageColumn = $tab === 'inventory'
            ? array_search('age (mo.)', array_map(fn ($label) => strtolower(trim((string) $label)), $sheet['headers'] ?? []), true)
            : false;
        $displayHeaders = array_replace($sheet['headers'] ?? [], $columns);
        $dateColumns = array_filter($displayHeaders, [\App\Support\PrivateFarmerWorkbook::class, 'isDateColumn']);
        $calvingIntervalColumns = array_filter($displayHeaders, fn ($label) => preg_match('/^calving interval\b/i', trim((string) $label)));
        $displayRecordValue = static function ($field, $value) use ($ageColumn, $dateColumns, $calvingIntervalColumns) {
            if (isset($dateColumns[$field])) {
                return \App\Support\PrivateFarmerWorkbook::displayDate($value);
            }
            if (isset($calvingIntervalColumns[$field]) && is_numeric($value) && is_finite((float) $value)) {
                return number_format((float) $value, 0, '.', '');
            }
            if ($field !== $ageColumn || !is_numeric($value) || !is_finite((float) $value) || $value < 0) {
                return $value ?? '—';
            }
            $months = (int) $value;
            $years = intdiv($months, 12);
            $remainingMonths = $months % 12;
            if ($years === 0) {
                return $remainingMonths.' mo';
            }

            return $years.($years === 1 ? ' yr' : ' yrs').($remainingMonths ? ' '.$remainingMonths.' mo' : '');
        };
    @endphp
    @endif
<div class="livestock-dashboard private-farmer-workspace">
    <header class="dash-header">
        <div class="min-w-0">
            <p class="dash-breadcrumb"><a class="pf-profile-link" href="{{ route('ui.private-farmers') }}"><i class="fa-solid fa-arrow-left" aria-hidden="true"></i> Private Farmers</a></p>
            <h1>{{ $farmer->name }}</h1>
        </div>
        <div class="pf-actions print:hidden">
            <a class="dash-button" href="{{ route('ui.private-farmers.print', $farmer->id) }}"><i class="fa-solid fa-print" aria-hidden="true"></i> Print animal summary</a>
            @if ($hasWorkbook)
                <a class="dash-button" href="{{ route('ui.private-farmers.export', $farmer->id) }}"><i class="fa-solid fa-download" aria-hidden="true"></i> Export Workbook</a>
            @endif
            @if (auth()->user()->isAdmin())
                <button type="button" class="dash-button pf-primary" onclick="document.getElementById('private-workbook-import').showModal()" aria-haspopup="dialog" aria-controls="private-workbook-import">
                    <i class="fa-solid fa-upload" aria-hidden="true"></i> Import Workbook
                </button>
            @endif
        </div>
    </header>

    @if (auth()->user()->isAdmin())
        <dialog id="private-workbook-import" aria-labelledby="private-workbook-title"
                class="pf-dialog m-auto w-[94vw] max-w-lg p-0"
                @error('file') x-data x-init="$el.showModal()" @enderror>
            <form method="post" enctype="multipart/form-data" action="{{ route('ui.private-farmers.import', $farmer->id) }}"
                  x-data="{ importing: false }" @submit="importing = true" :aria-busy="importing">
                @csrf
                <div class="flex items-center justify-between border-b p-5">
                    <h2 id="private-workbook-title" class="text-lg font-bold">Import Workbook</h2>
                    <button type="button" class="cbed-close-button" onclick="this.closest('dialog').close()" aria-label="Close">&times;</button>
                </div>
                <div class="space-y-3 p-5">
                    <p class="pf-import-note">Importing a workbook replaces this profile’s previous workbook data.</p>
                    <label class="pf-file-field">Excel workbook
                        <input type="file" name="file" accept=".xlsx,.xlsm" required aria-describedby="private-workbook-formats" class="pf-file">
                        <span id="private-workbook-formats" class="dash-muted">.xlsx or .xlsm, up to 50 MB</span>
                    </label>
                    @error('file')<p role="alert" class="text-sm text-rose-700">{{ $message }}</p>@enderror
                </div>
                <div class="flex justify-end gap-2 border-t p-4">
                    <button type="button" class="dash-button" onclick="this.closest('dialog').close()" :disabled="importing">Cancel</button>
                    <button class="dash-button pf-primary" type="submit" :disabled="importing" x-text="importing ? 'Importing…' : 'Import Workbook'">Import Workbook</button>
                </div>
            </form>
        </dialog>
    @endif

    <section class="dash-card dash-panel" aria-labelledby="farmer-details">
        <div class="dash-panel-heading"><h2 id="farmer-details">Farmer Details</h2></div>
        <dl class="pf-details">
            @foreach (['herd_code' => 'Herd Code', 'barangay' => 'Barangay', 'municipality' => 'Municipality', 'province' => 'Province', 'phone' => 'Phone Number'] as $field => $label)
                <div>
                    <dt>{{ $label }}</dt>
                    <dd>
                        @if ($field === 'phone' && filled($farmer->phone))
                            <a class="pf-profile-link" href="tel:{{ preg_replace('/[^0-9+]/', '', $farmer->phone) }}">{{ $farmer->phone }}</a>
                        @else
                            {{ filled($farmer->{$field}) ? $farmer->{$field} : '—' }}
                        @endif
                    </dd>
                </div>
            @endforeach
        </dl>
    </section>

    <section class="dash-card" aria-labelledby="farmer-animal-management">
        <div class="dash-panel-heading pf-section-heading"><h2 id="farmer-animal-management">Animal Management</h2></div>
        <nav class="pf-tabs" aria-label="Animal Management">
            @foreach (['dashboard' => ['Dashboard']] + $tabs as $key => [$label])
                <a href="{{ route('ui.private-farmers.profile', ['contact' => $farmer->id, 'tab' => $key, 'per_page' => isset($records) ? $records->perPage() : \App\Support\TablePagination::size(request())]) }}#farmer-animal-management"
                   @if ($tab === $key) aria-current="page" @endif
                   class="pf-tab">
                    {{ $label }}
                </a>
            @endforeach
        </nav>

        @if ($tab === 'milk')
            <nav class="pf-tabs pf-worksheets" aria-label="Milk Production sources">
                <a class="pf-tab" @if($databaseMilk ?? false) aria-current="page" @endif href="{{ route('ui.private-farmers.profile', ['contact' => $farmer->id, 'tab' => 'milk', 'per_page' => $records->perPage()]) }}#private-milk-records">Milk Production Records</a>
                <a class="pf-tab" @unless($databaseMilk ?? false) aria-current="page" @endunless href="{{ route('ui.private-farmers.profile', ['contact' => $farmer->id, 'tab' => 'milk', 'milk_view' => 'workbook', 'per_page' => $records->perPage()]) }}#private-worksheet">Workbook Worksheets</a>
            </nav>
        @endif

        @if ($tab === 'dashboard')
            <div class="p-5" aria-labelledby="private-farmer-breeding-summary">
                <h3 id="private-farmer-breeding-summary" class="mb-3 font-semibold text-[#002366]">Breeding summary</h3>
                <dl class="grid gap-4 sm:grid-cols-3">
                    @foreach ($breedingTotals as $label => $total)
                        <div class="dash-card dash-kpi">
                            <dt class="text-sm font-semibold text-slate-600">{{ $label }}</dt>
                            <dd class="dash-kpi-value">{{ number_format($total) }}</dd>
                        </div>
                    @endforeach
                </dl>
            </div>
            <section class="border-t border-slate-200 p-5" aria-labelledby="private-farmer-milk-summary">
                <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
                    <h3 id="private-farmer-milk-summary" class="font-semibold text-[#002366]">Milk Production</h3>
                    <a class="dash-button pf-action" href="{{ route('ui.private-farmers.profile', ['contact' => $farmer->id, 'tab' => 'milk']) }}#private-milk-records">View milk records</a>
                </div>
                @include('partials.private-farmer-milk-totals')
                <div class="mt-6 flex flex-wrap items-end justify-between gap-3">
                    <div>
                        <h4 class="font-semibold text-[#002366]">Milk production per month</h4>
                        <p class="dash-muted">Total milk produced in {{ $productionYear }}, grouped by record date.</p>
                    </div>
                    <form method="get" action="{{ route('ui.private-farmers.profile', $farmer->id) }}" class="flex items-end gap-2">
                        <input type="hidden" name="tab" value="dashboard">
                        <label for="milk-production-year" class="text-sm font-medium text-slate-700">Year</label>
                        <input id="milk-production-year" class="pf-input w-24" type="number" name="year" min="1900" max="2100" value="{{ $productionYear }}">
                        <button class="dash-button pf-action" type="submit">View</button>
                    </form>
                </div>
                <div class="mt-4 grid gap-4 xl:grid-cols-[minmax(0,1.8fr)_minmax(18rem,1fr)]">
                    @include('partials.module-chart', ['type' => 'line', 'title' => "Monthly milk production ($productionYear)", 'unit' => 'L', 'values' => $monthlyMilkProduction, 'navy' => true])
                    @include('partials.module-chart', ['type' => 'doughnut', 'title' => 'Breedable, lactating, and pregnant', 'unit' => 'animals', 'values' => $breedingTotals])
                </div>
            </section>
        @elseif ($databaseMilk ?? false)
            @include('partials.private-farmer-milk-records')
        @else
        <div id="private-worksheet" class="dash-panel-heading pf-section-heading">
            <div>
            <h3>{{ $tabTitle }}</h3>
                <p class="dash-muted"><strong>{{ number_format($records->total()) }}</strong> matching {{ Str::plural('record', $records->total()) }}</p>
            </div>
            <div class="flex flex-wrap gap-2 print:hidden">
            @if (auth()->user()->isAdmin())
                <button type="button" class="dash-button pf-primary"
                        onclick="document.getElementById('private-record-entry').showModal()" aria-haspopup="dialog" aria-controls="private-record-entry"
                        @if ($editing) hidden @endif>
                    <i class="fa-solid fa-plus" aria-hidden="true"></i> Add Record
                </button>
            @endif
            </div>
        </div>
        @if (auth()->user()->isAdmin())
            @php
                $recordHeaders = array_values($sheet['headers'] ?? $columns);
                $recordSheet = $sheet['title'] ?? \App\Support\PrivateFarmerWorkbook::sheetNames($tab)[0];
            @endphp
            <dialog id="private-record-entry" aria-labelledby="private-record-title"
                    class="pf-dialog m-auto w-[94vw] max-w-3xl p-0"
                    @if ($editing || $errors->privateRecord->any() && $mode !== 'delete') x-data x-init="$el.showModal()" @endif>
                <form method="post" action="{{ $recordAction }}">
                    @csrf
                    @if ($editing)
                        @method('PATCH')
                        <input type="hidden" name="record" value="{{ $selectedIndex }}">
                        <input type="hidden" name="revision" value="{{ $revision }}">
                    @endif
                    <input type="hidden" name="sheet_title" value="{{ $recordSheet }}">
                    <header class="flex items-center justify-between gap-3 border-b p-5">
                        <h2 id="private-record-title" class="text-lg font-bold text-[#12345a]">{{ $editing ? 'Edit Record' : 'Add Record' }} · {{ $tabTitle }}</h2>
                        <button type="button" onclick="this.closest('dialog').close()" class="cbed-close-button" aria-label="Close">&times;</button>
                    </header>
                    @if ($errors->privateRecord->any())
                        <ul role="alert" class="mx-5 mt-4 rounded-lg bg-rose-50 p-3 text-sm text-rose-800">
                            @foreach ($errors->privateRecord->all() as $message)<li>{{ $message }}</li>@endforeach
                        </ul>
                    @endif
                    <div class="grid gap-4 p-5 sm:grid-cols-2">
                        @foreach ($recordHeaders as $column => $label)
                            @if (filled($label))
                                <label class="block text-sm font-medium">
                                    {{ $label }}
                                    @if (count(array_keys($recordHeaders, $label, true)) > 1)
                                        <span class="text-slate-500">({{ \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($column + 1) }})</span>
                                    @endif
                                    <input name="values[{{ $column }}]" value="{{ old('values.'.$column, $editing ? $selectedRow[$column] ?? '' : '') }}" maxlength="1000"
                                           class="pf-input mt-1">
                                </label>
                            @endif
                        @endforeach
                    </div>
                    <footer class="flex justify-end gap-2 border-t p-4">
                        @if ($editing)
                            <a class="dash-button" href="{{ $returnUrl }}">Cancel</a>
                        @else
                            <button type="button" class="dash-button" onclick="this.closest('dialog').close()">Cancel</button>
                        @endif
                        <button type="submit" class="dash-button pf-primary">Save Record</button>
                    </footer>
                </form>
            </dialog>
        @endif
        @if ($selectedRow !== null && ($mode === 'view' || ($mode === 'delete' && auth()->user()->isAdmin())))
            <dialog x-data x-init="$el.showModal()" class="pf-dialog m-auto w-[94vw] max-w-3xl p-5" aria-labelledby="private-record-details">
                <h2 id="private-record-details" class="mb-4 text-lg font-bold">{{ $mode === 'delete' ? 'Delete Record' : 'Record Details' }}</h2>
                <dl class="pf-details">
                    @foreach ($displayHeaders as $field => $label)
                        @if (filled($label) && filled($selectedRow[$field] ?? null))
                            <div>
                                <dt>{{ $label }}</dt>
                                <dd @class(['whitespace-nowrap' => $field === $ageColumn || isset($dateColumns[$field])])>{{ $displayRecordValue($field, $selectedRow[$field]) }}</dd>
                            </div>
                        @endif
                    @endforeach
                </dl>
                @if ($mode === 'delete')
                    <form method="post" action="{{ $recordAction }}" class="mt-5 flex justify-end gap-2">
                        @csrf
                        @method('DELETE')
                        <input type="hidden" name="record" value="{{ $selectedIndex }}">
                        <input type="hidden" name="revision" value="{{ $revision }}">
                        <input type="hidden" name="sheet_title" value="{{ $sheet['title'] }}">
                        <a class="dash-button" href="{{ $returnUrl }}">Cancel</a>
                        <button type="submit" class="dash-button pf-danger">Delete Record</button>
                    </form>
                @else
                    <div class="mt-5 flex justify-end"><a class="dash-button" href="{{ $returnUrl }}">Close</a></div>
                @endif
            </dialog>
        @endif
        @if (count($sheets) > 1)
            <nav class="pf-tabs pf-worksheets" aria-label="Workbook worksheets">
                @foreach ($sheets as $index => $option)
                    <a class="pf-tab" @if ($index === $sheetIndex) aria-current="page" @endif
                       href="{{ route('ui.private-farmers.profile', array_replace($worksheetUrl, ['sheet' => $index])) }}#private-worksheet">{{ $option['title'] }}</a>
                @endforeach
            </nav>
        @endif
        @if (in_array($tab, ['calves', 'milk'], true))
            @include('partials.private-farmer-analytics', ['analytics' => $analytics, 'tabTitle' => $tabTitle])
        @endif
            <form method="get" action="{{ route('ui.private-farmers.profile', $farmer->id) }}#private-worksheet" data-auto-filters class="pf-toolbar pf-worksheet-toolbar print:hidden">
                @foreach (array_diff_key($worksheetUrl + ['sort' => $sort, 'direction' => $direction], ['contact' => true]) as $field => $value)
                    <input type="hidden" name="{{ $field }}" value="{{ $value }}">
                @endforeach
                <label class="pf-label">
                    Search records
                    <input type="search" name="q" value="{{ $search }}" placeholder="Search the selected tab" class="pf-input">
                </label>
                <label class="pf-label">
                    Column
                    <select name="column" class="pf-input">
                        <option value="-1">All columns</option>
                        @foreach ($columns as $field => $label)
                            @if (filled($label))
                                <option value="{{ $field }}" @selected((string) $field === (string) $searchColumn)>{{ $label }}</option>
                            @endif
                        @endforeach
                    </select>
                </label>
                <a class="dash-button pf-clear" href="{{ route('ui.private-farmers.profile', $worksheetUrl) }}#private-worksheet">Clear Filters</a>
                <noscript><button type="submit" class="dash-button">Apply Filters</button></noscript>
            </form>
        <div class="pf-table-scroll" tabindex="0" role="region" aria-label="{{ $tabTitle }} records">
            <table data-mobile-table-disabled class="pf-table w-full min-w-[34rem] text-left text-sm">
                <thead>
                    <tr>
                        <th scope="col" class="pf-table-heading">No.</th>
                        @foreach ($columns as $field => $label)
                            @if (filled($label))
                                @php($sortUrl = route('ui.private-farmers.profile', array_replace($tableUrl, ['sort' => $field, 'direction' => (string) $field === $sort && $direction === 'asc' ? 'desc' : 'asc'])))
                                <x-private-farmer-sort :field="$field" :sort="$sort" :direction="$direction" :href="$sortUrl.'#private-worksheet'" :class="isset($calvingIntervalColumns[$field]) ? 'text-center' : ''">{{ $label }}</x-private-farmer-sort>
                            @else
                                <th scope="col" class="pf-table-heading"></th>
                            @endif
                        @endforeach
                        @if ($sheet)<th scope="col" class="pf-table-heading print:hidden">Actions</th>@endif
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($records as $recordIndex => $record)
                        <tr>
                            <td class="px-5 py-3">{{ $records->firstItem() + $loop->index }}</td>
                            @foreach ($columns as $field => $label)
                                <td @class(['px-5 py-3', 'whitespace-nowrap' => $field === $ageColumn || isset($dateColumns[$field]), 'text-center' => isset($calvingIntervalColumns[$field])])>{{ $displayRecordValue($field, data_get($record, $field)) }}</td>
                            @endforeach
                            @if ($sheet)
                                <td class="whitespace-nowrap px-5 py-3 print:hidden">
                                    <div class="farmer-row-actions">
                                        <label class="farmer-row-action-select">
                                            <span class="sr-only">Action for record {{ $records->firstItem() + $loop->index }}</span>
                                            <select class="dash-button" onchange="const url = this.value; this.selectedIndex = 0; if (url) window.location.assign(url)">
                                                <option value="" disabled selected>Choose action</option>
                                                @foreach (auth()->user()->isAdmin() ? ['view', 'edit', 'delete'] : ['view'] as $action)
                                                    <option value="{{ route('ui.private-farmers.profile', $tableUrl + ['page' => $records->currentPage(), 'mode' => $action, 'record' => $recordIndex, 'revision' => $revision]) }}">{{ ucfirst($action) }} record</option>
                                                @endforeach
                                            </select>
                                            <i class="fa-solid fa-chevron-down" aria-hidden="true"></i>
                                        </label>
                                    </div>
                                </td>
                            @endif
                        </tr>
                    @empty
                        <tr><td colspan="{{ count($columns) + 1 + ($sheet ? 1 : 0) }}" class="px-5 py-8 text-center text-slate-500">No matching {{ strtolower($tabTitle) }} records.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @include('partials.server-table-pagination', ['paginator' => $records, 'filterParams' => request()->except(['page', 'per_page', 'mode', 'record', 'revision'])])
        @endif
    </section>
</div>
@endsection
