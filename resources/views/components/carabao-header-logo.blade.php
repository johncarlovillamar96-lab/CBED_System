@props(['size' => 72, 'badge' => false])

<img src="{{ asset('images/sidebar-carabao-logo.png') }}" alt="" width="{{ $size }}" height="{{ $size }}"
     {{ $attributes->merge(['style' => 'display:inline-block;flex:none;object-fit:contain;vertical-align:middle;'.($badge ? 'background:#103c60;border-radius:.75rem;print-color-adjust:exact;-webkit-print-color-adjust:exact;' : '')]) }}>
