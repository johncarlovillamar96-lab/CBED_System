{{-- resources/views/farmer.blade.php --}}

@extends('layouts.admin')

@section('title', 'Farmer Management | CBED')
@section('page-heading', 'Farmer Management')
@section('workspaceBodyClass', 'dashboard-workspace')

@section('content')
<div
    x-data="farmerPage()"
    x-cloak
    data-farmer-index-url="{{ \Illuminate\Support\Facades\Route::has('admin.farmers.data') ? route('admin.farmers.data') : url('/admin/farmers/data') }}"
    data-farmer-store-url="{{ \Illuminate\Support\Facades\Route::has('admin.farmers.store') ? route('admin.farmers.store') : url('/admin/farmers') }}"
    data-farmer-bulk-url="{{ \Illuminate\Support\Facades\Route::has('admin.farmers.bulk') ? route('admin.farmers.bulk') : url('/admin/farmers/bulk') }}"
    data-farmer-import-url="{{ \Illuminate\Support\Facades\Route::has('admin.farmers.import') ? route('admin.farmers.import') : url('/admin/farmers/import') }}"
    data-farmer-update-url="{{ url('/admin/farmers') }}"
    data-cooperatives-url="{{ \Illuminate\Support\Facades\Route::has('admin.cooperatives.data') ? route('admin.cooperatives.data') : url('/admin/cooperatives/data') }}"
    class="farmer-dashboard livestock-dashboard min-w-0"
