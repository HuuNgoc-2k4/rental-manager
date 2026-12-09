{{--
    Biên lai (mPDF).

    @param \App\Models\Payment $payment (đã nạp invoice.room.property, invoice.contract.document, chủ hộ, receiver)
    @param string $fontFamily
--}}
@php
    $vnd = fn ($amount) => number_format((int) $amount, 0, ',', '.');
    $invoice = $payment->invoice;
    $owner = $invoice->contract->contractTenants->first()?->tenant;
    $landlord = $invoice->contract->document?->landlord ?? [];
@endphp
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <title>Biên lai {{ $payment->code }}</title>
    <style>
        .rc-root { font-family: {!! $fontFamily !!}; font-size: 13pt; color: #000; }
        .rc-title { text-align: center; font-weight: bold; font-size: 20pt; margin: 0; }
        .rc-sub { text-align: center; margin: 0 0 14pt; }
        .rc-p { margin: 0 0 6pt; }
        .rc-sign { width: 100%; border-collapse: collapse; margin-top: 24pt; }
        .rc-sign-cell { font-size: 13pt; width: 50%; text-align: center; vertical-align: top; }
    </style>
</head>
<body>
<div class="rc-root">
    <p class="rc-title">BIÊN LAI</p>
    <p class="rc-sub">Số {{ $payment->code }} · ngày {{ $payment->paid_at->format('d/m/Y') }}</p>

    <p class="rc-p"><b>Người nộp tiền:</b> {{ $owner?->full_name ?? '—' }} (phòng {{ $invoice->room->name }}, {{ $invoice->room->property->name }})</p>
    <p class="rc-p"><b>Lý do:</b> Thanh toán phiếu thu {{ $invoice->code }} (kỳ {{ $invoice->periodLabel() }})@if($payment->note) — {{ $payment->note }}@endif</p>
    <p class="rc-p"><b>Số tiền:</b> {{ $vnd($payment->amount) }} đồng</p>
    <p class="rc-p"><i>Bằng chữ: {{ \App\Models\ContractDocument::amountInWords($payment->amount) }}.</i></p>
    <p class="rc-p"><b>Hình thức:</b> {{ \App\Enums\Payment\PaymentMethod::tryFrom($payment->method)?->label() }}</p>
    <p class="rc-p"><b>Phiếu thu còn nợ tính đến nay:</b> {{ $vnd($invoice->remaining()) }} đồng</p>

    <table class="rc-sign">
        <tr>
            <td class="rc-sign-cell"><b>Người nộp tiền</b><br><i>(Ký, ghi rõ họ tên)</i></td>
            <td class="rc-sign-cell"><b>Người thu tiền</b><br><i>(Ký, ghi rõ họ tên)</i><br><br><br><br>{{ $landlord['full_name'] ?? $payment->receiver?->name }}</td>
        </tr>
    </table>
</div>
</body>
</html>
