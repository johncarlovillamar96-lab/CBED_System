@extends('layouts.admin')
@section('title', 'Private Farmer Profile | CBED')
@section('page-heading', 'Private Farmer Profile')
@section('inlineCalfDropNotifications', '1')

@section('content')
    @php
        $worksheetUrl = [
            'contact' => $farmer->id, 'tab' => $tab,
            'sheet' => request()->integer('sheet'), 'per_page' => $records->perPage(),
        ];
        $editing = $selectedRow !== null && $mode === 'edit';
        $recordAction = route('ui.private-farmers.records.store', ['contact' => $farmer->id, 'tab' => $tab]);
    @endphp
    <x-admin-page-header page="private-farmers" :title="$farmer->name" section="Private Farmers" breadcrumb="Profile">
        <a href="{{ route('ui.private-farmers') }}"><i class="fa-solid fa-arrow-left" aria-hidden="true"></i> Private Farmers</a>
        @if ($hasWorkbook)
            <a href="{{ route('ui.private-farmers.export', $farmer->id) }}"><i class="fa-solid fa-file-export" aria-hidden="true"></i> Export Workbook</a>
        @endif
        @if (auth()->user()->isAdmin())
            <button type="button" onclick="document.getElementById('private-workbook-import').showModal()" aria-haspopup="dialog"><i class="fa-solid fa-file-import" aria-hidden="true"></i> Import Workbook</button>
        @endif
    </x-admin-page-header>

    @if (session('success'))
        <p role="status" class="mb-4 rounded-lg bg-emerald-50 p-3 text-sm text-emerald-800">{{ session('success') }}</p>
    @endif
    @if (auth()->user()->isAdmin())
        <dialog id="private-workbook-import" aria-labelledby="private-workbook-title"
                class="m-auto w-[94vw] max-w-lg rounded-2xl bg-white p-0 shadow-2xl backdrop:bg-slate-950/60"
                @error('file') x-data x-init="$el.showModal()" @enderror>
            <form method="post" enctype="multipart/form-data" action="{{ route('ui.private-farmers.import', $farmer->id) }}">
                @csrf
                <div class="flex items-center justify-between border-b p-5">
                    <h2 id="private-workbook-title" class="text-lg font-bold">Import Workbook</h2>
                    <button type="button" class="cbed-close-button" onclick="this.closest('dialog').close()" aria-label="Close">&times;</button>
                </div>
                <div class="space-y-3 p-5">
                    <p class="text-sm text-slate-600">Select the Excel workbook for herd {{ $farmer->herd_code }}. Importing replaces this profile's previous workbook data.</p>
                    <label class="block text-sm font-semibold">Excel workbook
                        <input type="file" name="file" accept=".xlsx,.xlsm" required class="mt-2 block w-full text-sm">
                    </label>
                    @error('file')<p role="alert" class="text-sm text-rose-700">{{ $message }}</p>@enderror
                </div>
                <div class="flex justify-end gap-2 border-t p-4">
                    <button type="button" class="cbed-page-button" onclick="this.closest('dialog').close()">Cancel</button>
                    <button class="cbed-save-button" type="submit">Import</button>
                </div>
            </form>
        </dialog>
    @endif

    <section class="cbed-card p-5" aria-labelledby="farmer-details">
        <h2 id="farmer-details" class="mb-4 text-lg font-bold">Private Farmer Profile</h2>
        <dl class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            @foreach (['herd_code' => 'Herd Code', 'barangay' => 'Barangay', 'municipality' => 'Municipality', 'province' => 'Province', 'phone' => 'Phone Number'] as $field => $label)
                <div class="rounded-lg border border-slate-200 p-4">
                    <dt class="text-sm font-medium text-slate-600">{{ $label }}</dt>
                    <dd class="mt-1 break-words font-semibold">{{ $farmer->{$field} ?? '—' }}</dd>
                </div>
            @endforeach
        </dl>
    </section>

    <section class="cbed-card mt-6 overflow-hidden" aria-labelledby="farmer-animal-management">
        <h2 id="farmer-animal-management" class="px-5 pt-5 text-lg font-bold text-[#12345a]">Animal Management</h2>
        <nav class="flex gap-1 overflow-x-auto border-b border-slate-200 px-5 pt-3" aria-label="Animal Management">
            @foreach ($tabs as $key => [$label])
                <a href="{{ route('ui.private-farmers.profile', ['contact' => $farmer->id, 'tab' => $key, 'per_page' => $records->perPage()]) }}"
                   @if ($tab === $key) aria-current="page" @endif
                   @class(['shrink-0 whitespace-nowrap border-b-2 px-3 py-3 text-sm font-semibold',
                       'border-[#0b5e8b] text-[#12345a]' => $tab === $key,
                       'border-transparent text-slate-600 hover:bg-slate-50' => $tab !== $key])>
                    {{ $label }}
                </a>
            @endforeach
        </nav>

        <div class="flex flex-wrap items-center justify-between gap-3 px-5 py-4">
            <h3 class="font-semibold text-[#12345a]">{{ $tabTitle }}</h3>
            <div class="flex flex-wrap gap-2 print:hidden">
            @if (auth()->user()->isAdmin())
                <button type="button" class="cbed-add-button inline-flex items-center gap-2 rounded-lg px-4 py-2 text-sm font-semibold"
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
                    class="m-auto max-h-[92vh] w-[94vw] max-w-3xl overflow-auto rounded-2xl bg-white p-0 shadow-2xl backdrop:bg-slate-950/60"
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
                                           class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2">
                                </label>
                            @endif
                        @endforeach
                    </div>
                    <footer class="flex justify-end gap-2 border-t p-4">
                        <button type="button" class="cbed-page-button" onclick="this.closest('dialog').close()">Cancel</button>
                        <button type="submit" class="cbed-save-button">Save Record</button>
                    </footer>
                </form>
            </dialog>
        @endif
        @if ($selectedRow !== null && ($mode === 'view' || ($mode === 'delete' && auth()->user()->isAdmin())))
            <dialog x-data x-init="$el.showModal()" class="m-auto max-h-[90vh] w-[94vw] max-w-3xl overflow-auto rounded-2xl bg-white p-5 shadow-2xl backdrop:bg-slate-950/60" aria-labelledby="private-record-details">
                <h2 id="private-record-details" class="mb-4 text-lg font-bold">{{ $mode === 'delete' ? 'Delete Record' : 'Record Details' }}</h2>
                <dl class="grid gap-4 sm:grid-cols-2">
                    @foreach ($columns as $field => $label)
                        @if (filled($label) && filled($selectedRow[$field] ?? null))
                            <div><dt class="text-sm text-slate-600">{{ $label }}</dt><dd class="break-words font-semibold">{{ $selectedRow[$field] }}</dd></div>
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
                        <button type="button" class="cbed-page-button" onclick="this.closest('dialog').close()">Cancel</button>
                        <button type="submit" class="rounded-lg bg-red-700 px-4 py-2 text-sm font-semibold text-white">Delete Record</button>
                    </form>
                @else
                    <form method="dialog" class="mt-5 flex justify-end"><button class="cbed-page-button">Close</button></form>
                @endif
            </dialog>
        @endif
        @if (count($sheets) > 1)
            <nav class="flex gap-2 px-5 pb-4" aria-label="Workbook worksheets">
                @foreach ($sheets as $index => $option)
                    <a class="cbed-page-button" @if ($option['title'] === $sheet['title']) aria-current="page" @endif
                       href="{{ route('ui.private-farmers.profile', ['contact' => $farmer->id, 'tab' => $tab, 'sheet' => $index, 'per_page' => $records->perPage()]) }}">{{ $option['title'] }}</a>
                @endforeach
            </nav>
        @endif
        @if (in_array($tab, ['calves', 'milk'], true))
            @include('partials.private-farmer-analytics', ['analytics' => $analytics, 'tabTitle' => $tabTitle])
        @endif
        @if ($sheet)
            <form method="get" action="{{ route('ui.private-farmers.profile', $farmer->id) }}" data-auto-filters class="flex flex-wrap items-end gap-3 border-y border-slate-200 bg-slate-50 p-5 print:hidden">
                @foreach (array_diff_key($worksheetUrl, ['contact' => true]) as $field => $value)
                    <input type="hidden" name="{{ $field }}" value="{{ $value }}">
                @endforeach
                <label class="text-sm font-semibold">
                    Search
                    <input type="search" name="q" value="{{ $search }}" placeholder="Search worksheet records" class="mt-1 block rounded-lg border border-slate-300 px-3 py-2">
                </label>
                <label class="text-sm font-semibold">
                    Column
                    <select name="column" class="mt-1 block rounded-lg border border-slate-300 px-3 py-2">
                        <option value="-1">All columns</option>
                        @foreach ($columns as $field => $label)
                            @if (filled($label))
                                <option value="{{ $field }}" @selected($field === $searchColumn)>{{ $label }}</option>
                            @endif
                        @endforeach
                    </select>
                </label>
                <span class="rounded-lg bg-white px-3 py-2 text-sm font-semibold">{{ number_format($records->total()) }} records</span>
                <x-reset-filters :href="route('ui.private-farmers.profile', $worksheetUrl)" />
                <noscript><button type="submit" class="cbed-page-button">Apply Filters</button></noscript>
            </form>
        @endif
        <div class="overflow-x-auto">
            <table class="w-full min-w-[34rem] text-left text-sm">
                <thead class="border-b-[3px] border-[#e8b22f] bg-[#103c60] text-xs uppercase tracking-wide text-white">
                    <tr>
                        <th scope="col" class="px-5 py-3">No.</th>
                        @foreach ($columns as $label)
                            <th scope="col" class="whitespace-nowrap px-5 py-3">{{ $label }}</th>
                        @endforeach
                        @if ($sheet)<th scope="col" class="px-5 py-3 print:hidden">Action</th>@endif
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($records as $recordIndex => $record)
                        <tr class="even:bg-slate-50 hover:bg-sky-50">
                            <td class="px-5 py-3">{{ $records->firstItem() + $loop->index }}</td>
                            @foreach ($columns as $field => $label)
                                <td class="px-5 py-3">{{ data_get($record, $field) ?? '—' }}</td>
                            @endforeach
                            @if ($sheet)
                                <td class="whitespace-nowrap px-5 py-3 print:hidden">
                                    @foreach (auth()->user()->isAdmin() ? ['view' => 'eye', 'edit' => 'pen-to-square', 'delete' => 'trash'] : ['view' => 'eye'] as $action => $icon)
                                        <a class="cbed-record-action cbed-record-action--{{ $action }}" aria-haspopup="dialog" aria-label="{{ ucfirst($action) }} record" title="{{ ucfirst($action) }} record"
                                           href="{{ route('ui.private-farmers.profile', $worksheetUrl + ['q' => $search, 'column' => $searchColumn, 'page' => $records->currentPage(), 'mode' => $action, 'record' => $recordIndex, 'revision' => $revision]) }}">
                                            <i class="fa-solid fa-{{ $icon }}" aria-hidden="true"></i>
                                        </a>
                                    @endforeach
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
    </section>
@endsection