>
    <header class="dash-header">
        <div>
            <p class="dash-breadcrumb">Workspace <span aria-hidden="true">/</span> Farmers</p>
            <h1>Farmer Management</h1>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <button type="button" @click="downloadPDFReport()" class="dash-button">
                <i class="fa-solid fa-file-pdf" aria-hidden="true"></i> Download PDF Report
            </button>
            <button type="button" @click="exportCSV()" class="dash-button">
                <i class="fa-solid fa-file-export" aria-hidden="true"></i> Export
            </button>
            @if(auth()->user()->isAdmin())
                <button type="button" @click="openImportModal()" class="dash-button">
                    <i class="fa-solid fa-file-import" aria-hidden="true"></i> Import
                </button>
                <a href="{{ route('admin.farmers.template') }}" class="dash-button">
                    <i class="fa-solid fa-download" aria-hidden="true"></i> Downloadable Template
                </a>
            @endif
        </div>
    </header>

    <section class="dash-kpis" aria-label="Farmer statistics" :aria-busy="!analytics && isLoading">
        @foreach ([
            ['total', 'Total Farmers', 'fa-users'],
            ['male', 'Male Farmers', 'fa-person'],
            ['female', 'Female Farmers', 'fa-person-dress'],
            ['registered', 'Farmers with Registered Carabaos', 'fa-cow'],
        ] as [$key, $label, $icon])
            <article class="dash-card dash-kpi farmer-stat">
                <div class="flex items-center justify-between gap-2">
                    <h2>
                        <button type="button" @click="applyStat('{{ $key }}')" :aria-pressed="statActive('{{ $key }}')">{{ $label }}</button>
                    </h2>
                    <i class="fa-solid {{ $icon }}" aria-hidden="true"></i>
                </div>
                <p class="dash-kpi-value" x-text="analytics ? formatCount(analytics.{{ $key }}) : '—'"></p>
            </article>
        @endforeach
    </section>

    <section class="farmer-charts" aria-label="Farmer analytics">
        <article class="dash-card dash-panel">
            <div class="dash-panel-heading"><h2>Farmers by Sex</h2></div>
            <div class="dash-donut" x-show="analytics?.total && chartsAvailable">
                <canvas x-ref="sexChart" aria-hidden="true"></canvas>
                <div class="dash-donut-label"><strong x-text="formatCount(analytics?.total)"></strong><span>Farmers</span></div>
            </div>
            <dl class="dash-legend" x-show="analytics?.total">
                <template x-for="row in sexBreakdown()" :key="row.label">
                    <div><dt><span class="dash-dot" :style="{ background: row.color }"></span><span x-text="row.label"></span></dt><dd x-text="formatCount(row.total)"></dd></div>
                </template>
            </dl>
            <p class="dash-muted" x-show="analytics && !analytics.total">No farmer records available.</p>
        </article>
        @foreach (['cooperatives' => 'Farmers per Cooperative', 'provinces' => 'Farmers per Province'] as $group => $title)
            <article class="dash-card dash-panel">
                <div class="dash-panel-heading"><h2>{{ $title }}</h2></div>
                <div class="dash-chart dash-chart-bars" x-show="analytics?.{{ $group }}.length && chartsAvailable">
                    <canvas x-ref="{{ $group }}Chart" aria-hidden="true"></canvas>
                </div>
                <details class="dash-chart-data" x-show="analytics?.{{ $group }}.length" :open="!chartsAvailable">
                    <summary x-text="chartsAvailable && analytics?.{{ $group }}.length > 6 ? 'Top six shown · View all counts' : 'View all counts'"></summary>
                    <dl>
                        <template x-for="row in analytics?.{{ $group }} || []" :key="row.id ?? row.label ?? ''">
                            <div><dt x-text="row.label || 'Not recorded'"></dt><dd x-text="formatCount(row.total)"></dd></div>
                        </template>
                    </dl>
                </details>
                <p class="dash-muted" x-show="analytics && !analytics.{{ $group }}.length">No farmer records available.</p>
            </article>
        @endforeach
    </section>

    <section class="dash-card farmer-directory">
        <div class="dash-panel-heading farmer-directory-heading">
            <div>
                <h2>Farmer Records</h2>
                <p class="dash-muted" role="status" x-text="isLoading ? 'Loading records…' : loadError ? '' : formatCount(total) + ' matching records'"></p>
            </div>
            @if(auth()->user()->isAdmin())
                <button type="button" @click="openBulkModal()" class="dash-button farmer-add-primary"
                        aria-haspopup="dialog" aria-controls="farmer-add-dialog">
                    <i class="fa-solid fa-plus" aria-hidden="true"></i> Add Farmer
                </button>
            @endif
        </div>

        <div class="farmer-toolbar">
            <label class="farmer-search">
                <span>Search farmers</span>
                <input x-model="filters.search" @input.debounce.300ms="refreshDirectory()" type="search" maxlength="200"
                       placeholder="Name, contact number, cooperative or address" class="filter-input">
            </label>
            @foreach ([
                'province' => 'Province', 'municipality' => 'Municipality', 'barangay' => 'Barangay',
                'cooperative' => 'Cooperative', 'sex' => 'Sex', 'year' => 'Registration Year', 'animals' => 'Registered Carabaos',
            ] as $key => $label)
                <div class="farmer-select" x-data="{ open: false, query: '' }" @click.outside="open = false"
                     @keydown.escape.stop="if (open) { open = false; $refs.toggle.focus(); }">
                    <span id="farmer-label-{{ $key }}">{{ $label }}</span>
                    <button type="button" x-ref="toggle" class="filter-input farmer-select-toggle"
                            aria-labelledby="farmer-label-{{ $key }} farmer-value-{{ $key }}"
                            aria-controls="farmer-options-{{ $key }}" :aria-expanded="open"
                            @click="open = !open; query = ''; if (open) $nextTick(() => $refs.search.focus())">
                        <span id="farmer-value-{{ $key }}" x-text="filterLabel('{{ $key }}') || 'All'"></span>
                        <i class="fa-solid fa-chevron-down" aria-hidden="true"></i>
                    </button>
                    <div x-show="open" x-transition.opacity id="farmer-options-{{ $key }}" class="farmer-select-menu">
                        <input type="search" class="filter-input" x-ref="search" x-model="query" aria-label="Find {{ $label }} options" placeholder="Find an option">
                        <div class="farmer-select-list">
                            <button type="button" @click="setFilter('{{ $key }}', ''); open = false; $refs.toggle.focus()">All</button>
                            <template x-for="option in filterOptions('{{ $key }}', query)" :key="option.value">
                                <button type="button" :aria-pressed="filters.{{ $key }} === option.value"
                                        @click="setFilter('{{ $key }}', option.value); open = false; $refs.toggle.focus()" x-text="option.label"></button>
                            </template>
                            <p class="dash-muted px-2 py-1" x-show="!filterOptions('{{ $key }}', query).length">No options found.</p>
                        </div>
                    </div>
                </div>
            @endforeach
            <details class="farmer-date-filters">
                <summary>More registration filters</summary>
                <div class="farmer-toolbar">
                    <label>Quarter
                        <select x-model="filters.quarter" @change="refreshDirectory()" class="filter-input">
                            <option value="">All quarters</option>
                            @foreach (range(1, 4) as $quarter)
                                <option value="{{ $quarter }}">Q{{ $quarter }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label>Month
                        <select x-model="filters.month" @change="refreshDirectory()" class="filter-input">
                            <option value="">All months</option>
                            <template x-for="(month, index) in months" :key="month">
                                <option :value="String(index + 1)" x-text="month"></option>
                            </template>
                        </select>
                    </label>
                    <label>Registration From<input type="date" x-model="filters.dateFrom" @change="refreshDirectory()" class="filter-input"></label>
                    <label>Registration To<input type="date" x-model="filters.dateTo" @change="refreshDirectory()" class="filter-input"></label>
                </div>
            </details>
            <div class="farmer-active-filters">
                <template x-for="[key, value] in Object.entries(filters).filter(([, value]) => value.trim())" :key="key">
                    <button type="button" class="farmer-filter-pill" @click="setFilter(key, '')"
                            :aria-label="'Remove ' + filterNames[key] + ' filter'">
                        <span x-text="filterNames[key] + ': ' + (filterLabel(key) || value)"></span>
                        <span aria-hidden="true">&times;</span>
                    </button>
                </template>
                <button type="button" class="dash-button" @click="resetFilters()"
                        :disabled="!Object.values(filters).some(value => value.trim())">Clear All Filters</button>
            </div>
        </div>

        {{-- TABLE: FARMER COLUMNS --}}
        <div class="farmer-table-scroll" x-ref="tableScroll" tabindex="0" role="region" aria-label="Farmer records table"
             :aria-busy="isLoading" :style="{ '--farmer-page-height': pageTableHeight + 'px' }">
            <table data-mobile-table-disabled class="farmer-table min-w-[1750px] w-full divide-y divide-slate-200 text-left">
                <thead class="bg-slate-100 text-xs uppercase tracking-wider text-slate-600">
                    <tr>
                        @foreach ([
                            'id' => 'No.', 'name' => 'Farmer Name', 'sex' => 'Sex', 'birthday' => 'Birthday',
                            'age' => 'Age', 'civil_status' => 'Civil Status', 'position' => 'Position',
                            'barangay' => 'Barangay', 'municipality' => 'Municipality', 'province' => 'Province',
                            'district' => 'District', 'region' => 'Region', 'cooperative' => 'Cooperative',
                            'registration' => 'Date Register',
                        ] as $key => $label)
                            <th scope="col" @class(['whitespace-nowrap px-4 py-3.5 font-semibold', 'farmer-name-column' => $key === 'name'])
                                :aria-sort="sort === '{{ $key }}' ? (direction === 'asc' ? 'ascending' : 'descending') : null">
                                <button type="button" @click="sortBy('{{ $key }}')" class="farmer-sort">
                                    {{ $label }}
                                    <i class="fa-solid" aria-hidden="true"
                                       :class="sort === '{{ $key }}' ? (direction === 'asc' ? 'fa-arrow-up' : 'fa-arrow-down') : 'fa-sort'"></i>
                                </button>
                            </th>
                        @endforeach
                        <th class="whitespace-nowrap px-4 py-3.5 text-right font-semibold">Actions</th>
                    </tr>
                </thead>

                <tbody class="divide-y divide-slate-100 bg-white">
                    <template x-for="(farmer, index) in (isLoading || loadError ? [] : farmers)" :key="farmer.db_id">
                        <tr class="transition hover:bg-slate-50">
                            <td class="whitespace-nowrap px-4 py-4 text-sm text-slate-500"
                                x-text="(currentPage - 1) * perPage + index + 1"></td>

                            <td class="farmer-name-column px-4 py-4">
                                <div class="font-semibold text-slate-800" x-text="farmerName(farmer)"></div>
                                <div class="mt-0.5 text-xs text-slate-500" x-text="farmer.id"></div>
                            </td>

                            <td class="whitespace-nowrap px-4 py-4">
                                <span class="rounded-full px-2.5 py-1 text-xs font-semibold"
                                      :class="farmer.sex === 'Female' ? 'bg-pink-50 text-pink-700' : 'bg-blue-50 text-blue-700'"
                                      x-text="farmer.sex || '—'"></span>
                            </td>

                            <td class="whitespace-nowrap px-4 py-4 text-sm text-slate-600" x-text="formatFarmerDate(farmer.birthday)"></td>
                            <td class="whitespace-nowrap px-4 py-4 text-sm text-slate-600" x-text="age(farmer.birthday)"></td>
                            <td class="whitespace-nowrap px-4 py-4 text-sm text-slate-600" x-text="farmer.civil_status || '—'"></td>
                            <td class="whitespace-nowrap px-4 py-4 text-sm text-slate-600" x-text="farmer.position || '—'"></td>
                            <td class="whitespace-nowrap px-4 py-4 text-sm text-slate-600" x-text="farmer.barangay || '—'"></td>
                            <td class="whitespace-nowrap px-4 py-4 text-sm text-slate-600" x-text="farmer.municipality || '—'"></td>
                            <td class="whitespace-nowrap px-4 py-4 text-sm text-slate-600" x-text="farmer.province || '—'"></td>
                            <td class="whitespace-nowrap px-4 py-4 text-sm text-slate-600" x-text="farmer.district || '—'"></td>
                            <td class="whitespace-nowrap px-4 py-4 text-sm text-slate-600" x-text="farmer.region || '—'"></td>
                            <td class="whitespace-nowrap px-4 py-4 text-sm text-slate-600" x-text="farmer.cooperative || '—'"></td>
                            <td class="whitespace-nowrap px-4 py-4 text-sm text-slate-600" x-text="formatFarmerDate(farmer.registration_date)"></td>

                            <td class="whitespace-nowrap px-4 py-4 text-right">
                                <div class="farmer-row-actions">
                                    <label class="farmer-row-action-select">
                                        <span class="sr-only" x-text="'Action for ' + farmerName(farmer)"></span>
                                        <select class="dash-button"
                                                @change="runFarmerAction($event.target.value, farmer); $event.target.value = ''">
                                            <option value="" disabled selected>Choose action</option>
                                            <option value="view">View profile</option>
                                            @if(auth()->user()->isAdmin())
                                                <option value="edit">Edit farmer</option>
                                                <option value="delete">Delete farmer</option>
                                            @endif
                                        </select>
                                        <i class="fa-solid fa-chevron-down" aria-hidden="true"></i>
                                    </label>
                                </div>
                            </td>
                        </tr>
                    </template>

                    <tr x-show="isLoading || loadError">
                        <td colspan="15" class="px-6 py-12 text-center">
                            <p class="dash-muted" x-show="isLoading">Loading farmer records…</p>
                            <p class="dash-muted" x-show="loadError" x-text="loadError"></p>
                            <button type="button" class="dash-button mt-3" x-show="loadError" @click="loadFarmers()">Retry</button>
                        </td>
                    </tr>
                    <tr x-show="!isLoading && !loadError && total === 0">
                        <td colspan="15" class="px-6 py-14 text-center">
                            <i class="fa-solid fa-users text-3xl text-slate-300"></i>
                            <p class="mt-3 font-semibold text-slate-700">No farmer records found</p>
                            <p class="mt-1 text-sm text-slate-500">Try adjusting your filters or add farmer records.</p>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

      
        {{-- Pagination --}}
        <div class="farmer-pagination">
            <div class="farmer-pagination-summary">
                <p class="dash-muted">
                    Showing <strong x-text="total ? formatCount((currentPage - 1) * perPage + 1) + '–' + formatCount(Math.min(currentPage * perPage, total)) : '0'"></strong>
                    of <strong x-text="formatCount(total)"></strong>
                </p>
                <label>Rows per page
                    <select x-model.number="perPage" @change="refreshDirectory()" class="dash-button">
                        @foreach ([10, 25, 50, 100] as $size)
                            <option value="{{ $size }}">{{ $size }}</option>
                        @endforeach
                    </select>
                </label>
            </div>
            <nav class="farmer-pagination-nav" aria-label="Farmer records pagination">
                <button type="button" class="dash-button" @click="goToPage(currentPage - 1)" :disabled="isLoading || currentPage <= 1">
                    <i class="fa-solid fa-chevron-left" aria-hidden="true"></i> Previous
                </button>
                <label>Page
                    <select :value="currentPage" @change="goToPage(Number($event.target.value))" class="dash-button" :disabled="isLoading">
                        <template x-for="page in pages" :key="page"><option :value="page" :selected="page === currentPage" x-text="page"></option></template>
                    </select>
                    <span x-text="'of ' + pages"></span>
                </label>
                <button type="button" class="dash-button" @click="goToPage(currentPage + 1)" :disabled="isLoading || currentPage >= pages">
                    Next <i class="fa-solid fa-chevron-right" aria-hidden="true"></i>
                </button>
            </nav>
        </div>
    </section>


    {{-- BULK ADD FARMERS MODAL --}}
    <div x-show="bulkModalOpen" x-transition.opacity
         class="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/50 p-2 sm:p-4"
         @keydown.escape.window="if (!duplicateReviewOpen) bulkModalOpen = false"
         style="display:none">

        <div id="farmer-add-dialog" @click.outside="if (!isSavingBulk) bulkModalOpen = false" role="dialog" aria-modal="true" aria-labelledby="farmer-add-title"
             class="dash-card farmer-modal flex max-h-[96vh] w-[98vw] max-w-[1800px] flex-col overflow-hidden shadow-2xl">

            {{-- MODAL HEADER --}}
            <div class="flex items-center justify-between gap-4 border-b border-slate-200 px-5 py-4 sm:px-6">
                <div class="min-w-0">
                    <h2 id="farmer-add-title" class="text-lg">Add Farmers</h2>
                    <p class="mt-1 text-sm text-slate-500">
                        Enter multiple farmer records below and save them together.
                    </p>
                </div>

                <div class="flex shrink-0 items-center gap-3">
                    <span class="whitespace-nowrap rounded-lg bg-slate-100 px-3 py-2 text-sm font-bold text-slate-700">
                        <span x-text="bulkRows.length"></span> farmer(s)
                    </span>
                    <button type="button" @click="bulkModalOpen = false"
                            class="cbed-close-button"
                            title="Close" aria-label="Close">
                        <span aria-hidden="true">&times;</span>
                    </button>
                </div>
            </div>

            {{-- BULK TOOLBAR --}}
            <div class="flex flex-col gap-3 border-b border-slate-200 bg-slate-50 px-5 py-3 sm:flex-row sm:items-center sm:justify-between">
                <p class="text-sm text-slate-600">
                    <i class="fa-solid fa-circle-info mr-1 text-blue-600"></i>
                    Fields marked <span class="font-bold text-red-500">*</span> are required.
                </p>
                <div class="flex flex-wrap gap-2">
                    @if(auth()->user()->isAdmin())<button @click="addBulkRow()"
                            class="cbed-add-button inline-flex items-center gap-2 rounded-lg px-3 py-2 text-sm font-semibold">
                        <i class="fa-solid fa-plus"></i>
                        Add Row
                    </button>@endif
                </div>
            </div>

            {{-- BULK ENTRY TABLE --}}
            <div class="min-h-0 flex-1 overflow-auto">
                <table data-table-pagination class="min-w-[1900px] w-full border-collapse text-left">
                    <thead class="sticky top-0 z-10 bg-slate-100 text-xs uppercase tracking-wide text-slate-600">
                        <tr>
                            <th class="w-14 border-b border-slate-200 px-3 py-3 text-center">No.</th>
                            <th class="border-b border-slate-200 px-3 py-3">First Name *</th>
                            <th class="border-b border-slate-200 px-3 py-3">Middle Name</th>
                            <th class="border-b border-slate-200 px-3 py-3">Last Name *</th>
                            <th class="border-b border-slate-200 px-3 py-3">Sex *</th>
                            <th class="border-b border-slate-200 px-3 py-3">Birthday</th>
                            <th class="border-b border-slate-200 px-3 py-3">Civil Status</th>
                            <th class="border-b border-slate-200 px-3 py-3">Position</th>
                            <th class="border-b border-slate-200 px-3 py-3">Barangay</th>
                            <th class="border-b border-slate-200 px-3 py-3">Municipality</th>
                            <th class="border-b border-slate-200 px-3 py-3">Province</th>
                            <th class="border-b border-slate-200 px-3 py-3">Cooperative</th>
                            <th class="border-b border-slate-200 px-3 py-3">Registration Date *</th>
                            <th class="w-16 border-b border-slate-200 px-3 py-3 text-center">Action</th>
                        </tr>
                    </thead>

                    <tbody class="divide-y divide-slate-100">
                        <template x-for="(row, index) in bulkRows" :key="row.rowKey">
                            <tr class="align-top hover:bg-slate-50">
                                <td class="border-b border-slate-100 px-3 py-3 text-center text-sm font-semibold text-slate-500"
                                    x-text="index + 1"></td>

                                <td class="border-b border-slate-100 px-2 py-2">
                                    <input x-model="row.first_name" class="bulk-input" placeholder="First name" required>
                                </td>
                                <td class="border-b border-slate-100 px-2 py-2">
                                    <input x-model="row.middle_name" class="bulk-input" placeholder="Middle name">
                                </td>
                                <td class="border-b border-slate-100 px-2 py-2">
                                    <input x-model="row.last_name" class="bulk-input" placeholder="Last name" required>
                                </td>
                                <td class="border-b border-slate-100 px-2 py-2">
                                    <select x-model="row.sex" class="bulk-input" required>
                                        <option value="">Select</option>
                                        <option>Male</option>
                                        <option>Female</option>
                                    </select>
                                </td>
                                <td class="border-b border-slate-100 px-2 py-2">
                                    <input type="date" x-model="row.birthday" class="bulk-input">
                                </td>
                                <td class="border-b border-slate-100 px-2 py-2">
                                    <select x-model="row.civil_status" class="bulk-input">
                                        <option value="">Select</option>
                                        <option>Single</option>
                                        <option>Married</option>
                                        <option>Widowed</option>
                                        <option>Separated</option>
                                        <option>Others</option>
                                    </select>
                                </td>
                                <td class="border-b border-slate-100 px-2 py-2">
                                    <input x-model="row.position" class="bulk-input" placeholder="Position">
                                </td>
                                <td class="border-b border-slate-100 px-2 py-2">
                                    <select x-model="row.barangay" class="bulk-input" :disabled="!row.municipality || row.locationLoading">
                                        <option value="" x-text="row.locationLoading ? 'Loading barangays...' : 'Select Barangay'"></option>
                                        <template x-for="barangay in (rowBarangays[row.rowKey] || [])" :key="barangay"><option :value="barangay" x-text="barangay"></option></template>
                                    </select>
                                </td>
                                <td class="border-b border-slate-100 px-2 py-2">
                                    <select x-model="row.municipality" class="bulk-input" :disabled="!row.province" @change="row.barangay=''; loadBarangaysForRow(row)">
                                        <option value="">Select Municipality</option>
                                        <template x-for="municipality in municipalityOptions(row.province)" :key="municipality"><option :value="municipality" x-text="municipality"></option></template>
                                    </select>
                                </td>
                                <td class="border-b border-slate-100 px-2 py-2">
                                    <select x-model="row.province" class="bulk-input" @change="row.municipality=''; row.barangay=''; row.cooperative_id=''; rowBarangays[row.rowKey]=[]">
                                        <option value="" x-text="locationDataLoading ? 'Loading provinces...' : 'Select Province'"></option>
                                        <template x-for="province in provinceOptions" :key="province"><option :value="province" x-text="province"></option></template>
                                    </select>
                                </td>
                                <td class="border-b border-slate-100 px-2 py-2">
                                    <select
                                        x-model="row.cooperative_id"
                                        @change="row.cooperative_id = $event.target.value"
                                        class="bulk-input"
                                        :disabled="!row.province"
                                    >
                                        <option value="">Select Cooperative</option>

                                        <template
                                            x-for="coop in filteredCooperatives(row.province)"
                                            :key="coop.id"
                                        >
                                            <option
                                                :value="String(coop.id)"
                                                x-text="coop.cooperative_name"
                                            ></option>
                                        </template>
                                    </select>
                                    <p
                                        x-show="row.province && filteredCooperatives(row.province).length === 0"
                                        class="mt-1 text-xs text-amber-600"
                                    >No cooperatives registered in this province.</p>
                                </td>
                                <td class="border-b border-slate-100 px-2 py-2">
                                    <input type="date" x-model="row.registration_date" class="bulk-input" required>
                                </td>
                                <td class="border-b border-slate-100 px-2 py-2 text-center">
                                    <button type="button" @click="removeBulkRow(index)"
                                            :disabled="bulkRows.length === 1"
                                            class="inline-flex h-9 w-9 items-center justify-center rounded-lg border border-red-200 text-red-600 hover:bg-red-50 disabled:cursor-not-allowed disabled:opacity-30"
                                            title="Remove row">
                                        <i class="fa-solid fa-trash"></i>
                                    </button>
                                </td>
                            </tr>
                        </template>
                    </tbody>
                </table>
            </div>

            {{-- BULK FOOTER --}}
            <div class="flex flex-col gap-3 border-t border-slate-200 bg-slate-50 px-5 py-4 sm:flex-row sm:items-center sm:justify-between sm:px-6">
                <p class="text-sm text-slate-500">
                    <span class="font-semibold text-slate-700" x-text="bulkRows.length"></span>
                    farmer row(s) ready for entry.
                </p>
                <div class="flex flex-wrap justify-end gap-2">
                    <button @click="bulkModalOpen = false"
                            class="rounded-lg border border-slate-300 bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 hover:bg-slate-50">
                        Cancel
                    </button>
                    <button @click="saveBulkFarmers()" :disabled="isSavingBulk"
                            class="cbed-save-button">
                        Save All Records
                    </button>
                </div>
            </div>
        </div>
    </div>

    {{-- VIEW FARMER MODAL --}}
    <div x-show="viewModalOpen" x-transition.opacity
         class="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/50 p-3 sm:p-5"
         @click.self="viewModalOpen = false"
         @keydown.escape.window="viewModalOpen = false"
         style="display:none">
        <div role="dialog" aria-modal="true" aria-labelledby="farmer-profile-title"
             class="dash-card flex max-h-[90vh] w-full max-w-2xl flex-col overflow-hidden shadow-2xl">
            <div class="flex items-center justify-between border-b border-slate-200 px-6 py-5">
                <div>
                    <h2 id="farmer-profile-title" class="text-xl font-extrabold text-[var(--dash-navy)]" x-text="selectedFarmer ? farmerName(selectedFarmer) : 'Farmer Profile'"></h2>
                    <p class="mt-1 text-sm text-slate-500">Farmer profile</p>
                </div>
                <button type="button" @click="viewModalOpen = false" class="cbed-close-button" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="grid min-h-0 grid-cols-1 gap-4 overflow-y-auto p-6 sm:grid-cols-2">
                <template x-for="item in viewItems()" :key="item.label">
                    <div class="rounded-lg border border-slate-200 p-3">
                        <p class="text-xs font-semibold uppercase tracking-wide text-slate-500" x-text="item.label"></p>
                        <p class="mt-1 break-words text-sm font-semibold text-slate-800" x-text="item.value == null || item.value === '' ? '—' : item.value"></p>
                    </div>
                </template>
            </div>
            <div class="flex justify-end border-t border-slate-200 bg-slate-50 px-6 py-4">
                <button @click="viewModalOpen = false" class="rounded-lg bg-[#0b1f3a] px-5 py-2.5 text-sm font-semibold text-white hover:bg-[#122b4d]">
                    Close
                </button>
            </div>
        </div>
    </div>

    {{-- EDIT FARMER MODAL --}}
    <div x-show="editModalOpen" x-transition.opacity
         class="fixed inset-0 z-[60] flex items-center justify-center bg-slate-950/50 p-3 sm:p-5"
         @click.self="editModalOpen = false"
         @keydown.escape.window="if (!duplicateReviewOpen) editModalOpen = false"
         style="display:none">
        <div role="dialog" aria-modal="true" aria-labelledby="farmer-edit-title"
             class="dash-card farmer-modal flex max-h-[94vh] w-full max-w-5xl flex-col overflow-hidden shadow-2xl">
            <div class="flex items-center justify-between border-b border-slate-200 px-6 py-4">
                <div>
                    <h2 id="farmer-edit-title" class="text-lg">Edit Farmer</h2>
                    <p class="mt-1 text-sm text-slate-500" x-text="editFarmerName"></p>
                </div>
                <button type="button" @click="editModalOpen = false"
                        class="cbed-close-button"
                        aria-label="Close edit farmer modal">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>

            <div class="min-h-0 flex-1 overflow-y-auto p-5 sm:p-6">
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
                    <div>
                        <label class="mb-1 block text-xs font-semibold text-slate-600">First Name</label>
                        <input x-model="editForm.first_name" class="bulk-input">
                    </div>
                    <div>
                        <label class="mb-1 block text-xs font-semibold text-slate-600">Middle Name</label>
                        <input x-model="editForm.middle_name" class="bulk-input">
                    </div>
                    <div>
                        <label class="mb-1 block text-xs font-semibold text-slate-600" x-text="editForm.first_name ? 'Last Name *' : 'Last Name / Full Name on Record *'"></label>
                        <input x-model="editForm.last_name" class="bulk-input" required>
                    </div>
                    <div>
                        <label class="mb-1 block text-xs font-semibold text-slate-600">Sex</label>
                        <select x-model="editForm.sex" class="bulk-input">
                            <option value="">Unspecified</option>
                            <option value="Male">Male</option>
                            <option value="Female">Female</option>
                        </select>
                    </div>
                    <div>
                        <label class="mb-1 block text-xs font-semibold text-slate-600">Birthday</label>
                        <input type="date" x-model="editForm.birthday" class="bulk-input">
                    </div>
                    <div>
                        <label class="mb-1 block text-xs font-semibold text-slate-600">Cell Number</label>
                        <input x-model="editForm.cell_number" class="bulk-input">
                    </div>
                    <div>
                        <label class="mb-1 block text-xs font-semibold text-slate-600">Civil Status</label>
                        <select x-model="editForm.civil_status" class="bulk-input">
                            <option value="">Select Status</option>
                            <option>Single</option><option>Married</option><option>Widowed</option>
                            <option>Separated</option><option>Others</option>
                            <template x-if="editOriginalCivilStatus && !['Single', 'Married', 'Widowed', 'Separated', 'Others'].includes(editOriginalCivilStatus)">
                                <option :value="editOriginalCivilStatus" x-text="editOriginalCivilStatus"></option>
                            </template>
                        </select>
                    </div>
                    <div>
                        <label class="mb-1 block text-xs font-semibold text-slate-600">Occupation</label>
                        <input x-model="editForm.occupation" class="bulk-input">
                    </div>
                    <div>
                        <label class="mb-1 block text-xs font-semibold text-slate-600">Position</label>
                        <input x-model="editForm.position" class="bulk-input">
                    </div>
                    <div>
                        <label class="mb-1 block text-xs font-semibold text-slate-600">Province</label>
                        <input x-model="editForm.province" class="bulk-input">
                    </div>
                    <div>
                        <label class="mb-1 block text-xs font-semibold text-slate-600">Municipality</label>
                        <input x-model="editForm.municipality" class="bulk-input">
                    </div>
                    <div>
                        <label class="mb-1 block text-xs font-semibold text-slate-600">Barangay</label>
                        <input x-model="editForm.barangay" class="bulk-input">
                    </div>
                    <label class="text-xs font-semibold text-slate-600">District
                        <input x-model="editForm.district" class="bulk-input">
                    </label>
                    <label class="text-xs font-semibold text-slate-600">Region
                        <input :value="editRegion" class="bulk-input" readonly>
                    </label>
                    <div class="sm:col-span-2 lg:col-span-3">
                        <label class="mb-1 block text-xs font-semibold text-slate-600">Cooperative / Association</label>
                        <select x-model="editForm.cooperative_id" class="bulk-input">
                            <option value="">Solo Farmer / No Cooperative</option>
                            <template x-for="coop in editCooperativeOptions()" :key="coop.id">
                                <option :value="String(coop.id)" x-text="coop.cooperative_name"></option>
                            </template>
                        </select>
                        <p class="mt-1 text-xs text-slate-500">Choose “Solo Farmer / No Cooperative” to leave the farmer unlinked.</p>
                    </div>
                    <div>
                        <label class="mb-1 block text-xs font-semibold text-slate-600">Spouse Name</label>
                        <input x-model="editForm.spouse_name" class="bulk-input">
                    </div>
                    <div>
                        <label class="mb-1 block text-xs font-semibold text-slate-600">Spouse Occupation</label>
                        <input x-model="editForm.spouse_occupation" class="bulk-input">
                    </div>
                    <div>
                        <label class="mb-1 block text-xs font-semibold text-slate-600">Registration Date *</label>
                        <input type="date" x-model="editForm.registration_date" class="bulk-input" required>
                    </div>
                </div>
            </div>

            <div class="flex flex-wrap justify-end gap-2 border-t border-slate-200 bg-slate-50 px-5 py-4">
                <button type="button" @click="editModalOpen = false"
                        class="rounded-lg border border-slate-300 bg-white px-4 py-2.5 text-sm font-semibold text-slate-700">
                    Cancel
                </button>
                <button type="button" @click="saveFarmerUpdate()" :disabled="isSavingEdit"
                        class="cbed-save-button">
                    <span x-text="isSavingEdit ? 'Saving&hellip;' : 'Update Record'"></span>
                </button>
            </div>
        </div>
    </div>

    {{-- EXCEL IMPORT MODAL --}}
    <div x-show="importModalOpen" x-transition.opacity
         class="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/50 p-3 sm:p-5"
         @keydown.escape.window="closeImportModal()"
         style="display:none">
        <div @click.outside="closeImportModal()" role="dialog" aria-modal="true" aria-label="Import farmers"
             class="dash-card farmer-modal w-full max-w-xl overflow-hidden shadow-2xl">
            <div class="flex items-center justify-between border-b border-slate-200 px-6 py-5">
                <div>
                    <h2 class="text-lg font-bold text-slate-900">Import Farmer Excel File</h2>
                    <p class="mt-1 text-sm text-slate-500">Choose a cooperative, then import farmer names in A–Z order.</p>
                </div>
                <button type="button" @click="closeImportModal()" :disabled="importing || loadingImport" class="cbed-close-button" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>

            <div class="space-y-4 p-6">
                <div>
                    <label for="farmer_import_cooperative" class="mb-1.5 block text-sm font-semibold text-slate-700">Cooperative</label>
                    <select id="farmer_import_cooperative" x-model="importCooperativeId" :disabled="importing || loadingImport" class="w-full rounded-lg border border-slate-300 bg-white p-3 text-sm">
                        <option value="">Select an existing cooperative</option>
                        <template x-for="cooperative in cooperatives" :key="'import-coop-' + cooperative.id">
                            <option :value="cooperative.id" x-text="cooperative.cooperative_name + ' (ID ' + cooperative.id + ')' "></option>
                        </template>
                    </select>
                </div>
                <p class="rounded-lg border border-blue-200 bg-blue-50 p-3 text-sm text-blue-800">
                    Upload an Excel file (.xlsx, .xls, or .xlsm). For cooperative workbooks, farmer names and addresses are read from BD_ALL.
                </p>
                <input type="file" accept=".xlsx,.xls,.xlsm" @change="handleImportFile($event)"
                       :disabled="importing || loadingImport"
                       class="block w-full rounded-lg border border-slate-300 bg-white p-3 text-sm file:mr-3 file:rounded-md file:border-0 file:bg-slate-100 file:px-3 file:py-2 file:text-sm file:font-semibold">
                <div x-show="loadingImport" class="flex items-center gap-3 rounded-lg bg-slate-50 p-3 text-sm text-slate-700">
                    <i class="fa-solid fa-spinner fa-spin"></i>
                    <span>Uploading and saving records to MySQL. Please wait...</span>
                </div>
                <p x-show="importMessage" x-text="importMessage" class="whitespace-pre-line text-sm text-slate-600"></p>
            </div>

            <div class="flex justify-end gap-3 border-t border-slate-200 bg-slate-50 px-6 py-4">
                <button type="button" @click="closeImportModal()" :disabled="importing || loadingImport" class="rounded-lg border border-slate-300 bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 disabled:opacity-50">
                    Cancel
                </button>
                <button type="button" @click="saveImportedFarmers()" :disabled="!importReady || !importCooperativeId || importing || loadingImport" class="inline-flex items-center gap-2 rounded-lg bg-[#0b1f3a] px-4 py-2.5 text-sm font-semibold text-white hover:bg-[#122b4d] disabled:cursor-not-allowed disabled:opacity-50">
                    <i class="fa-solid" :class="importing ? 'fa-spinner fa-spin' : 'fa-file-import'"></i>
                    <span x-text="importing ? 'Saving records...' : 'Import Excel'"></span>
                </button>
            </div>
        </div>
    </div>

    <div x-show="duplicateReviewOpen" x-transition.opacity style="display:none"
         class="fixed inset-0 z-[80] flex items-center justify-center bg-slate-950/60 p-3 sm:p-5"
         @keydown.escape.window="if (duplicateReviewOpen) closeDuplicateReview(false)">
        <div role="dialog" aria-modal="true" aria-labelledby="farmer-duplicate-title"
             class="dash-card farmer-modal flex max-h-[92vh] w-full max-w-6xl flex-col overflow-hidden shadow-2xl">
            <header class="flex items-start justify-between gap-3 border-b border-slate-200 p-5">
                <div>
                    <h2 id="farmer-duplicate-title" class="text-lg" x-text="duplicateReviewRequired ? 'Review possible duplicate farmers' : 'Possible farmer matches'"></h2>
                    <p class="dash-muted mt-1" x-text="duplicateReviewRequired
                        ? 'Verify each match marked Review required. Continue only if the incoming farmers are different people.'
                        : 'Your changes were saved. These farmers share a name. Compare their province, cooperative, and other details below.'"></p>
                </div>
                <button type="button" x-ref="duplicateClose" class="cbed-close-button" aria-label="Close review"
                        @click="closeDuplicateReview(false)"><span aria-hidden="true">&times;</span></button>
            </header>
            <div class="min-h-0 flex-1 overflow-auto p-5">
                <template x-for="(entry, index) in duplicateMatches" :key="index">
                    <article class="dash-card mb-3 p-4">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <h3 class="font-bold" x-text="entry.incoming.name"></h3>
                            <span class="rounded-full border px-3 py-1 text-xs font-semibold"
                                  :class="entry.requires_confirmation ? 'border-amber-300 bg-amber-50 text-amber-900' : 'border-slate-200 bg-slate-50'"
                                  x-text="entry.requires_confirmation ? 'Review required' : 'Possible match'"></span>
                        </div>
                        <p class="dash-muted mt-1" x-text="[
                            entry.same_province === null ? 'Province unavailable' : entry.same_province ? 'Same province' : 'Different province',
                            entry.same_cooperative ? (entry.match.cooperative_id ? 'Same cooperative' : 'No cooperative recorded') : 'Different cooperative',
                            entry.same_birthday === null ? 'Birthday unavailable' : entry.same_birthday ? 'Same birthday' : 'Different birthdays',
                            entry.same_municipality === null ? '' : entry.same_municipality ? 'Same municipality' : 'Different municipality',
                            entry.same_barangay === null ? '' : entry.same_barangay ? 'Same barangay' : 'Different barangay'
                        ].filter(Boolean).join(' · ')"></p>
                        <div class="mt-3 overflow-x-auto">
                            <table data-mobile-table-disabled class="w-full min-w-[650px] text-left text-sm">
                                <thead class="bg-slate-50 text-xs font-semibold text-slate-600">
                                    <tr>
                                        @foreach (['Record', 'Farmer ID', 'Name', 'Province', 'Municipality', 'Barangay', 'Cooperative', 'Birthday', 'Registered animals'] as $column)
                                            <th scope="col" class="px-3 py-2">{{ $column }}</th>
                                        @endforeach
                                    </tr>
                                </thead>
                                <tbody>
                                    <template x-for="(record, rowIndex) in [entry.incoming, entry.match]" :key="rowIndex">
                                        <tr class="border-t border-slate-100 align-top">
                                            <th scope="row" class="whitespace-nowrap px-3 py-2 font-semibold"
                                                x-text="rowIndex === 0 ? 'Incoming' + (record.row ? ' #' + record.row : '') : record.row ? 'Batch row #' + record.row : 'Existing'"></th>
                                            <td class="px-3 py-2" x-text="record.farmer_code || record.id || '—'"></td>
                                            <td class="px-3 py-2" x-text="record.name || '—'"></td>
                                            <td class="px-3 py-2" x-text="record.province || '—'"></td>
                                            <td class="px-3 py-2" x-text="record.municipality || '—'"></td>
                                            <td class="px-3 py-2" x-text="record.barangay || '—'"></td>
                                            <td class="px-3 py-2" x-text="record.cooperative_id ? (record.cooperative || 'Cooperative') + ' (#' + record.cooperative_id + ')' : '—'"></td>
                                            <td class="whitespace-nowrap px-3 py-2" x-text="formatFarmerDate(record.birthday)"></td>
                                            <td class="px-3 py-2" x-text="rowIndex === 1 ? formatCount(record.registered_animals) : '—'"></td>
                                        </tr>
                                    </template>
                                </tbody>
                            </table>
                        </div>
                    </article>
                </template>
            </div>
            <footer class="flex flex-wrap items-center justify-between gap-3 border-t border-slate-200 bg-slate-50 p-4">
                <label x-show="duplicateReviewRequired" class="flex items-center gap-2 text-sm font-semibold">
                    <input type="checkbox" x-model="duplicateVerified">
                    I verified the flagged farmers are different people.
                </label>
                <div class="ml-auto flex flex-wrap gap-2">
                    <button type="button" class="dash-button" @click="closeDuplicateReview(false)" x-text="duplicateReviewRequired ? 'Cancel' : 'Done'"></button>
                    <button type="button" class="dash-button" x-show="duplicateReviewCanSkip"
                            @click="closeDuplicateReview('skip')">Skip flagged rows</button>
                    <button type="button" class="dash-button farmer-add-primary" x-show="duplicateReviewRequired"
                            :disabled="!duplicateVerified" @click="closeDuplicateReview('save')">Confirm and save</button>
                </div>
            </footer>
        </div>
    </div>

    {{-- TOAST --}}
    <div x-show="toast.show" x-transition
         class="fixed bottom-5 right-5 z-[70] flex max-w-sm items-start gap-3 rounded-xl bg-slate-900 px-4 py-3 text-sm text-white shadow-xl"
         style="display:none">
        <i class="fa-solid fa-circle-check mt-0.5 text-emerald-400"></i>
        <span x-text="toast.message"></span>
    </div>
