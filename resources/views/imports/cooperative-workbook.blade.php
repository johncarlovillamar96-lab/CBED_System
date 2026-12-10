@extends('layouts.admin')

@section('title', 'Import Cooperative Workbook')
@section('page-heading', 'Import Cooperative Workbook')
@section('workspaceBodyClass', 'dashboard-workspace')
@section('customWorkspaceFlash', '1')

@include('partials.records-workspace-assets')

@section('content')
<div class="dashboard-workspace records-workspace breeding-workspace private-farmer-workspace space-y-5">
    <x-breeding-page-header section="Administration" breadcrumb="Workbook Import" title="Cooperative Workbook Import">
        <a href="#workbook-history" class="dash-button"><x-cbed-line-icon name="calendar" /> Import History</a>
    </x-breeding-page-header>
    @foreach (['success', 'warning', 'error'] as $tone)
        @if (session($tone))
            <div class="records-notice" data-tone="{{ $tone }}" role="{{ $tone === 'error' ? 'alert' : 'status' }}">
                <x-cbed-line-icon :name="$tone === 'success' ? 'check' : 'alert'" />
                <span>{{ session($tone) }}</span>
            </div>
        @endif
    @endforeach
    @if ($errors->any())
        <div class="records-notice" data-tone="error" role="alert">
            <x-cbed-line-icon name="alert" />
            <ul class="list-inside list-disc">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
        </div>
    @endif
    <section class="dash-card p-4 sm:p-5">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div>
                <h2 class="text-lg font-bold text-[#002366]">Bulk workbook staging</h2>
                <p class="mt-1 max-w-4xl text-sm text-slate-600">Add multiple cooperative workbooks. Files are staged one at a time, checked for duplicate uploads and approved worksheets, then matched by exact workbook cooperative names or codes. Review the preview and confirm before any data is written.</p>
            </div>
        </div>
        @if (! $bulkTablesReady)
            <p class="mt-4 rounded-lg border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900">Bulk staging is unavailable until its database migration is applied. Run <code>php artisan migrate</code> and reload this page.</p>
        @else
            <div class="mt-5 grid gap-3 md:grid-cols-[1fr_auto]">
                <input id="bulk-files" type="file" multiple accept=".xlsx,.xls,.xlsm" class="sr-only" aria-describedby="workbook-file-requirements">
                <label id="bulk-dropzone" for="bulk-files" class="workbook-dropzone flex min-h-36 cursor-pointer flex-col items-center justify-center rounded-xl border border-dashed border-slate-300 bg-slate-50 p-5 text-center">
                    <span class="grid h-10 w-10 place-items-center rounded-lg border border-slate-200 bg-white text-[#002366]"><x-cbed-line-icon name="upload" /></span>
                    <span class="mt-2 text-sm font-semibold text-slate-800">Drop workbooks here or choose files</span>
                    <span id="workbook-file-requirements" class="mt-1 text-xs text-slate-500">.xlsx, .xls, .xlsm · 50 MB maximum per workbook</span>
                </label>
                <div class="flex flex-col justify-center gap-2">
                    <button id="bulk-stage-button" type="button" disabled class="dash-button pf-primary"><x-cbed-line-icon name="upload" /> <span id="bulk-stage-label">Stage selected files</span></button>
                    <button id="bulk-confirm-button" type="button" disabled class="dash-button" aria-haspopup="dialog">
                        <span id="bulk-confirm-spinner" hidden aria-hidden="true"><x-cbed-line-icon name="loader" class="motion-safe:animate-spin" /></span>
                        <span id="bulk-confirm-label">Confirm and import ready files</span>
                    </button>
                    <button id="bulk-cancel-button" type="button" hidden class="dash-button" aria-haspopup="dialog">Cancel unconfirmed batch</button>
                </div>
            </div>
            <p id="bulk-message" role="status" class="records-notice mt-3" hidden></p>
            <ul id="bulk-selection" class="mt-3 grid gap-2 text-sm text-slate-700 sm:grid-cols-2" aria-label="Selected workbooks" hidden></ul>
            <dialog id="bulk-cancel-dialog" aria-labelledby="bulk-cancel-title" aria-describedby="bulk-cancel-description" class="pf-dialog m-auto w-11/12 max-w-md p-5">
                <div class="flex items-start gap-3">
                    <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-rose-100 text-rose-700" aria-hidden="true"><x-cbed-line-icon name="trash" /></span>
                    <div>
                        <h2 id="bulk-cancel-title" class="text-lg font-bold">Cancel unconfirmed batch?</h2>
                        <p id="bulk-cancel-description" class="mt-1 text-sm text-slate-600">This removes all staged workbooks from this batch.</p>
                    </div>
                </div>
                <p id="bulk-cancel-error" role="alert" class="mt-3 text-sm text-rose-700" hidden></p>
                <form method="dialog" class="mt-5 flex flex-wrap justify-end gap-2">
                    <button id="bulk-keep-batch" type="submit" autofocus class="dash-button">Keep batch</button>
                    <button id="bulk-cancel-confirm" type="button" class="dash-button pf-danger">Cancel batch</button>
                </form>
            </dialog>
            <a id="bulk-results-link" href="{{ route('imports.cooperative-workbook.create') }}" hidden class="mt-2 text-sm font-semibold text-blue-800 hover:underline">View import results</a>
            <section id="bulk-progress-toast" hidden aria-labelledby="bulk-progress-title" class="fixed inset-x-4 bottom-4 z-[75] rounded-xl border border-blue-200 bg-white p-4 shadow-lg sm:bottom-6 sm:left-auto sm:right-6 sm:w-96">
                <div class="flex items-start gap-3">
                    <span id="bulk-progress-icon" aria-hidden="true" class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-blue-100 text-blue-700">
                        <span data-progress-state="loading"><x-cbed-line-icon name="loader" class="motion-safe:animate-spin" /></span>
                        <span data-progress-state="success" hidden><x-cbed-line-icon name="check" /></span>
                        <span data-progress-state="error" hidden><x-cbed-line-icon name="alert" /></span>
                    </span>
                    <div class="min-w-0 flex-1">
                        <h2 id="bulk-progress-title" class="text-sm font-semibold text-slate-800">Workbook import progress</h2>
                        <p id="bulk-progress-status" role="status" class="mt-1 break-words text-xs text-slate-600"></p>
                        <ul id="bulk-progress-issues" class="mt-2 max-h-28 list-disc space-y-1 overflow-auto break-words pl-4 text-xs text-slate-700" hidden></ul>
                        <div class="mt-2 flex items-center gap-2">
                            <progress id="bulk-progress-bar" aria-label="Workbooks processed" max="100" value="0" class="h-2 w-full accent-[#002366]"></progress>
                            <span id="bulk-progress-percent" aria-hidden="true" class="min-w-10 text-right text-xs font-semibold tabular-nums">0%</span>
                        </div>
                        <button id="bulk-progress-results" type="button" hidden class="mt-3 text-xs font-semibold text-blue-800 hover:underline">View import results</button>
                    </div>
                    <button id="bulk-progress-close" type="button" hidden aria-label="Close import progress" class="cbed-close-button">
                        <x-cbed-line-icon name="x" />
                    </button>
                </div>
            </section>
            <div id="bulk-preview" class="mt-4 space-y-3"></div>
            <p class="records-notice mt-4">Preview counts show detected rows, basic header/required-column validation, and exact duplicate rows within each sheet. Existing-record matching and cross-worksheet reconciliation are applied again during import. Only the 12 approved sheets are read; COMMENTS_JAN2026, Pedigree, Summary, and Semen are excluded.</p>
        @endif
    </section>

    @if ($bulkTablesReady && $batches->isNotEmpty())
        <section class="dash-card overflow-hidden">
            <div class="border-b border-slate-200 px-5 py-4">
                <h2 class="font-bold text-slate-900">Bulk batch history</h2>
                <p class="mt-1 text-sm text-slate-500">Each workbook is processed independently. Failed workbooks can be retried without re-importing completed workbooks.</p>
            </div>
            <div class="divide-y divide-slate-200">
                @foreach ($batches as $batch)
                    <details class="group" @if ($loop->first) open @endif>
                        <summary class="flex cursor-pointer flex-wrap items-center justify-between gap-3 px-5 py-3 hover:bg-slate-50">
                            <span class="font-semibold text-slate-800">Batch #{{ $batch->id }} · {{ $batch->created_at }}</span>
                            <span class="rounded-full bg-slate-100 px-3 py-1 text-xs font-semibold text-slate-700">{{ ucfirst($batch->status) }} · {{ $batch->files_completed }} completed · {{ $batch->files_failed }} failed</span>
                        </summary>
                        <div class="pf-table-scroll overflow-x-auto border-t border-slate-100" role="region" aria-label="Batch workbooks" tabindex="0">
                            <table @if ($batch->files->count() > \App\Support\TablePagination::DEFAULT_SIZE) data-table-pagination @endif
                                data-mobile-table-disabled class="pf-table min-w-full text-left text-xs">
                                <thead class="text-xs uppercase tracking-wide"><tr><th scope="col" class="pf-table-heading">Workbook</th><th scope="col" class="pf-table-heading">Cooperative</th><th scope="col" class="pf-table-heading">Status</th><th scope="col" class="pf-table-heading">Review</th><th scope="col" class="pf-table-heading">Action</th></tr></thead>
                                <tbody class="divide-y divide-slate-100">
                                    @foreach ($batch->files as $batchFile)
                                        <tr>
                                            <td class="px-2 py-2 font-medium text-slate-700">{{ $batchFile->original_filename }}</td>
                                            <td class="px-2 py-2 text-slate-600">{{ $batchFile->cooperative_name ?? 'Needs mapping' }}</td>
                                            <td><span class="breeding-badge {{ match ($batchFile->status) { 'completed' => 'is-good', 'failed' => 'is-bad', 'ready', 'processing' => 'is-pending', default => '' } }}">{{ ucfirst(str_replace('_', ' ', $batchFile->status)) }}</span></td>
                                            <td class="max-w-xl px-2 py-2 text-slate-500">
                                                @if ($batchFile->error_message){{ $batchFile->error_message }}@endif
                                                @php($missingSheets = json_decode($batchFile->missing_sheets ?? '[]', true) ?: [])
                                                @if (count($missingSheets) > 0)Missing: {{ implode(', ', $missingSheets) }}@endif
                                                @php($sheetPreview = json_decode($batchFile->sheet_summary ?? '[]', true) ?: [])
                                                @if (count($sheetPreview) > 0)
                                                    <details class="mt-1"><summary class="cursor-pointer font-semibold text-slate-700">Preview counts</summary>
                                                        @foreach ($sheetPreview as $sheetCount)
                                                            <span class="mr-2 inline-block">{{ $sheetCount['label'] ?? 'Worksheet' }}: {{ $sheetCount['rows_detected'] ?? 0 }} rows, {{ $sheetCount['valid_rows'] ?? 0 }} valid, {{ $sheetCount['invalid_rows'] ?? 0 }} invalid, {{ $sheetCount['duplicate_rows'] ?? 0 }} exact duplicates</span>
                                                        @endforeach
                                                    </details>
                                                @endif
                                                @if ($batchFile->workbook_import_id)
                                                    <a class="ml-1 font-semibold text-blue-700 underline" href="#workbook-import-{{ $batchFile->workbook_import_id }}">View import report</a>
                                                @endif
                                            </td>
                                            <td class="px-2 py-2">
                                                @if ($batchFile->retryable)
                                                    <button type="button" data-retry-batch="{{ $batch->id }}" data-retry-file="{{ $batchFile->id }}" class="dash-button pf-action">Retry</button>
                                                @elseif ($batchFile->status === 'queued')
                                                    <button type="button" data-import-batch="{{ $batch->id }}" data-import-file="{{ $batchFile->id }}" class="dash-button pf-action">Continue</button>
                                                @elseif ($batchFile->status === 'processing')
                                                    <span class="text-slate-400">Processing</span>
                                                @endif
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </details>
                @endforeach
            </div>
        </section>
    @endif
    @if ($pendingIdentifiers->isNotEmpty())
        <section class="dash-card overflow-hidden">
            <div class="border-b border-slate-200 px-5 py-4">
                <h2 class="font-bold text-[#002366]">Cooperative identifiers pending verification</h2>
                <p class="mt-1 text-sm text-slate-600">These records are not included in any cooperative until an administrator confirms their source label. Mapping updates linked records; pending raw workbook rows must be re-imported after mapping.</p>
            </div>
            <div class="divide-y divide-slate-100">
                @foreach ($pendingIdentifiers as $identifier)
                    <div class="flex flex-wrap items-center justify-between gap-4 px-5 py-4">
                        <div>
                            <p class="font-semibold text-slate-800">{{ $identifier->source_label }}</p>
                            <p class="mt-1 text-xs text-slate-500">{{ number_format($identifier->record_count) }} stored record(s) · {{ number_format($identifier->row_count) }} raw workbook row(s) awaiting review</p>
                        </div>
                        <form method="POST" action="{{ route('imports.cooperative-workbook.unmapped.map', $identifier->id) }}" class="flex flex-wrap items-center gap-2" data-workbook-confirm="Map this source label to the selected cooperative and update its stored records?" data-confirm-label="Confirm mapping">
                            @csrf
                            <label class="sr-only" for="pending-cooperative-{{ $identifier->id }}">Map {{ $identifier->source_label }} to</label>
                            <select id="pending-cooperative-{{ $identifier->id }}" name="cooperative_id" required class="pf-input !mt-0 flex-1">
                                <option value="">Select verified cooperative</option>
                                @foreach ($cooperatives as $cooperative)
                                    <option value="{{ $cooperative->id }}">{{ $cooperative->cooperative_name }}</option>
                                @endforeach
                            </select>
                            <button type="submit" class="dash-button pf-primary">Confirm mapping</button>
                        </form>
                    </div>
                @endforeach
            </div>
        </section>
    @endif

    @if (! $historyTablesReady)
        <div class="rounded-xl border border-amber-300 bg-amber-50 p-4 text-sm text-amber-900">
            <p class="font-semibold">Workbook import setup is incomplete.</p>
            <p class="mt-1">The import progress tables have not been created in the database. From the project folder, run:</p>
            <code class="mt-2 inline-block rounded bg-white px-3 py-2 font-mono text-sm">php artisan migrate</code>
            <p class="mt-2">Then reload this page. No workbook has been imported yet.</p>
        </div>
    @endif

    <section class="dash-card p-4 sm:p-5">
        <div class="mb-5">
            <h2 class="text-lg font-bold text-[#002366]">Cooperative worksheet status</h2>
            <p class="mt-1 text-sm text-slate-600">Use Bulk workbook staging above to import worksheets. This table shows the latest import result for each cooperative and worksheet.</p>
        </div>

        @if (! $historyTablesReady)
            <p class="rounded-lg bg-slate-50 p-4 text-sm text-slate-600">Import is unavailable until the database migration is applied.</p>
        @elseif ($cooperatives->isEmpty())
            <div class="rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-800">Create a cooperative before importing a workbook.</div>
        @else
            <div class="pf-table-scroll overflow-x-auto rounded-xl border border-slate-200" role="region" aria-label="Cooperative worksheet status table" tabindex="0">
                <table data-table-pagination data-mobile-table-disabled class="pf-table min-w-full text-left text-xs">
                    <thead class="text-xs uppercase tracking-wide">
                        <tr>
                            <th scope="col" class="pf-table-heading pf-pinned min-w-48">Cooperative</th>
                            @foreach ($sheets as $sheet)
                                <th scope="col" class="pf-table-heading min-w-60">{{ $sheet['label'] }}<span class="mt-1 block normal-case font-normal text-slate-400">{{ $sheet['module'] }}</span></th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach ($cooperatives as $cooperative)
                            <tr class="align-top hover:bg-slate-50/70">
                                <th scope="row" class="pf-pinned min-w-48 text-left font-semibold text-slate-800">{{ $cooperative->cooperative_name }}</th>
                                @foreach ($sheets as $sheet)
                                    @php($latest = $latestByCooperative[$cooperative->id][$sheet['key']] ?? null)
                                    <td class="px-3 py-3">
                                        @if ($latest)
                                            <span class="mb-2 inline-flex rounded-full px-2 py-1 text-[10px] font-semibold {{ $latest->status === 'completed' ? 'bg-emerald-100 text-emerald-800' : ($latest->status === 'failed' ? 'bg-rose-100 text-rose-800' : 'bg-slate-100 text-slate-600') }}">
                                                {{ ucfirst(str_replace('_', ' ', $latest->status)) }} · {{ number_format($latest->rows_imported) }}
                                            </span>
                                        @else
                                            <span class="mb-2 inline-flex rounded-full bg-slate-100 px-2 py-1 text-[10px] font-medium text-slate-500">Not imported</span>
                                        @endif
                                    </td>
                                @endforeach
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif

        <div class="records-notice mt-5">
            <p class="text-xs">Supported worksheets include BD_ALL, BD_Out, BCS, FHPR_Breeding, Mating, Health Nutrition, MILK, Meat, MANURE BASED-PRODUCTS, and MTD. Mating (2) and MILK (2) are optional and imported when present. Imports are cumulative.</p>
        </div>
    </section>

    <section id="workbook-history" class="dash-card overflow-hidden">
        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-200 px-5 py-4">
            <div>
                <h2 class="font-bold text-slate-900">Workbook import progress</h2>
                <p class="mt-1 text-sm text-slate-500">Recent workbooks and the result for each worksheet. Clearing this history does not remove imported cooperative data.</p>
            </div>
            @if ($historyTablesReady && $imports->isNotEmpty())
                <form method="POST" action="{{ route('imports.cooperative-workbook.clear-history') }}" data-workbook-confirm="Clear all workbook import progress history? Imported cooperative data will be kept." data-confirm-label="Clear history" data-destructive>
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="dash-button">
                        <x-cbed-line-icon name="trash" /> Clear history
                    </button>
                </form>
            @endif
        </div>

        @if ($imports->isEmpty())
            <p class="records-empty text-sm">No workbooks have been imported yet.</p>
        @else
            <div class="pf-toolbar breeding-toolbar">
                <label class="pf-label breeding-search">Search import history
                    <span class="records-search relative block"><x-cbed-line-icon name="search" />
                        <input id="workbook-history-search" class="pf-input" type="search" placeholder="Workbook or cooperative">
                    </span>
                </label>
            </div>
            <p id="workbook-history-empty" class="records-empty" role="status" hidden>No workbooks match your search.</p>
            <div class="divide-y divide-slate-200">
                @foreach ($imports as $import)
                    <details id="workbook-import-{{ $import->id }}" class="group" data-workbook-history="{{ $import->file_name }} {{ $import->cooperative_name }}" @if ($loop->first) open @endif>
                        <summary class="flex cursor-pointer flex-wrap items-center justify-between gap-3 px-5 py-4 hover:bg-slate-50">
                            <span class="min-w-0">
                                <span class="block truncate font-semibold text-slate-800">{{ $import->file_name }}</span>
                                <span class="mt-1 block text-xs text-slate-500">{{ $import->cooperative_name ?? 'Cooperative removed' }} · {{ $import->created_at }}</span>
                            </span>
                            <span class="breeding-badge {{ match ($import->status) { 'completed' => 'is-good', 'failed' => 'is-bad', default => 'is-pending' } }}">
                                {{ str_replace('_', ' ', ucfirst($import->status)) }}
                            </span>
                        </summary>
                        <div class="pf-table-scroll overflow-x-auto border-t border-slate-100" role="region" aria-label="Worksheet results" tabindex="0">
                            <table @if ($import->sheets->count() > \App\Support\TablePagination::DEFAULT_SIZE) data-table-pagination @endif
                                data-mobile-table-disabled class="pf-table min-w-full text-left text-sm">
                                <thead class="text-xs uppercase tracking-wide">
                                    <tr>
                                        <th scope="col" class="pf-table-heading">Worksheet</th>
                                        <th scope="col" class="pf-table-heading">Destination</th>
                                        <th scope="col" class="pf-table-heading">Status</th>
                                        <th scope="col" class="pf-table-heading text-right">Rows seen</th>
                                        <th scope="col" class="pf-table-heading text-right">Inserted</th>
                                        <th scope="col" class="pf-table-heading text-right">Updated</th>
                                        <th scope="col" class="pf-table-heading text-right">Skipped</th>
                                        <th scope="col" class="pf-table-heading text-right">Rejected</th>
                                        <th scope="col" class="pf-table-heading text-right">Pending coop</th>
                                        <th scope="col" class="pf-table-heading">Details</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-100">
                                    @foreach ($import->sheets as $sheet)
                                        <tr>
                                            <td class="whitespace-nowrap px-3 py-2.5 font-medium text-slate-700">{{ $sheet->sheet_name }}</td>
                                            <td class="whitespace-nowrap px-3 py-2.5 text-slate-600">{{ $sheet->target_module ?? '—' }}</td>
                                            <td class="px-3 py-2.5">
                                                <span class="rounded-full px-2.5 py-1 text-xs font-semibold
                                                    {{ $sheet->status === 'completed' ? 'bg-emerald-100 text-emerald-800' : (in_array($sheet->status, ['failed'], true) ? 'bg-rose-100 text-rose-800' : ($sheet->status === 'processing' ? 'bg-amber-100 text-amber-800' : 'bg-slate-100 text-slate-600')) }}">
                                                    {{ ucfirst(str_replace('_', ' ', $sheet->status)) }}
                                                </span>
                                            </td>
                                            <td class="px-3 py-2.5 text-right tabular-nums text-slate-600">{{ number_format($sheet->rows_seen) }}</td>
                                            <td class="px-3 py-2.5 text-right tabular-nums text-slate-700">{{ number_format($sheet->rows_inserted ?? 0) }}</td>
                                            <td class="px-3 py-2.5 text-right tabular-nums text-slate-700">{{ number_format($sheet->rows_updated ?? 0) }}</td>
                                            <td class="px-3 py-2.5 text-right tabular-nums text-slate-700">{{ number_format($sheet->rows_skipped ?? 0) }}</td>
                                            <td class="px-3 py-2.5 text-right tabular-nums text-slate-700">{{ number_format($sheet->rows_rejected ?? 0) }}</td>
                                            <td class="px-3 py-2.5 text-right tabular-nums text-amber-700">{{ number_format($sheet->rows_unmapped ?? 0) }}</td>
                                            <td class="min-w-64 px-3 py-2.5 text-xs text-slate-500">{{ $sheet->message }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </details>
                @endforeach
            </div>
        @endif
    </section>

    <dialog id="workbook-confirmation" class="pf-dialog m-auto w-11/12 max-w-md p-0" aria-labelledby="workbook-confirmation-title" aria-describedby="workbook-confirmation-description">
        <header class="border-b px-5 py-4">
            <h2 id="workbook-confirmation-title"></h2>
        </header>
        <p id="workbook-confirmation-description" class="px-5 py-4 text-sm text-slate-600"></p>
        <form method="dialog" class="flex flex-wrap justify-end gap-2 border-t border-slate-200 px-5 py-4">
            <button class="dash-button" value="cancel" autofocus>Cancel</button>
            <button id="workbook-confirmation-accept" class="dash-button pf-primary" value="confirm">Confirm</button>
        </form>
    </dialog>
</div>
@endsection

@push('scripts')
<script>
(() => {
    const confirmation = document.getElementById('workbook-confirmation');
    const accept = document.getElementById('workbook-confirmation-accept');

    function confirmAction(label, description, onConfirm, destructive = false) {
        confirmation.returnValue = '';
        document.getElementById('workbook-confirmation-title').textContent = label;
        document.getElementById('workbook-confirmation-description').textContent = description;
        accept.textContent = label;
        accept.classList.toggle('pf-primary', !destructive);
        accept.classList.toggle('pf-danger', destructive);
        confirmation.addEventListener('close', () => {
            if (confirmation.returnValue === 'confirm') onConfirm();
        }, { once: true });
        confirmation.showModal();
    }

    document.querySelectorAll('form[data-workbook-confirm]').forEach((form) => {
        const confirmSubmit = (event) => {
            event.preventDefault();
            confirmAction(form.dataset.confirmLabel, form.dataset.workbookConfirm, () => {
                form.removeEventListener('submit', confirmSubmit);
                form.requestSubmit(event.submitter ?? undefined);
                form.addEventListener('submit', confirmSubmit);
            }, form.hasAttribute('data-destructive'));
        };
        form.addEventListener('submit', confirmSubmit);
    });

    const historySearch = document.getElementById('workbook-history-search');
    const historyItems = [...document.querySelectorAll('[data-workbook-history]')];
    historySearch?.addEventListener('input', () => {
        const query = historySearch.value.trim().toLocaleLowerCase();
        historyItems.forEach((item) => {
            item.hidden = !item.dataset.workbookHistory.toLocaleLowerCase().includes(query);
        });
        document.getElementById('workbook-history-empty').hidden = historyItems.some((item) => !item.hidden);
    });

    const fileInput = document.getElementById('bulk-files');
    if (!fileInput) return;

    const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';
    const cooperatives = @json($cooperatives->map(fn ($cooperative) => ['id' => $cooperative->id, 'name' => $cooperative->cooperative_name])->values());
    const endpoints = {
        create: @json(route('imports.cooperative-workbook.batches.create')),
        stage: @json(route('imports.cooperative-workbook.batches.files.stage', ['batchId' => 'BATCH_ID'])),
        confirm: @json(route('imports.cooperative-workbook.batches.confirm', ['batchId' => 'BATCH_ID'])),
        cancel: @json(route('imports.cooperative-workbook.batches.cancel', ['batchId' => 'BATCH_ID'])),
        remove: @json(route('imports.cooperative-workbook.batches.files.remove', ['batchId' => 'BATCH_ID', 'fileId' => 'FILE_ID'])),
        import: @json(route('imports.cooperative-workbook.batches.files.import', ['batchId' => 'BATCH_ID', 'fileId' => 'FILE_ID'])),
        retry: @json(route('imports.cooperative-workbook.batches.files.retry', ['batchId' => 'BATCH_ID', 'fileId' => 'FILE_ID']))
    };
    const url = (template, batchId, fileId) => template.replace('BATCH_ID', batchId).replace('FILE_ID', fileId || '');
    const preview = document.getElementById('bulk-preview');
    const message = document.getElementById('bulk-message');
    const stageButton = document.getElementById('bulk-stage-button');
    const confirmButton = document.getElementById('bulk-confirm-button');
    const confirmLabel = document.getElementById('bulk-confirm-label');
    const confirmSpinner = document.getElementById('bulk-confirm-spinner');
    const progressToast = document.getElementById('bulk-progress-toast');
    const progressIcon = document.getElementById('bulk-progress-icon');
    const progressStatus = document.getElementById('bulk-progress-status');
    const progressIssues = document.getElementById('bulk-progress-issues');
    const progressBar = document.getElementById('bulk-progress-bar');
    const progressPercent = document.getElementById('bulk-progress-percent');
    const progressResults = document.getElementById('bulk-progress-results');
    const progressClose = document.getElementById('bulk-progress-close');
    const resultsLink = document.getElementById('bulk-results-link');
    const cancelButton = document.getElementById('bulk-cancel-button');
    const cancelDialog = document.getElementById('bulk-cancel-dialog');
    const cancelError = document.getElementById('bulk-cancel-error');
    const keepBatchButton = document.getElementById('bulk-keep-batch');
    const cancelConfirm = document.getElementById('bulk-cancel-confirm');
    const dropzone = document.getElementById('bulk-dropzone');
    const selection = document.getElementById('bulk-selection');
    const stageLabel = document.getElementById('bulk-stage-label');

    function renderSelection() {
        const files = Array.from(fileInput.files);
        selection.replaceChildren(...files.map((file) => {
            const item = document.createElement('li');
            item.className = 'rounded-lg border border-slate-200 bg-slate-50 px-3 py-2 break-words';
            item.textContent = file.name + ' · ' + (file.size / 1048576).toFixed(2) + ' MB';
            return item;
        }));
        selection.hidden = !files.length;
    }
    let batchId = null;
    let stagedFiles = [];
    let stagedUploads = [];
    let isConfirming = false;
    let isStaging = false;

    function showProgressIcon(state) {
        progressIcon.querySelectorAll('[data-progress-state]').forEach((icon) => {
            icon.hidden = icon.dataset.progressState !== state;
        });
    }

    function updateImportProgress(processed, total, status) {
        const percent = Math.floor(processed * 100 / total);
        progressBar.value = percent;
        progressPercent.textContent = `${percent}%`;
        progressStatus.textContent = status;
    }

    progressResults.addEventListener('click', () => window.location.reload());
    progressClose.addEventListener('click', () => {
        progressToast.hidden = true;
        resultsLink.hidden = false;
        resultsLink.focus();
    });

    function updateConfirmButton() {
        const ready = stagedFiles.filter((file) => file.status === 'ready');
        confirmButton.disabled = isConfirming || isStaging || !batchId || !ready.length || ready.some((file) => !file.cooperative_id);
        confirmButton.setAttribute('aria-busy', String(isConfirming));
        confirmSpinner.hidden = !isConfirming;
        confirmLabel.textContent = isConfirming ? 'Importing workbooks…' : 'Confirm and import ready files';
        cancelButton.disabled = isConfirming || isStaging;
        stageButton.disabled = isConfirming || isStaging || fileInput.files.length === 0;
        fileInput.disabled = isConfirming || isStaging;
        stageButton.setAttribute('aria-busy', String(isStaging));
        stageLabel.textContent = isStaging ? 'Staging workbooks…' : 'Stage selected files';
    }

    const setMessage = (text, tone = 'info') => {
        message.dataset.tone = tone;
        message.hidden = !text;
        message.textContent = text;
    };
    const escapeText = (value) => String(value ?? '');
    async function request(target, options = {}) {
        const response = await fetch(target, {
            ...options,
            headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf, ...(options.headers || {}) }
        });
        const body = await response.json().catch(() => null);
        if (!response.ok) {
            throw new Error(Object.values(body?.errors ?? {}).flat().join(' ') || body?.message || `Request failed (${response.status}).`);
        }
        if (!body || typeof body !== 'object') {
            throw new Error('The server response was incomplete. Check import history for the workbook status.');
        }
        return body;
    }

    function render() {
        preview.replaceChildren();
        stagedUploads.forEach((upload) => {
            const note = document.createElement('p');
            note.className = 'records-notice';
            note.dataset.tone = upload.error ? 'error' : 'warning';
            note.setAttribute('role', 'alert');
            note.textContent = upload.error || `${upload.filename}: ${upload.duplicateMessage}`;
            preview.append(note);
        });
        stagedFiles.forEach((file) => {
            const card = document.createElement('article');
            card.className = 'dash-card p-3 sm:p-4';
            const top = document.createElement('div');
            top.className = 'flex flex-wrap items-center gap-2 lg:flex-nowrap';
            const fileInfo = document.createElement('div');
            fileInfo.className = 'min-w-0 flex-1 basis-full lg:basis-0';
            const title = document.createElement('p');
            title.className = 'break-words text-sm font-semibold text-slate-800';
            title.textContent = `${escapeText(file.filename)} · ${(file.size / 1048576).toFixed(2)} MB`;
            const state = document.createElement('p');
            state.className = 'records-notice mt-2';
            state.dataset.tone = file.status !== 'ready' ? 'error' : (file.cooperative_id ? 'success' : 'warning');
            state.textContent = file.status === 'ready'
                ? (file.match_status === 'matched' ? 'Exact cooperative match' : `Cooperative match: ${file.match_status}. Select a cooperative.`)
                : `Not importable: ${file.error || file.status}`;
            fileInfo.append(title, state);
            title.title = title.textContent;
            state.title = state.textContent;
            top.append(fileInfo);

            if (file.status === 'ready') {
                const select = document.createElement('select');
                select.className = 'pf-input min-w-0 flex-1 lg:max-w-md';
                select.setAttribute('aria-label', `Cooperative for ${file.filename}`);
                const placeholder = document.createElement('option');
                placeholder.value = '';
                placeholder.textContent = 'Select cooperative';
                select.append(placeholder);
                cooperatives.forEach((coop) => {
                    const option = document.createElement('option');
                    option.value = coop.id;
                    option.textContent = coop.name;
                    option.selected = Number(file.cooperative_id) === Number(coop.id);
                    select.append(option);
                });
                select.addEventListener('change', () => {
                    file.cooperative_id = select.value ? Number(select.value) : null;
                    state.dataset.tone = file.cooperative_id ? 'success' : 'warning';
                    state.textContent = file.cooperative_id ? 'Cooperative selected' : 'Select a cooperative';
                    updateConfirmButton();
                });
                top.append(select);
            }
            const previewPanel = document.createElement('div');
            previewPanel.id = `staged-workbook-preview-${file.id}`;
            previewPanel.hidden = true;
            if (file.sheets?.length || file.missing_sheets?.length || file.evidence?.workbook_codes?.length || file.evidence?.workbook_names?.length) {
                const toggle = document.createElement('button');
                toggle.type = 'button';
                toggle.className = 'dash-button pf-action';
                toggle.textContent = file.sheets?.length ? `Preview ${file.sheets.length} sheets` : 'Details';
                toggle.setAttribute('aria-expanded', 'false');
                toggle.setAttribute('aria-controls', previewPanel.id);
                toggle.addEventListener('click', () => {
                    previewPanel.hidden = !previewPanel.hidden;
                    toggle.setAttribute('aria-expanded', String(!previewPanel.hidden));
                });
                top.append(toggle);
            }
            if (file.id && batchId) {
                const remove = document.createElement('button');
                remove.type = 'button';
                remove.className = 'dash-button pf-action text-rose-700';
                remove.textContent = 'Remove file';
                remove.addEventListener('click', async () => {
                    if (isConfirming || isStaging) return;
                    try {
                        await request(url(endpoints.remove, batchId, file.id), { method: 'DELETE' });
                        stagedFiles = stagedFiles.filter((item) => item.id !== file.id);
                        render();
                    } catch (error) { setMessage(error.message, 'error'); }
                });
                top.append(remove);
            }
            card.append(top);
            if (file.evidence?.workbook_codes?.length || file.evidence?.workbook_names?.length) {
                const evidence = document.createElement('p');
                evidence.className = 'mt-2 text-xs text-slate-500';
                evidence.textContent = `Workbook codes: ${(file.evidence.workbook_codes || []).join(', ') || 'none'} · Names: ${(file.evidence.workbook_names || []).join(', ') || 'none'}`;
                previewPanel.append(evidence);
            }
            if (file.missing_sheets?.length) {
                const missing = document.createElement('p');
                missing.className = 'mt-2 text-xs text-amber-800';
                missing.textContent = `Missing approved sheets (${file.missing_sheets.length}): ${file.missing_sheets.join(', ')}`;
                previewPanel.append(missing);
            }
            if (file.sheets?.length) {
                const table = document.createElement('div');
                table.className = 'pf-table-scroll mt-3 overflow-x-auto rounded-lg border border-slate-200';
                table.tabIndex = 0;
                table.setAttribute('role', 'region');
                table.setAttribute('aria-label', 'Worksheet preview for ' + file.filename);
                const tableElement = document.createElement('table');
                tableElement.setAttribute('data-table-pagination', '');
                tableElement.setAttribute('data-mobile-table-disabled', '');
                tableElement.className = 'pf-table w-full min-w-[32rem] text-left text-sm';
                const headers = ['Worksheet', 'Detected rows', 'Valid', 'Invalid', 'Exact duplicates'];
                const thead = document.createElement('thead');
                const headerRow = document.createElement('tr');
                headers.forEach((heading) => {
                    const th = document.createElement('th');
                    th.className = 'pf-table-heading uppercase tracking-wide';
                    th.scope = 'col';
                    th.textContent = heading;
                    headerRow.append(th);
                });
                thead.append(headerRow);
                const tbody = document.createElement('tbody');
                file.sheets.forEach((sheet) => {
                    const row = document.createElement('tr');
                    [sheet.label, sheet.rows_detected, sheet.valid_rows, sheet.invalid_rows, sheet.duplicate_rows].forEach((value) => {
                        const td = document.createElement('td');
                        td.className = 'px-2 py-1 text-slate-700';
                        td.textContent = escapeText(value);
                        row.append(td);
                    });
                    tbody.append(row);
                });
                tableElement.append(thead, tbody);
                table.append(tableElement);
                previewPanel.append(table);
            }
            card.append(previewPanel);
            preview.append(card);
        });
        cancelButton.hidden = !batchId;
        updateConfirmButton();
    }

    fileInput.addEventListener('change', () => {
        updateConfirmButton();
        renderSelection();
        setMessage(fileInput.files.length ? `${fileInput.files.length} workbook(s) selected.` : '');
    });
    dropzone?.addEventListener('dragover', (event) => {
        event.preventDefault();
        if (!fileInput.disabled) dropzone.setAttribute('data-dragging', '');
    });
    dropzone?.addEventListener('dragleave', () => dropzone.removeAttribute('data-dragging'));
    dropzone?.addEventListener('drop', (event) => {
        event.preventDefault();
        dropzone.removeAttribute('data-dragging');
        if (fileInput.disabled || !event.dataTransfer.files.length) return;
        fileInput.files = event.dataTransfer.files;
        fileInput.dispatchEvent(new Event('change'));
    });

    stageButton?.addEventListener('click', async () => {
        const files = Array.from(fileInput.files);
        if (isConfirming || isStaging || !files.length) return;
        isStaging = true;
        updateConfirmButton();
        try {
            if (!batchId) batchId = (await request(endpoints.create, { method: 'POST' })).batch_id;
            for (let index = 0; index < files.length; index++) {
                const file = files[index];
                setMessage(`Staging workbook ${index + 1} of ${files.length}: ${file.name}`);
                const formData = new FormData();
                formData.append('file', file);
                try {
                    const result = await request(url(endpoints.stage, batchId), { method: 'POST', body: formData });
                    if (result.duplicate) {
                        stagedUploads.push({ filename: file.name, duplicateMessage: result.message });
                    } else {
                        stagedFiles.push(result.file);
                    }
                } catch (error) {
                    stagedUploads.push({ filename: file.name, error: `${file.name}: ${error.message}` });
                }
                render();
            }
            fileInput.value = '';
            renderSelection();
            const needsReview = stagedUploads.length || stagedFiles.some((file) => file.status !== 'ready' || !file.cooperative_id);
            setMessage(
                needsReview ? 'Staging finished with items to review.' : 'Staging finished. Review the worksheet previews before confirming.',
                needsReview ? 'warning' : 'success'
            );
        } catch (error) {
            setMessage(error.message, 'error');
        } finally {
            isStaging = false;
            render();
        }
    });

    async function importOne(id, fileId) {
        return request(url(endpoints.import, id, fileId), { method: 'POST' });
    }
    async function runQueued(id, files) {
        let completed = 0;
        let failed = 0;
        const issues = [];
        for (const file of files) {
            const filename = file.filename || `Workbook #${file.id}`;
            const status = `Importing workbook ${completed + 1} of ${files.length}: ${filename}`;
            setMessage(status);
            if (isConfirming) updateImportProgress(completed, files.length, status);
            try {
                const result = await importOne(id, file.id);
                if (result.status !== 'completed') {
                    const partial = result.status === 'completed_with_errors';
                    if (!partial) failed++;
                    issues.push(`${filename}: ${partial ? 'Review the worksheet results in import history.' : 'Import did not complete.'}`);
                }
            } catch (error) {
                failed++;
                issues.push(`${filename}: ${error.message}`);
            }
            completed++;
        }
        const tone = issues.length ? (failed === completed ? 'error' : 'warning') : 'success';
        const summary = issues.length
            ? `Processed ${completed} ${completed === 1 ? 'workbook' : 'workbooks'}. ${issues.length} ${issues.length === 1 ? 'needs' : 'need'} review.`
            : (completed === 1 ? 'Workbook imported successfully.' : `${completed} workbooks imported successfully.`);
        setMessage(summary, tone);
        if (isConfirming) {
            progressToast.dataset.tone = tone;
            updateImportProgress(completed, files.length, summary);
            progressIssues.replaceChildren(...issues.map((issue) => {
                const item = document.createElement('li');
                item.textContent = issue;
                return item;
            }));
            progressIssues.hidden = !issues.length;
            progressResults.hidden = false;
            progressClose.hidden = false;
            showProgressIcon(issues.length ? 'error' : 'success');

        } else {
            window.location.reload();
        }
    }

    confirmButton.addEventListener('click', () => {
        const count = stagedFiles.filter((file) => file.status === 'ready').length;
        confirmAction('Confirm import', `Import ${count} ready ${count === 1 ? 'workbook' : 'workbooks'} into the selected cooperatives?`, confirmImport);
    });

    async function confirmImport() {
        if (confirmButton.disabled) return;
        const ready = stagedFiles.filter((file) => file.status === 'ready');
        if (!ready.length || ready.some((file) => !file.cooperative_id)) return;
        const cooperativeIds = {};
        ready.forEach((file) => cooperativeIds[file.id] = file.cooperative_id);
        isConfirming = true;
        updateConfirmButton();
        setMessage('Confirming the batch…');
        progressResults.hidden = true;
        progressClose.hidden = true;
        progressIssues.hidden = true;
        resultsLink.hidden = true;
        delete progressToast.dataset.tone;
        showProgressIcon('loading');
        updateImportProgress(0, ready.length, 'Confirming the batch…');
        progressToast.hidden = false;
        let confirmed = false;
        try {
            await request(url(endpoints.confirm, batchId), {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ cooperative_ids: cooperativeIds })
            });
            confirmed = true;
            await runQueued(batchId, ready.map((file) => ({ id: file.id, filename: file.filename })));
        } catch (error) {
            progressToast.hidden = true;
            setMessage(error.message, 'error');
        } finally {
            isConfirming = false;
            if (confirmed) {
                batchId = null;
                stagedFiles = [];
                stagedUploads = [];
                render();
            } else {
                updateConfirmButton();
                confirmButton.focus();
            }
        }
    }

    cancelButton.addEventListener('click', () => {
        if (!batchId || cancelButton.disabled) return;
        cancelError.hidden = true;
        cancelDialog.showModal();
    });
    cancelDialog.addEventListener('cancel', (event) => {
        if (cancelConfirm.disabled) event.preventDefault();
    });
    cancelConfirm.addEventListener('click', async () => {
        if (!batchId || cancelConfirm.disabled) return;
        cancelError.hidden = true;
        cancelConfirm.disabled = true;
        keepBatchButton.disabled = true;
        cancelConfirm.textContent = 'Cancelling…';
        try {
            await request(url(endpoints.cancel, batchId), { method: 'DELETE' });
            window.location.reload();
        } catch (error) {
            cancelError.textContent = error.message;
            cancelError.hidden = false;
            cancelConfirm.disabled = false;
            keepBatchButton.disabled = false;
            cancelConfirm.textContent = 'Cancel batch';
            cancelConfirm.focus();
        }
    });

    document.querySelectorAll('[data-retry-batch]').forEach((button) => {
        button.addEventListener('click', async () => {
            if (isConfirming) return;
            const id = button.dataset.retryBatch;
            const fileId = button.dataset.retryFile;
            button.disabled = true;
            try {
                await request(url(endpoints.retry, id, fileId), { method: 'POST' });
                await runQueued(id, [{ id: fileId, filename: button.closest('tr')?.cells[0]?.textContent }]);
            } catch (error) { setMessage(error.message, 'error'); button.disabled = false; }
        });
    });
    document.querySelectorAll('[data-import-batch]').forEach((button) => {
        button.addEventListener('click', async () => {
            if (isConfirming) return;
            button.disabled = true;
            try {
                await runQueued(button.dataset.importBatch, [{ id: button.dataset.importFile }]);
            } catch (error) { setMessage(error.message, 'error'); button.disabled = false; }
        });
    });
})();
</script>
@endpush
