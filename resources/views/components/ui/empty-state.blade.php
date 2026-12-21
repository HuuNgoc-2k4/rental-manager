@props([
    'icon' => 'inbox',
    'title',
    'text' => null
])
<div {{ $attributes->class(['px-5 py-10 text-center']) }}>
    <span class="w-11 h-11 rounded-2xl bg-slate-100 text-slate-400 inline-flex items-center justify-center mb-3">
        <i data-lucide="{{ $icon }}" class="w-5 h-5"></i>
    </span>
    <p class="text-sm font-semibold text-slate-700">{{ $title }}</p>
    @if($text)
        <p class="text-xs text-slate-500 mt-1 max-w-sm mx-auto break-words">{{ $text }}</p>
    @endif
    @if($slot->isNotEmpty())
        <div class="mt-4">{{ $slot }}</div>
    @endif
</div>