</div>


    {{-- FOOTER --}}
    <div class="mt-6 flex flex-col gap-1 text-xs text-slate-500 sm:flex-row sm:items-center sm:justify-between">
        <span>CBED Data System · Farmer Management</span>
    </div>
@endsection

@push('styles')
<link rel="stylesheet" href="{{ asset('css/dashboard.css') }}">
<link rel="stylesheet" href="{{ asset('css/farmers.css') }}">
<style>
    [x-cloak] { display: none !important; }

    .filter-input {
        width: 100%;
        border: 1px solid #cbd5e1;
        border-radius: .5rem;
        background: #fff;
        padding: .625rem .75rem;
        font-size: .875rem;
        outline: none;
    }

    .filter-input:focus {
        border-color: #3b82f6;
        box-shadow: 0 0 0 2px rgb(59 130 246 / 10%);
    }

    .bulk-input {
        display: block;
        width: 100%;
        min-width: 125px;
        border: 1px solid #cbd5e1;
        border-radius: .5rem;
        background: #fff;
        padding: .625rem .65rem;
        font-size: .8125rem;
        outline: none;
    }

    .bulk-input:focus {
        border-color: #3b82f6;
        box-shadow: 0 0 0 2px rgb(59 130 246 / 10%);
    }

</style>
@endpush


