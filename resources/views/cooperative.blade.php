
{{-- resources/views/cooperative.blade.php --}}

@extends('layouts.admin')

@section('title', 'Cooperative Management | CBED')
@section('page-heading', 'Cooperative Management')
@section('workspaceBodyClass', 'dashboard-workspace')

@section('content')
<div x-data="cooperativePage()" x-cloak
     data-cooperative-index-url="{{ route('admin.cooperatives.data') }}"
     data-cooperative-store-url="{{ route('admin.cooperatives.store') }}"
     data-cooperative-update-url="{{ url('/cooperatives') }}"
     data-csrf-token="{{ csrf_token() }}"
     data-import-has-errors="{{ $errors->has('file') ? '1' : '0' }}"
     class="livestock-dashboard private-farmer-workspace cooperative-dashboard min-w-0">

    <header class="dash-header">
        <div>
            <p class="dash-breadcrumb">Workspace <span aria-hidden="true">/</span> Cooperatives</p>
            <h1>Cooperative Management</h1>
        </div>
        <div class="pf-actions print:hidden">
            <button type="button" class="dash-button" @click="downloadPDFReport()">
                <i class="fa-solid fa-file-pdf" aria-hidden="true"></i> PDF Report
            </button>
            <a href="{{ route('admin.cooperatives.export') }}" class="dash-button">
                <i class="fa-solid fa-download" aria-hidden="true"></i> Export Excel
            </a>
            @if(auth()->user()->isAdmin())
                <a href="{{ route('admin.cooperatives.template') }}" class="dash-button">
                    <i class="fa-solid fa-file-arrow-down" aria-hidden="true"></i> Download Template
                </a>
                <button type="button" class="dash-button" @click="openImportModal()"
                        aria-haspopup="dialog" aria-controls="cooperative-import">
                    <i class="fa-solid fa-upload" aria-hidden="true"></i> Import
                </button>
            @endif
        </div>
    </header>

    <section class="dash-kpis" aria-label="Cooperative summary">
        <template x-for="card in summaryCards()" :key="card.label">
            <article class="dash-card dash-kpi">
                <div class="flex items-center justify-between gap-2">
                    <h2 x-text="card.label"></h2>
                    <i :class="card.icon" aria-hidden="true"></i>
                </div>
                <p class="dash-kpi-value" x-text="isLoadingRecords || recordsError ? '—' : formatCount(card.value)"></p>
                <p class="dash-muted" x-text="card.description"></p>
            </article>
        </template>
    </section>

    <section class="dash-card cooperative-directory" aria-labelledby="cooperative-directory-heading">
        <div class="dash-panel-heading pf-section-heading">
            <div>
                <h2 id="cooperative-directory-heading">Cooperative Directory</h2>
                <p class="dash-muted" role="status" x-text="isLoadingRecords ? 'Loading cooperatives…' :
                    recordsError ? 'Records unavailable' : formatCount(filteredCooperatives().length) + ' matching records'"></p>
            </div>
            @if(auth()->user()->isAdmin())
                <button type="button" class="dash-button pf-primary" @click="openAddModal()"
                        aria-haspopup="dialog" aria-controls="cooperative-entry">
                    <i class="fa-solid fa-plus" aria-hidden="true"></i> Add Cooperative
                </button>
            @endif
        </div>

        <div class="pf-toolbar cooperative-toolbar">
            <label class="pf-label coop-search">
                Search cooperatives
                <input type="search" class="pf-input" x-model="filters.search" @input="page = 1"
                       placeholder="Cooperative name, herd code or CDA number">
            </label>
            @foreach ([
                'region' => ['Region', "availableValues('region')", 'All regions'],
                'province' => ['Province', "availableValues('province')", 'All provinces'],
                'municipality' => ['Municipality', "availableValues('municipality')", 'All municipalities'],
                'cooperative' => ['Cooperative', null, 'All cooperatives'],
                'accreditation' => ['Accreditation', "availableValues('accreditation_status')", 'All statuses'],
                'year' => ['Year enrolled', 'availableYears()', 'All years'],
            ] as $field => [$label, $options, $placeholder])
                <label class="pf-label">
                    {{ $label }}
                    <select class="pf-input" x-model="filters.{{ $field }}" @change="changeFilter('{{ $field }}')">
                        <option value="">{{ $placeholder }}</option>
                        @if ($field === 'cooperative')
                            <template x-for="coop in cooperatives" :key="coop.db_id">
                                <option :value="String(coop.db_id)" x-text="coop.id ? coop.name + ' (' + coop.id + ')' : coop.name"></option>
                            </template>
                        @else
                            <template x-for="item in {{ $options }}" :key="item">
                                <option :value="item" x-text="item"></option>
                            </template>
                        @endif
                    </select>
                </label>
            @endforeach
            <button type="button" class="dash-button pf-clear" @click="resetFilters()"
                    :disabled="!Object.values(filters).some(Boolean)">Clear Filters</button>
        </div>

        <details class="cooperative-compliance">
            <summary>
                Compliance filters
                <span class="dash-muted" x-show="complianceFilters.some(item => filters[item.key])"
                      x-text="'(' + complianceFilters.filter(item => filters[item.key]).length + ' active)'"></span>
            </summary>
            <div class="cooperative-compliance-fields">
                <template x-for="item in complianceFilters" :key="item.key">
                    <label class="pf-label">
                        <span x-text="item.label"></span>
                        <select class="pf-input" x-model="filters[item.key]" @change="page = 1">
                            <option value="">All</option>
                            <option value="complete">Complete</option>
                            <option value="incomplete">Incomplete</option>
                        </select>
                    </label>
                </template>
            </div>
        </details>

        <div class="pf-table-scroll" tabindex="0" role="region" aria-label="Cooperative records" :aria-busy="isLoadingRecords">
            <table data-mobile-table-disabled class="pf-table w-full min-w-[120rem] text-left text-sm">
                <thead>
                    <tr>
                        @foreach ([
                            'cda_registration_no' => 'CDA Registration No.', 'id' => 'Cooperative / Herd Code',
                            'name' => 'Cooperative Name', 'trustee_count' => 'Trustees', 'recipient_count' => 'Recipients',
                            'animals_released' => 'Total Animals Released', 'accreditation_status' => 'General Accreditation',
                            'coop_type' => 'Coop Type', 'category' => 'Category', 'region' => 'Region', 'province' => 'Province',
                            'municipality' => 'Municipality', 'fda_status' => 'FDA', 'nda_lto_status' => 'NDA - LTO',
                            'ncisa_status' => 'NCISA', 'philgeps_status' => 'PhilGEPS', 'ireb_status' => 'iREB',
                            'milk_testing_status' => 'Milk Testing', 'year_enrolled' => 'Year Enrolled',
                        ] as $field => $label)
                            <th scope="col" @class(['pf-table-heading', 'pf-pinned' => $field === 'name'])
                                :aria-sort="sortKey === '{{ $field }}' ? (sortDirection === 'asc' ? 'ascending' : 'descending') : null"
                                title="{{ match ($field) {
                                    'trustee_count' => 'Registered farmers and farmers linked by workbook herd assignments',
                                    'recipient_count' => 'Farmers linked to at least one animal in this cooperative’s inventory',
                                    'animals_released' => 'Animals counted for this cooperative, including recorded exits',
                                    default => $label,
                                } }}">
                                <button type="button" class="pf-sort" @click="sortBy('{{ $field }}')">
                                    {{ $label }}
                                    <i class="fa-solid" aria-hidden="true"
                                       :class="sortKey === '{{ $field }}' ? (sortDirection === 'asc' ? 'fa-arrow-up' : 'fa-arrow-down') : 'fa-sort'"></i>
                                </button>
                            </th>
                        @endforeach
                        <th scope="col" class="pf-table-heading">Actions</th>
                    </tr>
                </thead>

                <tbody class="divide-y divide-slate-100">
                    <template x-for="coop in paginatedCooperatives()" :key="coop.db_id">
                        <tr class="transition hover:bg-slate-50">
                            <td class="whitespace-nowrap px-5 py-4 text-slate-700"
                                x-text="coop.cda_registration_no || '—'"></td>
                            <td class="whitespace-nowrap px-5 py-4 font-semibold text-[#0b1f3a]"
                                x-text="coop.id"></td>

                            <th scope="row" class="pf-pinned px-5 py-4">
                                <button type="button" class="pf-profile-link text-left font-semibold" @click="viewCooperative(coop)"
                                        aria-haspopup="dialog" aria-controls="cooperative-details" x-text="coop.name"></button>
                                <template x-if="coop.herds?.length">
                                    <select x-model="coop.selected_herd" :aria-label="'Herd code for ' + coop.name" class="pf-input coop-herd-select">
                                        <option value="">All herd codes</option>
                                        <template x-for="herd in coop.herds" :key="herd.code">
                                            <option :value="herd.code" x-text="herd.code"></option>
                                        </template>
                                    </select>
                                </template>
                            </th>

                            <td class="px-5 py-4 text-center font-bold tabular-nums" x-text="cooperativeCount(coop, 'trustee_count')"></td>
                            <td class="px-5 py-4 text-center font-bold tabular-nums" x-text="cooperativeCount(coop, 'recipient_count')"></td>
                            <td class="px-5 py-4 text-center font-bold tabular-nums" x-text="cooperativeCount(coop, 'animals_released')"></td>
                            <td class="whitespace-nowrap px-5 py-4">
                                <span class="inline-flex rounded-full px-2.5 py-1 text-xs font-semibold"
                                    :class="accreditationClass(coop.accreditation_status)"
                                    x-text="coop.accreditation_status || 'Not specified'"></span>
                            </td>
                           

                            <td class="whitespace-nowrap px-5 py-4 text-slate-600"
                                x-text="coop.coop_type || '—'"></td>
                            <td class="whitespace-nowrap px-5 py-4 text-slate-600"
                                x-text="coop.category || '—'"></td>
                            <td class="whitespace-nowrap px-5 py-4 text-slate-600"
                                x-text="coop.region || '—'"></td>
                            <td class="whitespace-nowrap px-5 py-4 text-slate-600"
                                x-text="coop.province || '—'"></td>
                            <td class="whitespace-nowrap px-5 py-4 text-slate-600"
                                x-text="coop.municipality || '—'"></td>

                            <td class="whitespace-nowrap px-5 py-4 text-slate-600" x-text="coop.fda_status || '—'"></td>
                            <td class="whitespace-nowrap px-5 py-4 text-slate-600" x-text="coop.nda_lto_status || '—'"></td>
                            <td class="whitespace-nowrap px-5 py-4 text-slate-600" x-text="coop.ncisa_status || '—'"></td>
                            <td class="whitespace-nowrap px-5 py-4 text-slate-600" x-text="coop.philgeps_status || '—'"></td>
                            <td class="whitespace-nowrap px-5 py-4 text-slate-600" x-text="coop.ireb_status || '—'"></td>
                            <td class="whitespace-nowrap px-5 py-4 text-slate-600" x-text="coop.milk_testing_status || '—'"></td>


                            <td class="whitespace-nowrap px-5 py-4 text-slate-600"
                                x-text="coop.year_enrolled || '—'"></td>

                            <td class="whitespace-nowrap px-5 py-4">
                                <div class="farmer-row-actions">
                                    <label class="farmer-row-action-select">
                                        <span class="sr-only" x-text="'Action for ' + coop.name"></span>
                                        <select class="dash-button" @change="const action = $event.target.value; $event.target.value = ''; runRowAction(action, coop)">
                                            <option value="" disabled selected>Choose action</option>
                                            <option value="view">View details</option>
                                            @if(auth()->user()->isAdmin())<option value="edit">Edit cooperative</option>@endif
                                        </select>
                                        <i class="fa-solid fa-chevron-down" aria-hidden="true"></i>
                                    </label>
                                </div>
                            </td>
                        </tr>
                    </template>

                    <tr x-show="isLoadingRecords || recordsError">
                        <td colspan="20" class="px-5 py-12 text-center">
                            <p class="dash-muted" x-text="isLoadingRecords ? 'Loading cooperative records…' : recordsError"></p>
                            <button type="button" class="dash-button mt-3" x-show="recordsError && !isLoadingRecords" @click="loadCooperatives()">Retry</button>
                        </td>
                    </tr>
                    <tr x-show="!isLoadingRecords && !recordsError && filteredCooperatives().length === 0">
                        <td colspan="20" class="px-5 py-12 text-center">
                            <p class="font-semibold" x-text="cooperatives.length ? 'No cooperatives match your filters.' : 'No cooperative records are available.'"></p>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        {{-- Pagination --}}
        <div class="cooperative-pagination">
            @include('partials.table-pagination', ['count' => 'filteredCooperatives().length', 'page' => 'page', 'size' => 'perPage', 'pages' => 'totalPages()'])
        </div>
    </section>

    {{-- Add / Edit Modal --}}
    <div x-show="showFormModal" x-cloak
         class="fixed inset-0 z-[100] flex items-center justify-center overflow-y-auto bg-slate-950/50 p-4"
         @keydown.escape.window="showFormModal = false"
         @click.self="showFormModal = false"
         x-transition.opacity>

        <div id="cooperative-entry" class="dash-card coop-dialog w-full max-w-7xl"
             role="dialog" aria-modal="true" aria-labelledby="cooperative-entry-title" @click.stop x-transition.scale.origin.center>

            <div class="flex items-center justify-between border-b border-slate-200 px-6 py-5">
                <div>
                    <h2 id="cooperative-entry-title" class="text-xl font-extrabold"
                        x-text="editing ? 'Edit Cooperative' : 'Add Cooperative'"></h2>
                    <p class="mt-1 text-sm text-slate-500">
                        Enter the cooperative's official registration and location information.
                    </p>
                </div>
                <button type="button" @click="showFormModal = false"
                    class="cbed-close-button" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>

            <form class="coop-form" @submit.prevent="saveCooperative()">
                <div class="max-h-[70vh] overflow-y-auto p-6">

                    <div class="mb-5 flex items-center gap-2 text-sm font-bold uppercase tracking-wide text-[#0b1f3a]">
                        <i class="fa-solid fa-building"></i>
                        Cooperative Registration Information
                    </div>

                    <div class="grid grid-cols-1 gap-5 sm:grid-cols-2 lg:grid-cols-2">

                        {{-- 1 --}}
                        <div>
                            <label class="mb-1.5 block text-sm font-semibold text-slate-700">
                                CDA Registration No.
                            </label>
                            <input type="text" x-model.trim="form.cda_registration_no"
                                placeholder="Enter CDA registration number"
                                class="w-full rounded-lg border border-slate-300 px-3 py-2.5 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        </div>

                        {{-- 2 --}}
                        <div>
                            <label class="mb-1.5 block text-sm font-semibold text-slate-700">
                                Cooperative Code / Herd Code *
                            </label>
                            <input type="text" x-model.trim="form.id" required
                                placeholder="Enter cooperative / herd code"
                                class="w-full rounded-lg border border-slate-300 px-3 py-2.5 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        </div>

                        {{-- 3 --}}
                        <div>
                            <label class="mb-1.5 block text-sm font-semibold text-slate-700">
                                Cooperative Name *
                            </label>
                            <input type="text" x-model.trim="form.name" required
                                placeholder="Official cooperative name"
                                class="w-full rounded-lg border border-slate-300 px-3 py-2.5 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        </div>

                        {{-- 4 --}}
                        <div>
                            <label class="mb-1.5 block text-sm font-semibold text-slate-700">
                                Accreditation Status
                            </label>
                            <select x-model="form.accreditation_status"
                                class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm outline-none focus:border-blue-500">
                                <option value="">Select status</option>
                                <template x-for="item in accreditationOptions" :key="item">
                                    <option :value="item" x-text="item"></option>
                                </template>
                            </select>
                        </div>

                        {{-- 5 --}}
                        <div>
                            <label class="mb-1.5 block text-sm font-semibold text-slate-700">
                                Cooperative Type
                            </label>
                            <select x-model="form.coop_type"
                                class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm outline-none focus:border-blue-500">
                                <option value="">Select type</option>
                                <template x-for="item in coopTypes" :key="item">
                                    <option :value="item" x-text="item"></option>
                                </template>
                            </select>
                        </div>

                        {{-- 6 --}}
                        <div>
                            <label class="mb-1.5 block text-sm font-semibold text-slate-700">
                                Category
                            </label>
                            <select x-model="form.category"
                                class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm outline-none focus:border-blue-500">
                                <option value="">Select category</option>
                                <template x-for="item in categories" :key="item">
                                    <option :value="item" x-text="item"></option>
                                </template>
                            </select>
                        </div>

                        {{-- 7 --}}
                        <div>
                            <label class="mb-1.5 block text-sm font-semibold text-slate-700">
                                Date Established
                            </label>
                            <input type="date" x-model="form.date_established"
                                class="w-full rounded-lg border border-slate-300 px-3 py-2.5 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        </div>

                        {{-- 8 --}}
                        <div>
                            <label class="mb-1.5 block text-sm font-semibold text-slate-700">
                                Region
                            </label>
                            <input type="text" x-model.trim="form.region"
                                placeholder="e.g. Central Luzon"
                                class="w-full rounded-lg border border-slate-300 px-3 py-2.5 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        </div>

                        {{-- 9 --}}
                        <div>
                            <label class="mb-1.5 block text-sm font-semibold text-slate-700">
                                Province
                            </label>
                            <select x-model="form.province" @change="form.municipality = ''; form.barangay = ''; form.region = 'Central Luzon'"
                                class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                                <option value="" x-text="locationDataLoading ? 'Loading provinces...' : (locationDataError ? 'Location list unavailable' : 'Select Province')"></option>
                                <template x-for="province in provinceOptions" :key="province">
                                    <option :value="province" x-text="province"></option>
                                </template>
                            </select>
                        </div>

                        {{-- 10 --}}
                        <div>
                            <label class="mb-1.5 block text-sm font-semibold text-slate-700">
                                City / Town / Municipality
                            </label>
                            <select x-model="form.municipality" @change="form.barangay = ''; loadBarangays()" :disabled="!form.province"
                                class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100 disabled:bg-slate-100">
                                <option value="" x-text="locationDataLoading ? 'Loading locations...' : 'Select Municipality / City'"></option>
                                <template x-for="municipality in municipalityOptions(form.province)" :key="municipality">
                                    <option :value="municipality" x-text="municipality"></option>
                                </template>
                            </select>
                        </div>

                        {{-- 11 --}}
                        <div>
                            <label class="mb-1.5 block text-sm font-semibold text-slate-700">
                                Barangay
                            </label>
                            <select x-model="form.barangay" :disabled="!form.municipality"
                                class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100 disabled:bg-slate-100">
                                <option value="" x-text="barangaysLoading ? 'Loading barangays...' : 'Select Barangay'"></option>
                                <template x-for="barangay in selectedBarangays" :key="barangay">
                                    <option :value="barangay" x-text="barangay"></option>
                                </template>
                            </select>
                            <p x-show="locationDataError" x-text="locationDataError" class="mt-1 text-xs text-red-600"></p>
                        </div>

                        {{-- 13 --}}
                        <div>
                            <label class="mb-1.5 block text-sm font-semibold text-slate-700">
                                Year Enrolled
                            </label>
                            <input type="number" x-model.number="form.year_enrolled"
                                min="1900" max="2200" step="1"
                                placeholder="e.g. 2024"
                                class="w-full rounded-lg border border-slate-300 px-3 py-2.5 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        </div>

                        {{-- Accreditation and compliance tracking --}}
                        <div class="sm:col-span-2 mt-2 border-t border-slate-200 pt-4">
                            <h3 class="text-sm font-bold uppercase tracking-wide text-slate-700">Accreditations and Compliance</h3>
                            <p class="mt-1 text-xs text-slate-500">Record each requirement separately. Use Not Applicable when a requirement does not apply.</p>
                        </div>
                        <div>
                            <label class="mb-1.5 block text-sm font-semibold text-slate-700">FDA</label>
                            <select x-model="form.fda_status" class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm outline-none focus:border-blue-500"><option value="">Select status</option><template x-for="item in complianceStatusOptions" :key="item"><option :value="item" x-text="item"></option></template></select>
                        </div>
                        <div>
                            <label class="mb-1.5 block text-sm font-semibold text-slate-700">NDA - LTO</label>
                            <select x-model="form.nda_lto_status" class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm outline-none focus:border-blue-500"><option value="">Select status</option><template x-for="item in complianceStatusOptions" :key="item"><option :value="item" x-text="item"></option></template></select>
                        </div>
                        <div>
                            <label class="mb-1.5 block text-sm font-semibold text-slate-700">NCISA</label>
                            <select x-model="form.ncisa_status" class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm outline-none focus:border-blue-500"><option value="">Select status</option><template x-for="item in complianceStatusOptions" :key="item"><option :value="item" x-text="item"></option></template></select>
                        </div>
                        <div>
                            <label class="mb-1.5 block text-sm font-semibold text-slate-700">PhilGEPS</label>
                            <select x-model="form.philgeps_status" class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm outline-none focus:border-blue-500"><option value="">Select status</option><template x-for="item in complianceStatusOptions" :key="item"><option :value="item" x-text="item"></option></template></select>
                        </div>
                        <div>
                            <label class="mb-1.5 block text-sm font-semibold text-slate-700">iREB</label>
                            <select x-model="form.ireb_status" class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm outline-none focus:border-blue-500"><option value="">Select status</option><template x-for="item in complianceStatusOptions" :key="item"><option :value="item" x-text="item"></option></template></select>
                        </div>
                        <div>
                            <label class="mb-1.5 block text-sm font-semibold text-slate-700">Milk Testing</label>
                            <select x-model="form.milk_testing_status" class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm outline-none focus:border-blue-500"><option value="">Select status</option><template x-for="item in complianceStatusOptions" :key="item"><option :value="item" x-text="item"></option></template></select>
                        </div>

                    </div>
                </div>

                <div class="flex flex-col-reverse gap-3 border-t border-slate-200 bg-slate-50 px-6 py-4 sm:flex-row sm:justify-end">
                    <button type="button" @click="showFormModal = false" class="dash-button">
                        Cancel
                    </button>
                    <button type="submit" class="dash-button pf-primary" :disabled="isSaving">
                        <span x-text="isSaving ? 'Saving…' : editing ? 'Update Record' : 'Save Record'"></span>
                    </button>
                </div>
            </form>
        </div>
    </div>

    {{-- View Details Modal --}}
    <div x-show="showDetailModal" x-cloak
         class="fixed inset-0 z-[100] flex items-center justify-center overflow-y-auto bg-slate-950/50 p-4"
         @keydown.escape.window="showDetailModal = false"
         @click.self="showDetailModal = false"
         x-transition.opacity>

        <div id="cooperative-details" class="dash-card coop-dialog w-full max-w-3xl"
             role="dialog" aria-modal="true" aria-labelledby="cooperative-details-title" @click.stop x-transition.scale.origin.center>

            <div class="flex items-center justify-between border-b border-slate-200 px-6 py-5">
                <div>
                    <h2 id="cooperative-details-title" class="text-xl font-extrabold">Cooperative Details</h2>
                    <p class="mt-1 text-sm text-slate-500">
                        Official cooperative registration and location information.
                    </p>
                </div>
                <button type="button" @click="showDetailModal = false"
                    class="cbed-close-button" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>

            <div class="max-h-[70vh] overflow-y-auto p-6" x-show="selectedCooperative">
                <div class="mb-6 flex items-center gap-4 rounded-xl bg-slate-50 p-4">
                    <div class="min-w-0">
                        <h3 class="text-lg font-bold text-slate-900"
                            x-text="selectedCooperative?.name"></h3>
                        <p class="mt-1 text-sm text-slate-500">
                            Cooperative / Herd Code:
                            <span class="font-semibold text-[#0b1f3a]"
                                x-text="selectedCooperative?.id"></span>
                        </p>
                    </div>
                </div>

                <dl class="pf-details">
                    <template x-for="field in detailFields()" :key="field.label">
                        <div :class="field.wide ? 'sm:col-span-2 lg:col-span-3' : ''">
                            <dt x-text="field.label"></dt>
                            <dd class="whitespace-pre-wrap" x-text="field.value === '' || field.value == null ? '—' : field.value"></dd>
                        </div>
                    </template>
                </dl>
            </div>

            <div class="flex justify-end border-t border-slate-200 bg-slate-50 px-6 py-4">
                <button type="button" @click="showDetailModal = false"
                    class="dash-button">
                    Close
                </button>
            </div>
        </div>
    </div>

    {{-- Toast --}}
    <div x-show="toast.show" x-cloak
         x-transition:enter="transition ease-out duration-300"
         x-transition:enter-start="translate-y-3 opacity-0"
         x-transition:enter-end="translate-y-0 opacity-100"
         x-transition:leave="transition ease-in duration-200"
         x-transition:leave-start="opacity-100"
         x-transition:leave-end="opacity-0"
         class="fixed bottom-5 right-5 z-[200] flex max-w-sm items-start gap-3 rounded-xl border border-slate-200 bg-white p-4 shadow-xl">

        <div class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full"
             :class="toast.type === 'error' ? 'bg-red-100 text-red-600' : 'bg-emerald-100 text-emerald-600'">
            <i :class="toast.type === 'error' ? 'fa-solid fa-circle-exclamation' : 'fa-solid fa-circle-check'"></i>
        </div>

        <div class="min-w-0 flex-1">
            <p class="font-bold text-slate-900"
                x-text="toast.type === 'error' ? 'Unable to complete' : 'Success'"></p>
            <p class="mt-1 text-sm text-slate-600" x-text="toast.message"></p>
        </div>

        <button type="button" @click="toast.show = false"
            class="cbed-close-button" aria-label="Dismiss notification">
            <span aria-hidden="true">&times;</span>
        </button>
    </div>

    {{-- Printable PDF Report: use browser Print > Save as PDF --}}
    <section id="cooperative-pdf-report" x-show="printReport" x-cloak aria-hidden="true">
        <div class="pdf-report-header">
            <h1><x-carabao-header-logo :size="48" :badge="true" /> CBED Data System</h1>
            <h2>Cooperative Management Report</h2>
            <p>Generated: <span x-text="reportGeneratedAt"></span></p>
            <p>Report scope: <span x-text="filteredCooperatives().length"></span> cooperative record(s) matching current filters</p>
        </div>

        <div class="pdf-summary-grid">
            <div class="pdf-summary-card">
                <span>Total Cooperatives</span>
                <strong x-text="filteredCooperatives().length"></strong>
            </div>
            <div class="pdf-summary-card">
                <span>Provinces Covered</span>
                <strong x-text="new Set(filteredCooperatives().map(c => c.province).filter(Boolean)).size"></strong>
            </div>
            <div class="pdf-summary-card">
                <span>Municipalities</span>
                <strong x-text="new Set(filteredCooperatives().map(c => c.municipality).filter(Boolean)).size"></strong>
            </div>
            <div class="pdf-summary-card">
                <span>Accredited</span>
                <strong x-text="filteredCooperatives().filter(c => c.accreditation_status === 'Accredited').length"></strong>
            </div>
        </div>

        <table class="pdf-report-table">
            <thead>
                <tr>
                    <th>No.</th>
                    <th>CDA Registration No.</th>
                    <th>Cooperative / Herd Code</th>
                    <th>Cooperative Name</th>
                    <th>General Accreditation</th>
                    <th>FDA</th>
                    <th>NDA - LTO</th>
                    <th>NCISA</th>
                    <th>PhilGEPS</th>
                    <th>iREB</th>
                    <th>Milk Testing</th>
                    <th>Type</th>
                    <th>Category</th>
                    <th>Region</th>
                    <th>Province</th>
                    <th>Municipality</th>
                    <th>Year Enrolled</th>
                </tr>
            </thead>
            <tbody>
                <template x-for="(coop, index) in filteredCooperatives()" :key="'pdf-' + coop.id">
                    <tr>
                        <td x-text="index + 1"></td>
                        <td x-text="coop.cda_registration_no || '—'"></td>
                        <td x-text="coop.id || '—'"></td>
                        <td x-text="coop.name || '—'"></td>
                        <td x-text="coop.accreditation_status || '—'"></td>
                        <td x-text="coop.fda_status || '—'"></td>
                        <td x-text="coop.nda_lto_status || '—'"></td>
                        <td x-text="coop.ncisa_status || '—'"></td>
                        <td x-text="coop.philgeps_status || '—'"></td>
                        <td x-text="coop.ireb_status || '—'"></td>
                        <td x-text="coop.milk_testing_status || '—'"></td>
                        <td x-text="coop.coop_type || '—'"></td>
                        <td x-text="coop.category || '—'"></td>
                        <td x-text="coop.region || '—'"></td>
                        <td x-text="coop.province || '—'"></td>
                        <td x-text="coop.municipality || '—'"></td>
                        <td x-text="coop.year_enrolled || '—'"></td>
                    </tr>
                </template>
                <tr x-show="filteredCooperatives().length === 0">
                    <td colspan="17">No cooperative records match the current filters.</td>
                </tr>
            </tbody>
        </table>

        <div class="pdf-report-footer">
            CBED Data System · Cooperative Management · Database records
        </div>
    </section>

    <div x-cloak x-show="showImportModal" x-transition.opacity class="fixed inset-0 z-[100] flex items-center justify-center bg-slate-950/60 p-4" @click.self="showImportModal = false" @keydown.escape.window="showImportModal = false">
        <section id="cooperative-import" x-show="showImportModal" x-transition class="dash-card coop-dialog w-full max-w-xl p-5 sm:p-6" role="dialog" aria-modal="true" aria-labelledby="cooperative-import-heading">
            <div class="flex items-start justify-between gap-4">
                <div><h2 id="cooperative-import-heading" class="text-xl font-bold text-slate-900">Import cooperative file</h2><p class="mt-1 text-sm text-slate-500">Select an Excel workbook or CSV, then press Import.</p></div>
                <button type="button" @click="showImportModal = false" class="cbed-close-button" aria-label="Close"><span aria-hidden="true">&times;</span></button>
            </div>
            <form method="POST" action="{{ route('admin.cooperatives.import') }}" enctype="multipart/form-data" class="mt-5 space-y-4"
                  @submit="importSubmitting = true" :aria-busy="importSubmitting">
                @csrf
                <label class="pf-file-field" for="cooperative_import_file">Import file
                    <input id="cooperative_import_file" x-ref="cooperativeImportFile" name="file" type="file" accept=".xlsx,.xls,.csv,.txt" required
                           @change="importFileName = $event.target.files[0]?.name || ''" class="pf-file">
                    <span class="dash-muted">Excel or CSV (.xlsx, .xls, .csv, .txt)</span>
                </label>
                <p class="text-xs text-slate-500">Required columns: <b>No., Cooperative Name, Province, Municipality, Barangay</b>. Optional: <b>Coop Type</b>.</p>
                @error('file')<p role="alert" class="text-sm text-rose-700">{{ $message }}</p>@enderror
                <div class="flex justify-end gap-2 border-t pt-4">
                    <button type="button" @click="showImportModal = false" class="dash-button" :disabled="importSubmitting">Cancel</button>
                    <button type="submit" class="dash-button pf-primary" :disabled="!importFileName || importSubmitting"
                            x-text="importSubmitting ? 'Importing…' : 'Import File'">Import File</button>
                </div>
            </form>
        </section>
    </div>
