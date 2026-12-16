<div x-show="r._loading">@include('partials.animal-loading')</div>
<div x-show="r._error" role="alert" class="text-sm text-rose-800">
    <span x-text="r._error"></span>
    <button type="button" class="font-semibold underline" @click="farmerChanged(r, true)">Retry</button>
</div>
<div x-show="animalsForFarmer(r).length">
    <x-mating-search-picker label="Animal" placeholder="Select female animal" items="animalsForFarmer(r)"
        selected="r.carabao_id" on-select="value => { r.carabao_id = value; animalChanged(r); }" />
    <p class="mt-1 text-xs text-slate-600" x-text="animalsForFarmer(r).length + ' available'"></p>
</div>
<div x-show="!r._error && !r._loading && !animalsForFarmer(r).length">
    <p x-show="r.farmer_id" class="text-xs text-slate-600">No eligible animals found.</p>
    <input :disabled="!r.farmer_id || r._loading || !!r._error || animalsForFarmer(r).length > 0" x-model.trim="r.animal_id" class="form-input" placeholder="Registry Number">
</div>
