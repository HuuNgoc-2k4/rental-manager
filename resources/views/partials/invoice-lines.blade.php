{{--
    Các dòng phiếu thu chỉ đọc và tổng cộng (dùng chung admin và cổng hộ thuê).

    @param \App\Models\Invoice $invoice
--}}
@php
    $vnd = fn ($amount) => number_format((int) $amount, 0, ',', '.').' đ';
    $number = fn ($value) => rtrim(rtrim(number_format((float) $value, 3, ',', '.'), '0'), ',');
@endphp
<div class="divide-y divide-slate-100">
    @foreach($invoice->items as $item)
        <div class="py-3 first:pt-0 flex items-start justify-between gap-4">
            <div class="min-w-0 flex-1">
                <p class="text-sm font-medium text-slate-900 break-words">{{ $item->description }}</p>
                <p class="text-xs text-slate-500 mt-0.5 break-words">
                    {{ $number($item->quantity) }}@if($item->unit) {{ $item->unit }}@endif × {{ $vnd($item->unit_price) }}@if($item->detail) · {{ $item->detail }}@endif
                </p>
            </div>
            <p class="text-sm font-semibold text-slate-900 tabular-nums whitespace-nowrap">{{ $vnd($item->amount) }}</p>
        </div>
    @endforeach
</div>
<div class="flex items-center justify-between gap-3 pt-3 border-t border-slate-200">
    <p class="text-sm font-semibold text-slate-700">Tổng cộng</p>
    <p class="text-lg font-bold text-slate-900 tabular-nums">{{ $vnd($invoice->total) }}</p>
</div>
@if($invoice->note)
    <p class="text-xs text-slate-500 pt-2 border-t border-slate-100 break-words"><span class="font-semibold text-slate-700">Ghi chú:</span> {{ $invoice->note }}</p>
@endif
