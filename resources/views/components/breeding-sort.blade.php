@props(['field'])

<th scope="col" {{ $attributes->class('pf-table-heading') }}
    :aria-sort="sortKey === '{{ $field }}' ? (sortDirection === 'asc' ? 'ascending' : 'descending') : null">
    <button type="button" class="pf-sort" @click="sortBy('{{ $field }}')">
        {{ $slot }}
        <i class="fa-solid" aria-hidden="true" :class="sortKey === '{{ $field }}' ? (sortDirection === 'asc' ? 'fa-arrow-up' : 'fa-arrow-down') : 'fa-sort'"></i>
    </button>
</th>
