{{--
    Ô số liệu tóm tắt đầu trang chi tiết phòng.

    @param string $icon       tên icon lucide
    @param string $label
    @param string $value
    @param string|null $sub   dòng phụ nhỏ
    @param string $tone       slate|rose|amber|emerald, đổi màu ô icon và số
    @param string|null $href  có thì cả ô là link
--}}
@php
    $tone = $tone ?? 'slate';
    $tileTone = ['slate' => 'bg-slate-100 text-slate-500', 'rose' => 'bg-rose-50 text-rose-600', 'amber' => 'bg-amber-50 text-amber-600', 'emerald' => 'bg-emerald-50 text-emerald-600'][$tone];
    $valueTone = ['slate' => 'text-slate-900', 'rose' => 'text-rose-600', 'amber' => 'text-amber-600', 'emerald' => 'text-emerald-600'][$tone];
    $tag = empty($href) ? 'div' : 'a';
@endphp
<{{ $tag }} @if(!empty($href)) href="{{ $href }}" @endif class="flex items-center gap-3 min-w-0 p-3 rounded-xl border border-slate-200 bg-white {{ empty($href) ? '' : 'hover:border-slate-300 transition-colors' }}">
    <span class="hidden sm:flex w-10 h-10 shrink-0 rounded-lg items-center justify-center {{ $tileTone }}"><i data-lucide="{{ $icon }}" class="w-5 h-5"></i></span>
    <span class="min-w-0">
        <span class="block text-xs font-semibold text-slate-500">{{ $label }}</span>
        <span class="block text-base font-bold tabular-nums leading-tight break-words {{ $valueTone }}">{{ $value }}</span>
        @if(!empty($sub))<span class="block text-xs text-slate-500 break-words">{{ $sub }}</span>@endif
    </span>
</{{ $tag }}>
