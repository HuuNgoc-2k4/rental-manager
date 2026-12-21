@props([
    'size' => 'w-8 h-8',
    'variant' => 'solid'
])
@php
    $isLight = $variant === 'light';
@endphp
<svg viewBox="0 0 40 40" fill="none" xmlns="http://www.w3.org/2000/svg" aria-hidden="true" {{ $attributes->class([$size, 'shrink-0']) }}>
    @if($isLight)
        <rect width="40" height="40" rx="10" fill="rgba(255,255,255,0.16)"/>
        <rect x="0.75" y="0.75" width="38.5" height="38.5" rx="9.25" stroke="rgba(255,255,255,0.24)" stroke-width="1.5"/>
    @else
        <rect width="40" height="40" rx="10" fill="#0F766E"/>
    @endif
    <path d="M11 20.5L20 12.5L29 20.5" stroke="#FFFFFF" stroke-width="3.6" stroke-linecap="round" stroke-linejoin="round"/>
    <rect x="17" y="21.5" width="6" height="7" rx="2" fill="#FFFFFF"/>
</svg>
