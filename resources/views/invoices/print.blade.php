{{--
    Phiếu thu tiền phòng dạng in (mPDF) — một phiếu gộp mọi khoản của phòng trong kỳ, kèm mã QR thanh toán.
    Trang đứng riêng, chỉ dùng selector class đơn.

    @param \App\Models\Invoice $invoice (đã nạp items, room.property, contract.document, chủ hộ)
    @param array|null $qr xem PaymentQrService::forInvoice (null = không có QR)
    @param string $fontFamily
--}}
@php
    $vnd = fn ($amount) => number_format((int) $amount, 0, ',', '.');
    $number = fn ($value) => rtrim(rtrim(number_format((float) $value, 3, ',', '.'), '0'), ',');
    $document = $invoice->contract->document;
    $owner = $invoice->contract->contractTenants->first()?->tenant;
    $landlord = $document?->landlord ?? [];
    $isDraft = \App\Enums\Invoice\InvoiceStatus::isDraft($invoice->status);
    $remaining = $invoice->remaining();
@endphp
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <title>Phiếu thu {{ $invoice->code }}</title>
    <style>
        .iv-root { font-family: {!! $fontFamily !!}; font-size: 12pt; color: #000; }
        .iv-title { text-align: center; font-weight: bold; font-size: 19pt; margin: 0; }
        .iv-sub { text-align: center; margin: 0 0 12pt; }
        .iv-p { margin: 0 0 3pt; }
        .iv-table { width: 100%; border-collapse: collapse; margin: 8pt 0; }
        .iv-td { font-size: 12pt; border-bottom: 1px solid #999; padding: 4pt 4pt; vertical-align: top; }
        .iv-num { font-size: 12pt; border-bottom: 1px solid #999; padding: 4pt 4pt; text-align: right; white-space: nowrap; vertical-align: top; }
        .iv-total { font-size: 14pt; padding: 5pt 4pt; text-align: right; font-weight: bold; }
        .iv-draft { text-align: center; color: #b91c1c; font-weight: bold; margin: 0 0 6pt; }
        .iv-pay { width: 100%; border: 1px solid #000; border-collapse: collapse; margin-top: 10pt; }
        .iv-pay-qr { width: 52mm; padding: 4pt; text-align: center; vertical-align: middle; }
        .iv-pay-info { padding: 6pt 8pt; vertical-align: middle; font-size: 12pt; }
    </style>
</head>
<body>
<div class="iv-root">
    @if($isDraft)<p class="iv-draft">BẢN NHÁP — CHƯA CHỐT</p>@endif
    <p class="iv-title">PHIẾU THU TIỀN PHÒNG</p>
    <p class="iv-sub">Tháng {{ $invoice->periodLabel() }} · Số {{ $invoice->code }}</p>

    <p class="iv-p"><b>Phòng:</b> {{ $invoice->room->name }} — {{ $invoice->room->property->name }}, {{ $invoice->room->property->address }}</p>
    <p class="iv-p"><b>Người thuê:</b> {{ $owner?->full_name ?? '—' }}@if($owner?->phone) · ĐT {{ $owner->phone }}@endif</p>
    <p class="iv-p"><b>Chủ trọ:</b> {{ $landlord['full_name'] ?? '—' }}@if(!empty($landlord['phone'])) · ĐT {{ $landlord['phone'] }}@endif</p>
    <p class="iv-p"><b>Tính tiền:</b> {{ $invoice->period_start->format('d/m/Y') }} – {{ $invoice->period_end->format('d/m/Y') }} · <b>Hạn nộp:</b> {{ $invoice->due_date->format('d/m/Y') }}</p>

    <table class="iv-table">
        @foreach($invoice->items as $item)
            <tr>
                <td class="iv-td">
                    {{ $item->description }}
                    @if($item->detail)<br><i>{{ $item->detail }}</i>@endif
                    @if((float) $item->quantity !== 1.0 || $item->unit)<br><i>{{ $number($item->quantity) }}@if($item->unit) {{ $item->unit }}@endif × {{ $vnd($item->unit_price) }}</i>@endif
                </td>
                <td class="iv-num">{{ $vnd($item->amount) }}</td>
            </tr>
        @endforeach
        <tr>
            <td class="iv-total">TỔNG CỘNG</td>
            <td class="iv-total">{{ $vnd($invoice->total) }}</td>
        </tr>
        @if($invoice->paid_amount > 0)
            <tr>
                <td class="iv-num">Đã thanh toán</td>
                <td class="iv-num">{{ $vnd($invoice->paid_amount) }}</td>
            </tr>
            <tr>
                <td class="iv-total">CÒN PHẢI THU</td>
                <td class="iv-total">{{ $vnd($remaining) }}</td>
            </tr>
        @endif
    </table>

    <p class="iv-p"><i>Bằng chữ: {{ \App\Models\ContractDocument::amountInWords(max(0, $invoice->total - $invoice->paid_amount)) }}.</i></p>
    @if($invoice->note)<p class="iv-p"><b>Ghi chú:</b> {{ $invoice->note }}</p>@endif

    @if($qr)
        <table class="iv-pay">
            <tr>
                <td class="iv-pay-qr"><img src="{{ $qr['image'] }}" width="190" height="190" alt="QR"></td>
                <td class="iv-pay-info">
                    <b>QUÉT MÃ QR ĐỂ THANH TOÁN</b><br><br>
                    {{ $qr['account_type'] === 'wallet' ? 'Ví' : 'Ngân hàng' }}: <b>{{ $qr['bank_name'] }}</b><br>
                    {{ $qr['account_type'] === 'wallet' ? 'SĐT ví' : 'Số tài khoản' }}: <b>{{ $qr['account_number'] }}</b><br>
                    Chủ tài khoản: <b>{{ $qr['account_name'] }}</b><br>
                    Số tiền: <b>{{ $vnd($qr['amount']) }} đồng</b><br>
                    Nội dung: <b>{{ $qr['content'] }}</b>
                </td>
            </tr>
        </table>
    @endif
</div>
</body>
</html>
