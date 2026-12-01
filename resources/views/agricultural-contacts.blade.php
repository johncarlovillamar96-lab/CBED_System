@extends('layouts.admin')
@section('title', $directory[0].' | CBED')
@section('page-heading', $directory[0])
@section('inlineCalfDropNotifications', '1')

@section('content')
@php
    $privateFarmers = $role === 'private-farmers';
    $entryFields = $privateFarmers
        ? ['name' => 'Farmer Name', 'herd_code' => 'Herd Code', 'barangay' => 'Barangay']
        : ['name' => 'Name'];
    $entryFields += ['municipality' => 'Municipality', 'province' => 'Province', 'phone' => 'Phone Number'];
    $columns = $privateFarmers
        ? ['No.', 'Farmer Name', 'Herd Code', 'Barangay', 'Municipality', 'Province', 'Phone Number', 'Action']
        : ['Name', 'Role', 'Municipality', 'Province', 'Phone number'];
@endphp
<div x-data>
    <x-admin-page-header :page="$role" :title="$directory[0]" section="Directories">
        @if (auth()->user()->isAdmin())
            <button type="button" class="cbed-add-button" @click="$refs.contactEntry.showModal()" aria-haspopup="dialog" aria-controls="contact-entry">
                <i class="fa-solid fa-plus" aria-hidden="true"></i> Add {{ $directory[1] }}
            </button>
        @endif
    </x-admin-page-header>

    @if (auth()->user()->isAdmin())
        <dialog id="contact-entry" x-ref="contactEntry" aria-labelledby="contact-entry-title"
                class="m-auto max-h-[92vh] w-[calc(100%-2rem)] max-w-xl overflow-auto rounded-2xl bg-white p-0 shadow-2xl backdrop:bg-slate-950/60"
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
                        <label class="block text-sm font-medium">
                            Role
                            <select name="contact_role" required class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2">
                                <option value="">Select role</option>
                                @foreach ($milkRoles as $value => $label)
                                    <option value="{{ $value }}" @selected(old('contact_role', $selectedRole) === $value)>{{ $label }}</option>
                                @endforeach
                            </select>
                            @error('contact_role', 'contactEntry')<span class="mt-1 block text-rose-700">{{ $message }}</span>@enderror
                        </label>
                    @endif
                    @foreach ($entryFields as $field => $label)
                        <label class="block text-sm font-medium">
                            {{ $label }}
                            <input name="{{ $field }}" type="{{ $field === 'phone' ? 'tel' : 'text' }}" value="{{ old($field) }}"
                                   class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2"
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
                    <button type="button" class="cbed-page-button" @click="$refs.contactEntry.close()">Cancel</button>
                    <button type="submit" class="cbed-save-button">Save</button>
                </footer>
            </form>
        </dialog>
    @endif

    @if (session('success'))
        <p role="status" class="mb-4 rounded-lg bg-emerald-50 p-3 text-sm text-emerald-800">{{ session('success') }}</p>
    @endif

    <section @class(['cbed-card overflow-hidden', 'private-farmer-directory' => $privateFarmers])>
        @if ($privateFarmers)
            <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-200 p-5">
                <h2 class="text-lg font-bold text-[#12345a]">Private Farmer Records</h2>
                <div class="flex flex-wrap gap-2">
                    <span class="rounded-lg bg-slate-100 px-3 py-2 text-sm font-semibold">{{ number_format($contacts->total()) }} records</span>
                    <x-reset-filters :href="route('ui.private-farmers', ['per_page' => $contacts->perPage()])" />
                </div>
            </div>
            <form method="get" action="{{ route('ui.private-farmers') }}" data-auto-filters
                  class="grid grid-cols-1 gap-3 border-b border-slate-200 bg-slate-50 p-5 sm:grid-cols-2 xl:grid-cols-6">
                <input type="hidden" name="per_page" value="{{ $contacts->perPage() }}">
                <div class="xl:col-span-2">
                    <label for="private-farmers-search" class="filter-label">Search</label>
                    <input id="private-farmers-search" name="q" type="search" value="{{ $search }}"
                           placeholder="Farmer name, herd code, or location" class="filter-input">
                </div>
                @foreach (['herd_code' => ['Herd Code', 'Herd Codes'], 'barangay' => ['Barangay', 'Barangays'], 'municipality' => ['Municipality', 'Municipalities'], 'province' => ['Province', 'Provinces']] as $field => [$label, $plural])
                    <div>
                        <label for="private-farmers-{{ $field }}" class="filter-label">{{ $label }}</label>
                        <select id="private-farmers-{{ $field }}" name="{{ $field }}" class="filter-input">
                            <option value="">All {{ $plural }}</option>
                            @foreach ($filterOptions[$field] as $value)
                                <option value="{{ $value }}" @selected($filters[$field] === $value)>{{ $value }}</option>
                            @endforeach
                        </select>
                    </div>
                @endforeach
                <noscript><button type="submit" class="cbed-page-button">Apply Filters</button></noscript>
            </form>
        @else
        <form method="get" action="{{ route('ui.'.$role) }}" class="flex flex-wrap items-end gap-3 p-5">
            <input type="hidden" name="per_page" value="{{ $contacts->perPage() }}">
            <label class="text-sm font-medium">
                Search
                <input name="q" value="{{ $search }}" placeholder="{{ $privateFarmers ? 'Farmer name, herd code, or location' : 'Name, municipality, or province' }}" class="mt-1 block rounded-lg border border-slate-300 px-3 py-2">
            </label>
            @if ($milkRoles)
                <label class="text-sm font-medium">
                    Role
                    <select name="contact_role" class="mt-1 block rounded-lg border border-slate-300 px-3 py-2">
                        <option value="">All roles</option>
                        @foreach ($milkRoles as $value => $label)
                            <option value="{{ $value }}" @selected($selectedRole === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </label>
            @endif
            <button type="submit" class="cbed-page-button">Search</button>
            @if ($search !== '' || $selectedRole !== '')
                <a class="cbed-page-button" href="{{ route('ui.'.$role, ['per_page' => $contacts->perPage()]) }}">Clear filters</a>
            @endif
        </form>
        @endif
        <div class="overflow-x-auto">
            <table @class(['w-full text-left text-sm', 'min-w-[64rem] private-farmer-table' => $privateFarmers, 'min-w-[35rem]' => !$privateFarmers])>
                <thead @class(['bg-slate-100 text-slate-700', 'text-xs uppercase tracking-wide' => $privateFarmers])>
                    <tr>
                        @foreach ($columns as $column)
                            <th scope="col" class="px-5 py-3">{{ $column }}</th>
                        @endforeach
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($contacts as $contact)
                        <tr>
                            @if ($privateFarmers)
                                <td class="px-5 py-3">{{ $contacts->firstItem() + $loop->index }}</td>
                                <th scope="row" class="px-5 py-3 font-semibold">
                                    <a class="text-blue-800 underline-offset-2 hover:underline" href="{{ route('ui.private-farmers.profile', $contact->id) }}">{{ $contact->name }}</a>
                                </th>
                                <td class="px-5 py-3">{{ $contact->herd_code ?? '—' }}</td>
                                <td class="px-5 py-3">{{ $contact->barangay ?? '—' }}</td>
                            @else
                                <th scope="row" class="px-5 py-3 font-semibold">{{ $contact->name }}</th>
                                <td class="px-5 py-3">{{ $milkRoles[$contact->role] }}</td>
                            @endif
                            <td class="px-5 py-3">{{ $contact->municipality ?? '—' }}</td>
                            <td class="px-5 py-3">{{ $contact->province ?? '—' }}</td>
                            <td class="px-5 py-3">{{ $contact->phone ?? '—' }}</td>
                            @if ($privateFarmers)
                                <td class="px-5 py-3">
                                    <a href="{{ route('ui.private-farmers.profile', $contact->id) }}" class="cbed-record-action cbed-record-action--view" title="View profile" aria-label="View profile for {{ $contact->name }}">
                                        <i class="fa-solid fa-eye" aria-hidden="true"></i>
                                    </a>
                                </td>
                            @endif
                        </tr>
                    @empty
                        <tr><td colspan="{{ count($columns) }}" class="px-5 py-8 text-center text-slate-500">No matching contacts found.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @include('partials.server-table-pagination', ['paginator' => $contacts])
    </section>
</div>
@endsection

@push('styles')
<style>
    .private-farmer-directory .filter-label { display: block; margin-bottom: .375rem; font-size: .75rem; font-weight: 700; text-transform: uppercase; letter-spacing: .04em; color: #64748b; }
    .private-farmer-directory .filter-input { width: 100%; border: 1px solid #cbd5e1; border-radius: .5rem; background: #fff; padding: .625rem .75rem; font-size: .875rem; color: #1e293b; }
    .private-farmer-directory .filter-input:focus { outline: none; border-color: #0786a5; box-shadow: 0 0 0 3px rgba(7, 134, 165, .14); }
    .private-farmer-table { border-collapse: separate; border-spacing: 0; }
    .private-farmer-table thead th { background: #103c60; color: #fff; border-bottom: 3px solid #e8b22f; white-space: nowrap; }
    .private-farmer-table tbody tr:nth-child(even) { background: #f8fafc; }
    .private-farmer-table tbody tr:hover { background: #f0f8fb; }
    .private-farmer-table tbody :is(td, th) { border-bottom: 1px solid #e8edf3; vertical-align: middle; }
</style>
@endpush
