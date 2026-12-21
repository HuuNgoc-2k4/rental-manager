{{--
    Khối trống cho danh sách không có dữ liệu.

    @param string $icon   tên icon lucide
    @param string $title
    @param string|null $text
--}}
<div class="px-5 py-10 text-center">
    <span class="w-11 h-11 rounded-2xl bg-slate-100 text-slate-400 inline-flex items-center justify-center mb-3">
        <i data-lucide="{{ $icon }}" class="w-5 h-5"></i>
    </span>
    <p class="text-sm font-semibold text-slate-700">{{ $title }}</p>
    @if(!empty($text))
        <p class="text-xs text-slate-500 mt-1 max-w-sm mx-auto break-words">{{ $text }}</p>
    @endif
</div>
