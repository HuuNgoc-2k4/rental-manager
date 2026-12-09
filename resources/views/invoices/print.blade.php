{{--
    Hóa đơn tiền phòng dạng in (mPDF) — trang đứng riêng, chỉ dùng selector class đơn.

    @param \App\Models\Invoice $invoice (đã nạp items, room.property, contract.document, chủ hộ)
    @param string $fontFamily
--}}
@php
    $vnd = fn ($amount) => number_format((int) $amount, 0, ',', '.');
    $number = fn ($value) => rtrim(rtrim(number_format((float) $value, 3, ',', '.'), '0'), ',');
    $document = $invoice->contract->document;
    $owner = $invoice->contract->contractTenants->first()?->tenant;
    $landlord = $document?->landlord ?? [];
    $isDraft = \App\Enums\Invoice\InvoiceStatus::isDraft($invoice->status);
@endphp
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <title>Hóa đơn {{ $invoice->code }}</title>
    <style>
        .iv-root { font-family: {!! $fontFamily !!}; font-size: 12pt; color: #000; }
        .iv-title { text-align: center; font-weight: bold; font-size: 18pt; margin: 0; }
        .iv-sub { text-align: center; margin: 0 0 12pt; }
        .iv-p { margin: 0 0 3pt; }
        .iv-table { width: 100%; border-collapse: collapse; margin: 8pt 0; }
        .iv-th { font-size: 12pt; border: 1px solid #000; padding: 3pt 5pt; font-weight: bold; text-align: center; }
        .iv-td { font-size: 12pt; border: 1px solid #000; padding: 3pt 5pt; vertical-align: top; }
        .iv-num { font-size: 12pt; border: 1px solid #000; padding: 3pt 5pt; text-align: right; white-space: nowrap; }
        .iv-total { font-size: 13pt; border: 1px solid #000; padding: 4pt 5pt; text-align: right; font-weight: bold; }
        .iv-draft { text-align: center; color: #b91c1c; font-weight: bold; margin: 0 0 6pt; }
    </style>
</head>
<body>
<div class="iv-root">
    @if($isDraft)<p class="iv-draft">BẢN NHÁP — CHƯA PHÁT HÀNH</p>@endif
    <p class="iv-title">HÓA ĐƠN TIỀN PHÒNG</p>
    <p class="iv-sub">Kỳ {{ $invoice->periodLabel() }} · Số {{ $invoice->code }}</p>

    <p class="iv-p"><b>Bên cho thuê:</b> {{ $landlord['full_name'] ?? '—' }}@if(!empty($landlord['phone'])) · ĐT {{ $landlord['phone'] }}@endif</p>
    <p class="iv-p"><b>Người thuê:</b> {{ $owner?->full_name ?? '—' }}@if($owner?->phone) · ĐT {{ $owner->phone }}@endif</p>
    <p class="iv-p"><b>Phòng:</b> {{ $invoice->room->name }} — {{ $invoice->room->property->name }}, {{ $invoice->room->property->address }}</p>
    <p class="iv-p"><b>Thời gian tính tiền:</b> {{ $invoice->period_start->format('d/m/Y') }} – {{ $invoice->period_end->format('d/m/Y') }}</p>
    <p class="iv-p"><b>Hạn thanh toán:</b> {{ $invoice->due_date->format('d/m/Y') }}@if($document?->payment_method) · {{ $document->payment_method }}@endif</p>

    <table class="iv-table">
        <tr>
            <td class="iv-th" style="width: 7%;">STT</td>
            <td class="iv-th">Khoản mục</td>
            <td class="iv-th" style="width: 16%;">Số lượng</td>
            <td class="iv-th" style="width: 17%;">Đơn giá</td>
            <td class="iv-th" style="width: 19%;">Thành tiền</td>
        </tr>
        @foreach($invoice->items as $index => $item)
            <tr>
                <td class="iv-td" style="text-align: center;">{{ $index + 1 }}</td>
                <td class="iv-td">{{ $item->description }}@if($item->detail)<br><i>{{ $item->detail }}</i>@endif</td>
                <td class="iv-num">{{ $number($item->quantity) }}@if($item->unit) {{ $item->unit }}@endif</td>
                <td class="iv-num">{{ $vnd($item->unit_price) }}</td>
                <td class="iv-num">{{ $vnd($item->amount) }}</td>
            </tr>
        @endforeach
        <tr>
            <td class="iv-total" colspan="4">TỔNG CỘNG</td>
            <td class="iv-total">{{ $vnd($invoice->total) }}</td>
        </tr>
        @if($invoice->paid_amount > 0)
            <tr>
                <td class="iv-num" colspan="4">Đã thanh toán</td>
                <td class="iv-num">{{ $vnd($invoice->paid_amount) }}</td>
            </tr>
            <tr>
                <td class="iv-total" colspan="4">CÒN PHẢI THU</td>
                <td class="iv-total">{{ $vnd($invoice->remaining()) }}</td>
            </tr>
        @endif
    </table>

    <p class="iv-p"><i>Bằng chữ: {{ \App\Models\ContractDocument::amountInWords(max(0, $invoice->total - $invoice->paid_amount)) }}.</i></p>
    @if($invoice->note)<p class="iv-p"><b>Ghi chú:</b> {{ $invoice->note }}</p>@endif
</div>
</body>
</html>
