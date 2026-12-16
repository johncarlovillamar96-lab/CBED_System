<div x-show="editingId">
    <p x-show="!bulkRows.length" role="status" class="py-8 text-center text-sm text-slate-500">Loading record…</p>
    <template x-for="r in (editingId?bulkRows:[])" :key="r._key">
        <div class="space-y-5">
            @if($monitoringMating ?? false)
                <label class="flex items-center gap-2 text-sm font-semibold text-slate-700">
                    <input type="checkbox" :disabled="!!r.months_record_id" x-model="r.pd_only" aria-controls="monitoring-pd-fields"
                           @change="switchMonitoringDiagnosis(r, $event.target.checked)">
                    Pregnancy diagnosis only
                </label>
            @endif
            <div x-show="r.months_record_id" x-cloak class="rounded-xl border border-slate-200 p-4">
                <p role="status" class="mb-3 text-sm font-semibold text-amber-800">{{ \App\Support\MatingSave::MESSAGE }}</p>
                <label class="block text-sm font-medium text-slate-700">Months of Pregnancy *
                    <input type="number" min="1" max="11" step="1" :disabled="!r.months_record_id" x-model="r.pregnancy_months" class="form-input mt-1">
                </label>
            </div>
            <fieldset :disabled="!!r.months_record_id" class="rounded-xl border border-slate-200 p-4">
                <legend class="px-2 text-sm font-bold text-slate-800">Animal &amp; Mating</legend>
                @if($monitoringMating ?? false)
                    <section aria-label="Saved mating and pregnancy diagnosis records" class="mb-4 rounded-lg border p-3">
                        <h3 class="text-sm font-bold text-slate-800">Saved mating and pregnancy diagnosis records</h3>
                        <p x-show="!r.months_record_id && r.afterCalving && !r.pd_only" role="status" class="mt-1 text-sm font-semibold text-emerald-800">Calf reported. Saving will create a new mating record.</p>
                        <p x-show="!r.months_record_id && !r.afterCalving && !r.existing_mating_id && monitoringMatingHistory.some(record => !record.pd_only)" role="status" class="mt-1 text-sm font-semibold text-amber-800">This animal already has a mating record.</p>
                        <div x-show="!r.months_record_id && r.existing_mating_id && !r.pd_only" class="mt-1 flex flex-wrap items-center gap-2">
                            <p role="status" class="text-sm font-semibold text-amber-800">Saved mating loaded. Saving the report will update this mating.</p>
                            <button x-show="!monitoringMatingContext?.hasService" type="button" @click="startNewMonitoringMating(r)" class="dash-button">Enter new mating</button>
                        </div>
                        <p x-show="monitoringMatingHistoryStatus" x-text="monitoringMatingHistoryStatus" role="status" class="mt-1 text-sm text-slate-600"></p>
                        <div x-show="monitoringMatingHistory.length" class="mt-2 max-h-44 overflow-auto">
                            <table class="w-full text-left text-sm">
                                <thead><tr><th scope="col">Mating date</th><th scope="col">Type</th><th scope="col">Bull / Semen ID</th><th scope="col">PD date</th><th scope="col">PD result</th><th scope="col">Calf Status</th></tr></thead>
                                <tbody>
                                    <template x-for="(record, index) in monitoringMatingHistory" :key="index">
                                        <tr class="border-t">
                                            <td class="py-1" x-text="record.mating_date || '—'"></td>
                                            <td x-text="record.mating_type || '—'"></td>
                                            <td x-text="record.pd_only ? (record.semen_id || 'Unknown') : (record.bull_id || '—')"></td>
                                            <td x-text="record.pregnancy_check_date || '—'"></td>
                                            <td x-text="record.pregnancy_result || '—'"></td>
                                            <td class="whitespace-nowrap py-1" x-data="{ get applicable() { return ['+', 'p', 'positive', 'pregnant', 'yes'].includes(String(record.pregnancy_result).trim().toLowerCase()) } }">
                                                <span x-show="applicable" class="rounded-full px-2 py-1 text-xs font-semibold"
                                                      :class="record.calf_drop_reported ? 'bg-emerald-50 text-emerald-800' : 'bg-amber-50 text-amber-800'"
                                                      x-text="record.calf_drop_reported ? 'Reported' : 'Not Reported'"></span>
                                                <span x-show="!applicable" class="text-slate-500">—</span>
                                            </td>
                                        </tr>
                                    </template>
                                </tbody>
                            </table>
                        </div>
                    </section>
                @endif
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <label class="text-sm font-medium text-slate-700">Farmer
                        <input readonly :value="r.farmer || farmers.find(f=>String(f.id)===String(r.farmer_id))?.name || ''" class="form-input mt-1 bg-slate-50">
                    </label>
                    <div class="text-sm font-medium text-slate-700">Registry Number *
                        @if($monitoringMating ?? false)
                        <input readonly aria-label="Registry Number" :value="r.animal_id" class="form-input mt-1 bg-slate-50">
                        @else
                        @include('partials.mating-animal-picker')
                        @endif
                    </div>
                    <label x-show="!r.pd_only" class="text-sm font-medium text-slate-700">Mating Date *<input type="date" x-model="r.breeding_date" @change="dateChanged(r)" class="form-input mt-1"></label>
                    <label x-show="!r.pd_only" class="text-sm font-medium text-slate-700">Mating Type *
                        <select :value="matingType(r)" @change="selectMatingType(r, $event.target.value)" class="form-input mt-1"><option value="NM">NM</option><option value="AI">AI</option><option value="FTAI">FTAI</option></select>
                    </label>
                    @if($monitoringMating ?? false)
                        <label x-show="r.pd_only" class="text-sm font-medium text-slate-700">Mating Type
                            <select x-model="r.pd_mating_type" class="form-input mt-1">
                                <option value="">Unknown</option>
                                <option value="NM">NM</option>
                                <option value="AI">AI</option>
                                <option value="FTAI">FTAI</option>
                            </select>
                        </label>
                    <div class="relative text-sm font-medium text-slate-700"
                         x-data="{
                             expanded: false, active: -1, all: true,
                             get label() { return r.pd_only ? 'Semen ID' : 'Bull ID' },
                             get code() { return r.pd_only ? r.pd_semen_id : r.bull_id },
                             get matches() { return monitoringBulls(this.all ? '' : this.code) },
                             setCode(value, bull = null) {
                                 if (r.pd_only) r.pd_semen_id = bull ? bull.bull_id : value;
                                 else updateMonitoringBull(r, value, bull);
                             }
                         }"
                         x-init="$watch('r.pd_only', () => { expanded = false; active = -1; all = true })"
                         @focusout="if (!$el.contains($event.relatedTarget)) expanded = false"
                         @click.outside="expanded = false">
                        <label for="monitoring-bull" x-text="label"></label>
                        <div class="relative mt-1">
                        <input id="monitoring-bull" x-ref="bullInput" class="form-input !pr-10" autocomplete="off"
                               role="combobox" aria-autocomplete="list" aria-controls="monitoring-bulls"
                               :aria-expanded="expanded" :aria-activedescendant="expanded && active >= 0 ? 'bull-option-'+active : null"
                               placeholder="Search by ID or name, or enter an ID" :value="code" maxlength="255"
                               @focus="expanded = true; all = true; active = -1" @click="expanded = true"
                               @input="all = false; setCode($event.target.value); expanded = true; active = -1"
                               @keydown.down.prevent="expanded = true; active = Math.min(active + 1, matches.length - 1); $nextTick(() => document.getElementById('bull-option-'+active)?.scrollIntoView({block:'nearest'}))"
                               @keydown.up.prevent="active = Math.max(-1, active - 1); document.getElementById('bull-option-'+active)?.scrollIntoView({block:'nearest'})"
                               @keydown.enter.prevent="if (expanded && active >= 0) setCode(code, matches[active]); expanded = false"
                               @keydown.escape="if (expanded) { $event.preventDefault(); $event.stopPropagation(); expanded = false }">
                        <button type="button" :aria-label="'Select ' + label" aria-controls="monitoring-bulls" :aria-expanded="expanded"
                                class="absolute inset-y-0 right-0 flex w-10 items-center justify-center text-slate-700"
                                @mousedown.prevent @click="if (expanded && all) { expanded = false } else { $refs.bullInput.focus(); expanded = true; all = true; active = -1 }">
                            <svg width="16" height="16" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="m5 7 5 5 5-5"/></svg>
                        </button>
                        </div>
                        <div x-cloak x-show="expanded" id="monitoring-bulls" role="listbox"
                             :aria-label="label" class="absolute z-20 mt-1 max-h-48 w-full overflow-auto rounded-lg border bg-white shadow-lg">
                            <template x-for="(bull, i) in matches" :key="bull.bull_id">
                                <div role="option" :id="'bull-option-'+i" :aria-selected="active === i"
                                     class="cursor-pointer px-3 py-2 hover:bg-sky-50" :class="active === i && 'bg-sky-100'"
                                     @mousedown.prevent @click="setCode(code, bull); expanded = false"
                                     x-text="[bull.bull_id, bull.bull_name].filter(Boolean).join(' — ')"></div>
                            </template>
                            <div x-show="!matches.length" role="option" aria-disabled="true" class="px-3 py-2 text-slate-500">No matches. You can enter an ID manually.</div>
                        </div>
                        <p class="mt-1 text-xs text-slate-600" aria-live="polite"
                           x-text="r.pd_only ? (monitoringBulls(code).find(b => b.bull_id.toLowerCase() === code.trim().toLowerCase())?.bull_name || (code.trim() ? '' : 'Defaults to Unknown')) : (r.bull_name || '')"></p>
                    </div>
                    @else
                    <label x-show="!r.pd_only" class="text-sm font-medium text-slate-700">Bull ID
                        <input x-model="r.bull_id" @input="matchBullField(r,'bull_id')" list="editMatingBullOptions" class="form-input mt-1" placeholder="Select or enter Bull ID">
                        <datalist id="editMatingBullOptions"><template x-for="b in semenBulls" :key="b.id"><option :value="b.bull_id" :label="b.bull_name||b.bull_id"></option></template></datalist>
                    </label>
                    <label x-show="!r.pd_only" class="text-sm font-medium text-slate-700">Bull Name<input x-model="r.bull_name" @input="matchBullField(r,'bull_name')" class="form-input mt-1" placeholder="Optional"></label>
                    @endif
                    <label x-show="!r.pd_only && r.mating_type==='AI'" class="text-sm font-medium text-slate-700">Straws<input type="number" min="0" step="1" x-model="r.straws" class="form-input mt-1"></label>
                    <label x-show="!r.pd_only && r.mating_type==='AI'" class="text-sm font-medium text-slate-700">Estrus / Heat *
                        <select x-model="r.heat_status" class="form-input mt-1"><option value="">Select</option><option>ES</option><option>NH</option><option>FTAI</option></select>
                    </label>
                    <label x-show="!r.pd_only" class="text-sm font-medium text-slate-700 sm:col-span-2">Mating Technician<input x-model.trim="r.mating_technician" class="form-input mt-1" placeholder="Technician name"></label>
                </div>
            </fieldset>

            <fieldset class="rounded-xl border border-slate-200 p-4"
                      @if($monitoringMating ?? false)
                      id="monitoring-pd-fields" x-cloak x-show="r.pd_only && !r.months_record_id" :disabled="!r.pd_only || !!r.months_record_id" x-transition.opacity.duration.150ms
                      @else
                      x-show="!r.months_record_id" :disabled="!!r.months_record_id"
                      @endif>
                <legend class="px-2 text-sm font-bold text-slate-800">Pregnancy Diagnosis</legend>
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <label class="text-sm font-medium text-slate-700">PD Date<input type="date" x-model="r.pd_date" @change="pdDateChanged(r)" class="form-input mt-1"></label>
                    <label class="text-sm font-medium text-slate-700">PD Result<select x-model="r.pd_result" @change="pdChanged(r)" class="form-input mt-1"><option>Pending</option><option>Negative</option><option>Positive</option>@if($monitoringMating ?? false)<template x-if="r.pd_result === 'Inconclusive'"><option disabled>Inconclusive</option></template><option>Under Observation</option>@endif</select></label>
                    <label x-show="r.pd_result==='Positive'" class="text-sm font-medium text-slate-700">Months of Pregnancy *<input type="number" min="1" max="11" step="1" x-model="r.pregnancy_months" class="form-input mt-1"></label>
                    <label x-show="r.pd_result!=='Pending'" class="text-sm font-medium text-slate-700">PD Technician *<input x-model.trim="r.pd_technician" class="form-input mt-1" placeholder="Confirming technician"></label>
                </div>
            </fieldset>

            @unless($monitoringMating ?? false)
            <fieldset x-show="!r.months_record_id" :disabled="!!r.months_record_id" class="rounded-xl border border-slate-200 p-4">
                <legend class="px-2 text-sm font-bold text-slate-800">Calving &amp; Notes</legend>
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <label x-show="!r.pd_only && r.pd_result==='Positive'" class="text-sm font-medium text-slate-700">Expected Calving<input type="date" x-model="r.expected_calving" class="form-input mt-1"></label>
                    <label x-show="!r.pd_only" class="text-sm font-medium text-slate-700">Actual Calving<input type="date" x-model="r.actual_calving" class="form-input mt-1"></label>
                    <label class="text-sm font-medium text-slate-700 sm:col-span-2">Remarks<textarea x-model="r.remarks" rows="2" class="form-input mt-1" placeholder="Optional notes"></textarea></label>
                </div>
            </fieldset>

            @endunless

            <details x-show="!r.pd_only" class="rounded-xl bg-slate-50 p-4 text-sm">
                <summary class="cursor-pointer font-semibold text-slate-700">Calculated follow-up dates</summary>
                <dl class="mt-3 grid grid-cols-1 gap-3 sm:grid-cols-3">
                    <div><dt class="text-xs text-slate-500">2nd Cycle (18–21 Days)</dt><dd class="mt-1 font-medium" x-text="secondCycleRange(r.breeding_date)"></dd></div>
                    <div><dt class="text-xs text-slate-500">Expected PD (60 Days)</dt><dd class="mt-1 font-medium" x-text="expectedPDDate(r.breeding_date,60)"></dd></div>
                    <div><dt class="text-xs text-slate-500">Expected PD (90 Days)</dt><dd class="mt-1 font-medium" x-text="expectedPDDate(r.breeding_date,90)"></dd></div>
                </dl>
            </details>
        </div>
    </template>
</div>
