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
    <div class="flex items-center gap-2">
        <i data-lucide="qr-code" class="w-4 h-4 text-indigo-500"></i>
        <p class="section-label">Quét mã để thanh toán</p>
    </div>
    <img src="{{ $qr['image'] }}" alt="Mã QR thanh toán {{ $vnd($qr['amount']) }}" class="mx-auto w-full max-w-[240px] rounded-xl border border-slate-200">
    <p class="text-center text-xs font-semibold text-slate-500">Mở app {{ $qr['bank_name'] }} hoặc app ngân hàng bất kỳ → quét QR. Số tiền và nội dung đã điền sẵn.</p>
    <dl class="space-y-1">
        <div class="flex justify-between gap-3 text-xs font-semibold text-slate-500"><dt>{{ $qr['account_type'] === 'wallet' ? 'Ví' : 'Ngân hàng' }}</dt><dd class="font-bold text-slate-800 text-right break-words min-w-0">{{ $qr['bank_name'] }}</dd></div>
        @foreach($rows as $row)
            <div class="flex items-center justify-between gap-3 text-xs font-semibold text-slate-500 min-h-[36px]">
                <dt class="shrink-0">{{ $row['label'] }}</dt>
                <dd class="flex items-center gap-1 min-w-0">
                    <span class="font-bold text-slate-800 text-right break-words min-w-0">{{ $row['value'] }}</span>
                    @if($row['copy'])
                        <button type="button" onclick="window.copyText(@js($row['copy']))" aria-label="Sao chép {{ $row['label'] }}" class="btn-icon shrink-0 text-slate-400 hover:text-indigo-600"><i data-lucide="copy" class="w-4 h-4"></i></button>
                    @endif
                </dd>
            </div>
        @endforeach
    </dl>
</div>
