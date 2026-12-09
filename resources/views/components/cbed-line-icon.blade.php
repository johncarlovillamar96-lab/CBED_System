@props(['name'])

<svg {{ $attributes->class('workspace-icon') }} width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
    @switch($name)
        @case('search') <circle cx="11" cy="11" r="8"/><path d="m21 21-4.35-4.35"/> @break
        @case('upload') <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4M17 8l-5-5-5 5m5-5v12"/> @break
        @case('download') <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4m4-3 5 5 5-5m-5 5V3"/> @break
        @case('printer') <path d="M6 18H3V9h18v9h-3M6 9V3h12v6M6 14h12v7H6zm11-2h1"/> @break
        @case('calendar') <rect x="3" y="5" width="18" height="16" rx="2"/><path d="M16 3v4M8 3v4M3 10h18m-13 6 2 2 4-4"/> @break
        @case('eye') <path d="M2 12a1 1 0 0 1 0-.1 11 11 0 0 1 20 0v.2a11 11 0 0 1-20 0Z"/><circle cx="12" cy="12" r="3"/> @break
        @case('plus') <path d="M5 12h14m-7-7v14"/> @break
        @case('x') <path d="m18 6-12 12M6 6l12 12"/> @break
        @case('check') <path d="m20 6-11 11-5-5"/> @break
        @case('alert') <circle cx="12" cy="12" r="10"/><path d="M12 8v4m0 4h.01"/> @break
        @case('loader') <path d="M12 2v4m7.07-1.07-2.83 2.83M22 12h-4m1.07 7.07-2.83-2.83M12 22v-4m-7.07 1.07 2.83-2.83M2 12h4M4.93 4.93l2.83 2.83"/> @break
        @case('trash') <path d="M3 6h18m-2 0-1 15H6L5 6m4 0V3h6v3m-5 4v7m4-7v7"/> @break
        @case('arrow-left') <path d="m12 19-7-7 7-7m-7 7h14"/> @break
    @endswitch
</svg>
