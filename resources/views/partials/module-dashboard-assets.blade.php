@once
    @include('partials.breeding-directory-assets')
    @push('styles')
        <link rel="stylesheet" href="{{ asset('css/module-dashboard.css') }}">
    @endpush
    @push('scripts')
        <script src="{{ asset('js/chart.umd.min.js') }}" defer></script>
        <script src="{{ asset('js/module-dashboard.js') }}" defer></script>
    @endpush
@endonce
