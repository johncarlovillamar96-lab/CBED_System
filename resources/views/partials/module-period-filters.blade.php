<div>
    <label class="filter-label" for="module-month">Month</label>
    <select class="filter-input" name="month" id="module-month">
        <option value="">All months</option>
        @foreach(range(1, 12) as $month)
            <option value="{{ $month }}" @selected((string) request('month') === (string) $month)>{{ date('F', mktime(0, 0, 0, $month, 1)) }}</option>
        @endforeach
    </select>
</div>
@unless($hasYearAndQuarter)
    <div>
        <label class="filter-label" for="module-year">Year</label>
        <input class="filter-input" id="module-year" name="year" placeholder="All years" inputmode="numeric" pattern="[0-9]{4}" maxlength="4" value="{{ request('year') }}">
    </div>
    <div>
        <label class="filter-label" for="module-quarter">Quarter</label>
        <select class="filter-input" name="quarter" id="module-quarter">
            <option value="">All quarters</option>
            @foreach(range(1, 4) as $quarter)
                <option value="{{ $quarter }}" @selected((string) request('quarter') === (string) $quarter)>Q{{ $quarter }}</option>
            @endforeach
        </select>
    </div>
@endunless
