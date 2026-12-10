@extends('layouts.admin')
@section('title', $directory[0].' | CBED')
@section('page-heading', $directory[0])
@section('inlineCalfDropNotifications', '1')

@section('workspaceBodyClass', 'dashboard-workspace')
@push('styles')
    <link rel="stylesheet" href="{{ asset('css/dashboard.css') }}">
    <link rel="stylesheet" href="{{ asset('css/private-farmers.css') }}">
@endpush

@section('content')
@php
    $privateFarmers = $role === 'private-farmers';
    $entryFields = $privateFarmers
        ? ['name' => 'Farmer Name', 'herd_code' => 'Herd Code', 'barangay' => 'Barangay']
        : ['name' => 'Name'];
    $entryFields += ['municipality' => 'Municipality', 'province' => 'Province', 'phone' => 'Phone Number'];
    $tableAnchor = $privateFarmers ? 'private-farmer-records' : 'milk-contact-records';
    $directoryUrl = route('ui.'.$role);
    $filterLabels = ['herd_code' => ['Herd Code', 'Herd Codes'], 'barangay' => ['Barangay', 'Barangays'],
        'municipality' => ['Municipality', 'Municipalities'], 'province' => ['Province', 'Provinces']];
@endphp
<div x-data class="livestock-dashboard private-farmer-workspace">
    <header class="dash-header">
        <div>
            <p class="dash-breadcrumb">Directories <span aria-hidden="true">/</span> {{ $privateFarmers ? 'Private Farmers' : 'Milk Contacts' }}</p>
            <h1>{{ $directory[0] }}</h1>
        </div>
        @if (auth()->user()->isAdmin())
            <button type="button" class="dash-button pf-primary" @click="$refs.contactEntry.showModal()" aria-haspopup="dialog" aria-controls="contact-entry">
                <i class="fa-solid fa-plus" aria-hidden="true"></i> Add {{ $directory[1] }}
            </button>
        @endif
    </header>

    @if (auth()->user()->isAdmin())
        <dialog id="contact-entry" x-ref="contactEntry" aria-labelledby="contact-entry-title"
                class="pf-dialog m-auto w-[calc(100%-2rem)] max-w-xl p-0"
                @if ($errors->contactEntry->any()) x-init="$el.showModal()" @endif>
            <form method="post" action="{{ route('ui.'.$role.'.store') }}">
                @csrf
                <header class="flex items-center justify-between gap-3 border-b border-slate-200 p-5">
                    <h2 id="contact-entry-title" class="text-lg font-bold text-[#12345a]">Add {{ $directory[1] }}</h2>
                    <button type="button" class="cbed-close-button" @click="$refs.contactEntry.close()" aria-label="Close">
                        <span aria-hidden="true">&times;</span>
                    </button>
                </header>
                <div class="grid gap-4 p-5 sm:grid-cols-2">
                    @if ($milkRoles)
                        <label class="pf-label">
                            Role
                            <select name="contact_role" required class="pf-input"
                                    @error('contact_role', 'contactEntry') aria-invalid="true" aria-describedby="contact-role-error" @enderror>
                                <option value="">Select role</option>
                                @foreach ($milkRoles as $value => $label)
                                    <option value="{{ $value }}" @selected(old('contact_role', $selectedRole) === $value)>{{ $label }}</option>
                                @endforeach
                            </select>
                            @error('contact_role', 'contactEntry')<span id="contact-role-error" class="mt-1 block text-rose-700">{{ $message }}</span>@enderror
                        </label>
                    @endif
                    @foreach ($entryFields as $field => $label)
                        <label class="pf-label">
                            {{ $label }}
                            <input name="{{ $field }}" type="{{ $field === 'phone' ? 'tel' : 'text' }}" value="{{ old($field) }}"
                                   class="pf-input"
                                   maxlength="{{ match($field) { 'name' => 160, 'phone' => 32, 'herd_code' => 60, default => 120 } }}"
                                   @required($field === 'name') @if ($field === 'name') autofocus @endif
                                   @error($field, 'contactEntry') aria-invalid="true" aria-describedby="contact-{{ $field }}-error" @enderror>
                            @error($field, 'contactEntry')
                                <span id="contact-{{ $field }}-error" class="mt-1 block text-rose-700">{{ $message }}</span>
                            @enderror
                        </label>
                    @endforeach
                </div>
                <footer class="flex justify-end gap-2 border-t border-slate-200 p-4">
                    <button type="button" class="dash-button" @click="$refs.contactEntry.close()">Cancel</button>
                    <button type="submit" class="dash-button pf-primary">{{ $privateFarmers ? 'Save' : 'Save Contact' }}</button>
                </footer>
            </form>
        </dialog>
    @endif

    <section id="{{ $tableAnchor }}" class="dash-card private-farmer-directory">
        <div class="dash-panel-heading pf-section-heading">
            <div>
                <h2>{{ $privateFarmers ? 'Private Farmer Records' : 'Milk Contacts' }}</h2>
                <p class="dash-muted"><strong>{{ number_format($contacts->total()) }}</strong> matching {{ Str::plural('record', $contacts->total()) }}</p>
            </div>
            @if ($privateFarmers)
                <a class="dash-button" href="{{ route('ui.private-farmers.print-table', request()->only(['q', 'herd_code', 'barangay', 'municipality', 'province', 'sort', 'direction'])) }}">
                    <i class="fa-solid fa-print" aria-hidden="true"></i> Print table
                </a>
            @endif
        </div>
        <form method="get" action="{{ $directoryUrl }}#{{ $tableAnchor }}" data-auto-filters
              @class(['pf-toolbar', 'pf-directory-toolbar' => $privateFarmers, 'pf-milk-toolbar' => !$privateFarmers])>
            <input type="hidden" name="per_page" value="{{ $contacts->perPage() }}">
            <input type="hidden" name="sort" value="{{ $sort }}">
            <input type="hidden" name="direction" value="{{ $direction }}">
            <div class="pf-search">
                <label for="{{ $role }}-search" class="pf-label">{{ $privateFarmers ? 'Search private farmers' : 'Search milk contacts' }}</label>
                <input id="{{ $role }}-search" name="q" type="search" value="{{ $search }}"
                       placeholder="{{ $privateFarmers ? 'Name, herd code, location or phone' : 'Name, location or phone' }}" class="pf-input">
            </div>
            @if ($milkRoles)
                <div>
                    <label for="milk-contacts-role" class="pf-label">Role</label>
                    <select id="milk-contacts-role" name="contact_role" class="pf-input">
                        <option value="">All roles</option>
                        @foreach ($milkRoles as $value => $label)
                            <option value="{{ $value }}" @selected($selectedRole === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
            @endif
            @foreach ($filterOptions as $field => $options)
                @php([$label, $plural] = $filterLabels[$field])
                <div>
                    <label for="{{ $role }}-{{ $field }}" class="pf-label">{{ $label }}</label>
                    <select id="{{ $role }}-{{ $field }}" name="{{ $field }}" class="pf-input">
                        <option value="">All {{ $plural }}</option>
                        @foreach ($options as $value)
                            <option value="{{ $value }}" @selected($filters[$field] === $value)>{{ $value }}</option>
                        @endforeach
                    </select>
                </div>
            @endforeach
            <a class="dash-button pf-clear" href="{{ route('ui.'.$role, ['per_page' => $contacts->perPage()]) }}#{{ $tableAnchor }}">Clear Filters</a>
            <noscript><button type="submit" class="dash-button">Apply Filters</button></noscript>
        </form>
        <div class="pf-table-scroll" tabindex="0" role="region" aria-label="{{ $directory[0] }} records">
            <table data-mobile-table-disabled @class(['pf-table w-full text-left text-sm', 'min-w-[52rem]' => $privateFarmers, 'min-w-[36rem]' => !$privateFarmers])>
                <thead>
                    <tr>
                        @if ($privateFarmers)<th scope="col" class="pf-table-heading">No.</th>@endif
                        @foreach ($sortColumns as $field => $label)
                            @php($sortUrl = route('ui.'.$role, request()->except(['page', 'sort', 'direction']) + ['sort' => $field, 'direction' => $sort === $field && $direction === 'asc' ? 'desc' : 'asc']))
                            <x-private-farmer-sort :field="$field" :sort="$sort" :direction="$direction" :href="$sortUrl.'#'.$tableAnchor" :class="$field === 'name' ? 'pf-pinned' : ''">
                                {{ $label }}
                            </x-private-farmer-sort>
                        @endforeach
                        @if ($privateFarmers)
                            <th scope="col" class="pf-table-heading text-right">Breedable</th>
                            <th scope="col" class="pf-table-heading text-right">Lactating</th>
                            <th scope="col" class="pf-table-heading text-right">Pregnant</th>
                            <th scope="col" class="pf-table-heading">Action</th>
                        @endif
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($contacts as $contact)
                        <tr>
                            @if ($privateFarmers)
                                <td class="px-5 py-3">{{ $contacts->firstItem() + $loop->index }}</td>
                                <th scope="row" class="pf-pinned px-5 py-3 font-semibold">
                                    <a class="pf-profile-link" href="{{ route('ui.private-farmers.profile', $contact->id) }}">{{ $contact->name }}</a>
                                </th>
                                <td class="px-5 py-3">{{ $contact->herd_code ?? '—' }}</td>
                                <td class="px-5 py-3">{{ $contact->barangay ?? '—' }}</td>
                            @else
                                <th scope="row" class="pf-pinned px-5 py-3 font-semibold">{{ $contact->name }}</th>
                                <td class="px-5 py-3"><span class="pf-role-label">{{ $milkRoles[$contact->role] }}</span></td>
                            @endif
                            <td class="px-5 py-3">{{ $contact->municipality ?? '—' }}</td>
                            <td class="px-5 py-3">{{ $contact->province ?? '—' }}</td>
                            <td class="whitespace-nowrap px-5 py-3">
                                @php($dialNumber = $privateFarmers ? '' : preg_replace('/[^0-9+]/', '', $contact->phone ?? ''))
                                @if ($dialNumber !== '')
                                    <a class="pf-profile-link" href="tel:{{ $dialNumber }}">{{ $contact->phone }}</a>
                                @else
                                    {{ $contact->phone ?? '—' }}
                                @endif
                            </td>
                            @if ($privateFarmers)
                                @foreach ($breedingTotals[$contact->id] as $total)
                                    <td class="px-5 py-3 text-right tabular-nums">{{ number_format($total) }}</td>
                                @endforeach
                                <td class="px-5 py-3">
                                    <div class="flex flex-wrap gap-2">
                                        <a href="{{ route('ui.private-farmers.profile', $contact->id) }}" class="dash-button pf-action" aria-label="View profile for {{ $contact->name }}">View profile</a>
                                        <a href="{{ route('ui.private-farmers.print', $contact->id) }}" class="dash-button pf-action" aria-label="Print animal summary for {{ $contact->name }}">Print</a>
                                    </div>
                                </td>
                            @endif
                        </tr>
                    @empty
                        <tr>
                            <td colspan="{{ count($sortColumns) + ($privateFarmers ? 5 : 0) }}" class="px-5 py-10 text-center">
                                @if ($privateFarmers)
                                    <p class="dash-muted">No private farmers match your filters.</p>
                                @elseif ($search !== '' || $selectedRole !== '' || array_filter($filters, fn ($value) => $value !== ''))
                                    <p class="dash-muted">No milk contacts match your search and filters.</p>
                                @else
                                    <p class="dash-muted">No milk contacts have been added yet.</p>
                                @endif
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @include('partials.server-table-pagination', ['paginator' => $contacts])
    </section>
</div>
@endsection