@push('scripts')
<script defer src="{{ asset('js/chart.umd.min.js') }}"></script>
<script>
const registerFarmerPage = () => {
    if (!window.Alpine || window.__cbedFarmerPageRegistered) return;
    window.__cbedFarmerPageRegistered = true;
    window.Alpine.data('farmerPage', () => ({
        farmers: [],
        cooperatives: [],
        currentPage: 1,
        pageTableHeight: 0,
        perPage: 10,
        total: 0,
        pages: 1,
        sort: 'name',
        direction: 'asc',
        loadError: '',
        directoryRequest: null,
        analytics: null,
        years: [],
        locationFilters: ['province', 'municipality', 'barangay'],
        locationOptions: {},
        chartsAvailable: false,

        bulkModalOpen: false,
        viewModalOpen: false,
        editModalOpen: false,
        importModalOpen: false,
        isSavingEdit: false,
        isSavingBulk: false,
        duplicateReviewOpen: false,
        duplicateReviewRequired: false,
        duplicateReviewCanSkip: false,
        duplicateVerified: false,
        duplicateMatches: [],
        duplicateDecision: null,
        editingFarmerId: null,
        editOriginalSex: null,
        editOriginalCivilStatus: '',
        editFarmerName: '',
        editRegion: '',
        editSavedCooperative: null,
        editForm: {},

        selectedFarmer: null,
        bulkRows: [],
        rowSequence: 0,
        importMessage: '',
        importFile: null,
        importCooperativeId: '',
        importReady: false,
        importing: false,
        loadingImport: false,

        toast: { show: false, message: '' },
        toastTimer: null,

        api: {},
        isLoading: false,

        provinceOptions: [],
        locationProvinces: [],
        locationMunicipalities: [],
        rowBarangays: {},

        locationDataLoading: false,
        locationDataError: '',

        months: [
            'January', 'February', 'March', 'April',
            'May', 'June', 'July', 'August',
            'September', 'October', 'November', 'December'
        ],

        filters: {},
        filterNames: {
            search: 'Search', province: 'Province', municipality: 'Municipality',
            barangay: 'Barangay', cooperative: 'Cooperative', sex: 'Sex', animals: 'Registered Carabaos',
            year: 'Year', quarter: 'Quarter', month: 'Month', dateFrom: 'From', dateTo: 'To'
        },

        // --------------------------------------------------
        // INITIALIZATION
        // --------------------------------------------------

        async init() {
            const params = new URLSearchParams(window.location.search);
            this.filters = Object.fromEntries(Object.keys(this.filterNames).map(key => [key, params.get(key) || '']));
            this.currentPage = Math.max(1, Number.parseInt(params.get('page'), 10) || 1);
            const size = Number(params.get('per_page'));
            if ([10, 25, 50, 100].includes(size)) this.perPage = size;
            const sort = params.get('sort');
            if (this.sortKeys.includes(sort)) this.sort = sort;
            this.direction = params.get('direction') === 'desc' ? 'desc' : 'asc';
            this.api = {
                index: this.$root.dataset.farmerIndexUrl,
                store: this.$root.dataset.farmerStoreUrl,
                bulk: this.$root.dataset.farmerBulkUrl,
                import: this.$root.dataset.farmerImportUrl,
                update: this.$root.dataset.farmerUpdateUrl,
                cooperatives: this.$root.dataset.cooperativesUrl
            };

            // Load the table immediately in parallel with location/cooperative data.
            // The slow external PSGC request should not block farmer records.
            await Promise.all([
                this.loadFarmers(true),
                this.loadCooperatives(),
                this.loadRegionIIILocations()
            ]);
        },

        csrf() {
            return document.querySelector('meta[name="csrf-token"]')?.content
                || @json(csrf_token());
        },

        async request(url, options = {}) {
            const response = await fetch(url, {
                credentials: 'same-origin',
                ...options,
                headers: {
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': this.csrf(),
                    ...(options.headers || {})
                }
            });

            const payload = await response.json().catch(() => ({}));

            if (!response.ok) {
                if (response.status === 409 && payload.duplicate_confirmation && Array.isArray(payload.duplicate_review)) {
                    return payload;
                }
                const validationErrors = payload.errors
                    ? Object.values(payload.errors).flat().join(' ')
                    : '';

                throw new Error(
                    validationErrors ||
                    payload.message ||
                    `Request failed (${response.status})`
                );
            }

            return payload;
        },

        async requestFarmerWrite(url, options) {
            const form = options.body instanceof FormData;
            const body = form ? options.body : JSON.parse(options.body);
            while (true) {
                const payload = await this.request(url, { ...options, body: form ? body : JSON.stringify(body) });
                if (!payload.duplicate_confirmation) {
                    if (payload.duplicate_notices?.length) this.openDuplicateReview(payload.duplicate_notices, false);
                    return payload;
                }
                this.openDuplicateReview(payload.duplicate_review, true, form);
                const decision = await new Promise(resolve => { this.duplicateDecision = resolve; });
                if (!decision) return null;
                if (form) {
                    body.set('duplicate_confirmation', payload.duplicate_confirmation);
                    if (decision === 'skip') body.set('duplicate_action', 'skip');
                    else body.delete('duplicate_action');
                } else {
                    body.duplicate_confirmation = payload.duplicate_confirmation;
                }
            }
        },

        openDuplicateReview(matches, required, canSkip = false) {
            this.duplicateMatches = matches;
            this.duplicateReviewRequired = required;
            this.duplicateReviewCanSkip = canSkip;
            this.duplicateVerified = false;
            this.duplicateReviewOpen = true;
            this.$nextTick(() => this.$refs.duplicateClose.focus());
        },

        closeDuplicateReview(decision) {
            if (decision === 'save' && !this.duplicateVerified) return;
            if (decision === 'skip' && !this.duplicateReviewCanSkip) return;
            const resolve = this.duplicateDecision;
            this.duplicateDecision = null;
            this.duplicateReviewOpen = false;
            if (resolve) resolve(decision);
        },

        // --------------------------------------------------
        // CHARACTER ENCODING FIX
        // --------------------------------------------------

        fixPSGCName(value) {
            const text = String(value ?? '').trim();

            // Do not alter correctly encoded text.
            if (!/[ÃÂâ]/.test(text)) {
                return text;
            }

            try {
                // Convert common UTF-8 mojibake back to UTF-8.
                const bytes = Uint8Array.from(
                    text,
                    character => character.charCodeAt(0)
                );

                return new TextDecoder('utf-8', {
                    fatal: true
                }).decode(bytes);
            } catch (error) {
                return text;
            }
        },

        // --------------------------------------------------
        // FARMER RECORD NORMALIZATION
        // --------------------------------------------------

        normalizeFarmer(row) {
            return {
                ...row,
                region: row.directory_region ?? row.region,

                db_id: row.id ?? row.db_id ?? row.database_id,

                // Keep the database ID separately for update/delete.
                id: row.farmer_code || String(row.id),

                cooperative_id: row.cooperative_id
                    ? String(row.cooperative_id)
                    : '',

                cooperative:
                    row.cooperative_record?.cooperative_name ||
                    row.cooperative?.cooperative_name ||
                    row.cooperative ||
                    '',

                registration_date: String(row.directory_registration_date || row.registration_date || row.created_at || '').slice(0, 10),

                birthday: row.birthday
                    ? String(row.birthday).slice(0, 10)
                    : ''
            };
        },

        async loadFarmers(announce = false, refreshAnalytics = false) {
            this.directoryRequest?.abort();
            const controller = new AbortController();
            this.directoryRequest = controller;
            this.isLoading = true;
            this.loadError = '';

            try {
                const url = this.directoryUrl();
                if (!this.analytics || refreshAnalytics) url.searchParams.set('analytics', '1');
                const payload = await this.request(url, { signal: controller.signal });
                if (controller.signal.aborted) return;

                this.farmers = payload.farmers.map(row => this.normalizeFarmer(row));
                this.total = payload.total;
                this.pages = payload.pages;
                this.currentPage = payload.page;
                this.locationOptions = payload.options;
                if (this.pageTableHeight) {
                    this.$nextTick(() => { this.$refs.tableScroll.scrollTop = 0; });
                }

                const location = new URL(window.location.href);
                location.searchParams.delete('region');
                const filterParams = this.directoryParams();
                for (const key of [...Object.keys(this.filters), 'page', 'per_page', 'sort', 'direction']) {
                    if (filterParams.has(key)) location.searchParams.set(key, filterParams.get(key));
                    else location.searchParams.delete(key);
                }
                window.history.replaceState(window.history.state, '', location);

                if (payload.analytics) {
                    this.analytics = payload.analytics;
                    this.years = payload.years;
                    this.$nextTick(() => this.renderCharts());
                }
                if (announce) this.$dispatch('cbed-data-status');
            } catch (error) {
                if (!controller.signal.aborted) this.loadError = 'Unable to load farmers: ' + error.message;
            } finally {
                if (!controller.signal.aborted) this.isLoading = false;
            }
        },

        async loadCooperatives() {
            try {
                const payload = await this.request(this.api.cooperatives);

                const rows = Array.isArray(payload)
                    ? payload
                    : (
                        payload.cooperatives ??
                        payload.data ??
                        []
                    );

                this.cooperatives = rows
                    .map(cooperative => {
                        let province =
                            cooperative.province ??
                            cooperative.province_name ??
                            cooperative.provinceName ??
                            '';

                        if (province && typeof province === 'object') {
                            province = province.name ??
                                province.province_name ??
                                '';
                        }

                        const databaseId =
                            cooperative.db_id ??
                            cooperative.cooperative_id ??
                            cooperative.id ??
                            '';

                        const cooperativeCode = String(
                            cooperative.cooperative_code ??
                            cooperative.coop_code ??
                            cooperative.herd_code ??
                            cooperative.code ??
                            // Older API responses incorrectly used `id` for the code.
                            (typeof cooperative.id === 'string' && !/^\d+$/.test(cooperative.id)
                                ? cooperative.id
                                : '')
                        ).trim();

                        const cooperativeName = String(
                            cooperative.cooperative_name ??
                            cooperative.name ??
                            ''
                        ).trim();

                        return {
                            ...cooperative,
                            id: String(databaseId),
                            db_id: String(databaseId),
                            cooperative_code: cooperativeCode,
                            cooperative_name: cooperativeName,
                            province: String(province).trim()
                        };
                    })
                    .filter(item => /^\d+$/.test(item.id) && item.cooperative_name)
                    .sort((a, b) =>
                        a.cooperative_name.localeCompare(b.cooperative_name)
                    );
            } catch (error) {
                console.error('Cooperative loading error:', error);

                this.notify(
                    'Unable to load cooperative options: ' +
                    error.message
                );
            }
        },

        filteredCooperatives(province) {
            if (!province) return [];

            const normalize = value => String(value ?? '')
                .trim()
                .toLowerCase()
                .replace(/\s+/g, ' ');

            return this.cooperatives.filter(cooperative =>
                normalize(cooperative.province) === normalize(province)
            );
        },


        

        // --------------------------------------------------
        // PSGC: REGION III PROVINCES AND MUNICIPALITIES
        // --------------------------------------------------

        async loadRegionIIILocations() {
            this.locationDataLoading = true;
            this.locationDataError = '';

            try {
                // Reuse location data for this browser session to avoid downloading
                // the full PSGC provinces/municipalities lists on every page refresh.
                const cacheKey = 'cbed_psgc_region_iii_locations_v1';
                let cachedLocations = null;

                try {
                    cachedLocations = JSON.parse(sessionStorage.getItem(cacheKey) || 'null');
                } catch (cacheError) {
                    cachedLocations = null;
                }

                if (
                    cachedLocations &&
                    Array.isArray(cachedLocations.locationProvinces) &&
                    Array.isArray(cachedLocations.locationMunicipalities) &&
                    cachedLocations.locationProvinces.length >= 7
                ) {
                    this.locationProvinces = cachedLocations.locationProvinces;
                    this.locationMunicipalities = cachedLocations.locationMunicipalities;
                    this.provinceOptions = this.locationProvinces.map(item => item.name);
                    return;
                }

                const base = 'https://psgc.cloud/api/v2';

                const list = async path => {
                    const response = await fetch(`${base}/${path}`, {
                        headers: {
                            'Accept': 'application/json'
                        }
                    });

                    if (!response.ok) {
                        throw new Error(
                            `PSGC request failed: ${response.status}`
                        );
                    }

                    const payload = await response.json();

                    return Array.isArray(payload)
                        ? payload
                        : (
                            payload.data ||
                            payload.results ||
                            []
                        );
                };

                const [provinces, cities] = await Promise.all([
                    list('provinces'),
                    list('cities-municipalities')
                ]);

                const code = item => String(
                    item.code ??
                    item.psgc_code ??
                    item.psgcCode ??
                    ''
                );

                const name = item => this.fixPSGCName(
                    item.name ??
                    item.psgc_name ??
                    item.psgcName ??
                    ''
                );

                const region = item => {
                    const value =
                        item.region ??
                        item.region_code ??
                        item.regionCode ??
                        '';

                    if (typeof value === 'object' && value !== null) {
                        return `${value.code || ''} ${value.name || ''}`;
                    }

                    return String(value);
                };

                const isRegionIII = item => {
                    const regionValue = region(item).toLowerCase().trim();
                    const itemCode = code(item);

                    return (
                        regionValue.includes('central luzon') ||
                        regionValue.includes('region iii') ||
                        regionValue === '03' ||
                        regionValue.startsWith('030') ||
                        itemCode.startsWith('03')
                    );
                };

                this.locationProvinces = provinces
                    .filter(isRegionIII)
                    .map(item => ({
                        code: code(item),
                        name: name(item)
                    }))
                    .filter(item => item.code && item.name)
                    .sort((a, b) =>
                        a.name.localeCompare(b.name)
                    );

                const normalize = value =>
                    String(value || '')
                        .toLowerCase()
                        .replace(/[^a-z0-9]/g, '');

                const provinceCode = item => {
                    const raw =
                        item.province ??
                        item.province_code ??
                        item.provinceCode ??
                        item.provinceCodeValue ??
                        '';

                    const reference =
                        typeof raw === 'object' && raw !== null
                            ? String(
                                raw.code ??
                                raw.psgc_code ??
                                raw.psgcCode ??
                                raw.name ??
                                ''
                            )
                            : String(raw);

                    const matched = this.locationProvinces.find(province =>
                        province.code === reference ||
                        normalize(province.name) === normalize(reference) ||
                        (
                            reference.length >= 4 &&
                            province.code.startsWith(reference)
                        )
                    );

                    return matched?.code || '';
                };

                this.locationMunicipalities = cities
                    .map(item => ({
                        code: code(item),
                        name: name(item),
                        provinceCode: provinceCode(item)
                    }))
                    .filter(item =>
                        item.code &&
                        item.name &&
                        item.provinceCode
                    )
                    .sort((a, b) =>
                        a.name.localeCompare(b.name)
                    );

                this.provinceOptions =
                    this.locationProvinces.map(item => item.name);

                try {
                    sessionStorage.setItem('cbed_psgc_region_iii_locations_v1', JSON.stringify({
                        locationProvinces: this.locationProvinces,
                        locationMunicipalities: this.locationMunicipalities
                    }));
                } catch (cacheError) {
                    console.warn('Unable to cache PSGC locations:', cacheError);
                }

                if (this.locationProvinces.length < 7) {
                    throw new Error(
                        'Unable to verify all Region III provinces. ' +
                        'Check the PSGC API response.'
                    );
                }

                console.info(
                    'Region III provinces loaded:',
                    this.locationProvinces.length
                );

                console.info(
                    'Region III municipalities loaded:',
                    this.locationMunicipalities.length
                );
            } catch (error) {
                console.error('PSGC location error:', error);

                this.locationDataError =
                    'Unable to load PSGC locations. Check your internet connection.';

                this.notify(this.locationDataError);
            } finally {
                this.locationDataLoading = false;
            }
        },

        municipalityOptions(province) {
            const selectedProvince = this.locationProvinces.find(
                item => item.name === province
            );

            if (!selectedProvince) {
                return [];
            }

            return this.locationMunicipalities
                .filter(item =>
                    item.provinceCode === selectedProvince.code
                )
                .map(item => item.name)
                .sort((a, b) => a.localeCompare(b));
        },

        // --------------------------------------------------
        // PSGC: BARANGAYS
        // --------------------------------------------------

        async loadBarangaysForRow(row) {
            this.rowBarangays[row.rowKey] = [];

            if (!row.province || !row.municipality) {
                return;
            }

            const province = this.locationProvinces.find(
                item => item.name === row.province
            );

            const municipality = this.locationMunicipalities.find(
                item =>
                    item.name === row.municipality &&
                    item.provinceCode === province?.code
            );

            if (!municipality) {
                return;
            }

            row.locationLoading = true;

            try {
                const response = await fetch(
                    `https://psgc.cloud/api/v2/cities-municipalities/${encodeURIComponent(municipality.code)}/barangays`,
                    {
                        headers: {
                            'Accept': 'application/json'
                        }
                    }
                );

                if (!response.ok) {
                    throw new Error(
                        `Barangay request failed: ${response.status}`
                    );
                }

                const payload = await response.json();

                const items = Array.isArray(payload)
                    ? payload
                    : (
                        payload.data ||
                        payload.results ||
                        []
                    );

                this.rowBarangays[row.rowKey] = items
                    .map(item => this.fixPSGCName(
                        item.name ??
                        item.psgc_name ??
                        item.psgcName ??
                        ''
                    ))
                    .filter(Boolean)
                    .sort((a, b) => a.localeCompare(b));
            } catch (error) {
                console.error('Barangay loading error:', error);

                this.notify(
                    'Unable to load barangays. Please select the municipality again.'
                );
            } finally {
                row.locationLoading = false;
            }
        },

        // --------------------------------------------------
        // BULK ROWS
        // --------------------------------------------------

        emptyRow() {
            return {
                rowKey: ++this.rowSequence,
                first_name: '',
                middle_name: '',
                last_name: '',
                sex: '',
                birthday: '',
                cell_number: '',
                civil_status: '',
                occupation: '',
                spouse_name: '',
                spouse_occupation: '',
                position: '',
                barangay: '',
                municipality: '',
                province: '',
                cooperative_id: '',
                registration_date: new Date()
                    .toISOString()
                    .slice(0, 10),
                locationLoading: false
            };
        },

        openBulkModal() {
            this.bulkRows = [this.emptyRow()];
            this.bulkModalOpen = true;
        },

        addBulkRow() {
            this.bulkRows.push(this.emptyRow());
        },

        removeBulkRow(index) {
            if (this.bulkRows.length <= 1) {
                return;
            }

            const row = this.bulkRows[index];

            if (row) {
                delete this.rowBarangays[row.rowKey];
            }

            this.bulkRows.splice(index, 1);
        },

        // --------------------------------------------------
        // FARMER DISPLAY AND AGE
        // --------------------------------------------------

        farmerName(farmer) {
            const { first, last } = this.farmerNameParts(farmer);
            const givenNames = [first, String(farmer.middle_name ?? '').trim()].filter(Boolean).join(' ');
            return [last, givenNames].filter(Boolean).join(', ');
        },

        farmerNameParts(farmer) {
            const first = String(farmer.first_name ?? '').trim();
            const last = String(farmer.last_name ?? '').trim();
            const legacyName = !first && /^([^,]+),\s*([^,]+)$/.exec(last);
            if (legacyName && legacyName[1].trim() && legacyName[2].trim()) {
                return { first: legacyName[2].trim(), last: legacyName[1].trim() };
            }
            return { first, last };
        },

        formatFarmerDate(value) {
            const parts = /^(\d{4})-(\d{2})-(\d{2})$/.exec(value || '');
            if (!parts) return '—';
            const [, year, month, day] = parts;
            const monthName = this.months[Number(month) - 1];
            return monthName && Number(day) ? `${Number(day)}-${monthName.slice(0, 3)}-${year.slice(-2)}` : '—';
        },

        age(birthday) {
            if (!birthday) {
                return '—';
            }

            const birthDate = new Date(birthday + 'T00:00:00');

            if (Number.isNaN(birthDate.getTime())) {
                return '—';
            }

            const today = new Date();

            let years =
                today.getFullYear() - birthDate.getFullYear();

            if (
                today.getMonth() < birthDate.getMonth() ||
                (
                    today.getMonth() === birthDate.getMonth() &&
                    today.getDate() < birthDate.getDate()
                )
            ) {
                years--;
            }

            return years >= 0 ? years : '—';
        },

        // --------------------------------------------------
        // SEARCH AND FILTERS
        // --------------------------------------------------

        sortKeys: ['id', 'name', 'sex', 'birthday', 'age', 'civil_status', 'position', 'barangay',
            'municipality', 'province', 'district', 'region', 'cooperative', 'registration'],

        directoryParams() {
            const params = new URLSearchParams();
            for (const [key, value] of Object.entries(this.filters)) {
                if (value.trim()) params.set(key, value.trim());
            }
            if (this.currentPage > 1) params.set('page', this.currentPage);
            if (this.perPage !== 10) params.set('per_page', this.perPage);
            if (this.sort !== 'name') params.set('sort', this.sort);
            if (this.direction !== 'asc') params.set('direction', this.direction);
            return params;
        },

        directoryUrl() {
            const url = new URL(this.api.index, window.location.origin);
            url.search = this.directoryParams().toString();
            url.searchParams.set('directory', '1');
            return url;
        },

        sortBy(key) {
            this.direction = this.sort === key && this.direction === 'asc' ? 'desc' : 'asc';
            this.sort = key;
            this.refreshDirectory();
        },

        goToPage(page) {
            const nextPage = Math.max(1, Math.min(page, this.pages));
            if (nextPage === this.currentPage) return;
            this.pageTableHeight = this.$refs.tableScroll.offsetHeight;
            this.currentPage = nextPage;
            return this.loadFarmers();
        },

        refreshDirectory() {
            this.pageTableHeight = 0;
            this.currentPage = 1;
            return this.loadFarmers();
        },

        setFilter(key, value) {
            if (value === this.filters[key]) return;
            this.filters[key] = value;
            const index = this.locationFilters.indexOf(key);
            if (index >= 0) {
                for (const child of this.locationFilters.slice(index + 1)) {
                    this.filters[child] = '';
                    this.locationOptions[child] = [];
                }
            }
            this.refreshDirectory();
        },

        resetFilters() {
            this.filters = Object.fromEntries(Object.keys(this.filterNames).map(key => [key, '']));
            this.refreshDirectory();
        },

        statActive(key) {
            if (key === 'registered') return this.filters.animals === 'with';
            if (key === 'male' || key === 'female') return this.filters.sex?.toLowerCase() === key;
            return null;
        },

        applyStat(key) {
            if (key === 'total') {
                this.resetFilters();
            } else if (key === 'registered') {
                this.setFilter('animals', this.statActive(key) ? '' : 'with');
            } else {
                this.setFilter('sex', this.statActive(key) ? '' : key[0].toUpperCase() + key.slice(1));
            }
        },

        filterOptions(key, search = '') {
            let items = this.locationOptions[key] || [];
            if (key === 'cooperative') {
                items = this.cooperatives.map(cooperative => ({
                    value: String(cooperative.id),
                    label: cooperative.cooperative_name
                }));
            } else if (key === 'year') {
                items = this.years;
            } else if (key === 'sex') {
                items = ['Male', 'Female'];
            } else if (key === 'animals') {
                items = [{ value: 'with', label: 'With registered carabaos' }, { value: 'without', label: 'Without registered carabaos' }];
            } else if (key === 'municipality') {
                items = [{ value: '__has_municipality__', label: 'Has municipality recorded' }, ...items];
            }
            return items.map(item => typeof item === 'object' ? item : { value: String(item), label: String(item) })
                .filter(option => option.label.toLowerCase().includes(search.trim().toLowerCase()));
        },

        filterLabel(key) {
            const value = this.filters[key];
            if (key === 'month' && value) return this.months[Number(value) - 1] || value;
            if (key === 'quarter' && value) return 'Q' + value;
            return this.filterOptions(key).find(option => option.value === value)?.label || value || '';
        },

        formatCount(value) {
            return Number(value || 0).toLocaleString();
        },

        sexBreakdown() {
            const { total, male, female } = this.analytics || {};
            return [
                { label: 'Male', total: male, color: '#002366' },
                { label: 'Female', total: female, color: '#f5b800' },
                { label: 'Unspecified', total: total - male - female, color: '#cbd5e1' }
            ].filter(row => row.total > 0);
        },

        renderCharts() {
            const Chart = window.Chart;
            if (!Chart) return;
            this.chartsAvailable = true;
            const motion = !window.matchMedia('(prefers-reduced-motion: reduce)').matches;
            this.$nextTick(() => {
                const create = (element, config) => {
                    Chart.getChart(element)?.destroy();
                    new Chart(element, config);
                };
                if (this.analytics.total) {
                    const sex = this.sexBreakdown();
                    create(this.$refs.sexChart, {
                        type: 'doughnut',
                        data: {
                            labels: sex.map(row => row.label),
                            datasets: [{ data: sex.map(row => row.total), backgroundColor: sex.map(row => row.color), borderColor: '#fff', borderWidth: 3 }]
                        },
                        options: { cutout: '74%', maintainAspectRatio: false, animation: motion ? undefined : false, plugins: { legend: { display: false } } }
                    });
                }
                for (const key of ['cooperatives', 'provinces']) {
                    const rows = this.analytics[key].slice(0, 6);
                    if (!rows.length) continue;
                    create(this.$refs[key + 'Chart'], {
                        type: 'bar',
                        data: {
                            labels: rows.map(row => row.label || 'Not recorded'),
                            datasets: [{ label: 'Farmers', data: rows.map(row => row.total), backgroundColor: '#002366', borderRadius: 6, maxBarThickness: 18 }]
                        },
                        options: {
                            indexAxis: 'y', maintainAspectRatio: false, animation: motion ? undefined : false,
                            plugins: { legend: { display: false } },
                            scales: {
                                x: { beginAtZero: true, ticks: { precision: 0 } },
                                y: { grid: { display: false }, ticks: { callback(value) {
                                    const label = this.getLabelForValue(value);
                                    return label.length > 18 ? label.slice(0, 17) + '…' : label;
                                } } }
                            }
                        }
                    });
                }
            });
        },

        async exportRows() {
            const url = this.directoryUrl();
            url.searchParams.set('export', '1');
            const payload = await this.request(url);
            return payload.farmers.map(row => this.normalizeFarmer(row));
        },

        // --------------------------------------------------
        // VIEW FARMER
        // --------------------------------------------------

        runFarmerAction(action, farmer) {
            switch (action) {
                case 'view': return this.viewFarmer(farmer);
                case 'edit': return this.editFarmer(farmer);
                case 'delete': return this.deleteFarmer(farmer);
            }
        },

        viewFarmer(farmer) {
            this.selectedFarmer = { ...farmer };
            this.viewModalOpen = true;
        },

        viewItems() {
            if (!this.selectedFarmer) {
                return [];
            }

            const farmer = this.selectedFarmer;
            const name = this.farmerNameParts(farmer);

            return [
                { label: 'Farmer ID', value: farmer.id },
                { label: 'Full Name', value: this.farmerName(farmer) },
                { label: 'First Name', value: name.first },
                { label: 'Last Name', value: name.last },
                { label: 'Sex', value: farmer.sex },
                { label: 'Birthday', value: this.formatFarmerDate(farmer.birthday) },
                { label: 'Age', value: this.age(farmer.birthday) },
                { label: 'Cell Number', value: farmer.cell_number },
                { label: 'Civil Status', value: farmer.civil_status },
                { label: 'Occupation', value: farmer.occupation },
                { label: 'Name of Spouse', value: farmer.spouse_name },
                { label: 'Spouse Occupation', value: farmer.spouse_occupation },
                { label: 'Position', value: farmer.position },
                { label: 'Barangay', value: farmer.barangay },
                { label: 'Municipality', value: farmer.municipality },
                { label: 'Province', value: farmer.province },
                { label: 'District', value: farmer.district },
                { label: 'Region', value: farmer.region },
                { label: 'Cooperative / Association', value: farmer.cooperative },
                { label: 'Date Register', value: this.formatFarmerDate(farmer.registration_date) }
            ];
        },

        // --------------------------------------------------
        // SAVE BULK FARMERS
        // --------------------------------------------------

        async saveBulkFarmers() {
            if (this.isSavingBulk) return;
            const validRows = [];
            const invalidRows = [];

            this.bulkRows.forEach((row, index) => {
                const empty =
                    !String(row.first_name || '').trim() &&
                    !String(row.last_name || '').trim() &&
                    !row.sex;

                if (empty) {
                    return;
                }

                const valid =
                    String(row.first_name || '').trim() &&
                    String(row.last_name || '').trim() &&
                    ['Male', 'Female'].includes(row.sex) &&
                    row.registration_date;

                if (!valid) {
                    invalidRows.push(index + 1);
                    return;
                }

                validRows.push({ ...row });
            });

            if (invalidRows.length) {
                this.notify(
                    'Complete required fields in row(s): ' +
                    invalidRows.join(', ')
                );
                return;
            }

            if (!validRows.length) {
                this.notify(
                    'Enter at least one complete farmer record.'
                );
                return;
            }

            this.isSavingBulk = true;
            try {
                const payload = await this.requestFarmerWrite(this.api.bulk, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json'
                    },
                    body: JSON.stringify({
                        farmers: validRows.map(({ rowKey, locationLoading, ...row }) => {
                            // Read the selected dropdown value explicitly and send a numeric DB ID.
                            const rawCooperativeId = row.cooperative_id;
                            const cooperativeId = rawCooperativeId === '' ||
                                rawCooperativeId === null ||
                                rawCooperativeId === undefined
                                    ? null
                                    : Number(rawCooperativeId);

                            // Do not silently turn a selected-but-invalid ID into null.
                            if (rawCooperativeId !== '' && rawCooperativeId !== null && rawCooperativeId !== undefined &&
                                (!Number.isSafeInteger(cooperativeId) || cooperativeId <= 0)) {
                                throw new Error('Invalid cooperative selection in farmer row. Please select the cooperative again.');
                            }

                            return {
                                ...row,
                                cooperative_id: cooperativeId
                            };
                        })
                    })
                });

                if (!payload) return;
                this.bulkModalOpen = false;

                await this.loadFarmers(false, true);

                this.notify(
                    (payload.count ?? validRows.length) +
                    ' farmer record(s) saved to database.'
                );
            } catch (error) {
                console.error('Bulk save error:', error);

                this.notify(
                    'Unable to save farmers: ' + error.message
                );
            } finally {
                this.isSavingBulk = false;
            }
        },

        // --------------------------------------------------
        // COOPERATIVE ID NORMALIZATION
        // --------------------------------------------------

        normalizeCooperativeId(rawValue, allowNull = true) {
            if (
                rawValue === '' ||
                rawValue === null ||
                rawValue === undefined
            ) {
                if (!allowNull) {
                    throw new Error(
                        'Please select a cooperative before saving.'
                    );
                }

                return null;
            }

            // Some existing records may return the cooperative name/code
            // instead of the numeric foreign key. Resolve those values to
            // the actual database ID before sending the request.
            let value = rawValue;
            if (typeof value === 'object' && value !== null) {
                value = value.id ?? value.cooperative_id ?? value.db_id ??
                    value.cooperative_code ?? value.coop_code ?? '';
            }

            value = String(value ?? '').trim();

            if (/^[1-9]\d*$/.test(value)) {
                const id = Number(value);
                if (Number.isSafeInteger(id)) return id;
            }

            const normalizeText = text => String(text ?? '')
                .trim()
                .toLowerCase()
                .replace(/\s+/g, ' ');

            const match = this.cooperatives.find(cooperative => {
                const candidates = [
                    cooperative.cooperative_name,
                    cooperative.name,
                    cooperative.cooperative_code,
                    cooperative.coop_code,
                    cooperative.herd_code,
                    cooperative.code
                ];

                return candidates.some(candidate =>
                    normalizeText(candidate) === normalizeText(value)
                );
            });

            if (match && /^[1-9]\d*$/.test(String(match.id ?? '').trim())) {
                const matchedId = Number(match.id);
                if (Number.isSafeInteger(matchedId)) return matchedId;
            }

            throw new Error(
                `Cooperative value "${value}" is not a numeric database ID and could not be matched to a cooperative. Please choose the cooperative again.`
            );
        },

        // --------------------------------------------------
        // EDIT FARMER
        // --------------------------------------------------

        editCooperativeOptions() {
            const saved = this.editSavedCooperative;
            return saved && !this.cooperatives.some(cooperative => cooperative.id === saved.id)
                ? [saved, ...this.cooperatives]
                : this.cooperatives;
        },

        editFarmer(farmer) {
            const databaseId = farmer.db_id ?? farmer.database_id ?? farmer.id_db;

            if (
                databaseId === null ||
                databaseId === undefined ||
                String(databaseId).trim() === ''
            ) {
                this.notify('Unable to identify the database farmer ID.');
                return;
            }

            this.editingFarmerId = databaseId;

            // Prefer the saved foreign key, then the cooperative relation ID,
            // and finally match the displayed cooperative name/code.
            let editCooperativeId =
                farmer.cooperative_id ??
                farmer.cooperative_record?.id ??
                farmer.cooperative?.id ??
                farmer.cooperative_record?.cooperative_id ??
                '';

            const rawCooperativeText =
                typeof farmer.cooperative === 'string'
                    ? farmer.cooperative
                    : (
                        farmer.cooperative_record?.cooperative_name ||
                        farmer.cooperative?.cooperative_name ||
                        farmer.cooperative_name ||
                        ''
                    );

            if (!/^[1-9]\d*$/.test(String(editCooperativeId ?? '').trim())) {
                const normalizeText = text => String(text ?? '')
                    .trim().toLowerCase().replace(/\s+/g, ' ');
                const cooperativeMatch = this.cooperatives.find(item =>
                    normalizeText(item.cooperative_name) === normalizeText(rawCooperativeText) ||
                    normalizeText(item.cooperative_code) === normalizeText(rawCooperativeText) ||
                    normalizeText(item.coop_code) === normalizeText(rawCooperativeText) ||
                    normalizeText(item.herd_code) === normalizeText(rawCooperativeText)
                );
                editCooperativeId = cooperativeMatch?.id || '';
            }

            this.editOriginalSex = farmer.sex;
            this.editOriginalCivilStatus = farmer.civil_status || '';
            this.editFarmerName = this.farmerName(farmer);
            this.editRegion = farmer.region || '—';
            this.editSavedCooperative = editCooperativeId
                ? { id: String(editCooperativeId), cooperative_name: rawCooperativeText || String(editCooperativeId) }
                : null;
            const name = this.farmerNameParts(farmer);
            this.editForm = {
                first_name: name.first,
                middle_name: farmer.middle_name || '',
                last_name: name.last,
                sex: ['Male', 'Female'].includes(farmer.sex) ? farmer.sex : '',
                birthday: farmer.birthday ? String(farmer.birthday).slice(0, 10) : '',
                cell_number: farmer.cell_number || '',
                civil_status: farmer.civil_status || '',
                occupation: farmer.occupation || '',
                cooperative_id:
                    editCooperativeId === null ||
                    editCooperativeId === undefined ||
                    editCooperativeId === ''
                        ? ''
                        : String(editCooperativeId),
                position: farmer.position || '',
                spouse_name: farmer.spouse_name || '',
                spouse_occupation: farmer.spouse_occupation || '',
                barangay: farmer.barangay || '',
                municipality: farmer.municipality || '',
                province: farmer.province || '',
                district: farmer.district || '',
                registration_date: farmer.registration_date
                    ? String(farmer.registration_date).slice(0, 10)
                    : ''
            };

            this.editModalOpen = true;
        },

        async saveFarmerUpdate() {
            if (
                this.editingFarmerId === null ||
                this.editingFarmerId === undefined ||
                String(this.editingFarmerId).trim() === ''
            ) {
                this.notify('Unable to identify the farmer record.');
                return;
            }

            const form = { ...this.editForm };

            if (
                !String(form.last_name || '').trim() ||
                !form.registration_date
            ) {
                this.notify(
                    'Complete Last Name and Registration Date.'
                );
                return;
            }

            try {
                form.first_name = String(form.first_name).trim();
                if (!form.sex && !['Male', 'Female', null, undefined, ''].includes(this.editOriginalSex)) delete form.sex;
                else form.sex = form.sex || null;
                form.middle_name = String(form.middle_name || '').trim() || null;
                form.last_name = String(form.last_name).trim();
                form.cooperative_id = this.normalizeCooperativeId(
                    form.cooperative_id,
                    true
                );

                this.isSavingEdit = true;

                console.log('Updating farmer:', {
                    farmer_id: this.editingFarmerId,
                    cooperative_id: form.cooperative_id,
                    request_url: `${this.api.update}/${this.editingFarmerId}`
                });

                const payload = await this.requestFarmerWrite(
                    `${this.api.update}/${encodeURIComponent(this.editingFarmerId)}`,
                    {
                        method: 'PUT',
                        headers: { 'Content-Type': 'application/json' },
                        body: JSON.stringify(form)
                    }
                );

                if (!payload) return;
                this.editModalOpen = false;
                await this.loadFarmers(false, true);
                this.notify('Farmer record updated successfully.');
            } catch (error) {
                console.error('Farmer update error:', error);
                this.notify('Unable to update farmer: ' + error.message);
            } finally {
                this.isSavingEdit = false;
            }
        },
        // --------------------------------------------------
        // DELETE FARMER
        // --------------------------------------------------

        async deleteFarmer(farmer) {
            if (!confirm(
                'Delete the record for ' +
                this.farmerName(farmer) +
                '?'
            )) {
                return;
            }

            try {
                await this.request(
                    `${this.api.update}/${farmer.db_id}`,
                    {
                        method: 'DELETE'
                    }
                );

                await this.loadFarmers(false, true);


                this.notify('Farmer record deleted.');
            } catch (error) {
                this.notify(
                    'Unable to delete farmer: ' + error.message
                );
            }
        },

        // --------------------------------------------------
        // EXCEL IMPORT
        // --------------------------------------------------

        openImportModal() {
            this.importFile = null;
            this.importCooperativeId = '';
            this.importReady = false;
            this.importing = false;
            this.loadingImport = false;
            this.importMessage = '';
            this.importModalOpen = true;
        },

        closeImportModal() {
            if (this.importing || this.loadingImport) return;

            this.importFile = null;
            this.importCooperativeId = '';
            this.importReady = false;
            this.importMessage = '';
            this.importModalOpen = false;

            const input = this.$root.querySelector('input[type="file"][accept*=".xlsx"]');
            if (input) input.value = '';
        },

        async handleImportFile(event) {
            const file = event.target.files?.[0];
            this.importFile = null;
            this.importReady = false;
            this.importMessage = '';

            if (!file) return;

            const extension = file.name.split('.').pop().toLowerCase();
            if (!['xlsx', 'xls', 'xlsm'].includes(extension)) {
                this.importMessage = 'Please select an Excel file (.xlsx, .xls, or .xlsm).';
                event.target.value = '';
                return;
            }

            if (file.size === 0) {
                this.importMessage = 'The selected file is empty.';
                event.target.value = '';
                return;
            }

            if (file.size > 20 * 1024 * 1024) {
                this.importMessage = 'The file exceeds the 20 MB limit.';
                event.target.value = '';
                return;
            }

            this.importFile = file;
            this.importReady = true;
            this.importMessage = `${file.name} selected (${(file.size / 1024).toFixed(1)} KB). Click Import Excel to upload and validate the workbook.`;
        },

        async saveImportedFarmers() {
            if (!this.importFile || !this.importReady || this.importing || this.loadingImport) return;

            if (!this.importCooperativeId) {
                this.importMessage = 'Select the cooperative before importing farmers.';
                return;
            }

            if (!this.api.import) {
                this.importMessage = 'Import URL is missing. Check data-farmer-import-url on the Blade root element.';
                return;
            }

            this.importing = true;
            this.loadingImport = true;
            this.importMessage = 'Uploading Excel file, validating records, and saving to MySQL...';

            try {
                const formData = new FormData();
                formData.append('file', this.importFile);
                formData.append('cooperative_id', this.importCooperativeId);

                const payload = await this.requestFarmerWrite(this.api.import, {
                    method: 'POST',
                    body: formData
                });
                if (!payload) {
                    this.importMessage = 'Review canceled. The workbook was not imported.';
                    return;
                }
                if (payload.success !== true) throw new Error(payload.message || 'Excel import failed.');

                this.importMessage = payload.message || `${payload.count ?? 0} farmer record(s) imported successfully.`;
                this.importReady = false;
                this.importFile = null;

                const input = this.$root.querySelector('input[type="file"][accept*=".xlsx"]');
                if (input) input.value = '';

                await this.loadFarmers(false, true);
                this.resetFilters();
                this.currentPage = 1;
                this.notify(this.importMessage);
                this.importModalOpen = false;
            } catch (error) {
                console.error('Excel import error:', error);
                this.importMessage = 'Import failed: ' + error.message;
                this.importReady = Boolean(this.importFile);
            } finally {
                this.importing = false;
                this.loadingImport = false;
            }
        },

        // --------------------------------------------------
        // CSV EXPORT
        // --------------------------------------------------

        csvEscape(value) {
            return '"' +
                String(value ?? '').replace(/"/g, '""') +
                '"';
        },

        async exportCSV() {
            const headers = [
                'farmer_code',
                'last_name',
                'first_name',
                'middle_name',
                'birthday',
                'cell_number',
                'sex',
                'civil_status',
                'occupation',
                'cooperative',
                'position',
                'spouse_name',
                'spouse_occupation',
                'barangay',
                'municipality',
                'province',
                'registration_date'
            ];

            const farmers = await this.exportRows().catch(error => {
                this.notify('Unable to export farmer records: ' + error.message);
                return null;
            });
            if (!farmers) return;
            const rows = farmers.map(farmer =>
                headers.map(header =>
                    this.csvEscape(
                        header === 'farmer_code'
                            ? farmer.id
                            : farmer[header]
                    )
                ).join(',')
            );

            const csv =
                '\uFEFF' +
                headers.join(',') +
                '\r\n' +
                rows.join('\r\n');

            const blob = new Blob([csv], {
                type: 'text/csv;charset=utf-8;'
            });

            const url = URL.createObjectURL(blob);
            const link = document.createElement('a');

            link.href = url;
            link.download = 'cbed_farmer_records.csv';

            document.body.appendChild(link);
            link.click();
            link.remove();

            URL.revokeObjectURL(url);

            this.notify('Farmer records exported to CSV.');
        },

        // --------------------------------------------------
        // PDF / PRINT REPORT
        // --------------------------------------------------

        async downloadPDFReport() {
            const reportWindow = window.open('', '_blank');
            if (!reportWindow) {
                this.notify('Allow pop-ups to create the report.');
                return;
            }
            reportWindow.document.body.textContent = 'Loading farmer records…';
            const rows = await this.exportRows().catch(error => {
                reportWindow.close();
                this.notify('Unable to load farmer records: ' + error.message);
                return null;
            });
            if (!rows) return;

            const html = `
                <html>
                <head>
                    <meta charset="UTF-8">
                    <title>CBED Farmer Report</title>
                    <link rel="stylesheet" href="${new URL('/css/cbed-typography.css?v=1', location.origin)}">
                    <style>
                        body {
                            padding: 20px;
                        }
                        h1 { color: #0b1f3a; }
                        table {
                            width: 100%;
                            border-collapse: collapse;
                            font-size: 10px;
                        }
                        th, td {
                            border: 1px solid #ccc;
                            padding: 5px;
                            text-align: left;
                        }
                        th {
                            background: #0b1f3a;
                            color: white;
                        }
                    </style>
                </head>
                <body>
                    <h1><x-carabao-header-logo :size="48" :badge="true" /> CBED DATA SYSTEM</h1>
                    <h2>Farmer Records (${rows.length})</h2>

                    <table>
                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>Name</th>
                                <th>Sex</th>
                                <th>Cooperative</th>
                                <th>Barangay</th>
                                <th>Municipality</th>
                                <th>Province</th>
                                <th>Date Register</th>
                            </tr>
                        </thead>
                        <tbody>
                            ${rows.map(farmer => `
                                <tr>
                                    <td>${this.escapeHTML(farmer.id)}</td>
                                    <td>${this.escapeHTML(this.farmerName(farmer))}</td>
                                    <td>${this.escapeHTML(farmer.sex)}</td>
                                    <td>${this.escapeHTML(farmer.cooperative)}</td>
                                    <td>${this.escapeHTML(farmer.barangay)}</td>
                                    <td>${this.escapeHTML(farmer.municipality)}</td>
                                    <td>${this.escapeHTML(farmer.province)}</td>
                                    <td>${this.escapeHTML(this.formatFarmerDate(farmer.registration_date))}</td>
                                </tr>
                            `).join('')}
                        </tbody>
                    </table>

                    <script>
                        window.onload = async () => {
                            await document.fonts?.ready;
                            window.print();
                        };
                    <\/script>
                </body>
                </html>
            `;

            if (reportWindow.closed) return;
            reportWindow.document.open();
            reportWindow.document.write(html);
            reportWindow.document.close();
        },

        escapeHTML(value) {
            return String(value ?? '').replace(
                /[&<>"']/g,
                character => ({
                    '&': '&amp;',
                    '<': '&lt;',
                    '>': '&gt;',
                    '"': '&quot;',
                    "'": '&#39;'
                })[character]
            );
        },

        // --------------------------------------------------
        // NOTIFICATIONS
        // --------------------------------------------------

        notify(message) {
            this.toast.message = message;
            this.toast.show = true;

            if (this.toastTimer) {
                clearTimeout(this.toastTimer);
            }

            this.toastTimer = setTimeout(() => {
                this.toast.show = false;
            }, 3500);
        }
    }));
};

// Register whether Alpine loads before or after this Blade script.
if (window.Alpine) {
    registerFarmerPage();
} else {
    document.addEventListener('alpine:init', registerFarmerPage, { once: true });
}
</script>
@endpush
