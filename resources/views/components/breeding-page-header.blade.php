@props(['title', 'breadcrumb', 'section' => 'Animal Management'])

<header class="dash-header">
    <div>
        <p class="dash-breadcrumb">{{ $section }} <span aria-hidden="true">/</span> {{ $breadcrumb }}</p>
        <h1>{{ $title }}</h1>
    </div>
    <div class="pf-actions">{{ $slot }}</div>
</header>
