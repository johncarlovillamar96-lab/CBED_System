@props(['field', 'sort', 'direction', 'href'])

@php($active = (string) $field === $sort)
<th scope="col" {{ $attributes->class('pf-table-heading') }}
    @if ($active) aria-sort="{{ $direction === 'asc' ? 'ascending' : 'descending' }}" @endif>
    <a href="{{ $href }}" class="pf-sort">
        {{ $slot }}
        <i class="fa-solid {{ $active ? ($direction === 'asc' ? 'fa-arrow-up' : 'fa-arrow-down') : 'fa-sort' }}" aria-hidden="true"></i>
    </a>
</th>
