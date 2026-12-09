{{--
    Các dòng phiếu thu chỉ đọc + tổng cộng (dùng chung admin và cổng hộ thuê).

    @param \App\Models\Invoice $invoice
--}}
@php
    $vnd = fn ($amount) => number_format((int) $amount, 0, ',', '.').' đ';
    $number = fn ($value) => rtrim(rtrim(number_format((float) $value, 3, ',', '.'), '0'), ',');
    $typeTone = ['rent' => 'bg-indigo-50 text-indigo-600', 'electric' => 'bg-amber-50 text-amber-600', 'water' => 'bg-sky-50 text-sky-600', 'service' => 'bg-slate-100 text-slate-600', 'extra' => 'bg-rose-50 text-rose-600'];
@endphp
<div class="space-y-2">
    @foreach($invoice->items as $item)
        <div class="rounded-xl border border-slate-200 bg-white p-3 flex items-start gap-3">
            <span class="w-9 h-9 rounded-xl flex items-center justify-center shrink-0 text-xs font-bold {{ $typeTone[$item->type] ?? $typeTone['extra'] }}">{{ mb_substr(\App\Enums\Invoice\InvoiceItemType::tryFrom($item->type)?->label() ?? '?', 0, 1) }}</span>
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
<div class="flex items-center justify-between gap-3 rounded-xl bg-slate-50 p-3">
    <p class="text-sm font-bold text-slate-600">Tổng cộng</p>
    <p class="text-lg font-bold text-slate-900 tabular-nums">{{ $vnd($invoice->total) }}</p>
</div>
@if($invoice->note)
    <p class="text-sm font-medium text-slate-600 break-words"><b>Ghi chú:</b> {{ $invoice->note }}</p>
@endif
