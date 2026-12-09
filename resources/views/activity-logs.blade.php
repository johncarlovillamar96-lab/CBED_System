@extends('layouts.admin')

@section('title', 'Monitoring Visits')
@section('page-heading', 'Activity Logs')
@section('workspaceBodyClass', 'dashboard-workspace')

@include('partials.records-workspace-assets')

@section('content')
<div class="dashboard-workspace records-workspace breeding-workspace private-farmer-workspace space-y-5">
    <x-breeding-page-header title="Monitoring Visits" section="Activity Logs" breadcrumb="Monitoring Visits">
        @if (auth()->user()->isAdmin())
            <a href="{{ route('ui.activity-logs') }}" class="dash-button">System Activity</a>
        @endif
        <a href="{{ route('ui.monitoring') }}" class="dash-button"><x-cbed-line-icon name="arrow-left" /> Monitoring</a>
    </x-breeding-page-header>

    <section class="dash-card breeding-directory" aria-label="Saved visits">
        <div class="dash-panel-heading pf-section-heading"><h2>Saved visits</h2></div>
        <form method="get" action="{{ route('ui.activity-logs.monitoring') }}" data-auto-filters class="pf-toolbar breeding-toolbar">
            <label class="pf-label breeding-search">Search cooperative or creator
                <span class="records-search relative block">
                    <x-cbed-line-icon name="search" />
                    <input type="search" name="report_search" value="{{ $filters['report_search'] ?? '' }}" class="pf-input">
                </span>
            </label>
            <label class="pf-label">Cooperative
                <select name="cooperative_id" class="pf-input">
                    <option value="">All cooperatives</option>
                    @foreach($cooperatives as $cooperative)
                        <option value="{{ $cooperative->id }}" @selected((string) ($filters['cooperative_id'] ?? '') === (string) $cooperative->id)>{{ $cooperative->cooperative_name }}</option>
                    @endforeach
                </select>
            </label>
            <label class="pf-label">Visit date
                <input type="date" name="visit_date" value="{{ $filters['visit_date'] ?? '' }}" class="pf-input">
            </label>
            <label class="pf-label">Service
                <select name="report_specification" class="pf-input">
                    <option value="">All services</option>
                    @foreach($specifications as $key => $label)
                        <option value="{{ $key }}" @selected(($filters['report_specification'] ?? '') === $key)>{{ $label }}</option>
                    @endforeach
                </select>
            </label>
            <label class="pf-label">Availability
                <select name="report_availability" class="pf-input">
                    <option value="">All availability</option>
                    @foreach(['available' => 'Available', 'unavailable' => 'Unavailable'] as $key => $label)
                        <option value="{{ $key }}" @selected(($filters['report_availability'] ?? '') === $key)>{{ $label }}</option>
                    @endforeach
                </select>
            </label>
            <label class="pf-label">Monitoring status
                <select name="report_status" class="pf-input">
                    <option value="">All statuses</option>
                    @foreach(['completed' => 'Completed', 'pending' => 'Pending', 'unavailable' => 'Unavailable'] as $key => $label)
                        <option value="{{ $key }}" @selected(($filters['report_status'] ?? '') === $key)>{{ $label }}</option>
                    @endforeach
                </select>
            </label>
            <input type="hidden" name="per_page" value="{{ $reports->perPage() }}">
            <div class="pf-actions records-tools">
                <button type="submit" class="dash-button pf-primary">Apply Filters</button>
                <a href="{{ route('ui.activity-logs.monitoring') }}" class="dash-button">Clear Filters</a>
            </div>
        </form>

        <div class="pf-table-scroll" role="region" aria-label="Saved visits table" tabindex="0">
            <table data-mobile-table-disabled class="pf-table w-full min-w-[750px] text-left text-sm">
                <thead class="text-xs uppercase tracking-wide">
                    <tr>
                        <th scope="col" class="pf-table-heading">Visit date</th>
                        <th scope="col" class="pf-table-heading">Cooperative / Association</th>
                        <th scope="col" class="pf-table-heading">Total / Available / Unavailable</th>
                        <th scope="col" class="pf-table-heading">Services</th>
                        <th scope="col" class="pf-table-heading">Created by</th>
                        <th scope="col" class="pf-table-heading text-right">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($reports as $report)
                        <tr class="hover:bg-slate-50">
                            <td class="whitespace-nowrap px-5 py-3">{{ \Carbon\Carbon::parse($report->report_date)->format('F j, Y') }}</td>
                            <td class="px-5 py-3 font-medium text-slate-800">{{ $report->cooperative_name }}</td>
                            <td class="whitespace-nowrap px-5 py-3 tabular-nums">{{ $report->animal_count }} / {{ $report->animal_count - $report->unavailable_count }} / {{ $report->unavailable_count }}</td>
                            <td class="px-5 py-3">{{ $report->service_labels->implode(', ') ?: '—' }}</td>
                            <td class="px-5 py-3">{{ $report->created_by_name ?: '—' }}</td>
                            <td class="whitespace-nowrap px-5 py-3 text-right">
                                <a href="{{ route('ui.monitoring.reports.show', $report->id) }}" class="dash-button pf-action" aria-label="View report for {{ $report->cooperative_name }}" title="View report"><x-cbed-line-icon name="eye" /> View Report</a>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="records-empty">No saved visits match the filters.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @include('partials.server-table-pagination', ['paginator' => $reports])
    </section>
</div>
@endsection
