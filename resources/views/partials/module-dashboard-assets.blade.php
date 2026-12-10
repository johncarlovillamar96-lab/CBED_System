@once
    @include('partials.breeding-directory-assets')
    @push('styles')
        <link rel="stylesheet" href="{{ asset('css/module-dashboard.css') }}">
    @endpush
    @if($loadCharts ?? true)
        @push('scripts')
            <script src="{{ asset('js/chart.umd.min.js') }}" defer></script>
            <script src="{{ asset('js/module-dashboard.js') }}" defer></script>
        @endpush
    @endif
@endonce
