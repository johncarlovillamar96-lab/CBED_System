{{-- resources/views/breeding.blade.php --}}
@extends('layouts.admin')
@section('inlineCalfDropNotifications', '1')
@section('title', 'Mating Management | CBED')
@section('workspaceBodyClass', 'dashboard-workspace')
@include('partials.breeding-directory-assets')
@push('scripts')
    <script src="{{ asset('js/breeding-directory.js') }}"></script>
@endpush



@section('content')
<div x-data="breedingPage()" x-cloak class="mating-dashboard livestock-dashboard private-farmer-workspace breeding-workspace min-w-0">

    <header class="dash-header">
        <div><p class="dash-breadcrumb">Animal Management <span aria-hidden="true">/</span> Mating</p><h1>Mating & Pregnancy Monitoring</h1></div>
        <div class="pf-actions">
            <button type="button" @click="exportCSV()" class="dash-button"><i class="fa-solid fa-download" aria-hidden="true"></i> Export</button>
            <button type="button" @click="$refs.matingImport.click()" class="dash-button"><i class="fa-solid fa-upload" aria-hidden="true"></i> Import</button>
            <input type="file" x-ref="matingImport" accept=".xlsx,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet" class="hidden" @change="importXLSX($event)">
            @if(auth()->user()->isAdmin())
                <button type="button" @click="downloadTemplate()" class="dash-button">Download Template</button>
                <button type="button" @click="openBulk()" class="dash-button pf-primary"><i class="fa-solid fa-plus" aria-hidden="true"></i> Add Mating Records</button>
            @endif
        </div>
    </header>

    <section class="dash-kpis breeding-kpis" aria-label="Mating summary">
        <template x-for="c in summaryCards()" :key="c.title">
            <article class="dash-card dash-kpi">
                <div class="flex items-center justify-between gap-2"><h2 x-text="c.title"></h2><i :class="c.icon" aria-hidden="true"></i></div>
                <p class="dash-kpi-value" x-text="Number(c.value).toLocaleString()"></p>
                <p class="dash-muted" x-text="c.description"></p>
                <button type="button" x-show="c.followup" @click="showUnreportedCalves()" class="pf-profile-link mt-2 text-sm font-semibold">View animals</button>
            </article>
        </template>
    </section>

    <section class="dash-card breeding-directory" aria-labelledby="mating-records-heading">
        <div class="dash-panel-heading pf-section-heading">
            <div><h2 id="mating-records-heading">Mating Records</h2>
            <p class="dash-muted" role="status" x-text="loading ? 'Loading mating records…' : Number(filteredRecords().length).toLocaleString() + ' matching records'"></p></div>
            <button type="button" class="dash-button" @click="resetFilters()">Clear Filters</button>
        </div>

        <div data-mobile-filters class="pf-toolbar breeding-toolbar">
            <div class="breeding-search">
                <label for="mating-record-search" class="filter-label">Search</label>
                <input id="mating-record-search" type="search" x-model="search" @input="page=1" class="filter-input"
                    placeholder="Animal, farmer, bull ID/name, technician">
            </div>
            <div>
                <label class="filter-label">Cooperative</label>
                <select x-model="filterCooperative" @change="page=1" class="filter-input">
                    <option value="">All cooperatives</option>
                    <template x-for="cooperative in cooperatives" :key="cooperative.id"><option :value="String(cooperative.id)" x-text="cooperative.name"></option></template>
                </select>
            </div>
            <div>
                <label class="filter-label">Mating Type</label>
                <select x-model="filterMatingType" @change="page=1" class="filter-input">
                    <option value="">All types</option>
                    <option value="NM">NM</option>
                    <option value="AI">AI</option>
                    <option value="FTAI">FTAI</option>
                </select>
            </div>
            <div>
                <label class="filter-label">Year</label>
                <select x-model="filterYear" @change="page=1" class="filter-input">
                    <option value="">All years</option>
                    <template x-for="year in availableYears()" :key="year"><option :value="String(year)" x-text="year"></option></template>
                </select>
            </div>
            <div>
                <label class="filter-label">PD Result</label>
                <select x-model="filterPD" @change="page=1" class="filter-input">
                    <option value="">All results</option>
                    <option>Pending</option>
                    <option>Positive</option>
                    <option>Negative</option>
                </select>
            </div>
            <div>
                <label class="filter-label">Mating or Monitoring Date</label>
                <input type="date" x-model="filterDate" @change="page=1" class="filter-input">
            </div>
            @foreach (['province' => 'Province', 'municipality' => 'Municipality'] as $field => $label)
                <label class="pf-label">{{ $label }}
                    <select class="pf-input" x-model="filter{{ ucfirst($field) }}" @change="page=1; if ('{{ $field }}' === 'province') filterMunicipality=''">
                        <option value="">All {{ strtolower(Str::plural($label)) }}</option>
                        <template x-for="value in matingLocations('{{ $field }}')" :key="value"><option :value="value" x-text="value"></option></template>
                    </select>
                </label>
            @endforeach
            <label class="pf-label">Record date from <input class="pf-input" type="date" x-model="filterFrom" @change="page=1"></label>
            <label class="pf-label">Record date to <input class="pf-input" type="date" x-model="filterTo" @change="page=1"></label>
            <label class="pf-label">Expected calving from
                <input class="pf-input" type="date" x-model="filterCalvingFrom" @change="page=1">
            </label>
            <label class="pf-label">Expected calving to
                <input class="pf-input" type="date" x-model="filterCalvingTo" @change="page=1">
            </label>
        </div>

        <div class="flex flex-wrap items-center gap-4 border-b px-5 py-3">
            <label class="flex items-center gap-2 text-sm text-slate-700">
                <input type="checkbox" x-model="unreportedCalvesOnly" @change="if(unreportedCalvesOnly)showUnreportedCalves();else page=1" class="rounded border-slate-300">
                Positive PD with no calf-drop report
            </label>
            <label class="flex items-center gap-2 text-sm text-slate-700">
                <input type="checkbox" x-model="overdueCalvesOnly" @change="if(overdueCalvesOnly)showOverdueCalves(filterCooperative);else page=1" class="rounded border-slate-300">
                280+ days, calf drop not reported
            </label>
            <label class="flex items-center gap-2 text-sm text-slate-700">
                <input type="checkbox" x-model="includeReportedPregnancies" @change="page=1" class="rounded border-slate-300">
                Include reported pregnancies over 300 days (history)
            </label>
            @include('partials.calf-drop-notifications', ['inline' => true])
        </div>

        <div x-show="hiddenReportedCount()>0" x-cloak class="flex flex-col gap-2 border-b border-blue-100 bg-blue-50 px-5 py-3 text-sm text-blue-900 sm:flex-row sm:items-center sm:justify-between">
            <p><b x-text="hiddenReportedCount()"></b> imported or saved mating record(s) match your filters but are hidden because their calf drop is already reported.</p>
            <button type="button" @click="showReportedPregnancies()" class="shrink-0 rounded-lg border border-blue-200 bg-white px-3 py-2 font-semibold text-blue-800 hover:bg-blue-100">Show reported records</button>
        </div>

        <div class="mating-table-scroll pf-table-scroll" tabindex="0" role="region" aria-label="Mating records">
            <table data-mobile-table-disabled class="pf-table mating-records-table w-full table-fixed text-left text-sm">
                <colgroup>
                    <col class="mating-width-no"><col class="mating-width-cooperative"><col class="mating-width-farmer">
                    <col class="mating-width-animal"><col class="mating-width-date"><col class="mating-width-type">
                    <col span="13" class="mating-width-standard"><col class="mating-width-expected-calving"><col class="mating-width-standard">
                    <col class="mating-width-actual-calving"><col class="mating-width-actions">
                </colgroup>
                <thead class="bg-slate-100 text-xs uppercase text-slate-600">
                    <tr>
                        <th scope="col" class="pf-table-heading mating-frozen mating-frozen-no">No.</th>
                        @foreach ([
                            'cooperative' => ['Cooperative', 'cooperative'], 'farmer' => ['Farmer', 'farmer'],
                            'animal_id' => ['Registry Number / Animal ID', 'animal'], 'breeding_date' => ['Mating Date', 'date'],
                            'mating_type' => ['Mating Type', 'type'], 'bull_id' => ['Bull ID'], 'bull_name' => ['Bull Name'],
                            'straws' => ['Straws'], 'heat_status' => ['Estrus / Heat'],
                        ] as $key => $heading)
                            <x-breeding-sort :field="$key" :class="isset($heading[1]) ? 'mating-frozen mating-frozen-'.$heading[1] : ''">{{ $heading[0] }}</x-breeding-sort>
                        @endforeach
                        <th scope="col" class="pf-table-heading">2nd Cycle (18–21 Days)</th>
                        <th scope="col" class="pf-table-heading">Expected PD (60 Days)</th>
                        <th scope="col" class="pf-table-heading">Expected PD (90 Days)</th>
                        @foreach ([
                            'mating_technician' => 'Mating Technician', 'pd_date' => 'PD Date',
                            'pregnancy_months' => 'Months of Pregnancy', 'pd_result' => 'PD Result',
                            'pd_technician' => 'PD Technician', 'pregnancy_days' => 'Pregnancy Days',
                            'expected_calving' => 'Expected Calving Date', 'monitoring_date' => 'Monitoring Date', 'actual_calving' => 'Actual Calving',
                        ] as $key => $label)
                            <x-breeding-sort :field="$key">{{ $label }}</x-breeding-sort>
                        @endforeach
                        <th scope="col" class="pf-table-heading mating-actions-cell">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <template x-for="(r,i) in paginatedRecords()" :key="r.id">
                        <tr class="hover:bg-blue-50/50">
                            <td class="td mating-frozen mating-frozen-no text-slate-500" x-text="(page-1)*perPage+i+1"></td>
                            <td class="td mating-frozen mating-frozen-cooperative" x-text="r.cooperative||'—'"></td>
                            <td class="td mating-frozen mating-frozen-farmer" x-text="r.farmer||'—'"></td>
                            <td class="td mating-frozen mating-frozen-animal font-bold" x-text="r.animal_id||r.inventory_animal_id||'—'"></td>
                            <td class="td mating-frozen mating-frozen-date" x-text="displayDate(r.breeding_date)"></td>
                            <td class="td mating-frozen mating-frozen-type">
                                <span x-show="r.mating_type" class="breeding-badge" x-text="matingType(r)"></span>
                                <span x-show="r.pd_only && !r.mating_type">PD only</span>
                            </td>
                            <td class="td" x-text="r.pd_only ? (r.semen_id || 'Unknown') : (r.bull_id || '—')"></td>
                            <td class="td" x-text="r.bull_name||'—'"></td>
                            <td class="td" x-text="r.mating_type==='AI'?(r.straws||'—'):'—'"></td>
                            <td class="td" x-text="r.mating_type==='AI'?(r.heat_status||'—'):'—'"></td>
                            <td class="td" x-text="secondCycleRange(r.breeding_date)"></td>
                            <td class="td" x-text="expectedPDDate(r.breeding_date,60)"></td>
                            <td class="td" x-text="expectedPDDate(r.breeding_date,90)"></td>
                            <td class="td" x-text="r.mating_technician||'—'"></td>
                            <td class="td" x-text="displayDate(r.pd_date)"></td>
                            <td class="td" x-text="r.pregnancy_months!==''&&r.pregnancy_months!==null&&r.pregnancy_months!==undefined?r.pregnancy_months:'—'"></td>
                            <td class="td">
                                <span class="breeding-badge"
                                    :class="pdClass(r.pd_result)" x-text="r.pd_result||'Pending'"></span>
                            </td>
                            <td class="td" x-text="r.pd_technician||'—'"></td>
                            <td class="td">
                                <span x-text="pregnancyDaysLabel(r)"></span>
                                <small x-show="r.pd_result==='Positive' && !r.breeding_date && estimatedPregnancyStart(r)"
                                    class="block text-slate-500" x-text="'Est. start: '+displayDate(estimatedPregnancyStart(r))"></small>
                            </td>
                            <td class="td whitespace-nowrap" x-text="displayDate(expectedCalvingFor(r))"></td>
                            <td class="td" x-text="displayDate(r.monitoring_date || r.record_date)"></td>
                            <td class="td mating-actual-calving">
                                <div class="whitespace-nowrap" x-text="displayDate(r.actual_calving)"></div>
                                <span x-show="isUnreportedCalf(r)" class="breeding-badge is-pending mt-1">Calf drop not reported</span>
                                <span x-show="r.calf_drop_reported" class="breeding-badge is-good mt-1">Calf drop reported</span>
                            </td>
                            <td class="td mating-actions-cell">
                                <div x-show="!r.pd_only || (r.pd_result==='Positive' && !r.calf_drop_reported)" class="farmer-row-actions">
                                    <label class="farmer-row-action-select">
                                        <span class="sr-only" x-text="'Action for ' + r.animal_id"></span>
                                        <select class="dash-button" @change="const action=$event.target.value; $event.target.value=''; if(action==='view') view(r); else if(action==='edit') edit(r); else if(action==='delete') confirmDelete(r)">
                                            <option value="" disabled selected>Choose action</option>
                                            <option value="view">View details</option>
                                            @if(auth()->user()->isAdmin())
                                                <option value="edit" x-text="r.calf_drop_reported ? 'New mating' : 'Edit record'"></option><option :disabled="r.pd_only || (r.pd_result==='Positive' && !r.calf_drop_reported)" value="delete">Delete record</option>
                                            @endif
                                        </select>
                                        <i class="fa-solid fa-chevron-down" aria-hidden="true"></i>
                                    </label>
                                </div>
                            </td>
                        </tr>
                    </template>
                    <tr x-show="loading"><td colspan="23" class="dash-muted px-5 py-12 text-center">Loading mating records…</td></tr>
                    <tr x-show="!loading && filteredRecords().length===0">
                        <td colspan="23" class="px-5 py-12 text-center text-slate-500" x-text="hiddenReportedCount()>0?'No active mating records match your filters. Use Show reported records to view the imported history.':(filterYear?'No mating records for '+filterYear+' yet.':'No mating records found.')"></td>
                    </tr>
                </tbody>
            </table>
        </div>

        @include('partials.table-pagination', ['count' => 'filteredRecords().length', 'page' => 'page', 'size' => 'perPage', 'pages' => 'totalPages()', 'unfilteredCount' => 'records.length'])
    </section>

    {{-- BULK ADD / EDIT MODAL --}}
    <div x-show="showBulk" x-cloak @keydown.escape.window="if(showBulk&&!saving&&!editingId&&!$refs.pendingPdDialog.open)closeModal()" class="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/60 p-3 sm:p-5">
        <div @click.outside="if(!editingId)closeModal()" role="dialog" aria-modal="true" aria-labelledby="mating-modal-title" class="dash-card breeding-pane max-h-[95vh] w-full overflow-hidden shadow-2xl" :class="editingId?'max-w-6xl':'max-w-[98vw]'">
            <div class="flex items-start justify-between border-b p-5">
                <div>
                    <h3 id="mating-modal-title" class="text-xl font-bold" x-text="editingId?'Edit Mating Record':'Bulk Add Mating Records'"></h3>
                    <p class="mt-1 text-sm text-slate-500" x-text="editingId?'Update mating and pregnancy details below.':'Choose the cooperative once. Farmer options are filtered to that cooperative.'"></p>
                </div>
                <div class="flex items-center gap-3">
                    <b x-show="!editingId" class="text-sm" x-text="bulkRows.length+' row(s)'"></b>
                    <button type="button" @click="closeModal()" aria-label="Close mating form" class="cbed-close-button">
                        <span aria-hidden="true">&times;</span>
                    </button>
                </div>
            </div>

            <div class="max-h-[calc(95vh-90px)] overflow-auto p-4 sm:p-5">
                <div class="mb-5 grid grid-cols-1 items-start gap-3 rounded-xl border bg-slate-50 p-4" :class="editingId?'':'md:grid-cols-2'">
                    <div class="min-w-0">
                        <label x-show="editingId" class="form-label" for="mating-edit-cooperative">Cooperative</label>
                        <input id="mating-edit-cooperative" x-show="editingId" readonly :value="bulkRows[0]?.cooperative || cooperatives.find(c=>String(c.id)===selectedCooperative)?.name || ''" class="form-input h-11 bg-slate-100">
                        <div x-show="!editingId">
                            <span class="form-label">Select Cooperative *</span>
                            <x-mating-search-picker label="Cooperative" placeholder="Select cooperative" items="cooperatives"
                                selected="selectedCooperative" on-select="value => { selectedCooperative = value; cooperativeChanged(); }" />
                        </div>
                    </div>
                    <div x-show="!editingId" class="min-w-0">
                        <span id="mating-lookup-label" class="form-label">Database Lookup Status</span>
                        <div role="status" aria-labelledby="mating-lookup-label">
                            <div x-show="lookupLoading">@include('partials.animal-loading')</div>
                            <p x-show="lookupError" class="text-sm text-rose-800"><span x-text="lookupError"></span>
                                <button type="button" class="underline" @click="cooperativeChanged()">Retry</button>
                            </p>
                            <p x-show="!lookupLoading && !lookupError" class="py-2 text-sm text-slate-700"
                                x-text="lookupReady ? (farmers.length ? farmers.length + ' farmers available' : 'No farmers found.') : 'Select a cooperative to load farmers'"></p>
                        </div>
                    </div>
                    <div x-show="!editingId" class="flex flex-wrap items-center gap-x-2 gap-y-1 border-t pt-2 text-xs text-slate-600 md:col-span-2">
                        <span>Active bulls</span>
                        <span class="rounded-full bg-blue-50 px-2 py-0.5 font-bold text-blue-700" x-text="totalActiveBulls"></span>
                        <span><span x-text="semenBulls.length"></span> loaded into the selector</span>
                    </div>
                </div>

                @include('partials.mating-edit-form')

                <div x-show="!editingId" class="mb-4 flex flex-wrap justify-end gap-2">
                    @if(auth()->user()->isAdmin())<button type="button" x-show="!editingId" @click="addRow()" class="cbed-add-button inline-flex items-center justify-center gap-2 rounded-lg px-4 py-2.5 text-sm font-semibold">
                        <i class="fa-solid fa-plus"></i> Add Row
                    </button>@endif
                </div>

                <div x-show="!editingId" class="overflow-x-auto rounded-xl border">
                    <table data-table-pagination class="w-full min-w-[3500px] text-left text-sm">
                        <thead class="bg-slate-100 text-xs uppercase text-slate-600">
                            <tr>
                                <th class="p-3">Farmer *</th>
                                <th class="p-3">Registry Number *</th>
                                <th class="p-3">Mating Date *</th>
                                <th class="p-3">Mating Type *</th>
                                <th class="p-3">Bull search (ID or Name)</th>
                                <th class="p-3">Bull ID</th>
                                <th class="p-3">Bull Name</th>
                                <th class="p-3">Straws</th>
                                <th class="p-3">Estrus / Heat *</th>
                                <th class="p-3">2nd Cycle (18–21 Days)</th>
                                <th class="p-3">Expected PD (60 Days)</th>
                                <th class="p-3">Expected PD (90 Days)</th>
                                <th class="p-3">Mating Technician</th>
                                <th class="p-3">PD Date</th>
                                <th class="p-3">PD Result</th>

                                {{-- FIX: ACTUAL PREGNANCY MONTHS INPUT --}}
                                <th class="p-3">Pregnancy Months *</th>

                                <th class="p-3">PD Technician</th>
                                <th class="p-3">Expected Calving</th>
                                <th class="p-3">Actual Calving</th>
                                <th class="p-3">Remarks</th>
                                <th class="p-3">Action</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y">
                            <template x-for="(r,i) in bulkRows" :key="r._key">
                                <tr class="align-top">
                                    <td class="min-w-56 p-2">
                                        <x-mating-search-picker label="Farmer" placeholder="Select farmer" items="farmers"
                                            selected="r.farmer_id" on-select="value => { r.farmer_id = value; farmerChanged(r); }" />
                                    </td>

                                    <td class="min-w-48 p-2">
                                        @include('partials.mating-animal-picker')
                                        <p x-show="r.months_record_id" role="status" class="mt-1 whitespace-normal text-xs font-semibold text-amber-800">{{ \App\Support\MatingSave::MESSAGE }}</p>
                                    </td>

                                    <td class="min-w-40 p-2">
                                        <input :disabled="!!r.months_record_id" type="date" x-model="r.breeding_date" @change="dateChanged(r)" class="form-input">
                                    </td>

                                    <td class="min-w-48 p-2">
                                        <select :disabled="!!r.months_record_id" :value="matingType(r)" @change="selectMatingType(r, $event.target.value)" class="form-input">
                                            <option value="NM">NM</option>
                                            <option value="AI">AI</option>
                                            <option value="FTAI">FTAI</option>
                                        </select>
                                    </td>

                                    <td class="min-w-64 p-2">
                                        <input :disabled="!!r.months_record_id" x-model="r.bull_search" @input="matchBull(r)" list="semenBullOptions" class="form-input" placeholder="Type Bull ID or name">
                                        <datalist id="semenBullOptions">
                                            <template x-for="b in semenBulls" :key="b.id">
                                                <option :value="b.bull_id" :label="b.bull_id+' — '+(b.bull_name||'(No name)')"></option>
                                                <option x-show="b.bull_name" :value="b.bull_name" :label="b.bull_id+' — '+b.bull_name"></option>
                                            </template>
                                        </datalist>
                                    </td>

                                    <td class="min-w-36 p-2">
                                        <input :disabled="!!r.months_record_id" x-model="r.bull_id" @input="matchBullField(r,'bull_id')" class="form-input" placeholder="Bull ID">
                                    </td>

                                    <td class="min-w-40 p-2">
                                        <input :disabled="!!r.months_record_id" x-model="r.bull_name" @input="matchBullField(r,'bull_name')" class="form-input" placeholder="Optional / blank if none">
                                    </td>

                                    <td class="min-w-24 p-2">
                                        <input type="number" min="0" step="1" x-model="r.straws" :disabled="!!r.months_record_id || r.mating_type!=='AI'" class="form-input" placeholder="0">
                                    </td>

                                    <td class="min-w-36 p-2">
                                        <select x-model="r.heat_status" :disabled="!!r.months_record_id || r.mating_type!=='AI'" class="form-input">
                                            <option value="">Select</option>
                                            <option value="ES">ES</option>
                                            <option value="NH">NH</option>
                                            <option value="FTAI">FTAI</option>
                                        </select>
                                    </td>

                                    <td class="min-w-52 p-2">
                                        <div class="rounded-lg border border-indigo-100 bg-indigo-50 px-3 py-2 text-xs font-semibold text-indigo-800"
                                            x-text="secondCycleRange(r.breeding_date)"></div>
                                        <p class="help-text">AI / Natural Mating follow-up</p>
                                    </td>

                                    <td class="min-w-40 p-2">
                                        <div class="rounded-lg border bg-slate-50 px-3 py-2 text-sm font-semibold"
                                            x-text="expectedPDDate(r.breeding_date,60)"></div>
                                    </td>

                                    <td class="min-w-40 p-2">
                                        <div class="rounded-lg border bg-slate-50 px-3 py-2 text-sm font-semibold"
                                            x-text="expectedPDDate(r.breeding_date,90)"></div>
                                    </td>

                                    <td class="min-w-44 p-2">
                                        <input :disabled="!!r.months_record_id" x-model.trim="r.mating_technician" class="form-input" placeholder="Technician name">
                                    </td>

                                    <td class="min-w-40 p-2">
                                        <input :disabled="!!r.months_record_id" type="date" x-model="r.pd_date" @change="pdDateChanged(r)" class="form-input">
                                    </td>

                                    <td class="min-w-36 p-2">
                                        <select :disabled="!!r.months_record_id" x-model="r.pd_result" @change="pdChanged(r)" class="form-input">
                                            <option>Pending</option>
                                            <option>Negative</option>
                                            <option>Positive</option>
                                        </select>
                                    </td>

                                    {{-- FIX: INPUT WAS MISSING HERE --}}
                                    <td class="min-w-40 p-2">
                                        <input
                                            type="number"
                                            min="1"
                                            max="11"
                                            step="1"
                                            x-model="r.pregnancy_months"
                                            :disabled="r.pd_result!=='Positive'"
                                            :required="r.pd_result==='Positive'"
                                            class="form-input"
                                            placeholder="Months"
                                            title="Required when PD Result is Positive">
                                        <p class="help-text"
                                            x-show="r.pd_result==='Positive'">
                                            Required for positive PD
                                        </p>
                                        <p class="help-text"
                                            x-show="r.pd_result!=='Positive'">
                                            Enter only for positive PD
                                        </p>
                                    </td>

                                    <td class="min-w-44 p-2">
                                        <input x-model.trim="r.pd_technician" :disabled="!!r.months_record_id || r.pd_result==='Pending'" class="form-input" placeholder="Confirming technician">
                                    </td>

                                    <td class="min-w-40 p-2">
                                        <input type="date" x-model="r.expected_calving" :disabled="!!r.months_record_id || r.pd_result!=='Positive'" class="form-input">
                                        <p class="help-text" x-show="!r.expected_calving && expectedCalvingFor(r)" x-text="'Calculated: '+displayDate(expectedCalvingFor(r))"></p>
                                    </td>

                                    <td class="min-w-40 p-2">
                                        <input :disabled="!!r.months_record_id" type="date" x-model="r.actual_calving" class="form-input">
                                    </td>

                                    <td class="min-w-48 p-2">
                                        <div class="flex items-center gap-2">
                                            <input :disabled="!!r.months_record_id" x-model="r.remarks" class="form-input min-w-0" placeholder="Remarks">
                                            <button x-show="pendingPdRecord(r)" type="button" @click="openPendingPd(r)"
                                                class="shrink-0 whitespace-nowrap rounded-lg border border-amber-400 bg-amber-100 px-2 py-2 text-xs font-bold text-amber-950 shadow-[0_0_10px_#f59e0b] hover:bg-amber-200 motion-safe:animate-pulse">
                                                <i class="fa-solid fa-bell" aria-hidden="true"></i> Pending PD
                                            </button>
                                            <span x-show="!pendingPdRecord(r) && activePositivePdRecord(r)" class="shrink-0 whitespace-nowrap rounded-lg bg-rose-50 px-2 py-2 text-xs font-semibold text-rose-700">Positive PD</span>
                                        </div>
                                    </td>

                                    <td class="p-2">
                                        <button type="button" x-show="!editingId" @click="removeRow(i)" class="rounded-lg p-2 text-red-600">
                                            <i class="fa-solid fa-trash"></i>
                                        </button>
                                    </td>
                                </tr>
                            </template>

                            <tr x-show="!bulkRows.length">
                                <td colspan="21" class="p-8 text-center text-slate-500">No rows. Click Add Row.</td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <div class="mt-4 flex flex-col gap-3 rounded-xl bg-slate-50 p-4 sm:flex-row sm:items-center" :class="editingId?'sm:justify-end':'sm:justify-between'">
                    <div x-show="!editingId">
                        <b class="text-sm">Batch total: <span x-text="bulkRows.length"></span> row(s)</b>
                        <p class="help-text">New records start Pending. Positive/Negative PD requires a PD date and confirming technician. Positive PD also requires pregnancy months.</p>
                    </div>
                    <div class="flex justify-end gap-2">
                        <button type="button" @click="closeModal()" class="action-secondary" x-text="editingId?'Close':'Cancel'"></button>
                        <button type="button" @click.stop="editingId ? updateRecord() : saveBulk()" :disabled="saving||(editingId&&!bulkRows.length)" class="cbed-save-button">
                            <span x-text="saving?'Saving&hellip;':(editingId?'Update Record':'Save All Records')"></span>
                        </button>
                    </div>
                </div>
            </div>
            <dialog x-ref="pendingPdDialog" aria-labelledby="pending-pd-title"
                @keydown.escape.stop @cancel="if (pdSaving) $event.preventDefault()"
                class="m-auto max-h-[90vh] w-11/12 max-w-xl overflow-auto rounded-2xl bg-white p-0 shadow-2xl backdrop:bg-slate-950/60">
                <form @submit.prevent="savePendingPd()">
                    <header class="flex items-center justify-between gap-4 border-b p-5">
                        <div>
                            <h3 id="pending-pd-title" class="text-lg font-bold text-slate-900">Update Pending PD</h3>
                            <p class="mt-1 text-sm text-slate-600" x-text="pdDraft ? pdDraft.animal_id + ' · Mating on ' + displayDate(pdDraft.breeding_date) : ''"></p>
                        </div>
                        <button type="button" @click="$refs.pendingPdDialog.close()" :disabled="pdSaving" aria-label="Close PD update" class="cbed-close-button">
                            <span aria-hidden="true">&times;</span>
                        </button>
                    </header>
                    <template x-if="pdDraft">
                        <div class="grid gap-4 p-5 sm:grid-cols-2">
                            <label class="text-sm font-semibold">PD Result
                                <select x-model="pdDraft.pd_result" @change="pdChanged(pdDraft)" required class="form-input mt-1">
                                    <option value="">Select result</option><option>Negative</option><option>Positive</option>
                                </select>
                            </label>
                            <label class="text-sm font-semibold">PD Date
                                <input type="date" x-model="pdDraft.pd_date" :min="pdDraft.breeding_date || null" required class="form-input mt-1">
                            </label>
                            <label class="text-sm font-semibold sm:col-span-2">PD Technician
                                <input type="text" x-model.trim="pdDraft.pd_technician" maxlength="255" required class="form-input mt-1">
                            </label>
                            <label x-show="pdDraft.pd_result === 'Positive'" class="text-sm font-semibold">Months of Pregnancy
                                <input type="number" x-model="pdDraft.pregnancy_months" min="1" max="11" step="1" :required="pdDraft.pd_result === 'Positive'" class="form-input mt-1">
                            </label>
                            <label x-show="pdDraft.pd_result === 'Positive'" class="text-sm font-semibold">Expected Calving
                                <input type="date" x-model="pdDraft.expected_calving" class="form-input mt-1">
                                <span class="help-text block" x-show="!pdDraft.expected_calving && expectedCalvingFor(pdDraft)" x-text="'Calculated: '+displayDate(expectedCalvingFor(pdDraft))"></span>
                            </label>
                            <p x-show="pdError" role="alert" class="text-sm text-rose-700 sm:col-span-2" x-text="pdError"></p>
                        </div>
                    </template>
                    <footer class="flex justify-end gap-2 border-t bg-slate-50 p-4">
                        <button type="button" @click="$refs.pendingPdDialog.close()" :disabled="pdSaving" class="action-secondary">Cancel</button>
                        <button type="submit" :disabled="pdSaving" class="cbed-save-button" x-text="pdSaving ? 'Saving&hellip;' : 'Update Record'"></button>
                    </footer>
                </form>
            </dialog>
        </div>
    </div>

    {{-- VIEW MODAL --}}
    <div x-show="showView" x-cloak class="fixed inset-0 z-[60] flex items-center justify-center bg-slate-950/60 p-4">
        <div @click.outside="showView=false" class="w-full max-w-5xl overflow-hidden rounded-xl bg-white shadow-xl">
            <div class="flex items-center justify-between border-b p-5">
                <h3 class="text-lg font-bold">Mating Record Details</h3>
                <button type="button" @click="showView=false" class="cbed-close-button" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="grid grid-cols-1 gap-3 p-5 sm:grid-cols-2 lg:grid-cols-3">
                <template x-for="f in fields" :key="f">
                    <div class="rounded-lg border p-3">
                        <p class="text-xs text-slate-500" x-text="label(f)"></p>
                        <p class="mt-1 break-words font-semibold" x-text="matingDetailValue(selected,f) || '—'"></p>
                    </div>
                </template>
                <div class="rounded-lg border p-3">
                    <p class="text-xs text-slate-500">Pregnancy Months</p>
                    <p class="mt-1 font-semibold"
                        x-text="selected&&selected.pd_result==='Positive'&&selected.pregnancy_months!==''&&selected.pregnancy_months!=null?selected.pregnancy_months+' months':'—'"></p>
                </div>
                <div class="rounded-lg border p-3">
                    <p class="text-xs text-slate-500">Pregnancy Duration</p>
                    <p class="mt-1 font-semibold" x-text="pregnancyDaysLabel(selected)"></p>
                    <small x-show="selected?.pd_result==='Positive' && !selected?.breeding_date && estimatedPregnancyStart(selected)"
                        class="block text-slate-500" x-text="'Est. start: '+displayDate(estimatedPregnancyStart(selected))"></small>
                </div>
            </div>
            <div class="flex justify-end border-t p-4">
                <button type="button" @click="showView=false" class="action-primary">Close</button>
            </div>
        </div>
    </div>

    {{-- NOTIFICATION --}}
    <dialog x-ref="deleteDialog" aria-labelledby="delete-mating-title" aria-describedby="delete-mating-description"
        @cancel="if(deleting)$event.preventDefault()" class="m-auto w-[calc(100%-2rem)] max-w-md rounded-2xl bg-white p-0 text-slate-800 shadow-2xl backdrop:bg-slate-950/60">
        <div class="p-6">
            <div class="mb-4 flex h-11 w-11 items-center justify-center rounded-xl bg-rose-100 text-rose-700" aria-hidden="true">
                <i class="fa-solid fa-trash-can"></i>
            </div>
            <h2 id="delete-mating-title" class="text-lg font-bold">Delete mating record?</h2>
            <p id="delete-mating-description" class="mt-2 text-sm text-slate-600">This permanently deletes the selected mating record.</p>
            <dl class="mt-4 grid grid-cols-2 gap-3 rounded-lg bg-slate-50 p-3 text-sm">
                <div><dt class="text-slate-500">Registry Number</dt><dd class="break-words font-semibold" x-text="deleteRecord?.animal_id || '—'"></dd></div>
                <div><dt class="text-slate-500">Mating date</dt><dd class="font-semibold" x-text="displayDate(deleteRecord?.breeding_date)"></dd></div>
            </dl>
            <p x-show="deleteError" role="alert" class="mt-3 text-sm text-rose-700" x-text="deleteError"></p>
            <div class="mt-6 flex justify-end gap-2">
                <button type="button" autofocus @click="$refs.deleteDialog.close()" :disabled="deleting" class="action-secondary disabled:opacity-50">Cancel</button>
                <button type="button" @click="remove()" :disabled="deleting" class="rounded-lg bg-rose-700 px-4 py-2 text-sm font-semibold text-white hover:bg-rose-800 disabled:opacity-50" x-text="deleting?'Deleting…':'Delete record'"></button>
            </div>
        </div>
    </dialog>

    @include('partials.action-toast')
