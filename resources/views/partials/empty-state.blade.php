{{--
    Khối trống cho danh sách không có dữ liệu.

    @param string $icon   tên icon lucide
    @param string $title
    @param string|null $text
--}}
<div class="px-5 py-8 text-center">
    <i data-lucide="{{ $icon }}" class="w-7 h-7 text-slate-300 mx-auto mb-2"></i>
    <p class="text-sm font-medium text-slate-600">{{ $title }}</p>
    @if(!empty($text))
        <p class="text-xs text-slate-400 mt-1 break-words">{{ $text }}</p>
    @endif
</div>
