@props(['title', 'headingId' => null, 'icon', 'tone' => 'blue'])

<header class="flex items-start gap-3 border-b border-slate-200 p-5">
    <span @class(['flex h-10 w-10 shrink-0 items-center justify-center rounded-lg', 'bg-blue-50 text-blue-700' => $tone === 'blue', 'bg-emerald-50 text-emerald-700' => $tone === 'green']) aria-hidden="true">
        <i class="{{ $icon }}"></i>
    </span>
    <div>
        <h2 @if($headingId) id="{{ $headingId }}" @endif class="font-bold text-slate-900">{{ $title }}</h2>
        @if($slot->isNotEmpty())<div class="mt-1 text-xs text-slate-500">{{ $slot }}</div>@endif
    </div>
</header>
