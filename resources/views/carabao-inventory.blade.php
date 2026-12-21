{{-- resources/views/carabao-inventory.blade.php --}}
@extends('layouts.admin')

@section('title', 'CBED Carabao Inventory')
@section('page-heading', 'Carabao Inventory')
@section('workspaceBodyClass', 'dashboard-workspace')

@section('content')
<div x-data="carabaoInventoryPage()" x-cloak class="inventory-page livestock-dashboard private-farmer-workspace min-w-0">

    <header class="dash-header">
        <div>
            <p class="dash-breadcrumb">Animal Management <span aria-hidden="true">/</span> Inventory</p>
            <h1>CBED Carabao Inventory</h1>
        </div>
        <div class="pf-actions">
            <button type="button" @click="exportXLSX()" class="dash-button"><i class="fa-solid fa-download" aria-hidden="true"></i> Export</button>
            <button type="button" class="dash-button" @click="$refs.inventoryImport.click()"><i class="fa-solid fa-upload" aria-hidden="true"></i> Import</button>
            <input type="file" x-ref="inventoryImport" accept=".xlsx,.xls,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet,application/vnd.ms-excel" class="hidden" @change="importExcel($event)">
            @if(auth()->user()->isAdmin())
                <button type="button" @click="downloadTemplate()" class="dash-button">Download Template</button>
                <button type="button" @click="openBulk()" class="dash-button" aria-haspopup="dialog" aria-controls="inventory-bulk-dialog">Bulk Add</button>
            @endif
        </div>
    </header>

    <section class="dash-kpis inventory-kpis" aria-label="Inventory summary">
        @foreach ([
            'total' => ['Total Animals', 'Live animals in the inventory', 'fa-cow'],
            'out' => ['Out Animals', '', 'fa-arrow-right-from-bracket'],
            'breedable' => ['Breedable', 'Heifer, Cow Dry, or Cow Lactating at 25–45 days', 'fa-dna'],
            'pregnant' => ['Pregnant', 'Heifer, Cow Lactating, and Cow Dry pregnant', 'fa-heart'],
            'lactating' => ['Lactating', 'Cow Lactating, including pregnant lactating cows', 'fa-droplet'],
        ] as $key => [$label, $description, $icon])
            <article class="dash-card dash-kpi">
                <div class="flex items-center justify-between gap-2">
                    <h2>{{ $label }}</h2><i class="fa-solid {{ $icon }}" aria-hidden="true"></i>
                </div>
                <p class="dash-kpi-value" x-text="apiConnected ? formatCount(summaryCounts.{{ $key }}) : '—'"></p>
                @if ($key === 'out')
                    <p class="dash-muted">Dead <strong x-text="formatCount(summaryCounts.dead)"></strong> · Culled <strong x-text="formatCount(summaryCounts.culled)"></strong> · Transfer <strong x-text="formatCount(summaryCounts.transfer)"></strong></p>
                @else
                    <p class="dash-muted">{{ $description }}</p>
                @endif
            </article>
        @endforeach
    </section>

    <section class="dash-card dash-panel inventory-panel">
        <div class="dash-panel-heading">
            <div><h2>Breedability, Pregnancy & Lactation</h2>
            <p class="dash-muted">Counts use currently live animals and their FHPR classification.</p></div>
        </div>
        <div class="mt-5 border-t border-slate-100 pt-4">
            <h3 class="mb-3 text-sm font-bold text-slate-800">Breedable, Pregnant & Lactating by Province</h3>
            <div class="overflow-x-auto rounded-lg border border-slate-200">
                <table data-mobile-table-disabled class="pf-table min-w-full text-sm">
                    <thead class="text-left"><tr>
                        @foreach (['Province', 'Live Animals', 'Breedable', 'Pregnant', 'Lactating', 'Action'] as $column)
                            <th scope="col" class="pf-table-heading">{{ $column }}</th>
                        @endforeach
                    </tr></thead>
                    <tbody class="divide-y divide-slate-100">
                        <template x-for="item in provincialSummary" :key="item.province">
                            <tr class="hover:bg-slate-50"><td class="px-4 py-3 font-medium" x-text="item.province"></td><td class="px-4 py-3" x-text="item.live"></td><td class="px-4 py-3" x-text="item.breedable"></td><td class="px-4 py-3" x-text="item.pregnant"></td><td class="px-4 py-3" x-text="item.lactating"></td><td class="px-4 py-3"><button type="button" @click="provinceFilter=item.province==='Unknown Province'?'all':item.province;locationChanged('provinceFilter');document.querySelector('#inventory-table')?.scrollIntoView({behavior:'smooth'})" class="pf-profile-link font-semibold">View animals</button></td></tr>
                        </template>
                        <tr x-show="provincialSummary.length===0"><td colspan="6" class="px-4 py-6 text-center text-slate-500">No live animals to summarize.</td></tr>
                    </tbody>
                </table>
            </div>
        </div>
        <div class="mt-5 border-t border-slate-100 pt-4">
            <h3 class="text-sm font-bold text-slate-800">Classification summary by sex, age, mating, and milk production</h3>
            <p class="mt-1 text-xs text-slate-500">Age classifications use the recorded birthday. Blank classifications also use sex, calf records, pregnancy checks, FHPR days in milk, and milk production records.</p>
            <div class="mt-3 grid grid-cols-2 gap-3 sm:grid-cols-4 xl:grid-cols-7">
                <template x-for="item in ageSexSummary" :key="item.key">
                    <div class="dash-card p-3"><p class="dash-muted" x-text="item.label"></p><p class="inventory-count" x-text="formatCount(item.count)"></p></div>
                </template>
            </div>
        </div>
    </section>

    <section class="dash-card dash-panel inventory-panel">
        <div class="dash-panel-heading">
            <div><h2>Calves Born by Year</h2><p class="dash-muted">Counts include animals with a Dam ID and birth date.</p></div>
            <label class="pf-label">Filter year<select x-model="birthYearFilter" @change="page=1" class="pf-input"><option value="all">All years</option><template x-for="year in birthYears" :key="year"><option :value="String(year)" x-text="year"></option></template></select></label>
        </div>
        <p class="mb-3 text-sm text-slate-700">Unique animals born <strong x-text="birthYearFilter==='all'?'in all years':'in '+birthYearFilter"></strong>: <strong class="text-lg" x-text="selectedBirthCount"></strong></p>
        <div class="grid grid-cols-2 gap-3 sm:grid-cols-4 lg:grid-cols-6 xl:grid-cols-8">
            <template x-for="item in birthYearSummary" :key="item.year">
                <button type="button" @click="birthYearFilter=String(item.year);page=1" class="dash-card inventory-year-button p-3 text-left" :aria-pressed="birthYearFilter===String(item.year)">
                    <span class="block dash-muted" x-text="item.year"></span><span class="block inventory-count" x-text="formatCount(item.count)"></span>
                </button>
            </template>
            <p x-show="birthYearSummary.length===0" class="col-span-full py-4 text-sm text-slate-500">No birth dates are available.</p>
        </div>
    </section>

    <section id="inventory-table" class="dash-card inventory-directory" aria-labelledby="inventory-records-heading">
        <div class="dash-panel-heading pf-section-heading">
            <div>
                <h2 id="inventory-records-heading">Carabao Records</h2>
                <p class="dash-muted" role="status" x-text="loadingRecords ? 'Loading inventory…' : recordsError ? 'Inventory unavailable' : formatCount(filteredRecords.length) + ' matching records'"></p>
            </div>
            <div class="pf-actions">
                <button type="button" @click="exportXLSX(filteredRecords,'cbed_carabao_inventory_filtered.xlsx')" class="dash-button" :disabled="!filteredRecords.length">
                    <i class="fa-solid fa-file-excel" aria-hidden="true"></i> Export Filtered
                </button>
                @if(auth()->user()->isAdmin())
                    <button type="button" @click="openAdd()" class="dash-button pf-primary" aria-haspopup="dialog" aria-controls="inventory-entry-dialog">
                        <i class="fa-solid fa-plus" aria-hidden="true"></i> Add Carabao
                    </button>
                @endif
            </div>
        </div>

        <div class="pf-toolbar inventory-toolbar">
            <label class="pf-label inventory-search">Search animals
                <input type="search" x-model="search" @input="page=1" class="pf-input" placeholder="Animal ID, ear tag, bolus, farmer or cooperative">
            </label>
            <label class="pf-label">Cooperative
                <select x-model="cooperativeFilter" @change="page=1" class="pf-input">
                    <option value="all">All cooperatives</option>
                    <template x-for="coop in inventoryCooperatives" :key="coop.key"><option :value="coop.key" x-text="coop.label"></option></template>
                </select>
            </label>
            @foreach ([
                'provinceFilter' => ['Province', 'provinces', 'All provinces'],
                'municipalityFilter' => ['Municipality', "locationValues('municipality')", 'All municipalities'],
                'barangayFilter' => ['Barangay', "locationValues('barangay')", 'All barangays'],
                'breedFilter' => ['Breed', "filterValues('breed')", 'All breeds'],
                'statusFilter' => ['Animal status', 'statusOptions', 'All statuses'],
                'birthYearFilter' => ['Birth year', 'birthYears', 'All birth years'],
            ] as $model => [$label, $options, $placeholder])
                <label class="pf-label">{{ $label }}
                    <select x-model="{{ $model }}" @change="locationChanged('{{ $model }}')" class="pf-input">
                        <option value="all">{{ $placeholder }}</option>
                        <template x-for="option in {{ $options }}" :key="option"><option :value="String(option)" x-text="option"></option></template>
                    </select>
                </label>
            @endforeach
            <label class="pf-label">Sex
                <select x-model="sexFilter" @change="page=1" class="pf-input">
                    <option value="all">All sexes</option><option value="Female">Female</option><option value="Male">Male</option>
                    <option value="other">Other or unspecified</option>
                </select>
            </label>
            <label class="pf-label">Classification
                <select x-model="classificationFilter" @change="page=1" class="pf-input">
                    <option value="all">All classifications</option><option value="">Unclassified</option>
                    <template x-for="classification in classifications" :key="classification.key"><option :value="classification.key" x-text="classification.label"></option></template>
                </select>
            </label>
            <label class="pf-label">Nature of exit
                <select x-model="exitFilter" @change="page=1" class="pf-input">
                    <option value="all">All exits</option><option value="none">Currently in CBED</option>
                    <template x-for="option in filterValues('nature_of_exit')" :key="option"><option :value="option" x-text="option"></option></template>
                </select>
            </label>
            <button type="button" @click="clearFilters()" class="dash-button pf-clear">Clear Filters</button>
        </div>

        <div class="pf-table-scroll" tabindex="0" role="region" aria-label="Carabao inventory table" :aria-busy="loadingRecords">
            <table data-mobile-table-disabled class="pf-table inventory-data-table min-w-[174rem] w-full text-left text-sm">
                <thead>
                    <tr>
                        @foreach ([
                            'farmer' => 'Farmer', 'animal_id' => 'Animal ID', 'bolus_id' => 'Bolus ID',
                            'registry_number' => 'Registry Number', 'tag_number' => 'Tag No.', 'sex' => 'Sex',
                            'birthday' => 'Birthday', 'age' => 'Age', 'breed' => 'Breed', 'classification' => 'Classification',
                            'sire_id' => 'Sire ID', 'sire_name' => 'Sire Name', 'dam_id' => 'Dam ID', 'dam_name' => 'Dam Name',
                            'birth_place' => 'Birthday Place', 'breeder' => 'Breeder', 'cooperative' => 'Association / Coop / Institution',
                            'barangay' => 'Barangay', 'municipality' => 'Municipality', 'province' => 'Province', 'district' => 'District',
                            'region' => 'Region', 'acquisition_date' => 'Date of Acquisition', 'acquisition_cost' => 'Acquisition Cost', 'status' => 'Status',
                        ] as $field => $label)
                            <th scope="col" @class(['pf-table-heading', 'pf-pinned' => in_array($field, ['farmer', 'animal_id', 'bolus_id'], true), 'inventory-pin-farmer' => $field === 'farmer', 'inventory-pin-animal' => $field === 'animal_id', 'inventory-pin-bolus' => $field === 'bolus_id'])
                                :aria-sort="sortKey === '{{ $field }}' ? (sortDirection === 'asc' ? 'ascending' : 'descending') : null">
                                <button type="button" class="pf-sort" @click="sortBy('{{ $field }}')">
                                    {{ $label }} <i class="fa-solid" aria-hidden="true"
                                    :class="sortKey === '{{ $field }}' ? (sortDirection === 'asc' ? 'fa-arrow-up' : 'fa-arrow-down') : 'fa-sort'"></i>
                                </button>
                            </th>
                        @endforeach
                        <th scope="col" class="pf-table-heading">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <template x-for="animal in paginatedRecords" :key="animal.id">
                        <tr class="hover:bg-slate-50">
                            <th scope="row" class="pf-pinned inventory-pin-farmer px-4 py-3 font-semibold" x-text="farmerNameForAnimal(animal) || '—'"></th>
                            <td class="pf-pinned inventory-pin-animal whitespace-nowrap px-4 py-3 font-semibold" x-text="animal.animal_id || '—'"></td>
                            <td class="pf-pinned inventory-pin-bolus whitespace-nowrap px-4 py-3 font-mono text-xs" x-text="animal.bolus_id || '—'"></td>
                            <td class="whitespace-nowrap px-4 py-3" x-text="animal.registry_number || '—'"></td>
                            <td class="whitespace-nowrap px-4 py-3" x-text="animal.tag_number || animal.tag_no || '—'"></td>
                            <td class="whitespace-nowrap px-4 py-3" x-text="animal.sex || '—'"></td>
                            <td class="whitespace-nowrap px-4 py-3" x-text="formatBirthday(animal)"></td>
                            <td class="whitespace-nowrap px-4 py-3" x-text="ageText(animal)"></td>
                            <td class="px-4 py-3" x-text="animal.breed || '—'"></td>
                            <td class="px-4 py-3" x-text="hasNoClassification(animal)?'':(animal.classification||'')"></td>
                            <td class="px-4 py-3" x-text="animal.sire_id || '—'"></td>
                            <td class="px-4 py-3" x-text="animal.sire_name || '—'"></td>
                            <td class="px-4 py-3" x-text="animal.dam_id || '—'"></td>
                            <td class="px-4 py-3" x-text="animal.dam_name || '—'"></td>
                            <td class="px-4 py-3" x-text="animal.birth_place || animal.birthday_place || '—'"></td>
                            <td class="px-4 py-3" x-text="animal.breeder || '—'"></td>
                            <td class="px-4 py-3" x-text="animal.association_coop_institution || cooperativeNameForAnimal(animal) || '—'"></td>
                            <td class="px-4 py-3" x-text="animal.barangay || animal.brgy || '—'"></td>
                            <td class="px-4 py-3" x-text="animal.municipality || '—'"></td>
                            <td class="px-4 py-3" x-text="animal.province || '—'"></td>
                            <td class="px-4 py-3" x-text="animal.district || '—'"></td>
                            <td class="px-4 py-3" x-text="formatRegion(animal.region)"></td>
                            <td class="whitespace-nowrap px-4 py-3" x-text="formatDateValue(animal.acquisition_date || animal.date_of_acquisition)"></td>
                            <td class="whitespace-nowrap px-4 py-3 text-right" x-text="animal.acquisition_cost !== null && animal.acquisition_cost !== '' && animal.acquisition_cost !== undefined ? Number(animal.acquisition_cost).toLocaleString(undefined,{minimumFractionDigits:2,maximumFractionDigits:2}) : '—'"></td>
                            <td class="whitespace-nowrap px-4 py-3">
                                <span class="rounded-full px-2.5 py-1 text-xs font-semibold"
                                    :class="statusLabel(animal) === 'Live' ? 'bg-emerald-100 text-emerald-700' : 'bg-rose-100 text-rose-700'"
                                    x-text="statusLabel(animal)"></span>
                            </td>
                            <td class="px-4 py-3">
                                <div class="farmer-row-actions">
                                    <label class="farmer-row-action-select">
                                        <span class="sr-only" x-text="'Action for ' + (animal.animal_id || animal.registry_number || animal.id)"></span>
                                        <select class="dash-button" @change="const action = $event.target.value; $event.target.value = ''; runRowAction(action, animal)">
                                            <option value="" disabled selected>Choose action</option>
                                            <option value="view">View details</option>
                                            @if(auth()->user()->isAdmin())
                                                <option value="edit">Edit record</option>
                                                <option value="delete">Delete record</option>
                                            @endif
                                        </select>
                                        <i class="fa-solid fa-chevron-down" aria-hidden="true"></i>
                                    </label>
                                </div>
                            </td>
                        </tr>
                    </template>
                    <tr x-show="loadingRecords || recordsError">
                        <td colspan="26" class="px-4 py-12 text-center">
                            <p class="dash-muted" x-text="loadingRecords ? 'Loading carabao records…' : recordsError"></p>
                            <button type="button" class="dash-button mt-2" x-show="recordsError && !loadingRecords" @click="loadInventory()">Retry</button>
                        </td>
                    </tr>
                    <tr x-show="!loadingRecords && !recordsError && filteredRecords.length === 0">
                        <td colspan="26" class="px-4 py-12 text-center">
                            <p class="dash-muted" x-text="records.length ? 'No carabao records match your filters.' : 'No carabao records are available.'"></p>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        {{-- PAGINATION --}}
        <div class="inventory-pagination">
            @include('partials.table-pagination', ['count' => 'filteredRecords.length', 'page' => 'page', 'size' => 'perPage', 'pages' => 'totalPages', 'unfilteredCount' => 'records.length'])
        </div>
    </section>

    {{-- Add / Edit form --}}
    <div x-cloak x-show="showForm" x-transition.opacity class="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/60 p-3 sm:p-6" @keydown.escape.window="showForm=false" @click.self="showForm=false">
        <div id="inventory-entry-dialog" class="dash-card inventory-modal-panel w-full max-w-6xl" role="dialog" aria-modal="true" aria-labelledby="inventory-entry-title">
            <div class="inventory-modal-header flex items-center justify-between border-b p-5">
                <div>
                    <h3 id="inventory-entry-title" class="text-lg font-extrabold" x-text="formMode==='edit'?'Edit Carabao Record':'Add Carabao Record'"></h3>
                    <p class="text-sm text-slate-500">Complete the available animal information.</p>
                </div>
                <button type="button" @click="showForm=false" aria-label="Close" class="cbed-close-button"><span aria-hidden="true">&times;</span></button>
            </div>

            <form @submit.prevent="saveAnimal()" class="p-5 sm:p-6">
                <h4 class="mb-3 font-bold text-slate-800">Animal Identification and Location</h4>
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
                    <label class="text-sm font-semibold">Farmer / Recipient
                        <select x-model="form.farmer_recipient" class="field-input">
                            <option value="">Select farmer / recipient</option>
                            <template x-for="farmer in farmers" :key="farmer.id ?? farmer.farmer_id ?? farmer.farmer_code">
                                <option :value="String(farmer.id ?? farmer.farmer_id ?? farmer.farmer_code ?? farmerName(farmer))"
                                    x-text="farmerName(farmer)"></option>
                            </template>
                        </select>
                    </label>
                    <label class="text-sm font-semibold">Bolus ID
                        <input x-model.trim="form.bolus_id" class="field-input">
                    </label>
                    <label class="text-sm font-semibold">Registry Number
                        <input x-model.trim="form.registry_number" class="field-input">
                    </label>
                    <label class="text-sm font-semibold">Tag No.
                        <input x-model.trim="form.tag_no" class="field-input">
                    </label>
                    <label class="text-sm font-semibold">Sex
                        <select x-model="form.sex" class="field-input"><option value="">Select sex</option><option>Female</option><option>Male</option></select>
                    </label>
                    <label class="text-sm font-semibold">Birthday
                        <input type="date" x-model="form.birthday" class="field-input">
                    </label>
                    <label class="text-sm font-semibold">Breed
                        <input x-model.trim="form.breed" class="field-input">
                    </label>
                    <label class="text-sm font-semibold">Sire ID
                        <input x-model.trim="form.sire_id" class="field-input">
                    </label>
                    <label class="text-sm font-semibold">Sire Name
                        <input x-model.trim="form.sire_name" class="field-input">
                    </label>
                    <label class="text-sm font-semibold">Dam ID
                        <input x-model.trim="form.dam_id" class="field-input">
                    </label>
                    <label class="text-sm font-semibold">Dam Name
                        <input x-model.trim="form.dam_name" class="field-input">
                    </label>
                    <label class="text-sm font-semibold">Birthday Place
                        <input x-model.trim="form.birthday_place" class="field-input">
                    </label>
                    <label class="text-sm font-semibold">Breeder
                        <input x-model.trim="form.breeder" class="field-input">
                    </label>
                    <label class="text-sm font-semibold">Name of Association / Coop / Institution
                        <input x-model.trim="form.association_coop_institution" class="field-input">
                    </label>
                    <label class="text-sm font-semibold">Barangay
                        <input x-model.trim="form.brgy" class="field-input">
                    </label>
                    <label class="text-sm font-semibold">Municipality
                        <input x-model.trim="form.municipality" class="field-input">
                    </label>
                    <label class="text-sm font-semibold">Province
                        <input x-model.trim="form.province" class="field-input">
                    </label>
                    <label class="text-sm font-semibold">District
                        <input x-model.trim="form.district" class="field-input">
                    </label>
                    <label class="text-sm font-semibold">Region
                        <input x-model.trim="form.region" class="field-input">
                    </label>
                </div>

                <h4 class="mb-3 mt-7 border-t pt-5 font-bold text-slate-800">Acquisition Information</h4>
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
                    <label class="text-sm font-semibold">Date of Acquisition
                        <input type="date" x-model="form.date_of_acquisition" class="field-input">
                    </label>
                    <label class="text-sm font-semibold">Acquisition Cost
                        <input type="number" min="0" step="0.01" x-model="form.acquisition_cost" @input="if (['Transferred','Sold','Disposed'].includes(form.nature_of_exit)) form.value_of_disposed_animals=form.acquisition_cost" class="field-input" placeholder="0.00">
                    </label>
                    <label class="text-sm font-semibold">
                        Type of Entrustment
                        <select x-model="form.type_of_entrustment" class="field-input">
                            <option value="">Select Type of Entrustment</option>
                            <option value="Pamamahagi">Pamamahagi</option>
                            <option value="CBED">CBED</option>
                            <option value="CBIN">CBIN</option>
                            <option value="CHBU">CHBU</option>
                        </select>
                    </label>
                    <label class="text-sm font-semibold">
                        Ownership Status
                        <select x-model="form.ownership_status" class="field-input">
                            <option value="">Select Ownership Status</option>
                            <option value="PCC Owned">PCC Owned</option>
                            <option value="50:50">50:50</option>
                            <option value="Coop Owned">Coop Owned</option>
                            <option value="Farmer's Owned">Farmer's Owned</option>
                        </select>
                    </label>
                </div>

                <h4 class="mb-3 mt-7 border-t pt-5 font-bold text-slate-800">Nature of Exit / Disposal</h4>
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
                    <label class="text-sm font-semibold">Nature of Exit
                        <select x-model="form.nature_of_exit" @change="onNatureOfExitChange()" class="field-input">
                            <option value="">Currently in CBED / No Exit</option>
                            <option>Transferred</option>
                            <option>Sold</option>
                            <option>Disposed</option>
                            <option>Dead</option>
                            <option>Culled</option>
                        </select>
                    </label>
                    <label class="text-sm font-semibold">Reason of Exit
                        <input x-model.trim="form.reason_of_exit" class="field-input">
                    </label>
                    <label class="text-sm font-semibold">Cooperative of Recipient
                        <select x-model="form.transfer_cooperative" @change="onTransferCooperativeChange()" class="field-input" :disabled="!['Transferred','Sold','Disposed'].includes(form.nature_of_exit)">
                            <option value="">Select cooperative</option>
                            <template x-for="coop in availableCooperatives" :key="coop.value">
                                <option :value="coop.value"
                                    x-text="coop.code ? `${coop.code} — ${coop.value}` : coop.value"></option>
                            </template>
                        </select>
                        <span class="mt-1 block text-xs font-normal text-slate-500">Select the cooperative first to filter its registered farmers.</span>
                    </label>
                    <label class="text-sm font-semibold">
                        Animal Sold / Transferred / Disposed To

                        <select
                            x-model="form.disposed_to"
                            @change="onTransferFarmerChange()"
                            class="field-input"
                            :disabled="!['Transferred','Sold','Disposed'].includes(form.nature_of_exit) || !form.transfer_cooperative"
                        >
                            <option value="">Select farmer / recipient</option>

                            <template x-for="farmer in farmersForTransfer" :key="farmer.id">
                                <option
                                    :value="String(farmer.id)"
                                    x-text="farmer.full_name || [farmer.last_name, farmer.first_name, farmer.middle_name].filter(Boolean).join(', ')"
                                ></option>
                            </template>
                        </select>

                        <span
                            x-show="form.transfer_cooperative && farmersForTransfer.length === 0"
                            class="mt-1 block text-xs font-normal text-amber-700"
                        >
                            No farmers found for this cooperative. Check the farmer API and cooperative assignment.
                        </span>
                    </label>
                    <label class="text-sm font-semibold">Place of Disposal / Transfer
                        <input x-model.trim="form.place_of_disposal" class="field-input" readonly :placeholder="form.disposed_to ? 'Recipient address is filled automatically' : 'Select a recipient first'">
                    </label>
                    <label class="text-sm font-semibold">Date of Disposal / Death
                        <input type="date" x-model="form.date_of_disposal_death" class="field-input">
                    </label>
                    <label class="text-sm font-semibold">Value of Disposed Animals
                        <input type="number" min="0" step="0.01" x-model="form.value_of_disposed_animals" class="field-input" placeholder="0.00" :readonly="['Transferred','Sold','Disposed'].includes(form.nature_of_exit)">
                        <span x-show="['Transferred','Sold','Disposed'].includes(form.nature_of_exit)" class="mt-1 block text-xs font-normal text-slate-500">Automatically matches Acquisition Cost for transfer / sale / disposal.</span>
                    </label>
                    <label class="text-sm font-semibold sm:col-span-2 lg:col-span-3">Remarks
                        <textarea x-model.trim="form.remarks" rows="3" class="field-input"></textarea>
                    </label>
                </div>

                <div class="mt-6 flex justify-end gap-2 border-t pt-4">
                    <button type="button" @click="showForm=false" class="dash-button">Cancel</button>
                    <button type="submit" :disabled="saving" class="dash-button pf-primary" x-text="saving?'Saving&hellip;':(formMode==='edit'?'Update Record':'Save Record')"></button>
                </div>
            </form>
        </div>
    </div>

    {{-- Bulk Add --}}
    <div x-cloak x-show="showBulk" x-transition.opacity class="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/60 p-3 sm:p-6" @keydown.escape.window="showBulk=false" @click.self="showBulk=false">
        <div id="inventory-bulk-dialog" class="dash-card inventory-modal-panel w-full max-w-6xl" role="dialog" aria-modal="true" aria-labelledby="inventory-bulk-title">
            <div class="inventory-modal-header flex items-center justify-between border-b p-5">
                <div><h3 id="inventory-bulk-title" class="text-lg font-extrabold">Bulk Add Carabaos</h3><p class="text-sm text-slate-500">Enter multiple records below.</p></div>
                <button type="button" @click="showBulk=false" aria-label="Close" class="cbed-close-button"><span aria-hidden="true">&times;</span></button>
            </div>
            <div class="p-5">
                <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
                    <span class="text-sm font-semibold"><span x-text="bulkRows.length"></span> animal(s)</span>
                    @if(auth()->user()->isAdmin())<button type="button" @click="addBulkRow()" class="dash-button"><i class="fa-solid fa-plus" aria-hidden="true"></i> Add Row</button>@endif
                </div>
                <div class="overflow-x-auto rounded-lg border">
                    <table data-table-pagination class="min-w-[1100px] w-full text-sm">
                        <thead class="text-left text-xs uppercase">
                            <tr><th class="p-2">Farmer / Recipient</th><th class="p-2">Bolus ID</th><th class="p-2">Registry Number</th><th class="p-2">Tag No.</th><th class="p-2">Sex</th><th class="p-2">Breed</th><th class="p-2">Sire ID</th><th class="p-2">Sire Name</th><th class="p-2">Dam ID</th><th class="p-2">Dam Name</th><th class="p-2">Association / Coop</th><th class="p-2">Municipality</th><th class="p-2">Province</th><th></th></tr>
                        </thead>
                        <tbody>
                            <template x-for="(row,index) in bulkRows" :key="row.key">
                                <tr class="border-t">
                                    <td class="p-2"><input x-model.trim="row.farmer_recipient" class="w-36 rounded border p-2"></td>
                                    <td class="p-2"><input x-model.trim="row.bolus_id" class="w-32 rounded border p-2"></td>
                                    <td class="p-2"><input x-model.trim="row.registry_number" class="w-32 rounded border p-2"></td>
                                    <td class="p-2"><input x-model.trim="row.tag_no" class="w-28 rounded border p-2"></td>
                                    <td class="p-2"><select x-model="row.sex" class="rounded border p-2"><option value="">—</option><option>Female</option><option>Male</option></select></td>
                                    <td class="p-2"><input x-model.trim="row.breed" class="w-28 rounded border p-2"></td>
                                    <td class="p-2"><input x-model.trim="row.sire_id" class="w-28 rounded border p-2"></td>
                                    <td class="p-2"><input x-model.trim="row.sire_name" class="w-32 rounded border p-2"></td>
                                    <td class="p-2"><input x-model.trim="row.dam_id" class="w-28 rounded border p-2"></td>
                                    <td class="p-2"><input x-model.trim="row.dam_name" class="w-32 rounded border p-2"></td>
                                    <td class="p-2"><input x-model.trim="row.association_coop_institution" class="w-40 rounded border p-2"></td>
                                    <td class="p-2"><input x-model.trim="row.municipality" class="w-32 rounded border p-2"></td>
                                    <td class="p-2"><input x-model.trim="row.province" class="w-32 rounded border p-2"></td>
                                    <td class="p-2"><button type="button" @click="bulkRows.splice(index,1)" class="p-2 text-rose-600"><i class="fa-solid fa-trash"></i></button></td>
                                </tr>
                            </template>
                        </tbody>
                    </table>
                </div>
                <div class="mt-5 flex justify-end gap-2 border-t pt-4">
                    <button type="button" @click="showBulk=false" class="dash-button">Cancel</button>
                    <button type="button" @click="saveBulk()" :disabled="saving" class="dash-button pf-primary" x-text="saving?'Saving&hellip;':'Save All Records'"></button>
                </div>
            </div>
        </div>
    </div>

    {{-- View details --}}
    <div x-cloak x-show="showView" x-transition.opacity class="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/60 p-3" @keydown.escape.window="showView=false" @click.self="showView=false">
        <div class="dash-card inventory-modal-panel w-full max-w-4xl" role="dialog" aria-modal="true" aria-labelledby="inventory-detail-title">
            <div class="inventory-modal-header flex items-center justify-between border-b p-5">
                <div><h3 id="inventory-detail-title" class="text-lg font-extrabold">Animal Record Details</h3>
                <p class="dash-muted" x-text="selectedAnimal?.animal_id || selectedAnimal?.registry_number || ''"></p></div>
                <button type="button" @click="showView=false" aria-label="Close" class="cbed-close-button"><span aria-hidden="true">&times;</span></button>
            </div>
            <dl class="pf-details p-5">
                <template x-for="field in fields" :key="field.key">
                    <div>
                        <dt x-text="field.label"></dt>
                        <dd x-text="detailValue(field, selectedAnimal)"></dd>
                    </div>
                </template>
            </dl>
            <div class="flex items-center justify-end gap-2 border-t p-4">
                <button type="button" @click="showView=false" class="dash-button">Close</button>
                @if(auth()->user()->isAdmin())<button type="button" @click="editAnimal(selectedAnimal)" class="dash-button pf-primary">Edit Record</button>@endif
            </div>
        </div>
    </div>

    {{-- Toast --}}
    <div x-cloak x-show="toast.show" x-transition class="fixed bottom-5 right-5 z-[70] max-w-sm rounded-xl px-4 py-3 text-sm font-semibold text-white shadow-xl" :class="toast.type==='error'?'bg-rose-700':'bg-slate-900'" x-text="toast.message"></div>
