@extends('layouts.admin')

@section('title', 'Activity Logs')
@section('workspaceBodyClass', 'dashboard-workspace')

@include('partials.records-workspace-assets')

@section('content')
<div class="dashboard-workspace records-workspace breeding-workspace private-farmer-workspace space-y-5">
    <x-breeding-page-header section="Monitoring" breadcrumb="Activity Logs" title="Activity Logs">
        <a href="{{ route('ui.activity-logs.monitoring') }}" class="dash-button"><x-cbed-line-icon name="calendar" /> Monitoring Visits</a>
    </x-breeding-page-header>

    @if ($errors->any())
        <div class="records-notice" data-tone="error" role="alert">
            <x-cbed-line-icon name="alert" />
            <ul class="list-inside list-disc">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <details class="dash-card p-4">
        <summary class="cursor-pointer text-sm font-semibold text-[#002366]">Accomplishment reports</summary>
        <dl class="mt-4 divide-y divide-slate-100 text-sm">
            @foreach ($metrics as $label => $value)
                <div class="flex items-center justify-between gap-3 py-2"><dt>{{ $label }}</dt><dd class="font-semibold tabular-nums">{{ number_format($value) }}</dd></div>
            @endforeach
        </dl>
        @include('partials.activity-periods')
    </details>

    <section aria-label="System activity" class="dash-card breeding-directory">
        <div class="dash-panel-heading pf-section-heading">
            <h2>Saved transactions</h2>
            <div class="pf-actions">
                <button type="submit" form="activity-filters" class="dash-button" name="format" value="excel"><x-cbed-line-icon name="download" /> Export Excel</button>
                <button type="submit" form="activity-filters" class="dash-button" name="format" value="print" formtarget="_blank"><x-cbed-line-icon name="printer" /> Printable Report</button>
            </div>
        </div>
        <form id="activity-filters" method="get" action="{{ route('ui.activity-logs') }}" data-auto-filters class="pf-toolbar breeding-toolbar">
            @foreach (['search' => ['Search activity descriptions', 'search'], 'from' => ['From date', 'date'], 'to' => ['To date', 'date'], 'year' => ['Year', 'number'], 'month' => ['Month (1-12)', 'number'], 'animal' => ['Animal ID', 'search']] as $field => [$label, $type])
                <label @class(['pf-label', 'breeding-search' => $field === 'search'])>{{ $label }}
                    @if ($type === 'search') <span class="records-search relative block"><x-cbed-line-icon name="search" /> @endif
                    <input type="{{ $type }}" name="{{ $field }}" value="{{ $filters[$field] ?? '' }}" @if($field === 'month') min="1" max="12" @elseif($field === 'year') min="1900" max="9998" @endif class="pf-input">
                    @if ($type === 'search') </span> @endif
                </label>
            @endforeach
            @foreach (['user' => 'User', 'cooperative' => 'Cooperative', 'module' => 'Module', 'action' => 'Action', 'role' => 'Role', 'period' => 'Accomplishment period'] as $field => $label)
                <label class="pf-label">{{ $label }}
                    <select name="{{ $field }}" class="pf-input">
                        @if ($field !== 'period')
                            <option value="">All</option>
                        @endif
                        @foreach ($options[$field] as $value => $text)
                            <option value="{{ $value }}" @selected((string) ($filters[$field] ?? '') === (string) $value)>{{ $text }}</option>
                        @endforeach
                    </select>
                </label>
            @endforeach
            <input type="hidden" name="per_page" value="{{ $entries->perPage() }}">
            <div class="pf-actions records-tools">
                <button type="submit" class="dash-button pf-primary">Apply Filters</button>
                <a href="{{ route('ui.activity-logs') }}" class="dash-button">Clear Filters</a>
            </div>
        </form>

        <div class="pf-table-scroll" role="region" aria-label="System activity table" tabindex="0">
            <table data-mobile-table-disabled class="pf-table w-full min-w-[68rem] text-left text-sm">
                <thead class="text-xs uppercase tracking-wide">
                    <tr>
                        @foreach (['No.', 'Date and time (Asia/Manila)', 'User', 'First Name', 'Last Name', 'Module', 'Action', 'Cooperative', 'Activity Description', 'Actions'] as $heading)
                            <th scope="col" class="pf-table-heading">{{ $heading }}</th>
                        @endforeach
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($entries as $entry)
                        @php($details = $entry->details ?? [])
                        <tr class="hover:bg-slate-50">
                            <td class="px-4 py-3">{{ $entries->firstItem() + $loop->index }}</td>
                            <td class="whitespace-nowrap px-4 py-3">{{ $entry->localTime()->format('M j, Y g:i:s A') }}</td>
                            <td class="px-4 py-3">{{ $entry->actor_name }} <span class="text-xs text-slate-500">#{{ $entry->actor_id }}</span></td>
                            <td class="px-4 py-3">{{ $entry->actor_first_name ?: '—' }}</td>
                            <td class="px-4 py-3">{{ $entry->actor_last_name ?: '—' }}</td>
                            <td class="px-4 py-3">{{ $entry->module ?? 'System' }}</td>
                            <td class="px-4 py-3"><span class="breeding-badge {{ $entry->validation_failed ? 'is-pending' : ($entry->status >= 400 ? 'is-bad' : '') }}">{{ $entry->action }}</span></td>
                            <td class="px-4 py-3">{{ implode(', ', $details['cooperatives'] ?? []) ?: '—' }}</td>
                            <td class="min-w-64 px-4 py-3">
                                <div class="whitespace-pre-line">{{ $entry->activityDescription() }}</div>
                            </td>
                            <td class="whitespace-nowrap">
                                <button type="button" class="dash-button pf-action" aria-label="View details for activity {{ $entry->id }}" aria-haspopup="dialog" aria-controls="activity-{{ $entry->id }}"
                                    onclick="document.getElementById(this.getAttribute('aria-controls')).showModal()"><x-cbed-line-icon name="eye" /> View Details</button>
                                @include('partials.activity-details')
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="10" class="records-empty">No activity matches these filters.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @include('partials.server-table-pagination', ['paginator' => $entries, 'filterParams' => $filters])
    </section>
</div>
@endsection
