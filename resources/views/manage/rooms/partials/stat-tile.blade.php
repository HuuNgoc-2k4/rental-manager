{{--
    Ô số liệu tóm tắt đầu trang chi tiết phòng.

    @param string $label
    @param string $value
    @param string|null $sub   dòng phụ nhỏ
    @param string $tone       slate|rose|amber|emerald
    @param string|null $href  có thì cả ô là link
--}}
@php
    $tone = $tone ?? 'slate';
    $valueTone = ['slate' => 'text-slate-900', 'rose' => 'text-rose-600', 'amber' => 'text-amber-700', 'emerald' => 'text-emerald-700'][$tone];
    $tag = empty($href) ? 'div' : 'a';
@endphp
<{{ $tag }} @if(!empty($href)) href="{{ $href }}" @endif class="card p-3 sm:p-3.5 min-w-0 block {{ empty($href) ? '' : 'hover:border-teal-300 transition-colors' }}">
    <span class="block text-[11px] sm:text-xs font-medium text-slate-500">{{ $label }}</span>
    <span class="block text-[15px] sm:text-lg font-bold tabular-nums leading-snug mt-0.5 break-words {{ $valueTone }}">{{ $value }}</span>
    @if(!empty($sub))<span class="block text-[11px] sm:text-xs text-slate-500 mt-0.5 break-words">{{ $sub }}</span>@endif
</{{ $tag }}>
