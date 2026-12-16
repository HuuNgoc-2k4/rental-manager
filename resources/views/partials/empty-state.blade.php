{{--
    Khối trống cho danh sách không có dữ liệu.

    @param string $icon   tên icon lucide
    @param string $title
    @param string|null $text
--}}
<div class="px-5 py-10 text-center">
    <i data-lucide="{{ $icon }}" class="w-8 h-8 text-slate-300 mx-auto mb-2"></i>
    <p class="text-sm font-semibold text-slate-700">{{ $title }}</p>
    @if(!empty($text))
        <p class="text-xs text-slate-500 mt-1 break-words">{{ $text }}</p>
    @endif
</div>
