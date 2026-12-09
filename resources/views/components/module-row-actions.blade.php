@props(['editable' => auth()->user()->isAdmin()])

<div {{ $attributes->class('farmer-row-actions') }} data-record-actions>
    <label class="farmer-row-action-select">
        <span class="sr-only">Record action</span>
        <select class="dash-button" onchange="const action = this.value; this.value = ''; this.closest('[data-record-actions]').querySelector('[data-action=' + action + ']')?.click()">
            <option value="" disabled selected>Choose action</option>
            <option value="view">View details</option>
            @if($editable)
                <option value="edit">Edit record</option>
                <option value="delete">Delete record</option>
            @endif
        </select>
        <i class="fa-solid fa-chevron-down" aria-hidden="true"></i>
    </label>
    <div hidden>{{ $slot }}</div>
</div>