</div>
@endsection

@push('styles')
<link rel="stylesheet" href="{{ asset('css/dashboard.css') }}">
<link rel="stylesheet" href="{{ asset('css/private-farmers.css') }}">
<style>
    [x-cloak] { display: none !important; }

    #cooperative-pdf-report {
        display: none;
        color: #111827;
        background: #fff;
        font-family: var(--cbed-font);
    }

    .pdf-report-header {
        margin-bottom: 18px;
        text-align: center;
    }

    .pdf-report-header h1 {
        margin: 0 0 4px;
        font-size: 18px;
        font-weight: 700;
    }

    .pdf-report-header h2 {
        margin: 0 0 8px;
        font-size: 15px;
        font-weight: 700;
    }

    .pdf-report-header p {
        margin: 3px 0;
        font-size: 10px;
    }

    .pdf-summary-grid {
        display: grid;
        grid-template-columns: repeat(4, minmax(0, 1fr));
        gap: 8px;
        margin-bottom: 16px;
    }

    .pdf-summary-card {
        border: 1px solid #cbd5e1;
        padding: 8px;
        text-align: center;
    }

    .pdf-summary-card span {
        display: block;
        font-size: 9px;
        color: #475569;
    }

    .pdf-summary-card strong {
        display: block;
        margin-top: 4px;
        font-size: 16px;
    }

    .pdf-report-table {
        width: 100%;
        border-collapse: collapse;
        table-layout: auto;
        font-size: 8px;
    }

    .pdf-report-table th,
    .pdf-report-table td {
        border: 1px solid #cbd5e1;
        padding: 5px 4px;
        vertical-align: top;
        overflow-wrap: anywhere;
    }

    .pdf-report-table th {
        background: #e2e8f0 !important;
        font-weight: 700;
        text-align: left;
    }

    .pdf-report-footer {
        margin-top: 14px;
        border-top: 1px solid #cbd5e1;
        padding-top: 6px;
        font-size: 8px;
        text-align: center;
    }

    @media print {
        @page {
            size: A4 landscape;
            margin: 12mm 18mm 12mm 18mm;
        }

        body * {
            visibility: hidden !important;
        }

        #cooperative-pdf-report,
        #cooperative-pdf-report * {
            visibility: visible !important;
        }

        #cooperative-pdf-report {
            display: block !important;
            position: absolute !important;
            inset: 0 auto auto 0 !important;
            width: 100% !important;
            margin: 0 !important;
            padding: 0 !important;
            background: #fff !important;
        }

        #cooperative-pdf-report .pdf-report-table thead {
            display: table-header-group;
        }

        #cooperative-pdf-report tr {
            break-inside: avoid;
            page-break-inside: avoid;
        }

        #cooperative-pdf-report .pdf-report-table th {
            print-color-adjust: exact;
            -webkit-print-color-adjust: exact;
        }
    }

    .cooperative-directory { container-type: inline-size; }
    .cooperative-toolbar { grid-template-columns: repeat(auto-fit, minmax(min(100%, 10rem), 1fr)); }
    .coop-search { grid-column: 1 / -1; min-width: 0; }
    .cooperative-compliance { padding: .7rem var(--pf-padding); border-bottom: 1px solid var(--dash-border); }
    .cooperative-compliance summary { width: fit-content; cursor: pointer; color: var(--dash-navy); font-size: .85rem; font-weight: 700; }
    .cooperative-compliance-fields {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(min(100%, 8.5rem), 1fr));
        gap: .7rem;
        padding-block: .65rem .2rem;
    }
    .cooperative-dashboard .pf-table-scroll { scrollbar-gutter: stable; }
    .cooperative-dashboard .pf-table td { padding-block: .75rem; }
    .cooperative-dashboard .pf-table tbody .pf-pinned { min-width: 10rem; }
    .coop-herd-select { min-height: 1.9rem; padding: .2rem .4rem; font-size: .75rem; }
    .cooperative-pagination b { color: var(--dash-navy); font-variant-numeric: tabular-nums; }
    .cooperative-pagination select { border-color: var(--dash-border); }
    .coop-dialog { max-height: 92dvh; overflow: auto; box-shadow: 0 18px 52px #0b1f3a30; }
    .coop-dialog :is(h2, h3) { color: var(--dash-navy); }
    .coop-form :is(input, select, textarea) { border-color: var(--dash-border); }
    .coop-form :is(input, select, textarea):focus { border-color: var(--dash-navy); }
    @container (min-width: 64rem) {
        .cooperative-toolbar { grid-template-columns: minmax(11rem, 1.65fr) repeat(6, minmax(0, 1fr)) auto; gap: .5rem; }
        .coop-search { grid-column: auto; }
        .cooperative-toolbar .pf-input { font-size: .8rem; padding-inline: .45rem; }
    }
</style>
@endpush


@push('scripts')
<script>
document.addEventListener('alpine:init', () => {
    Alpine.data('cooperativePage', () => ({
        cooperatives: [],

        coopTypes: [
            'Credit',
            'Multi Purpose',
            'Dairy',
            'Consumers',
            'Producers',
            'Service',
            'Marketing'
        ],

        categories: ['Primary', 'Secondary', 'Tertiary'],

        accreditationOptions: [
            'Accredited',
            'Not Accredited',
            'Pending',
            'Expired',
            'Suspended'
        ],

        complianceStatusOptions: [
            'Completed',
            'Registered',
            'Accredited',
            'Pending',
            'Not Started',
            'Expired',
            'Not Applicable'
        ],

        filters: {
            search: '',
            region: '',
            province: '',
            municipality: '',
            year: '',
            cooperative: '',
            accreditation: '',
            fda_status: '',
            nda_lto_status: '',
            ncisa_status: '',
            philgeps_status: '',
            ireb_status: '',
            milk_testing_status: ''
        },

        complianceFilters: [
            { key: 'fda_status', label: 'FDA' },
            { key: 'nda_lto_status', label: 'NDA-LTO' },
            { key: 'ncisa_status', label: 'NCISA' },
            { key: 'philgeps_status', label: 'PHILGEPS' },
            { key: 'ireb_status', label: 'IREB' },
            { key: 'milk_testing_status', label: 'Milk Testing' }
        ],

        page: 1,
        perPage: 15,
        sortKey: 'name',
        sortDirection: 'asc',

        showFormModal: false,
        showDetailModal: false,
        showImportModal: false,
        importFileName: '',
        importSubmitting: false,
        printReport: false,
        reportGeneratedAt: '',
        editing: false,
        editingOriginalId: null,
        editingOriginalDbId: null,

        apiUrls: {
            index: '',
            store: '',
            update: ''
        },

        isSaving: false,
        isLoadingRecords: false,
        recordsError: '',
        selectedCooperative: null,
        form: {},

        toast: {
            show: false,
            message: '',
            type: 'success'
        },

        provinceOptions: [],
        locationProvinces: [],
        locationMunicipalities: [],
        locationBarangays: [],
        selectedBarangays: [],
        barangaysLoading: false,
        locationDataLoading: false,
        locationDataError: '',

        /*
         * Correct common UTF-8 decoding errors:
         * NiÃ±o -> Niño
         *
         * Also attempts to repair text that has been
         * incorrectly decoded more than once.
         */
        fixPSGCName(value) {
            let text = String(value ?? '').trim();

            for (let attempt = 0; attempt < 2; attempt++) {
                if (!/[ÃÂâ]/.test(text)) break;

                try {
                    const bytes = Uint8Array.from(
                        text,
                        character => character.charCodeAt(0)
                    );

                    const decoded = new TextDecoder('utf-8', {
                        fatal: true
                    }).decode(bytes);

                    if (decoded === text) break;

                    text = decoded;
                } catch (error) {
                    break;
                }
            }

            return text;
        },

        municipalityOptions(province) {
            if (!province) return [];

            const selected = this.locationProvinces.find(
                item => item.name === province
            );

            if (!selected) return [];

            return this.locationMunicipalities
                .filter(item =>
                    String(item.provinceCode || '') ===
                    String(selected.code)
                )
                .map(item => item.name)
                .sort((a, b) => a.localeCompare(b, 'en'));
        },

        async loadBarangays() {
            this.selectedBarangays = [];
            this.form.barangay = '';

            if (!this.form.province || !this.form.municipality) {
                return;
            }

            const selectedProvince = this.locationProvinces.find(
                item => item.name === this.form.province
            );

            const selectedMunicipality =
                this.locationMunicipalities.find(item =>
                    item.name === this.form.municipality &&
                    String(item.provinceCode || '') ===
                    String(selectedProvince?.code || '')
                );

            if (!selectedMunicipality?.code) {
                this.locationDataError =
                    'Unable to identify the selected municipality. Please select it again.';
                return;
            }

            this.barangaysLoading = true;
            this.locationDataError = '';

            try {
                const url =
                    `https://psgc.cloud/api/v2/cities-municipalities/` +
                    `${encodeURIComponent(selectedMunicipality.code)}/barangays`;

                const response = await fetch(url, {
                    headers: { 'Accept': 'application/json' }
                });

                if (!response.ok) {
                    throw new Error(
                        `Barangay request failed (${response.status})`
                    );
                }

                const payload = await response.json();

                const rows = Array.isArray(payload)
                    ? payload
                    : Array.isArray(payload.data)
                        ? payload.data
                        : Array.isArray(payload.results)
                            ? payload.results
                            : [];

                this.selectedBarangays = rows
                    .map(item => this.fixPSGCName(
                        item.name ??
                        item.psgc_name ??
                        item.psgcName ??
                        ''
                    ))
                    .filter(Boolean)
                    .sort((a, b) => a.localeCompare(b, 'en'));

                if (!this.selectedBarangays.length) {
                    this.locationDataError =
                        'No barangays were returned for this municipality. Check your internet connection or the PSGC service.';
                }
            } catch (error) {
                console.error('Unable to load barangays:', error);

                this.locationDataError =
                    'Unable to load barangays. Check your internet connection and try selecting the municipality again.';

                this.selectedBarangays = [];
            } finally {
                this.barangaysLoading = false;
            }
        },

        async loadRegionIIILocations() {
            this.locationDataLoading = true;
            this.locationDataError = '';

            try {
                const base = 'https://psgc.cloud/api/v2';

                const getList = async path => {
                    const response = await fetch(`${base}/${path}`, {
                        headers: { 'Accept': 'application/json' }
                    });

                    if (!response.ok) {
                        throw new Error(
                            `PSGC request failed (${response.status})`
                        );
                    }

                    const payload = await response.json();

                    if (Array.isArray(payload)) return payload;
                    if (Array.isArray(payload.data)) return payload.data;
                    if (Array.isArray(payload.results)) {
                        return payload.results;
                    }

                    return [];
                };

                const [provinces, citiesMunicipalities] =
                    await Promise.all([
                        getList('provinces'),
                        getList('cities-municipalities')
                    ]);

                const codeOf = item => String(
                    item.code ??
                    item.psgc_code ??
                    item.psgcCode ??
                    ''
                );

                // Apply the name correction to all PSGC location names.
                const nameOf = item => this.fixPSGCName(
                    item.name ??
                    item.psgc_name ??
                    item.psgcName ??
                    ''
                );

                const regionOf = item => {
                    const region =
                        item.region ??
                        item.region_code ??
                        item.regionCode ??
                        '';

                    if (typeof region === 'object' && region !== null) {
                        return `${region.code ?? ''} ${region.name ?? ''}`;
                    }

                    return String(region);
                };

                const isRegionIII = item => {
                    const region = regionOf(item).toLowerCase();
                    const code = codeOf(item);

                    return region.includes('central luzon') ||
                        region.includes('region iii') ||
                        region === '03' ||
                        region.startsWith('030') ||
                        code.startsWith('03');
                };

                const regionProvinces = provinces
                    .filter(item => {
                        const code = codeOf(item);
                        return code.startsWith('03') || isRegionIII(item);
                    })
                    .map(item => ({
                        code: codeOf(item),
                        name: nameOf(item)
                    }))
                    .filter(item => item.code && item.name)
                    .sort((a, b) => a.name.localeCompare(b.name, 'en'));

                if (regionProvinces.length < 7) {
                    throw new Error(
                        'The complete Region III province list could not be verified from PSGC Cloud.'
                    );
                }

                const normalize = value => String(value ?? '')
                    .toLowerCase()
                    .normalize('NFD')
                    .replace(/[\u0300-\u036f]/g, '')
                    .replace(/[^a-z0-9]/g, '');

                const provinceRefOf = item => {
                    const raw =
                        item.province ??
                        item.province_code ??
                        item.provinceCode ??
                        '';

                    if (typeof raw === 'object' && raw !== null) {
                        return String(
                            raw.code ??
                            raw.psgc_code ??
                            raw.name ??
                            ''
                        );
                    }

                    return String(raw);
                };

                const canonicalProvinceCode = item => {
                    const ref = provinceRefOf(item);

                    const match = regionProvinces.find(province =>
                        ref === province.code ||
                        normalize(ref) === normalize(province.name) ||
                        (
                            ref &&
                            province.code.startsWith(ref) &&
                            ref.length >= 4
                        )
                    );

                    return match?.code || '';
                };

                const regionMunicipalities = citiesMunicipalities
                    .filter(item => {
                        const provinceCode = canonicalProvinceCode(item);

                        return Boolean(provinceCode) || isRegionIII(item);
                    })
                    .map(item => ({
                        code: codeOf(item),
                        name: nameOf(item),
                        provinceCode: canonicalProvinceCode(item)
                    }))
                    .filter(item =>
                        item.code &&
                        item.name &&
                        item.provinceCode
                    )
                    .sort((a, b) => a.name.localeCompare(b.name, 'en'));

                this.locationProvinces = regionProvinces;
                this.provinceOptions = regionProvinces.map(
                    item => item.name
                );

                this.locationMunicipalities = regionMunicipalities;
                this.locationBarangays = [];
                this.selectedBarangays = [];
            } catch (error) {
                console.error(
                    'Unable to load PSGC Region III data:',
                    error
                );

                this.locationDataError =
                    'Unable to load the complete Region III location list. Please check your internet connection and reload this page.';

                this.provinceOptions = [];
                this.locationProvinces = [];
                this.locationMunicipalities = [];
                this.locationBarangays = [];
                this.selectedBarangays = [];
            } finally {
                this.locationDataLoading = false;
            }
        },

        async init() {
            // Load real cooperative records from Laravel/MySQL.
            this.apiUrls.index =
                this.$root.dataset.cooperativeIndexUrl;

            this.apiUrls.store =
                this.$root.dataset.cooperativeStoreUrl;

            this.apiUrls.update =
                this.$root.dataset.cooperativeUpdateUrl;

            this.cooperatives = [];
            this.showImportModal = this.$root.dataset.importHasErrors === '1';
            this.resetForm();

            this.loadRegionIIILocations();
            await this.loadCooperatives();
        },

        cooperativeCount(coop, key) {
            return this.formatCount(this.cooperativeCountValue(coop, key));
        },

        cooperativeCountValue(coop, key) {
            const herd = coop.herds?.find(herd => herd.code === coop.selected_herd);
            return Number((herd ?? coop)[key] ?? 0);
        },

        formatCount(value) {
            return Number(value).toLocaleString();
        },

        openImportModal() {
            this.importFileName = '';
            this.importSubmitting = false;
            this.$refs.cooperativeImportFile.value = '';
            this.showImportModal = true;
        },

        runRowAction(action, coop) {
            if (action === 'view') this.viewCooperative(coop);
            if (action === 'edit') this.openEditModal(coop);
        },

        async loadCooperatives() {
            this.isLoadingRecords = true;
            this.recordsError = '';

            try {
                const response = await fetch(this.apiUrls.index, {
                    headers: { 'Accept': 'application/json' },
                    credentials: 'same-origin'
                });

                const payload = await response.json().catch(() => ({}));

                if (!response.ok) {
                    throw new Error(
                        payload.message ||
                        `Unable to load cooperative records (${response.status}).`
                    );
                }

                const rows = Array.isArray(payload) ? payload : payload?.data;
                if (!Array.isArray(rows)) throw new Error('The server did not return a list of cooperatives.');

                this.cooperatives = rows.map(row => ({
                    ...row,

                    db_id: row.db_id ??
                        row.database_id ??
                        row.id,

                    id: row.cooperative_code ?? row.id ?? '',
                    name: row.cooperative_name ?? row.name ?? '',
                    selected_herd: '',

                    cda_registration_no: row.cda_registration_no ?? '',
                    accreditation_status: row.accreditation_status ?? '',

                    fda_status: row.fda_status ?? '',
                    nda_lto_status: row.nda_lto_status ?? '',
                    ncisa_status: row.ncisa_status ?? '',
                    philgeps_status: row.philgeps_status ?? '',
                    ireb_status: row.ireb_status ?? '',
                    milk_testing_status: row.milk_testing_status ?? '',

                    coop_type: row.coop_type ?? '',
                    category: row.category ?? '',

                    date_established: row.date_established
                        ? String(row.date_established).slice(0, 10)
                        : '',

                    region: row.region ?? '',
                    province: row.province ?? '',
                    municipality: row.municipality ?? '',
                    barangay: row.barangay ?? '',
                    year_enrolled: row.year_enrolled ?? ''
                }));
                this.page = Math.min(this.page, this.totalPages());
            } catch (error) {
                console.error(
                    'Unable to load cooperative records:',
                    error
                );

                this.recordsError = error.message || 'Unable to load cooperative records from the database.';
                this.cooperatives = [];
            } finally {
                this.isLoadingRecords = false;
            }
        },

        async sendCooperativeRequest(url, method, record) {
            const csrf =
                this.$root.dataset.csrfToken ||
                document.querySelector('meta[name="csrf-token"]')
                    ?.getAttribute('content') ||
                '';

            const response = await fetch(url, {
                method,
                credentials: 'same-origin',
                headers: {
                    'Accept': 'application/json',
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': csrf,
                    'X-Requested-With': 'XMLHttpRequest'
                },
                body: JSON.stringify({
                    cda_registration_no:
                        record.cda_registration_no || null,

                    cooperative_code: record.id,
                    cooperative_name: record.name,

                    accreditation_status:
                        record.accreditation_status || null,

                    fda_status: record.fda_status || null,
                    nda_lto_status: record.nda_lto_status || null,
                    ncisa_status: record.ncisa_status || null,
                    philgeps_status: record.philgeps_status || null,
                    ireb_status: record.ireb_status || null,

                    milk_testing_status:
                        record.milk_testing_status || null,

                    coop_type: record.coop_type || null,
                    category: record.category || null,

                    date_established: record.date_established || null,
                    region: record.region || null,
                    province: record.province || null,
                    municipality: record.municipality || null,
                    barangay: record.barangay || null,
                    year_enrolled: record.year_enrolled || null
                })
            });

            const payload = await response.json().catch(() => ({}));

            if (!response.ok) {
                const validation = payload.errors
                    ? Object.values(payload.errors).flat().join(' ')
                    : '';

                throw new Error(
                    validation ||
                    payload.message ||
                    `Request failed (${response.status}).`
                );
            }

            return payload.data;
        },

        summaryCards() {
            const records = this.filteredCooperatives();

            return [
                {
                    label: 'Total Cooperatives',
                    value: records.length,
                    description: 'Matching filtered records',
                    icon: 'fa-solid fa-people-group'
                },
                {
                    label: 'Provinces Covered',
                    value: new Set(
                        records.map(c => c.province).filter(Boolean)
                    ).size,
                    description: 'Provinces in filtered results',
                    icon: 'fa-solid fa-map-location-dot'
                },
                {
                    label: 'Municipalities',
                    value: new Set(
                        records.map(c => c.municipality).filter(Boolean)
                    ).size,
                    description: 'Municipalities in filtered results',
                    icon: 'fa-solid fa-location-dot'
                },
                {
                    label: 'Accredited',
                    value: records.filter(
                        c => c.accreditation_status === 'Accredited'
                    ).length,
                    description: 'Accredited filtered records',
                    icon: 'fa-solid fa-certificate'
                }
            ];
        },

        matchesCompliance(status, selected) {
            if (!selected) return true;

            const normalized = String(status ?? '')
                .trim()
                .toLowerCase();

            const completeValues = [
                'completed',
                'complete',
                'registered',
                'accredited',
                'yes',
                'active'
            ];

            const isComplete = completeValues.includes(normalized);

            return selected === 'complete'
                ? isComplete
                : !isComplete;
        },

        filteredCooperatives() {
            const search = String(this.filters.search || '')
                .toLowerCase()
                .trim();

            return this.cooperatives.filter(c => {
                const matchesSearch = !search || [
                    c.id,
                    ...(c.herds ?? []).map(herd => herd.code),
                    c.cda_registration_no,
                    c.name,
                    c.accreditation_status,
                    c.fda_status,
                    c.nda_lto_status,
                    c.ncisa_status,
                    c.philgeps_status,
                    c.ireb_status,
                    c.milk_testing_status,
                    c.coop_type,
                    c.category,
                    c.region,
                    c.province,
                    c.municipality,
                    c.barangay,
                    c.year_enrolled
                ].some(value =>
                    String(value ?? '').toLowerCase().includes(search)
                );

                return matchesSearch
                    && (!this.filters.region ||
                        c.region === this.filters.region)
                    && (!this.filters.province ||
                        c.province === this.filters.province)
                    && (!this.filters.municipality ||
                        c.municipality === this.filters.municipality)
                    && (!this.filters.year ||
                        String(c.year_enrolled) ===
                        String(this.filters.year))
                    && (!this.filters.cooperative ||
                        String(c.db_id) === this.filters.cooperative)
                    && (!this.filters.accreditation ||
                        c.accreditation_status ===
                        this.filters.accreditation)
                    && this.matchesCompliance(
                        c.fda_status,
                        this.filters.fda_status
                    )
                    && this.matchesCompliance(
                        c.nda_lto_status,
                        this.filters.nda_lto_status
                    )
                    && this.matchesCompliance(
                        c.ncisa_status,
                        this.filters.ncisa_status
                    )
                    && this.matchesCompliance(
                        c.philgeps_status,
                        this.filters.philgeps_status
                    )
                    && this.matchesCompliance(
                        c.ireb_status,
                        this.filters.ireb_status
                    )
                    && this.matchesCompliance(
                        c.milk_testing_status,
                        this.filters.milk_testing_status
                    );
            }).sort((a, b) => this.compareCooperatives(a, b));
        },

        compareCooperatives(a, b) {
            const key = this.sortKey;
            const isCount = ['trustee_count', 'recipient_count', 'animals_released'].includes(key);
            const left = isCount ? this.cooperativeCountValue(a, key) : a[key];
            const right = isCount ? this.cooperativeCountValue(b, key) : b[key];
            const leftEmpty = left == null || left === '';
            const rightEmpty = right == null || right === '';
            if (leftEmpty !== rightEmpty) return Number(leftEmpty) - Number(rightEmpty);
            const order = isCount ? left - right : String(left ?? '').localeCompare(String(right ?? ''), 'en', {
                numeric: true, sensitivity: 'base'
            });
            return order * (this.sortDirection === 'asc' ? 1 : -1)
                || String(a.name).localeCompare(String(b.name), 'en')
                || Number(a.db_id) - Number(b.db_id);
        },

        sortBy(key) {
            this.sortDirection = this.sortKey === key && this.sortDirection === 'asc' ? 'desc' : 'asc';
            this.sortKey = key;
            this.page = 1;
        },

        changeFilter(field) {
            if (field === 'region') this.filters.province = '';
            if (field === 'region' || field === 'province') this.filters.municipality = '';
            this.page = 1;
        },

        paginatedCooperatives() {
            const start = (this.page - 1) * this.perPage;

            return this.filteredCooperatives().slice(
                start,
                start + this.perPage
            );
        },

        totalPages() {
            return Math.max(
                1,
                Math.ceil(
                    this.filteredCooperatives().length / this.perPage
                )
            );
        },

        availableValues(field) {
            let records = this.cooperatives;

            if (field === 'province' && this.filters.region) {
                records = records.filter(
                    c => c.region === this.filters.region
                );
            }

            if (field === 'municipality') {
                if (this.filters.region) {
                    records = records.filter(
                        c => c.region === this.filters.region
                    );
                }

                if (this.filters.province) {
                    records = records.filter(
                        c => c.province === this.filters.province
                    );
                }
            }

            return [
                ...new Set(records.map(c => c[field]).filter(Boolean))
            ].sort((a, b) => String(a).localeCompare(String(b), 'en'));
        },

        availableYears() {
            return [
                ...new Set(
                    this.cooperatives
                        .map(c => String(c.year_enrolled || ''))
                        .filter(Boolean)
                )
            ].sort().reverse();
        },

        resetFilters() {
            this.filters = {
                search: '',
                region: '',
                province: '',
                municipality: '',
                year: '',
                cooperative: '',
                accreditation: '',
                fda_status: '',
                nda_lto_status: '',
                ncisa_status: '',
                philgeps_status: '',
                ireb_status: '',
                milk_testing_status: ''
            };

            this.page = 1;
        },

        accreditationClass(status) {
            if (status === 'Accredited') {
                return 'bg-emerald-100 text-emerald-700';
            }

            if (status === 'Pending') {
                return 'bg-amber-100 text-amber-700';
            }

            if (status === 'Expired' || status === 'Suspended') {
                return 'bg-red-100 text-red-700';
            }

            return 'bg-slate-100 text-slate-600';
        },

        detailFields() {
            if (!this.selectedCooperative) return [];

            const c = this.selectedCooperative;

            return [
                { label: 'CDA Registration No.', value: c.cda_registration_no },
                { label: 'Cooperative Code / Herd Code', value: c.id },
                { label: 'Cooperative Name', value: c.name },
                { label: 'Accreditation Status', value: c.accreditation_status },
                { label: 'FDA', value: c.fda_status },
                { label: 'NDA - LTO', value: c.nda_lto_status },
                { label: 'NCISA', value: c.ncisa_status },
                { label: 'PhilGEPS', value: c.philgeps_status },
                { label: 'iREB', value: c.ireb_status },
                { label: 'Milk Testing', value: c.milk_testing_status },
                { label: 'Cooperative Type', value: c.coop_type },
                { label: 'Category', value: c.category },
                { label: 'Date Established', value: this.formatDate(c.date_established) },
                { label: 'Region', value: c.region },
                { label: 'Province', value: c.province },
                { label: 'City / Town / Municipality', value: c.municipality },
                { label: 'Barangay', value: c.barangay },
                { label: 'Year Enrolled', value: c.year_enrolled }
            ];
        },

        formatDate(date) {
            if (!date) return '—';

            const parts = String(date).split('-');
            if (parts.length !== 3) return date;

            const months = [
                'Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun',
                'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'
            ];

            const month = Number(parts[1]) - 1;

            if (month < 0 || month > 11) return date;

            return `${months[month]} ${Number(parts[2])}, ${parts[0]}`;
        },

        resetForm() {
            this.form = {
                cda_registration_no: '',
                id: '',
                name: '',
                accreditation_status: '',
                fda_status: '',
                nda_lto_status: '',
                ncisa_status: '',
                philgeps_status: '',
                ireb_status: '',
                milk_testing_status: '',
                coop_type: '',
                category: '',
                date_established: '',
                region: '',
                province: '',
                municipality: '',
                barangay: '',
                year_enrolled: new Date().getFullYear()
            };
        },

        openAddModal() {
            this.editing = false;
            this.editingOriginalId = null;
            this.editingOriginalDbId = null;

            this.resetForm();
            this.showFormModal = true;
        },

        openEditModal(coop) {
            this.editing = true;
            this.editingOriginalId = coop.id;
            this.editingOriginalDbId = coop.db_id;

            this.form = { ...coop };
            this.showFormModal = true;
        },

        viewCooperative(coop) {
            this.selectedCooperative = { ...coop };
            this.showDetailModal = true;
        },

        async saveCooperative() {
            if (this.isSaving) return;

            const id = String(this.form.id || '').trim();
            const name = String(this.form.name || '').trim();

            if (!id || !name) {
                this.notify(
                    'Cooperative Code / Herd Code and Cooperative Name are required.',
                    'error'
                );
                return;
            }

            const year = String(this.form.year_enrolled ?? '').trim();

            if (
                year &&
                (!/^\d{4}$/.test(year) ||
                    Number(year) < 1900 ||
                    Number(year) > 2200)
            ) {
                this.notify(
                    'Please enter a valid four-digit Year Enrolled.',
                    'error'
                );
                return;
            }

            const record = {
                cda_registration_no:
                    String(this.form.cda_registration_no || '').trim(),

                id,
                name,

                accreditation_status: this.form.accreditation_status || '',
                fda_status: this.form.fda_status || '',
                nda_lto_status: this.form.nda_lto_status || '',
                ncisa_status: this.form.ncisa_status || '',
                philgeps_status: this.form.philgeps_status || '',
                ireb_status: this.form.ireb_status || '',
                milk_testing_status: this.form.milk_testing_status || '',

                coop_type: this.form.coop_type || '',
                category: this.form.category || '',
                date_established: this.form.date_established || '',

                region: String(this.form.region || '').trim(),
                province: String(this.form.province || '').trim(),
                municipality: String(this.form.municipality || '').trim(),
                barangay: String(this.form.barangay || '').trim(),

                year_enrolled: year ? Number(year) : ''
            };

            this.isSaving = true;

            try {
                const url = this.editing
                    ? `${this.apiUrls.update}/${this.editingOriginalDbId}`
                    : this.apiUrls.store;

                await this.sendCooperativeRequest(
                    url,
                    this.editing ? 'PUT' : 'POST',
                    record
                );

                await this.loadCooperatives();

                this.showFormModal = false;
                this.page = 1;

                this.notify(
                    this.editing
                        ? 'Cooperative updated and saved to database.'
                        : 'Cooperative added and saved to database.'
                );
            } catch (error) {
                this.notify(
                    error.message ||
                    'Unable to save the cooperative to the database.',
                    'error'
                );
            } finally {
                this.isSaving = false;
            }
        },

        downloadPDFReport() {
            if (!this.filteredCooperatives().length) {
                this.notify(
                    'There are no cooperative records to include in the PDF report.',
                    'error'
                );
                return;
            }

            this.reportGeneratedAt = new Date().toLocaleString();
            this.printReport = true;

            this.$nextTick(() => {
                setTimeout(() => {
                    const resetPrintReport = () => {
                        this.printReport = false;
                        window.removeEventListener(
                            'afterprint',
                            resetPrintReport
                        );
                    };

                    window.addEventListener(
                        'afterprint',
                        resetPrintReport
                    );

                    window.print();

                    setTimeout(resetPrintReport, 1500);
                }, 100);
            });
        },

        notify(message, type = 'success') {
            this.toast.message = message;
            this.toast.type = type;
            this.toast.show = true;

            setTimeout(() => {
                this.toast.show = false;
            }, 3500);
        },

        csvHeaders() {
            return [
                'CDA Registration No.',
                'Cooperative Code / Herd Code',
                'Cooperative Name',
                'Accreditation Status',
                'FDA',
                'NDA - LTO',
                'NCISA',
                'PhilGEPS',
                'iREB',
                'Milk Testing',
                'Coop Type',
                'Category',
                'Date Established',
                'Region',
                'Province',
                'City/Town/Municipality',
                'Barangay',
                'Year Enrolled'
            ];
        },

        csvValues(c) {
            return [
                c.cda_registration_no,
                c.id,
                c.name,
                c.accreditation_status,
                c.fda_status,
                c.nda_lto_status,
                c.ncisa_status,
                c.philgeps_status,
                c.ireb_status,
                c.milk_testing_status,
                c.coop_type,
                c.category,
                c.date_established,
                c.region,
                c.province,
                c.municipality,
                c.barangay,
                c.year_enrolled
            ];
        },

        csvEscape(value) {
            return '"' +
                String(value ?? '').replace(/"/g, '""') +
                '"';
        },

        exportCSV() {
            const records = this.filteredCooperatives();

            if (!records.length) {
                this.notify(
                    'There are no filtered records to download.',
                    'error'
                );
                return;
            }

            const rows = records.map(c =>
                this.csvValues(c)
                    .map(value => this.csvEscape(value))
                    .join(',')
            );

            const csv = '\uFEFF' + [
                this.csvHeaders()
                    .map(value => this.csvEscape(value))
                    .join(','),
                ...rows
            ].join('\r\n');

            const blob = new Blob([csv], {
                type: 'text/csv;charset=utf-8;'
            });

            const url = URL.createObjectURL(blob);
            const link = document.createElement('a');

            link.href = url;
            link.download = 'cbed-cooperatives-filtered.csv';

            document.body.appendChild(link);
            link.click();
            link.remove();

            setTimeout(() => URL.revokeObjectURL(url), 1000);

            this.notify(
                `${records.length} cooperative record(s) downloaded.`
            );
        },

        parseCSV(text) {
            const rows = [];
            let row = [];
            let value = '';
            let quoted = false;

            text = text.replace(/^\uFEFF/, '');

            for (let i = 0; i < text.length; i++) {
                const ch = text[i];
                const next = text[i + 1];

                if (ch === '"' && quoted && next === '"') {
                    value += '"';
                    i++;
                } else if (ch === '"') {
                    quoted = !quoted;
                } else if (ch === ',' && !quoted) {
                    row.push(value);
                    value = '';
                } else if (
                    (ch === '\n' || ch === '\r') &&
                    !quoted
                ) {
                    if (ch === '\r' && next === '\n') i++;

                    row.push(value);

                    if (row.some(v => v.trim() !== '')) {
                        rows.push(row);
                    }

                    row = [];
                    value = '';
                } else {
                    value += ch;
                }
            }

            row.push(value);

            if (row.some(v => v.trim() !== '')) {
                rows.push(row);
            }

            return rows;
        },

        async importCSV(event) {
            const file = event.target.files?.[0];
            if (!file) return;

            try {
                const rows = this.parseCSV(await file.text());

                if (rows.length < 2) {
                    this.notify(
                        'The CSV file contains no cooperative records.',
                        'error'
                    );
                    return;
                }

                const headers = rows[0].map(header =>
                    header.trim().toLowerCase().replace(/^\uFEFF/, '')
                );

                const normalize = value => value
                    .toLowerCase()
                    .replace(/[^a-z0-9]/g, '');

                const findIndex = (...names) => {
                    const wanted = names.map(normalize);

                    return headers.findIndex(header =>
                        wanted.includes(normalize(header))
                    );
                };

                const idIndex = findIndex(
                    'Cooperative Code / Herd Code',
                    'Cooperative Code',
                    'Herd Code',
                    'Coop Code',
                    'Code',
                    'ID'
                );

                const nameIndex = findIndex(
                    'Cooperative Name',
                    'Coop Name',
                    'Name'
                );

                if (idIndex < 0 || nameIndex < 0) {
                    this.notify(
                        'CSV must contain Cooperative Code / Herd Code and Cooperative Name columns.',
                        'error'
                    );
                    return;
                }

                const get = (record, ...names) => {
                    const index = findIndex(...names);

                    return index >= 0
                        ? String(record[index] ?? '').trim()
                        : '';
                };

                let added = 0;
                let skipped = 0;

                for (const row of rows.slice(1)) {
                    const id = String(row[idIndex] ?? '').trim();
                    const name = String(row[nameIndex] ?? '').trim();

                    const duplicate = this.cooperatives.some(c =>
                        String(c.id).toLowerCase() === id.toLowerCase()
                    );

                    if (!id || !name || duplicate) {
                        skipped++;
                        continue;
                    }

                    const yearText = get(row, 'Year Enrolled');

                    const year = /^\d{4}$/.test(yearText)
                        ? Number(yearText)
                        : '';

                    const record = {
                        cda_registration_no: get(
                            row,
                            'CDA Registration No.',
                            'CDA Registration Number'
                        ),

                        id,
                        name,

                        accreditation_status: get(
                            row,
                            'Accreditation Status',
                            'Accreditation'
                        ),

                        fda_status: get(row, 'FDA'),
                        nda_lto_status: get(row, 'NDA - LTO', 'NDA-LTO'),
                        ncisa_status: get(row, 'NCISA'),
                        philgeps_status: get(row, 'PhilGEPS', 'PHIL GEPS'),
                        ireb_status: get(row, 'iREB', 'IREB'),

                        milk_testing_status: get(
                            row,
                            'Milk Testing',
                            'Milk Testing Status'
                        ),

                        coop_type: get(
                            row,
                            'Coop Type',
                            'Cooperative Type',
                            'Type'
                        ),

                        category: get(row, 'Category'),
                        date_established: get(row, 'Date Established'),
                        region: get(row, 'Region'),
                        province: get(row, 'Province'),

                        municipality: get(
                            row,
                            'City/Town/Municipality',
                            'Municipality',
                            'City',
                            'Town'
                        ),

                        barangay: get(row, 'Barangay'),
                        year_enrolled: year
                    };

                    try {
                        await this.sendCooperativeRequest(
                            this.apiUrls.store,
                            'POST',
                            record
                        );

                        added++;
                    } catch (error) {
                        console.error(
                            `Unable to import cooperative ${id}:`,
                            error
                        );

                        skipped++;
                    }
                }

                await this.loadCooperatives();

                this.page = 1;

                this.notify(
                    `Import complete: ${added} saved to database, ${skipped} skipped.`
                );
            } catch (error) {
                console.error('CSV import failed:', error);

                this.notify('Could not read the CSV file.', 'error');
            } finally {
                event.target.value = '';
            }
        }
    }));
    
});
</script>
@endpush
