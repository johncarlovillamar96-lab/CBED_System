@props(['page', 'compact' => false])

@if ($icon = \App\Support\WorkspaceIcon::ICONS[$page] ?? null)
    <span {{ $attributes->class(['inline-grid shrink-0 place-items-center rounded-xl border border-white/30 bg-[#103c60] text-white shadow-sm',
        'h-12 w-12 text-xl' => $compact, 'h-14 w-14 text-2xl sm:h-[72px] sm:w-[72px] sm:text-3xl' => !$compact]) }} aria-hidden="true">
        <i class="fa-solid {{ $icon }}"></i>
    </span>
@else
    <x-carabao-header-logo class="max-sm:h-14 max-sm:w-14" />
@endif