</div>
@endsection

@push('styles')
<style>
[x-cloak]{display:none!important}
.form-input,.filter-input{width:100%;border:1px solid #cbd5e1;border-radius:.5rem;background:#fff;padding:.625rem .75rem;font-size:.875rem;color:#1e293b;outline:none}
.form-input:focus,.filter-input:focus{border-color:#1d4ed8;box-shadow:0 0 0 2px #dbeafe}
.form-input:disabled{background:#f1f5f9;color:#64748b}
.form-label,.filter-label{display:block;margin-bottom:.375rem;font-size:.75rem;font-weight:700;text-transform:uppercase;letter-spacing:.04em;color:#64748b}
.help-text{margin-top:.25rem;font-size:.7rem;line-height:1rem;color:#64748b}
.action-primary,.action-secondary{display:inline-flex;align-items:center;justify-content:center;gap:.5rem;border-radius:.5rem;padding:.625rem 1rem;font-size:.875rem;font-weight:600}
.action-primary{background:#0b1f3a;color:#fff}.action-primary:hover{background:#122b4d}
.action-secondary{border:1px solid #cbd5e1;background:#fff;color:#334155}.action-secondary:hover{background:#f1f5f9}
.th{padding:1rem}.td{padding:1rem;vertical-align:top}
.mating-table-scroll{container-type:inline-size;isolation:isolate}
.mating-records-table{
    --mating-no:3.5rem;--mating-cooperative:12rem;--mating-farmer:10rem;
    --mating-animal:14rem;--mating-date:9rem;--mating-type:11rem;
    border-collapse:separate;border-spacing:0;
}
.mating-width-no{width:var(--mating-no)}
.mating-width-cooperative{width:var(--mating-cooperative)}
.mating-width-farmer{width:var(--mating-farmer)}
.mating-width-animal{width:var(--mating-animal)}
.mating-width-date{width:var(--mating-date)}
.mating-width-type{width:var(--mating-type)}
.mating-width-standard{width:12.75rem}
.mating-width-expected-calving{width:13rem}
.mating-width-actual-calving{width:13rem}
.mating-width-actions{width:10rem}
.mating-records-table .mating-actual-calving .breeding-badge{max-width:100%;white-space:normal}
.mating-records-table .mating-actions-cell{padding-inline:.625rem;text-align:center}
.mating-records-table td{overflow-wrap:anywhere}
.mating-dashboard thead th,.mating-records-table .pf-sort{white-space:nowrap;overflow-wrap:normal;word-break:normal}
.mating-records-table .mating-frozen{position:sticky;padding-inline:.625rem;box-shadow:1px 0 0 #e2e8f0}
.mating-records-table tbody td{border-bottom:1px solid #f1f5f9}
.mating-records-table tbody .mating-frozen{z-index:2;background-color:#fff}
.mating-records-table tbody tr:hover .mating-frozen{background-color:var(--dash-surface)}
.mating-records-table thead .mating-frozen{z-index:3;box-shadow:none}
.mating-records-table .pf-sort{text-align:left}
.mating-frozen-no{left:0}
.mating-frozen-cooperative{left:var(--mating-no)}
.mating-frozen-farmer{left:calc(var(--mating-no) + var(--mating-cooperative))}
.mating-frozen-animal{left:calc(var(--mating-no) + var(--mating-cooperative) + var(--mating-farmer))}
.mating-frozen-date{left:calc(var(--mating-no) + var(--mating-cooperative) + var(--mating-farmer) + var(--mating-animal))}
.mating-frozen-type{left:calc(var(--mating-no) + var(--mating-cooperative) + var(--mating-farmer) + var(--mating-animal) + var(--mating-date))}
@container (max-width:760px){
    .mating-records-table :is(.mating-frozen-date,.mating-frozen-type){left:auto;box-shadow:none}
    .mating-records-table tbody :is(.mating-frozen-date,.mating-frozen-type){position:static}
}
@container (max-width:540px){
    .mating-records-table :is(.mating-frozen-cooperative,.mating-frozen-farmer){left:auto;box-shadow:none}
    .mating-records-table tbody :is(.mating-frozen-cooperative,.mating-frozen-farmer){position:static}
    .mating-records-table .mating-frozen-animal{left:var(--mating-no)}
}
.mating-records-table .pcc-type-pill{white-space:normal}
</style>
@endpush

@include('partials.mating-entry-script')
