@props([
    'label',
    'value',
    'sub' => null,
    'icon' => null,
    'tone' => 'slate',
    'href' => null,
    'hero' => false
])
@php
    $valueColors = [
        'slate' => 'text-slate-900',
        'teal' => 'text-teal-800',
        'emerald' => 'text-emerald-700',
        'blue' => 'text-blue-700',
        'amber' => 'text-amber-700',
        'rose' => 'text-rose-600'
    ];
    $iconColors = [
        'slate' => 'text-slate-400 bg-slate-100',
        'teal' => 'text-teal-700 bg-teal-50',
        'emerald' => 'text-emerald-700 bg-emerald-50',
        'blue' => 'text-blue-700 bg-blue-50',
        'amber' => 'text-amber-700 bg-amber-50',
        'rose' => 'text-rose-600 bg-rose-50'
    ];
    // Giữ phụ đề màu trung tính dịu mắt, chỉ nhấn màu khi là cảnh báo hoặc quá hạn
    $subColors = [
        'slate' => 'text-slate-500',
        'teal' => 'text-slate-500',
        'emerald' => 'text-slate-500',
        'blue' => 'text-slate-500',
        'amber' => 'text-amber-700 font-medium',
        'rose' => 'text-rose-600 font-medium'
    ];
    $tag = $href ? 'a' : 'div';
@endphp
<{{ $tag }} @if($href) href="{{ $href }}" @endif
    {{ $attributes->class([
        'card p-3 sm:p-4 min-w-0 flex flex-col justify-between transition-all duration-150',
        'hover:border-teal-300 hover:shadow-[0_4px_12px_-4px_rgba(15,118,110,0.12)] group' => (bool) $href
    ]) }}>
    <div class="flex items-start justify-between gap-1.5 sm:gap-2">
        <p class="text-[11px] sm:text-xs font-medium text-slate-500 break-words min-w-0 leading-snug">{{ $label }}</p>
        @if($icon)
            <span class="hidden sm:flex w-7 h-7 rounded-lg items-center justify-center shrink-0 {{ $iconColors[$tone] ?? $iconColors['slate'] }}">
                <i data-lucide="{{ $icon }}" class="w-3.5 h-3.5"></i>
            </span>
        @endif
    </div>
    <p class="{{ $hero ? 'hero-metric mt-1.5 sm:mt-2' : 'stat-value mt-1 sm:mt-1.5' }} {{ $valueColors[$tone] ?? $valueColors['slate'] }}">{{ $value }}</p>
    @if($sub)
        <p class="text-[11px] sm:text-xs mt-1 sm:mt-1.5 leading-snug break-words {{ $subColors[$tone] ?? $subColors['slate'] }}">{{ $sub }}</p>
    @endif
    @if($slot->isNotEmpty())
        <div class="mt-2">{{ $slot }}</div>
    @endif
</{{ $tag }}>