</div>


<script src="https://cdn.jsdelivr.net/npm/xlsx@0.18.5/dist/xlsx.full.min.js"></script>
<script>
function carabaoInventoryPage() {
    const apiUrl = '/admin/carabao-inventory-api';
    const inventoryOrder = new Intl.Collator('en', { numeric: true, sensitivity: 'base' });

    const fields = [
        {key:'farmer_recipient',label:'Farmer / Recipient'},
        {key:'bolus_id',label:'Bolus ID'},
        {key:'registry_number',label:'Registry Number'},
        {key:'tag_no',label:'Tag No.'},
        {key:'sex',label:'Sex'},
        {key:'birthday',label:'Birthday'},
        {key:'breed',label:'Breed'},
        {key:'classification',label:'Classification'},
        {key:'sire_id',label:'Sire ID'},
        {key:'sire_name',label:'Sire Name'},
        {key:'dam_id',label:'Dam ID'},
        {key:'dam_name',label:'Dam Name'},
        {key:'birthday_place',label:'Birthday Place'},
        {key:'breeder',label:'Breeder'},
        {key:'association_coop_institution',label:'Name of Association / Coop / Institution'},
        {key:'brgy',label:'Barangay'},
        {key:'municipality',label:'Municipality'},
        {key:'province',label:'Province'},
        {key:'district',label:'District'},
        {key:'region',label:'Region'},
        {key:'date_of_acquisition',label:'Date of Acquisition'},
        {key:'acquisition_cost',label:'Acquisition Cost'},
        {key:'nature_of_exit',label:'Nature of Exit'},
        {key:'reason_of_exit',label:'Reason of Exit'},
        {key:'type_of_entrustment',label:'Type of Entrustment'},
        {key:'ownership_status',label:'Ownership Status'},
        {key:'disposed_to',label:'Animal Sold / Transferred / Disposed To'},
        {key:'place_of_disposal',label:'Place of Disposal / Transferred'},
        {key:'date_of_disposal_death',label:'Date of Disposal / Death'},
        {key:'value_of_disposed_animals',label:'Value of Disposed Animals'},
        {key:'remarks',label:'Remarks'}
    ];

    const emptyRecord = () => Object.fromEntries(fields.map(f=>[f.key,'']));

    // Province spelling fixes. Keys are lower-case with spaces/punctuation removed.
    // Add more misspellings here if you find them: 'misspelling': 'Correct Name'.
    const PROVINCE_ALIASES = {
        'nuevaecija': 'Nueva Ecija',
        'nuevaecjia': 'Nueva Ecija',
        'nuevaecijaprovince': 'Nueva Ecija'
    };
    const normalizeProvince = value => {
        const text = String(value ?? '').replace(/\s+/g,' ').trim();
        if (!text) return '';
        return PROVINCE_ALIASES[text.toLowerCase().replace(/[^a-z]/g,'')] || text;
    };

    const defaultPageSize = @js(\App\Support\TablePagination::DEFAULT_SIZE);
    const pageSizes = @js(\App\Support\TablePagination::SIZES);
    const params = new URLSearchParams(window.location.search);
    const requestedPage = Number(params.get('page'));
    const requestedSize = Number(params.get('per_page'));

    return {
        fields,
        records: [],
        matingRecords: [],
        classificationSignalsLoaded: false,
        cooperatives: [],
        farmers: [],
        cooperativesById: {},
        farmersById: {},
        apiConnected: false,
        loadingRecords: true,
        recordsError: '',
        saving: false,
        search: '',
        exitFilter: 'all',
        sexFilter: 'all',
        classificationFilter: 'all',
        provinceFilter: 'all',
        municipalityFilter: 'all',
        barangayFilter: 'all',
        cooperativeFilter: 'all',
        breedFilter: 'all',
        statusFilter: 'all',
        birthYearFilter: 'all',
        sortKey: '',
        sortDirection: 'asc',
        page: Number.isSafeInteger(requestedPage) && requestedPage > 0 ? requestedPage : 1,
        perPage: pageSizes.includes(requestedSize) ? requestedSize : defaultPageSize,
        showForm: false,
        showBulk: false,
        showView: false,
        formMode: 'add',
        originalEditForm: {},
        form: emptyRecord(),
        selectedAnimal: null,
        bulkRows: [],
        nextKey: 1,
        toast: {show:false,message:'',type:'success'},

        init() {
            this.$watch('page', () => this.syncPaginationUrl());
            this.$watch('perPage', () => this.syncPaginationUrl());
            return this.loadInventory();
        },

        syncPaginationUrl() {
            const url = new URL(window.location.href);
            url.searchParams.delete('page');
            url.searchParams.delete('per_page');
            if (this.perPage !== defaultPageSize) url.searchParams.set('per_page', this.perPage);
            if (this.page > 1) url.searchParams.set('page', this.page);
            if (url.href !== window.location.href) window.history.replaceState(window.history.state, '', url);
        },

        async loadInventory() {
            await Promise.all([this.loadRecords(true), this.loadTransferLookups()]);
            if (!this.apiConnected) return;
            try {
                await this.loadMatingRecords();
                this.classificationSignalsLoaded=true;
                this.applyInferredClassifications();
            } catch (e) {
                console.error('Could not infer blank animal classifications:', e);
                this.notify(`Could not infer blank classifications: ${e.message}`, 'error');
            }
        },

        get filteredRecords() {
            const q = this.normalizeLookup(this.search);
            const rows = this.records.filter(animal => {
                const matches = (filter, value) => filter === 'all' || filter === value;
                const exit = String(animal.nature_of_exit ?? '').trim();
                const sex = this.normalizeLookup(animal.sex);
                const sexGroup = ['f', 'female'].includes(sex) ? 'Female' : ['m', 'male'].includes(sex) ? 'Male' : 'other';
                const birthDate = animal.birth_date || animal.birthday || '';
                if (!matches(this.exitFilter, exit || 'none')
                    || !matches(this.sexFilter, sexGroup)
                    || !matches(this.classificationFilter, this.classificationKey(animal))
                    || !matches(this.provinceFilter, normalizeProvince(animal.province))
                    || !matches(this.municipalityFilter, this.locationValue(animal, 'municipality'))
                    || !matches(this.barangayFilter, this.locationValue(animal, 'barangay'))
                    || !matches(this.breedFilter, String(animal.breed ?? '').trim())
                    || !matches(this.statusFilter, this.statusLabel(animal))
                    || (this.cooperativeFilter !== 'all' && this.cooperativeFilter !== this.inventoryCooperativeKey(animal))
                    || (this.birthYearFilter !== 'all' && (!String(animal.dam_id ?? '').trim() || String(birthDate).slice(0, 4) !== String(this.birthYearFilter)))) {
                    return false;
                }
                if (!q) return true;

                return [...this.animalIdentifiers(animal), this.farmerNameForAnimal(animal), this.cooperativeNameForAnimal(animal),
                    this.cooperativesById[animal.cooperative_id]?.cooperative_code,
                    ...this.fields.map(field => field.key === 'birthday' ? birthDate : animal[field.key])
                ].some(value => this.normalizeLookup(value).includes(q));
            });

            if (!this.sortKey) return rows;
            return rows.map(animal => ({ animal, value: this.sortValue(animal) }))
                .sort((a, b) => {
                    const aBlank = a.value == null || a.value === '';
                    const bBlank = b.value == null || b.value === '';
                    if (aBlank !== bBlank) return Number(aBlank) - Number(bBlank);
                    const order = this.sortKey === 'acquisition_cost' && !aBlank
                        ? Number(a.value) - Number(b.value)
                        : inventoryOrder.compare(String(a.value ?? ''), String(b.value ?? ''));
                    const descending = (this.sortDirection === 'desc') !== (this.sortKey === 'age');
                    return descending ? -order : order;
                }).map(row => row.animal);
        },

        sortValue(animal) {
            switch (this.sortKey) {
                case 'farmer': return this.farmerNameForAnimal(animal);
                case 'cooperative': return animal.association_coop_institution || this.cooperativeNameForAnimal(animal);
                case 'birthday':
                case 'age': return animal.birth_date || animal.birthday;
                case 'tag_number': return animal.tag_number || animal.tag_no;
                case 'classification': return this.hasNoClassification(animal) ? '' : animal.classification;
                case 'birth_place': return animal.birth_place || animal.birthday_place;
                case 'barangay': return this.locationValue(animal, 'barangay');
                case 'region': return this.formatRegion(animal.region);
                case 'acquisition_date': return animal.acquisition_date || animal.date_of_acquisition;
                case 'status': return this.statusLabel(animal);
                default: return animal[this.sortKey];
            }
        },

        sortBy(key) {
            this.sortDirection = this.sortKey === key && this.sortDirection === 'asc' ? 'desc' : 'asc';
            this.sortKey = key;
            this.page = 1;
        },

        get birthYearSummary() {
            const byYear=new Map();
            this.records.forEach(a=>{
                if(!String(a.dam_id??'').trim()) return;
                const date=a.birth_date||a.birthday||'';
                const year=String(date).slice(0,4);
                if(!/^\d{4}$/.test(year)) return;
                if(!byYear.has(year)) byYear.set(year,new Set());
                byYear.get(year).add(String(a.registry_number||a.animal_id||a.id));
            });
            return [...byYear.entries()].map(([year,ids])=>({year:Number(year),count:ids.size})).sort((a,b)=>b.year-a.year);
        },

        get birthYears() { return this.birthYearSummary.map(item=>item.year); },
        get selectedBirthCount() {
            if(this.birthYearFilter==='all') return this.birthYearSummary.reduce((sum,item)=>sum+item.count,0);
            return this.birthYearSummary.find(item=>String(item.year)===String(this.birthYearFilter))?.count||0;
        },

        get summaryCounts() {
            const live=this.records.filter(a=>this.isLiveAnimal(a));
            const out=this.records.filter(a=>!this.isLiveAnimal(a));
            const code=a=>String(a.classification??'').toLowerCase().replace(/[\s_-]+/g,'');
            const heifer=new Set(['heifer']);
            const pregnant=new Set(['heiferpregnant','cowlactatingpregnant','cowdrypregnant']);
            const lactating=new Set(['cowlactating','cowlactatingpregnant']);
            return {
                total:live.length,
                out:out.length,
                dead:out.filter(a=>this.statusLabel(a)==='Dead').length,
                culled:out.filter(a=>this.statusLabel(a)==='Culled').length,
                transfer:out.filter(a=>this.statusLabel(a)==='Transfer').length,
                breedable:live.filter(a=>{
                    const c=code(a);
                    return heifer.has(c)||c==='cowdry'||(c==='cowlactating'&&Number(a.days_in_milk)>=25&&Number(a.days_in_milk)<=45);
                }).length,
                pregnant:live.filter(a=>pregnant.has(code(a))).length,
                lactating:live.filter(a=>lactating.has(code(a))).length
            };
        },

        get provincialSummary() {
            const groups=new Map();
            const active=this.records.filter(a=>this.isLiveAnimal(a));
            active.forEach(animal=>{
                const province=normalizeProvince(animal.province)||'Unknown Province';
                if(!groups.has(province))groups.set(province,{province,live:0,breedable:0,pregnant:0,lactating:0});
                const item=groups.get(province);item.live++;
                const c=String(animal.classification??'').toLowerCase().replace(/[\s_-]+/g,'');
                if(c==='heifer'||c==='cowdry'||(c==='cowlactating'&&Number(animal.days_in_milk)>=25&&Number(animal.days_in_milk)<=45))item.breedable++;
                if(['heiferpregnant','cowlactatingpregnant','cowdrypregnant'].includes(c))item.pregnant++;
                if(['cowlactating','cowlactatingpregnant'].includes(c))item.lactating++;
            });
            return [...groups.values()].sort((a,b)=>a.province.localeCompare(b.province));
        },

        get ageSexSummary() {
            const counts={femaleCalf:0,yearlingHeifer:0,heifer:0,heiferPregnant:0,cowDry:0,cowDryPregnant:0,cowLactating:0,cowLactatingPregnant:0,maleCalf:0,yearlingBull:0,juniorBull:0,seniorBull:0};
            const keys={
                femalecalf:'femaleCalf',yearlingheifer:'yearlingHeifer',heifer:'heifer',heiferpregnant:'heiferPregnant',
                cowdry:'cowDry',cowdrypregnant:'cowDryPregnant',cowlactating:'cowLactating',
                cowlactatingpregnant:'cowLactatingPregnant',malecalf:'maleCalf',yearlingbull:'yearlingBull',
                juniorbull:'juniorBull',seniorbull:'seniorBull'
            };
            this.records.forEach(a=>{
                if(!this.isLiveAnimal(a)) return;
                const classification=String(a.classification??'').trim()
                    ||(this.classificationSignalsLoaded?this.inferredClassification(a):'');
                const key=keys[String(classification).toLowerCase().replace(/[\s_-]+/g,'')];
                if(key) counts[key]++;
            });
            return [
                {key:'femaleCalf',label:'Female Calf',count:counts.femaleCalf},
                {key:'yearlingHeifer',label:'Yearling Heifer',count:counts.yearlingHeifer},
                {key:'heifer',label:'Heifer',count:counts.heifer},
                {key:'heiferPregnant',label:'Heifer Pregnant',count:counts.heiferPregnant},
                {key:'cowDry',label:'Cow Dry',count:counts.cowDry},
                {key:'cowDryPregnant',label:'Cow Dry Pregnant',count:counts.cowDryPregnant},
                {key:'cowLactating',label:'Cow Lactating',count:counts.cowLactating},
                {key:'cowLactatingPregnant',label:'Cow Lactating Pregnant',count:counts.cowLactatingPregnant},
                {key:'maleCalf',label:'Male Calf',count:counts.maleCalf},
                {key:'yearlingBull',label:'Yearling Bull',count:counts.yearlingBull},
                {key:'juniorBull',label:'Junior Bull',count:counts.juniorBull},
                {key:'seniorBull',label:'Senior Bull',count:counts.seniorBull}
            ];
        },

        isLiveAnimal(animal) {
            return this.statusLabel(animal).toLowerCase()==='live';
        },

        hasNoClassification(animal) {
            return [animal.status,animal.nature_of_exit].some(value=>{
                const normalized=String(value??'').trim().toLowerCase();
                return normalized==='dead'||normalized.startsWith('cull')||normalized.startsWith('transf');
            });
        },

        statusLabel(animal) {
            const status=String(animal.status??'').trim();
            const exit=String(animal.nature_of_exit??'').trim();
            if(status.toLowerCase()==='dead'||exit.toLowerCase()==='dead') return 'Dead';
            const value=(exit||status).toLowerCase();
            if(value.startsWith('cull')) return 'Culled';
            if(value.startsWith('transf')) return 'Transfer';
            return exit||status||'Live';
        },

        animalIdentifiers(animal) {
            return new Set([
                animal.id,animal.animal_id,animal.registry_number,animal.bolus_id,animal.tag_no,animal.tag_number
            ].map(value=>String(value??'').trim().toLowerCase()).filter(Boolean));
        },

        animalAge(animal) {
            const birthday=animal.birth_date||animal.birthday;
            if(!birthday) return null;
            const dob=new Date(`${String(birthday).slice(0,10)}T00:00:00`);
            const today=new Date();
            if(Number.isNaN(dob.getTime())||dob>today) return null;
            let age=today.getFullYear()-dob.getFullYear();
            const month=today.getMonth()-dob.getMonth();
            if(month<0||(month===0&&today.getDate()<dob.getDate())) age--;
            return age;
        },

        hasCalf(animal, identifiers=this.animalIdentifiers(animal)) {
            return this.records.some(calf=>identifiers.has(String(calf.dam_id??'').trim().toLowerCase()));
        },

        hasMilkProduction(animal) {
            return Number(animal.days_in_milk)>0 || Number(animal.has_milk_production)===1;
        },

        hasPositivePregnancyCheck(animal, identifiers=this.animalIdentifiers(animal)) {
            const checks=this.matingRecords.filter(record=>
                (animal.id!=null&&record.carabao_id!=null&&String(record.carabao_id)===String(animal.id))
                || identifiers.has(String(record.animal_id??'').trim().toLowerCase())
            ).map(record=>{
                const result=String(record.pd_result??record.pregnancy_result??'').trim().toLowerCase();
                const status=['+','p','positive','pregnant','yes'].includes(result)?'positive'
                    :['-','n','negative','not pregnant','non-pregnant','no'].includes(result)?'negative':'';
                return {
                    status,
                    date:String(record.pd_date||record.pregnancy_check_date||record.breeding_date||record.mating_date||'').slice(0,10)
                };
            }).filter(record=>record.status);
            checks.sort((a,b)=>b.date.localeCompare(a.date));
            return checks[0]?.status==='positive';
        },

        inferredClassification(animal) {
            const age=this.animalAge(animal);
            if(age===null) return '';
            const sex=String(animal.sex??'').trim().toLowerCase();
            if(['m','male'].includes(sex)){
                if(age<1) return 'Male Calf';
                if(age<2) return 'Yearling Bull';
                return 'Senior Bull';
            }
            if(!['f','female'].includes(sex)) return '';

            const identifiers=this.animalIdentifiers(animal);
            const hasCalf=this.hasCalf(animal,identifiers);
            const lactating=this.hasMilkProduction(animal);
            const pregnant=this.hasPositivePregnancyCheck(animal,identifiers);
            if(lactating) return pregnant?'Cow Lactating Pregnant':'Cow Lactating';
            if(hasCalf) return pregnant?'Cow Dry Pregnant':'Cow Dry';
            if(pregnant) return 'Heifer Pregnant';
            if(age<1) return 'Female Calf';
            if(age<2) return 'Yearling Heifer';
            return 'Heifer';
        },

        async loadMatingRecords() {
            const response=await fetch('/admin/breeding-api/records',{headers:{Accept:'application/json'}});
            if(!response.ok) throw new Error(await this.errorMessage(response));
            const payload=await response.json();
            const rows=Array.isArray(payload)?payload:(payload?.data??payload?.records??[]);
            if(!Array.isArray(rows)) throw new Error('The mating API did not return a record list.');
            this.matingRecords=rows;
        },

        applyInferredClassifications() {
            for (const animal of this.records) {
                if (this.isLiveAnimal(animal) && !String(animal.classification ?? '').trim()) {
                    animal.classification = this.inferredClassification(animal);
                }
            }
        },

        get provinces() {
            return [...new Set(this.records.map(a=>normalizeProvince(a.province)).filter(Boolean))].sort();
        },

        filterValues(field) {
            return [...new Set(this.records.map(animal => String(animal[field] ?? '').trim()).filter(Boolean))]
                .sort(inventoryOrder.compare);
        },

        get statusOptions() {
            return [...new Set(this.records.map(animal => this.statusLabel(animal)))].sort(inventoryOrder.compare);
        },

        locationValue(animal, field) {
            return String((field === 'barangay' ? animal.barangay || animal.brgy : animal[field]) ?? '').trim();
        },

        locationValues(field) {
            const values = this.records
                .filter(animal => this.provinceFilter === 'all' || normalizeProvince(animal.province) === this.provinceFilter)
                .filter(animal => field !== 'barangay' || this.municipalityFilter === 'all' || this.locationValue(animal, 'municipality') === this.municipalityFilter)
                .map(animal => this.locationValue(animal, field)).filter(Boolean);
            return [...new Set(values)].sort(inventoryOrder.compare);
        },

        locationChanged(field) {
            if (field === 'provinceFilter') this.municipalityFilter = 'all';
            if (field === 'provinceFilter' || field === 'municipalityFilter') this.barangayFilter = 'all';
            this.page = 1;
        },

        inventoryCooperativeKey(animal) {
            if (animal.cooperative_id) return 'id:' + animal.cooperative_id;
            const name = this.normalizeLookup(this.cooperativeNameForAnimal(animal));
            return name ? 'name:' + name : '';
        },

        get inventoryCooperatives() {
            const options = new Map();
            for (const animal of this.records) {
                const key = this.inventoryCooperativeKey(animal);
                if (!key || options.has(key)) continue;
                const name = this.cooperativeNameForAnimal(animal) || String(animal.cooperative_id);
                const code = this.cooperativesById[animal.cooperative_id]?.cooperative_code;
                options.set(key, { key, label: code ? name + ' (' + code + ')' : name });
            }
            return [...options.values()].sort((a, b) => inventoryOrder.compare(a.label, b.label));
        },

        classificationKey(animal) {
            return this.hasNoClassification(animal) ? '' : String(animal.classification ?? '').trim().toLowerCase().replace(/[\s_-]+/g,'');
        },

        get classifications() {
            const options=new Map();
            for (const animal of this.records) {
                const key=this.classificationKey(animal);
                if (key && !options.has(key)) options.set(key,{key,label:animal.classification.trim()});
            }
            return [...options.values()].sort((a,b)=>a.label.localeCompare(b.label));
        },

        // Cooperative dropdown uses the real cooperative name and keeps its ID
        // available so farmer records linked by cooperative_id can also match.
        get availableCooperatives() {
            return this.cooperatives
                .map(c => ({
                    id: c?.id ?? c?.db_id ?? c?.cooperative_id ?? null,
                    value: String(c?.cooperative_name ?? c?.name ?? c?.coop_name ?? '').trim(),
                    code: String(c?.cooperative_code ?? '').trim(),
                    cda: String(c?.cda_registration_no ?? '').trim()
                }))
                .filter(c => c.value !== '')
                .filter((c, index, list) =>
                    list.findIndex(x => x.value.toLowerCase() === c.value.toLowerCase()) === index
                )
                .sort((a, b) => a.value.localeCompare(b.value));
        },

        get farmersForTransfer() {
            const selectedName = this.normalizeLookup(this.form.transfer_cooperative);
            if (!selectedName) return [];

            const selectedCoop = this.availableCooperatives.find(
                c => this.normalizeLookup(c.value) === selectedName
            );
            const selectedId = selectedCoop?.id == null ? '' : String(selectedCoop.id).trim();

            return this.farmers.map((f, index) => {
                const name = this.farmerName(f);
                const farmerCoopName = this.normalizeLookup(this.farmerCooperative(f));
                const farmerCoopId = this.farmerCooperativeId(f);

                // Support both common database designs: farmer cooperative name
                // or a numeric cooperative_id foreign key. Name matching remains
                // available for existing records and requires no migration.
                const matchesByName = farmerCoopName !== '' && farmerCoopName === selectedName;
                const matchesById = selectedId !== '' && farmerCoopId !== '' && farmerCoopId === selectedId;

                if (!name || (!matchesByName && !matchesById)) return null;
                return { ...f, _key: f.id ?? f.farmer_id ?? `${name}-${index}`, _name: name };
            }).filter(Boolean).sort((a, b) => a._name.localeCompare(b._name));
        },

        get totalPages() {
            return Math.max(1,Math.ceil(this.filteredRecords.length/this.perPage));
        },

        get paginatedRecords() {
            const rows = this.filteredRecords;
            const lastPage = Math.max(1, Math.ceil(rows.length / this.perPage));
            if (this.apiConnected && !this.loadingRecords && this.page > lastPage) this.page = lastPage;
            return rows.slice((this.page - 1) * this.perPage, this.page * this.perPage);
        },

        countExit(value) {
            return this.records.filter(a=>a.nature_of_exit===value).length;
        },

        ageText(animal) {
            const value=animal.birth_date||animal.birthday;
            if(!value) return '—';
            const birth=new Date(`${String(value).slice(0,10)}T00:00:00`);
            const today=new Date();
            if(Number.isNaN(birth.getTime())||birth>today) return '—';
            let months=(today.getFullYear()-birth.getFullYear())*12+today.getMonth()-birth.getMonth();
            if(today.getDate()<birth.getDate()) months--;
            const years=Math.floor(months/12), remainingMonths=months%12;
            return years>0?`${years} yr${years===1?'':'s'} ${remainingMonths} mo`:`${remainingMonths} mo`;
        },

        formatBirthday(animal) {
            return this.formatDateValue(animal.birth_date||animal.birthday);
        },

        formatDateValue(value) {
            if(!value) return '—';
            const match=String(value).trim().match(/^(\d{4})-(\d{1,2})-(\d{1,2})/);
            const parsed=match ? new Date(Number(match[1]),Number(match[2])-1,Number(match[3])) : new Date(value);
            if(Number.isNaN(parsed.getTime())) return '—';
            const month=parsed.toLocaleString('en-US',{month:'short'});
            const year=String(parsed.getFullYear()).slice(-2);
            return `${parsed.getDate()}-${month}-${year}`;
        },

        detailValue(field, animal) {
            if(!animal) return '—';
            if(field.key==='farmer_recipient') return this.farmerNameForAnimal(animal) || '—';
            if(field.key==='tag_no') return animal.tag_number || animal.tag_no || '—';
            if(field.key==='association_coop_institution') return animal.association_coop_institution || this.cooperativeNameForAnimal(animal) || '—';
            if(field.key==='region') return this.formatRegion(animal.region);
            const dateValues={birthday:animal.birth_date||animal.birthday,date_of_acquisition:animal.acquisition_date||animal.date_of_acquisition,date_of_disposal_death:animal.death_date||animal.date_of_disposal_death};
            if(Object.prototype.hasOwnProperty.call(dateValues,field.key)) return this.formatDateValue(dateValues[field.key]);
            return animal[field.key]||'—';
        },

        formatRegion(value) {
            const region=String(value??'').trim();
            if(!region||/^region[\s-]*(iii|3)$/i.test(region)||/^iii$/i.test(region)||region==='3') return 'III';
            return region;
        },

        notify(message,type='success') {
            this.toast={show:true,message,type};
            setTimeout(()=>this.toast.show=false,3500);
        },

        formatCount(value) {
            return Number(value ?? 0).toLocaleString();
        },

        async loadRecords(announce = false) {
            this.loadingRecords = true;
            this.recordsError = '';
            try {
                const response=await fetch(apiUrl,{headers:{'Accept':'application/json'}});
                if (!response.ok) throw new Error(await this.errorMessage(response));
                const payload=await response.json();
                const rows=Array.isArray(payload)?payload:(payload?.data??payload?.records);
                if (!Array.isArray(rows)) throw new Error('The inventory API did not return a record list.');
                this.records=rows.map(r=>({...emptyRecord(),...r,
                    type_of_entrustment:r.type_of_entrustment||r.entrustment||'',
                    reason_of_exit:r.reason_of_exit||r.exit_reason||'',
                    province:normalizeProvince(r.province)}));
                if (this.classificationSignalsLoaded) this.applyInferredClassifications();
                this.apiConnected=true;
                this.page = announce ? Math.min(this.page, this.totalPages) : 1;
                this.syncPaginationUrl();
                if (announce) this.$dispatch('cbed-data-status');
            } catch (e) {
                this.apiConnected=false;
                this.records=[];
                this.recordsError = e.message || 'Unable to load inventory records.';
                console.error('Carabao inventory API load failed:',e);
                if (announce) {
                    this.$dispatch('cbed-data-status', {
                        title: 'Inventory records unavailable',
                        description: 'Reload the page to try again.',
                        type: 'error'
                    });
                } else {
                    this.notify('Unable to reload inventory records.','error');
                }
            } finally {
                this.loadingRecords = false;
            }
        },

        async saveClassification(animal, value) {
            if(this.hasNoClassification(animal)) return;
            const previous=animal.classification||'';
            animal.classification=value.trim();
            try {
                const response=await fetch(`${apiUrl}/${encodeURIComponent(animal.id)}/classification`,{
                    method:'PATCH',headers:this.requestHeaders(),body:JSON.stringify({classification:animal.classification})
                });
                if(!response.ok) throw new Error(await this.errorMessage(response));
                this.notify('Classification updated.');
            } catch(e) {
                animal.classification=previous;
                this.notify(e.message||'Unable to update classification.','error');
            }
        },

        async loadTransferLookups() {
            const readList = async (url) => {
                const response = await fetch(url, { headers: { Accept: 'application/json' } });
                if (!response.ok) {
                    const detail = await response.text().catch(() => '');
                    throw new Error(`${url} returned HTTP ${response.status}${detail ? ': ' + detail.slice(0, 180) : ''}`);
                }
                const payload = await response.json();
                // Supports a plain JSON array, Laravel {data: [...]}, and common named wrappers.
                const list = Array.isArray(payload)
                    ? payload
                    : (payload?.data ?? payload?.records ?? payload?.farmers ?? payload?.cooperatives ?? []);
                if (!Array.isArray(list)) throw new Error(`${url} did not return a list of records.`);
                return list;
            };

            try {
                const [coops, farmers] = await Promise.all([
                    readList('/admin/cooperatives/data'),
                    readList('/admin/farmers/data')
                ]);
                this.cooperatives = coops;
                this.farmers = farmers;
                this.cooperativesById = Object.fromEntries(coops.map(coop => [String(coop.id ?? coop.db_id ?? coop.cooperative_id), coop]));
                this.farmersById = Object.fromEntries(farmers.map(farmer => [String(farmer.id ?? farmer.farmer_id), farmer]));
                console.info(`Transfer lookups loaded: ${coops.length} cooperatives, ${farmers.length} farmers.`);
            } catch (e) {
                this.cooperatives = [];
                this.farmers = [];
                this.cooperativesById = {};
                this.farmersById = {};
                console.error('Could not load transfer cooperative/farmer lists:', e);
                this.notify('Could not load cooperatives or farmers. Check /admin/cooperatives/data and /admin/farmers/data in the browser.','error');
            }
        },

        normalizeLookup(value) {
            return String(value ?? '').trim().toLocaleLowerCase().replace(/\s+/g, ' ');
        },

        cooperativeName(c) {
            if (typeof c === 'string') return c.trim();
            return String(c?.cooperative_name ?? c?.name ?? c?.coop_name ?? c?.association_name ?? '').trim();
        },

        farmerName(f) {
            if (typeof f === 'string') return f.trim();
            const direct = String(f?.full_name ?? f?.farmer_name ?? f?.name ?? f?.recipient_name ?? '').trim();
            if (direct) return direct;
            const first = String(f?.first_name ?? f?.firstname ?? '').trim();
            const middle = String(f?.middle_name ?? f?.middlename ?? '').trim();
            const last = String(f?.last_name ?? f?.lastname ?? '').trim();
            return [last, first, middle].filter(Boolean).join(', ');
        },

        farmerRecipientName(value) {
            const raw = String(value ?? '').trim();
            if (!raw) return '';
            const farmer = this.farmers.find(f => {
                const ids = [f?.id, f?.farmer_id, f?.farmer_code, f?.code]
                    .filter(v => v !== null && v !== undefined && String(v).trim() !== '')
                    .map(v => String(v).trim());
                return ids.includes(raw) || this.normalizeLookup(this.farmerName(f)) === this.normalizeLookup(raw);
            });
            return farmer ? this.farmerName(farmer) : raw;
        },

        cooperativeNameForAnimal(animal) {
            const id=String(animal?.cooperative_id??'').trim();
            const coop=this.cooperativesById[id];
            return coop ? this.cooperativeName(coop) : String(animal?.cooperative_name || animal?.association_coop_institution || '').trim();
        },

        farmerNameForAnimal(animal) {
            const id=String(animal?.farmer_id??'').trim();
            const farmer=this.farmersById[id];
            return farmer?this.farmerName(farmer):this.farmerRecipientName(animal?.farmer_recipient);
        },

        farmerCooperative(f) {
            const value = f?.cooperative_name
                ?? f?.cooperative?.cooperative_name
                ?? f?.cooperative?.name
                ?? (typeof f?.cooperative === 'string' ? f.cooperative : null)
                ?? f?.coop_name
                ?? f?.association_name
                ?? f?.association_coop_institution
                ?? f?.cooperativeName
                ?? '';
            return String(value).trim();
        },

        farmerCooperativeId(f) {
            const value = f?.cooperative_id
                ?? f?.coop_id
                ?? f?.cooperative?.id
                ?? f?.cooperative?.cooperative_id
                ?? (typeof f?.cooperative === 'number' ? f.cooperative : '')
                ?? '';
            return value === null || value === undefined ? '' : String(value).trim();
        },

        farmerAddress(f) {
            return [f?.brgy ?? f?.barangay ?? f?.barangay_name, f?.municipality ?? f?.city ?? f?.town, f?.province, f?.region]
                .map(v=>String(v??'').trim()).filter(Boolean).join(', ');
        },

        onNatureOfExitChange() {
            if (['Transferred','Sold','Disposed'].includes(this.form.nature_of_exit)) {
                this.form.value_of_disposed_animals = this.form.acquisition_cost ?? '';
            } else {
                this.form.transfer_cooperative = '';
                this.form.disposed_to = '';
                this.form.place_of_disposal = '';
                if (['Dead','Culled',''].includes(this.form.nature_of_exit)) this.form.value_of_disposed_animals = '';
            }
        },

        onTransferCooperativeChange() {
            this.form.disposed_to = '';
            this.form.place_of_disposal = '';
        },

        onTransferFarmerChange() {
            const selectedId = String(this.form.disposed_to || '');

            const farmer = this.farmersForTransfer.find(
                f => String(f.id) === selectedId
            );

            if (!farmer) {
                this.form.place_of_disposal = '';
                return;
            }

            const addressParts = [
                farmer.barangay,
                farmer.municipality,
                farmer.province
            ].filter(Boolean);

            this.form.place_of_disposal = addressParts.join(', ');
        },

        clearFilters() {
            this.search = '';
            for (const key of ['exitFilter', 'sexFilter', 'classificationFilter', 'provinceFilter', 'municipalityFilter',
                'barangayFilter', 'cooperativeFilter', 'breedFilter', 'statusFilter', 'birthYearFilter']) {
                this[key] = 'all';
            }
            this.page = 1;
        },

        runRowAction(action, animal) {
            if (action === 'view') this.viewAnimal(animal);
            if (action === 'edit') this.editAnimal(animal);
            if (action === 'delete') this.deleteAnimal(animal);
        },

        openAdd() {
            this.formMode='add';this.form={...emptyRecord(),transfer_cooperative:''};this.showForm=true;
        },

        editAnimal(animal) {
            if (!animal) return;
            const recipient = animal.disposed_to ? this.farmers.find(f =>
                String(f.id) === String(animal.disposed_to)
                || this.normalizeLookup(this.farmerName(f)) === this.normalizeLookup(animal.disposed_to)
            ) : null;
            let recipientCooperative = '';
            if (recipient) {
                const farmerCoopName = this.farmerCooperative(recipient);
                const farmerCoopId = this.farmerCooperativeId(recipient);
                const matchedCoop = this.availableCooperatives.find(c =>
                    (farmerCoopName && this.normalizeLookup(c.value) === this.normalizeLookup(farmerCoopName)) ||
                    (farmerCoopId && c.id != null && String(c.id) === farmerCoopId)
                );
                recipientCooperative = matchedCoop?.value || farmerCoopName;
            }
            this.formMode='edit';
            this.form={
                ...emptyRecord(), ...animal,
                farmer_recipient: String(animal.farmer_id ?? ''),
                sex: { f: 'Female', female: 'Female', m: 'Male', male: 'Male' }[String(animal.sex ?? '').trim().toLowerCase()] || animal.sex || '',
                tag_no: animal.tag_number ?? animal.tag_no ?? '',
                birthday: animal.birth_date ?? animal.birthday ?? '',
                birthday_place: animal.birth_place ?? animal.birthday_place ?? '',
                brgy: animal.barangay ?? animal.brgy ?? '',
                date_of_acquisition: animal.acquisition_date ?? animal.date_of_acquisition ?? '',
                date_of_disposal_death: animal.death_date ?? animal.date_of_disposal_death ?? '',
                disposed_to: recipient ? String(recipient.id) : (animal.disposed_to ?? ''),
                transfer_cooperative: animal.transfer_cooperative || recipientCooperative,
            };
            this.showView=false;
            this.showForm=true;
            if (recipient && !this.form.place_of_disposal) this.form.place_of_disposal=this.farmerAddress(recipient);
            this.originalEditForm={...this.form};
        },

        viewAnimal(animal) {
            this.selectedAnimal={...animal};this.showView=true;
        },

        requestHeaders() {
            const csrf=document.querySelector('meta[name="csrf-token"]')?.content;
            return {'Accept':'application/json','Content-Type':'application/json',...(csrf?{'X-CSRF-TOKEN':csrf}:{})};
        },

        async errorMessage(response) {
            const raw=await response.text();
            try {
                const data=JSON.parse(raw);
                const validation=data.errors
                    ? Object.entries(data.errors).map(([field,messages]) =>
                        `${field}: ${Array.isArray(messages)?messages.join(', '):messages}`
                      ).join(' | ')
                    : '';
                return [data.message,validation].filter(Boolean).join(' — ')
                    || `Request failed (${response.status}).`;
            } catch(e) {
                return raw || `Request failed (${response.status}).`;
            }
        },

        async saveAnimal() {
            this.saving=true;
            try {
                if (!this.apiConnected) throw new Error('Inventory API is not connected. Refresh the page and check Laravel routes.');
                const data={...this.form};
                const editing=this.formMode==='edit';
                const changed=key => !editing || String(data[key] ?? '') !== String(this.originalEditForm[key] ?? '');
                if (['Transferred','Sold','Disposed'].includes(data.nature_of_exit)
                    && ['nature_of_exit','transfer_cooperative','disposed_to'].some(changed)) {
                    data.value_of_disposed_animals = data.acquisition_cost ?? '';
                    if (!data.disposed_to) throw new Error('Select the cooperative and recipient farmer for a transfer, sale, or disposal.');
                    if (!data.place_of_disposal) throw new Error('The selected recipient has no address available. Check the farmer address fields.');
                }
                if (['Transferred','Sold','Disposed'].includes(data.nature_of_exit) && changed('acquisition_cost')) {
                    data.value_of_disposed_animals=data.acquisition_cost ?? '';
                }
                if (changed('province')) data.province=normalizeProvince(data.province);
                const payload=editing
                    ? Object.fromEntries(fields.filter(({key})=>key!=='classification' && changed(key)).map(({key})=>[key,data[key]]))
                    : Object.fromEntries(Object.entries(data).filter(([key])=>key!=='transfer_cooperative'));
                const url=editing?`${apiUrl}/${encodeURIComponent(data.id)}`:apiUrl;
                const response=await fetch(url,{
                    method:editing?'PUT':'POST',
                    headers:this.requestHeaders(),
                    body:JSON.stringify(payload)
                });
                if(!response.ok) throw new Error(await this.errorMessage(response));
                await this.loadRecords();
                if (!this.apiConnected) throw new Error('Record saved, but the inventory list could not be reloaded.');
                this.showForm=false;
                this.notify(editing?'Animal record updated.':'Animal record added.');
            } catch(e) {
                this.notify(e.message||'Unable to save record.','error');
            } finally {
                this.saving=false;
            }
        },

        openBulk() {
            this.bulkRows=[this.newBulkRow(),this.newBulkRow()];
            this.showBulk=true;
        },

        newBulkRow() {
            return {...emptyRecord(),key:this.nextKey++};
        },

        addBulkRow() {
            this.bulkRows.push(this.newBulkRow());
        },

        async saveBulk() {
            const rows=this.bulkRows
                .filter(r=>Object.keys(r).some(k=>k!=='key'&&String(r[k]??'').trim()!==''))
                .map(r=>{const x={...r};delete x.key;x.province=normalizeProvince(x.province);return x;});

            if (!rows.length) return this.notify('Enter at least one animal record.','error');
            if (!this.apiConnected) return this.notify('Inventory API is not connected. Refresh the page and check Laravel routes.','error');

            const seenBolus=new Set();
            const seenRegistry=new Set();
            const existingBolus=new Set(this.records.map(r=>String(r.bolus_id||'').trim().toLowerCase()).filter(Boolean));
            const existingRegistry=new Set(this.records.map(r=>String(r.registry_number||'').trim().toLowerCase()).filter(Boolean));
            const unique=[];
            let skipped=0;

            for(const row of rows) {
                const bolus=String(row.bolus_id||'').trim().toLowerCase();
                const registry=String(row.registry_number||'').trim().toLowerCase();
                if ((bolus&&(existingBolus.has(bolus)||seenBolus.has(bolus))) ||
                    (registry&&(existingRegistry.has(registry)||seenRegistry.has(registry)))) {
                    skipped++;
                    continue;
                }
                if(bolus)seenBolus.add(bolus);
                if(registry)seenRegistry.add(registry);
                unique.push(row);
            }

            if(!unique.length)return this.notify('No new records. Duplicate Bolus IDs or Registry Numbers were skipped.','error');

            this.saving=true;
            try {
                const response=await fetch(`${apiUrl}/bulk`,{
                    method:'POST',
                    headers:this.requestHeaders(),
                    body:JSON.stringify({records:unique})
                });
                if(!response.ok)throw new Error(await this.errorMessage(response));
                await this.loadRecords();
                if (!this.apiConnected) throw new Error('Import submitted, but the inventory list could not be reloaded.');
                this.showBulk=false;
                this.notify(`${unique.length} record(s) added. ${skipped} duplicate record(s) skipped.`);
            } catch(e) {
                this.notify(e.message||'Bulk add failed.','error');
            } finally {
                this.saving=false;
            }
        },

        async deleteAnimal(animal) {
            if(!confirm(`Delete the record for Bolus ID "${animal.bolus_id||'(blank)'}"?`))return;
            if(!this.apiConnected)return this.notify('Inventory API is not connected. Refresh the page and check Laravel routes.','error');
            try {
                const response=await fetch(`${apiUrl}/${encodeURIComponent(animal.id)}`,{
                    method:'DELETE',headers:this.requestHeaders()
                });
                if(!response.ok)throw new Error(await this.errorMessage(response));
                await this.loadRecords();
                this.notify('Animal record deleted.');
            } catch(e) {
                this.notify(e.message||'Delete failed.','error');
            }
        },

        downloadTemplate() {
            if(typeof XLSX==='undefined')return this.notify('Excel library did not load. Refresh the page.','error');
            const headers=this.fields.map(f=>f.label);
            const ws=XLSX.utils.aoa_to_sheet([headers]);
            ws['!cols']=headers.map(h=>({wch:Math.max(18,Math.min(34,h.length+3))}));
            ws['!autofilter']={ref:`A1:${XLSX.utils.encode_col(headers.length-1)}1`};
            const wb=XLSX.utils.book_new();
            XLSX.utils.book_append_sheet(wb,ws,'Carabao Inventory');
            XLSX.writeFile(wb,'cbed_carabao_inventory_template.xlsx');
            this.notify('Blank Excel template downloaded.');
        },

        exportXLSX(rows=this.records,filename='cbed_carabao_inventory.xlsx') {
            if(typeof XLSX==='undefined')return this.notify('Excel library did not load. Refresh the page.','error');
            const data=rows.map(r=>{
                const item={};
                this.fields.forEach(f=>item[f.label]=f.key==='region'?this.formatRegion(r.region):(r[f.key]??''));
                return item;
            });
            const headers=this.fields.map(f=>f.label);
            const ws=XLSX.utils.json_to_sheet(data,{header:headers});
            ws['!cols']=headers.map(h=>({wch:Math.max(18,Math.min(34,h.length+3))}));
            if(ws['!ref'])ws['!autofilter']={ref:ws['!ref']};
            const wb=XLSX.utils.book_new();
            XLSX.utils.book_append_sheet(wb,ws,'Carabao Inventory');
            XLSX.writeFile(wb,filename);
            this.notify(`${rows.length} record(s) exported.`);
        },

        async importExcel(event) {
            const file=event.target.files?.[0];
            event.target.value='';
            if(!file)return;
            if(typeof XLSX==='undefined')return this.notify('Excel library did not load. Refresh the page.','error');
            if(!/\.(xlsx|xls)$/i.test(file.name))return this.notify('Choose an Excel .xlsx or .xls file.','error');
            if(!this.apiConnected) {
                await this.loadRecords();
                if(!this.apiConnected) return this.notify('Cannot import because the inventory API is not connected. Check Laravel routes/controller first.','error');
            }

            this.saving=true;
            try {
                const buffer=await file.arrayBuffer();
                const workbook=XLSX.read(buffer,{type:'array',cellDates:false});
                const sheet=workbook.Sheets[workbook.SheetNames[0]];
                if(!sheet)throw new Error('No worksheet found in the workbook.');

                // raw:true preserves Excel date serials so they can be converted safely below.
                const matrix=XLSX.utils.sheet_to_json(sheet,{header:1,defval:'',raw:true,blankrows:false});
                if(matrix.length<2)throw new Error('No data rows found. Fill in the template and try again.');

                const norm=s=>String(s??'').trim().toLowerCase()
                    .replace(/[\/\-]+/g,' ')
                    .replace(/[_]+/g,' ')
                    .replace(/\s+/g,' ');
                const aliases={
                    farmer_recipient:['farmer / recipient','farmer/recipient','farmer recipient'],
                    bolus_id:['bolus id','bolus_id','bolus number'],
                    registry_number:['registry number','registry_number','registry no','registry no.'],
                    tag_no:['tag no','tag no.','tag number','tag_no','tag_number'],
                    sex:['sex','gender'],
                    birthday:['birthday','birth date','date of birth'],
                    breed:['breed'],
                    sire_id:['sire id','sire_id'],
                    sire_name:['sire name','sire_name'],
                    dam_id:['dam id','dam_id'],
                    dam_name:['dam name','dam_name'],
                    birthday_place:['birthday place','birthday_place','birth place'],
                    breeder:['breeder'],
                    association_coop_institution:['name of association / coop / institution','name of association/coop/institution','association / coop / institution','association coop institution'],
                    brgy:['barangay','brgy'],
                    municipality:['municipality'],
                    province:['province'],
                    district:['district'],
                    region:['region'],
                    date_of_acquisition:['date of acquisition','date_of_acquisition','acquisition date'],
                    acquisition_cost:['acquisition cost','acquisition_cost','aquisition cost','aquisition_cost'],
                    nature_of_exit:['nature of exit','nature_of_exit'],
                    reason_of_exit:['reason of exit','reason_of_exit'],
                    type_of_entrustment:['type of entrustment','type_of_entrustment'],
                    ownership_status:['ownership status','ownership_status','ownership tatus'],
                    disposed_to:['animal sold / transferred / disposed to','animal sold or transferred to / disposed to','disposed_to','sold transferred disposed to'],
                    place_of_disposal:['place of disposal / transferred','place of disposal/transferred','place_of_disposal','place of disposal transferred'],
                    date_of_disposal_death:['date of disposal / death','date of disposal/death','date_of_disposal_death'],
                    value_of_disposed_animals:['value of disposed animals','value_of_disposed_animals'],
                    remarks:['remarks']
                };

                const headers=matrix[0].map(norm);
                const indexes={};
                Object.entries(aliases).forEach(([key,names])=>{
                    indexes[key]=headers.findIndex(h=>names.map(norm).includes(h));
                });

                const missingHeaders=Object.entries(aliases)
                    .filter(([key])=>indexes[key]===-1)
                    .map(([key])=>fields.find(f=>f.key===key)?.label||key);
                if(missingHeaders.length) {
                    throw new Error('Excel header(s) missing or not recognized: '+missingHeaders.join(', ')+'. Download a fresh template and keep its header row unchanged.');
                }

                const dateFields=new Set(['birthday','date_of_acquisition','date_of_disposal_death']);
                const normalizeDateCell=value=>{
                    if(value===null||value===undefined||String(value).trim()==='')return '';
                    if(typeof value==='number' && Number.isFinite(value)) {
                        const d=XLSX.SSF.parse_date_code(value);
                        if(!d)return '';
                        return `${String(d.y).padStart(4,'0')}-${String(d.m).padStart(2,'0')}-${String(d.d).padStart(2,'0')}`;
                    }
                    const valueText=String(value).trim();
                    if(/^\d{4}-\d{1,2}-\d{1,2}/.test(valueText)) {
                        const parts=valueText.slice(0,10).split('-');
                        return `${parts[0]}-${String(parts[1]).padStart(2,'0')}-${String(parts[2]).padStart(2,'0')}`;
                    }
                    const us=valueText.match(/^(\d{1,2})[\/\-](\d{1,2})[\/\-](\d{4})$/);
                    if(us) return `${us[3]}-${String(us[1]).padStart(2,'0')}-${String(us[2]).padStart(2,'0')}`;
                    return valueText;
                };

                const imported=matrix.slice(1)
                    .filter(row=>row.some(v=>String(v??'').trim()!==''))
                    .map((row,rowIndex)=>{
                        const record=emptyRecord();
                        Object.keys(aliases).forEach(key=>{
                            const i=indexes[key];
                            const value=row[i]??'';
                            record[key]=dateFields.has(key)
                                ? normalizeDateCell(value)
                                : String(value).trim();
                        });
                        record.sex=String(record.sex||'').trim();
                        if(['F','FEMALE'].includes(record.sex.toUpperCase()))record.sex='Female';
                        if(['M','MALE'].includes(record.sex.toUpperCase()))record.sex='Male';
                        record.acquisition_cost=String(record.acquisition_cost??'').replace(/,/g,'').trim();
                        record.value_of_disposed_animals=String(record.value_of_disposed_animals??'').replace(/,/g,'').trim();
                        record._excelRow=rowIndex+2;
                        return record;
                    });

                if(!imported.length)throw new Error('No inventory records found.');

                const existingBolus=new Set(this.records.map(r=>String(r.bolus_id||'').trim().toLowerCase()).filter(Boolean));
                const existingRegistry=new Set(this.records.map(r=>String(r.registry_number||'').trim().toLowerCase()).filter(Boolean));
                const seenBolus=new Set();
                const seenRegistry=new Set();
                const unique=[];
                let skipped=0;

                imported.forEach(record=>{
                    const bolus=String(record.bolus_id||'').trim().toLowerCase();
                    const registry=String(record.registry_number||'').trim().toLowerCase();
                    if ((bolus&&(existingBolus.has(bolus)||seenBolus.has(bolus))) ||
                        (registry&&(existingRegistry.has(registry)||seenRegistry.has(registry)))) {
                        skipped++;
                        return;
                    }
                    delete record._excelRow;
                    if(bolus)seenBolus.add(bolus);
                    if(registry)seenRegistry.add(registry);
                    unique.push(record);
                });

                if(!unique.length)throw new Error('No new records. All imported Bolus IDs or Registry Numbers already exist.');

                const response=await fetch(`${apiUrl}/bulk`,{
                    method:'POST',
                    headers:this.requestHeaders(),
                    body:JSON.stringify({records:unique})
                });
                if(!response.ok)throw new Error(await this.errorMessage(response));
                await this.loadRecords();
                if(!this.apiConnected)throw new Error('Import request completed, but the inventory list could not be reloaded.');

                this.page=1;
                this.notify(`${unique.length} record(s) imported. ${skipped} duplicate record(s) skipped.`);
            } catch(e) {
                console.error('Carabao Excel import failed:',e);
                this.notify(e.message||'Excel import failed.','error');
            } finally {
                this.saving=false;
            }
        }
    };
}
</script>
@endsection

