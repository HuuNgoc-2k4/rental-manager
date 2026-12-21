@props([
    'tone' => 'info',
    'icon' => null,
    'href' => null,
    'actionLabel' => null
])
@php
    $styles = [
        'info' => ['border-teal-200/80 bg-teal-50/70 text-teal-900', 'text-teal-700', 'info'],
        'warning' => ['border-amber-200 bg-amber-50/90 text-amber-900', 'text-amber-700', 'triangle-alert'],
        'danger' => ['border-rose-200 bg-rose-50/90 text-rose-900', 'text-rose-600', 'alert-circle'],
        'success' => ['border-emerald-200 bg-emerald-50/80 text-emerald-900', 'text-emerald-700', 'check-circle-2']
    ];
    [$boxClass, $iconClass, $defaultIcon] = $styles[$tone] ?? $styles['info'];
    $tag = $href ? 'a' : 'div';
@endphp
<{{ $tag }} @if($href) href="{{ $href }}" @endif
    {{ $attributes->class([
        'flex items-center gap-3 rounded-xl border px-4 py-2.5 text-sm transition-colors',
        $boxClass,
        'hover:brightness-[0.98]' => (bool) $href
    ]) }}>
    <i data-lucide="{{ $icon ?? $defaultIcon }}" class="w-4 h-4 shrink-0 {{ $iconClass }}"></i>
    <div class="flex-1 min-w-0 font-medium break-words">{{ $slot }}</div>
    @if($actionLabel)
        <span class="text-xs font-semibold whitespace-nowrap shrink-0 {{ $iconClass }}">{{ $actionLabel }}</span>
        @if($href)<i data-lucide="chevron-right" class="w-4 h-4 shrink-0 {{ $iconClass }} opacity-70"></i>@endif
    @elseif(isset($action))
        <div class="shrink-0">{{ $action }}</div>
    @endif
</{{ $tag }}>
