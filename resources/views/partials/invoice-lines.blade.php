{{--
    Các dòng phiếu thu chỉ đọc và tổng cộng (dùng chung admin và cổng hộ thuê).

    @param \App\Models\Invoice $invoice
--}}
@php
    $vnd = fn ($amount) => number_format((int) $amount, 0, ',', '.').' đ';
    $number = fn ($value) => rtrim(rtrim(number_format((float) $value, 3, ',', '.'), '0'), ',');
@endphp
<div class="space-y-2">
    @foreach($invoice->items as $item)
        <div class="rounded-lg border border-slate-200 bg-white p-3 flex items-start gap-3">
            <div class="min-w-0 flex-1">
                <p class="text-sm font-bold text-slate-800 break-words">{{ $item->description }}</p>
                <p class="text-xs text-slate-500 font-semibold break-words">
                    {{ $number($item->quantity) }}@if($item->unit) {{ $item->unit }}@endif × {{ $vnd($item->unit_price) }}@if($item->detail) · {{ $item->detail }}@endif
                </p>
            </div>
            <p class="text-sm font-bold text-slate-900 tabular-nums whitespace-nowrap">{{ $vnd($item->amount) }}</p>
        </div>
    @endforeach
</div>
<div class="flex items-center justify-between gap-3 rounded-lg bg-slate-50 p-3">
    <p class="text-sm font-semibold text-slate-600">Tổng cộng</p>
    <p class="text-lg font-bold text-slate-900 tabular-nums">{{ $vnd($invoice->total) }}</p>
</div>
@if($invoice->note)
    <p class="text-sm font-medium text-slate-600 break-words"><b>Ghi chú:</b> {{ $invoice->note }}</p>
@endif