@push('styles')
<link rel="stylesheet" href="{{ asset('css/dashboard.css') }}">
<link rel="stylesheet" href="{{ asset('css/private-farmers.css') }}">
<style>
    .inventory-directory { container-type: inline-size; }
    #inventory-table { scroll-margin-top: 1rem; }
    .inventory-toolbar { grid-template-columns: repeat(auto-fit, minmax(min(100%, 10rem), 1fr)); }
    .inventory-search { grid-column: 1 / -1; min-width: 0; }
    .inventory-count { color: var(--dash-navy); font-size: 1.45rem; font-weight: 850; font-variant-numeric: tabular-nums; }
    .inventory-year-button:hover, .inventory-year-button[aria-pressed="true"] {
        border-color: #90a5c5;
        background: var(--dash-surface);
    }
    .inventory-page .pf-table-scroll { scrollbar-gutter: stable; }
    .inventory-data-table .inventory-pin-farmer { inset-inline-start: 0; width: 13rem; min-width: 13rem; }
    .inventory-data-table .inventory-pin-animal { inset-inline-start: 13rem; width: 10rem; min-width: 10rem; }
    .inventory-data-table .inventory-pin-bolus { inset-inline-start: 23rem; width: 10rem; min-width: 10rem; }
    .inventory-data-table thead .pf-pinned { padding-inline: 1rem; }
    .inventory-pagination b { color: var(--dash-navy); font-variant-numeric: tabular-nums; }
    .inventory-pagination select { border-color: var(--dash-border); }

    .inventory-modal-panel { max-height: 92dvh; overflow: auto; box-shadow: 0 18px 52px #0b1f3a30; }
    .inventory-modal-header { position: sticky; top: 0; z-index: 3; background: var(--dash-white); border-color: var(--dash-border); }
    .inventory-modal-header h3, .inventory-modal-panel h4 { color: var(--dash-navy); }
    .inventory-modal-panel .field-input {
        display: block;
        width: 100%;
        min-height: 2.65rem;
        margin-top: .35rem;
        padding: .45rem .65rem;
        border: 1px solid var(--dash-border);
        border-radius: .55rem;
        background: var(--dash-white);
        color: var(--dash-ink);
        font-size: .875rem;
        font-weight: 500;
    }
    .inventory-modal-panel textarea.field-input { min-height: 5rem; }
    .inventory-modal-panel table :is(input, select) { border-color: var(--dash-border); background: var(--dash-white); }
    .inventory-modal-panel table thead { border-bottom: 1px solid var(--dash-border); background: var(--dash-surface); color: var(--dash-navy); }
    .inventory-modal-panel label { color: var(--dash-ink); }
    @container (min-width: 48rem) {
        .inventory-search { grid-column: span 2; }
    }
    @media (min-width: 1280px) {
        .inventory-kpis { grid-template-columns: repeat(5, minmax(0, 1fr)); }
    }
</style>
@endpush
