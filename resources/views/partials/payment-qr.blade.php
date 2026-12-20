{{--
    Mã QR thanh toán của phiếu thu (dùng chung admin và cổng hộ thuê).

    @param array{image: string, bank_name: string, account_type: string, account_number: string, account_name: string, amount: int, content: string} $qr
--}}
@php
    $vnd = fn ($amount) => number_format((int) $amount, 0, ',', '.').' đ';
    $rows = [
        ['label' => $qr['account_type'] === 'wallet' ? 'SĐT ví' : 'Số tài khoản', 'value' => $qr['account_number'], 'copy' => $qr['account_number']],
        ['label' => 'Chủ tài khoản', 'value' => $qr['account_name'], 'copy' => null],
        ['label' => 'Số tiền', 'value' => $vnd($qr['amount']), 'copy' => (string) $qr['amount']],
        ['label' => 'Nội dung', 'value' => $qr['content'], 'copy' => $qr['content']]
    ];
@endphp
<div class="card p-4 sm:p-5 space-y-3">
    <p class="text-sm font-semibold text-slate-900">Quét mã thanh toán</p>
    <img src="{{ $qr['image'] }}" alt="Mã QR thanh toán {{ $vnd($qr['amount']) }}" class="mx-auto w-full max-w-[200px] rounded-lg border border-slate-200">
    <dl class="divide-y divide-slate-100 text-xs">
        <div class="flex justify-between gap-3 py-2 text-slate-500"><dt>{{ $qr['account_type'] === 'wallet' ? 'Ví' : 'Ngân hàng' }}</dt><dd class="font-semibold text-slate-900 text-right break-words min-w-0">{{ $qr['bank_name'] }}</dd></div>
        @foreach($rows as $row)
            <div class="flex items-center justify-between gap-2 py-1 text-slate-500 min-h-[38px]">
                <dt class="shrink-0">{{ $row['label'] }}</dt>
                <dd class="flex items-center gap-1 min-w-0">
                    <span class="font-semibold text-slate-900 text-right break-words min-w-0 tabular-nums">{{ $row['value'] }}</span>
                    @if($row['copy'])
                        <button type="button" onclick="window.copyText(@js($row['copy']))" aria-label="Sao chép {{ $row['label'] }}" class="btn-icon shrink-0 text-slate-400 hover:text-indigo-600 hover:bg-indigo-50"><i data-lucide="copy" class="w-3.5 h-3.5"></i></button>
                    @endif
                </dd>
            </div>
        @endforeach
    </dl>
</div>
