{{--
    Chọn kỳ theo tháng: nút kỳ trước, ô tháng, nút kỳ sau. Dùng chung cho Chốt chỉ số và Phiếu thu.

    @param string $routeName      route của trang hiện tại
    @param string $period         kỳ đang xem (Y-m)
    @param string $previousPeriod
    @param string $nextPeriod
    @param string $currentPeriod  kỳ mới nhất được chọn
    @param array  $query          tham số lọc đi kèm (đã bỏ giá trị rỗng)
    @param string|null $formId    id form GET để các ô lọc phụ gắn thêm
--}}
@php $formId = $formId ?? 'period-form'; @endphp
<div class="flex items-center gap-1.5">
    <a href="{{ route($routeName, array_merge($query ?? [], ['period' => $previousPeriod])) }}" class="btn-icon btn-outline border" aria-label="Kỳ trước"><i data-lucide="chevron-left" class="w-4 h-4"></i></a>
    <form id="{{ $formId }}" method="GET" action="{{ route($routeName) }}" class="flex-1 min-w-0 flex gap-2">
        @foreach(array_diff_key($query ?? [], ['period' => 1]) as $name => $value)
            <input type="hidden" name="{{ $name }}" value="{{ $value }}">
        @endforeach
        <label for="period" class="sr-only">Kỳ</label>
        <input type="month" id="period" name="period" value="{{ $period }}" max="{{ $currentPeriod }}" onchange="this.form.submit()" class="form-input text-center sm:w-44">
    </form>
    @if($period < $currentPeriod)
        <a href="{{ route($routeName, array_merge($query ?? [], ['period' => $nextPeriod])) }}" class="btn-icon btn-outline border" aria-label="Kỳ sau"><i data-lucide="chevron-right" class="w-4 h-4"></i></a>
    @else
        <span class="btn-icon border border-slate-200/80 bg-slate-50 text-slate-300" aria-hidden="true"><i data-lucide="chevron-right" class="w-4 h-4"></i></span>
    @endif
</div>
