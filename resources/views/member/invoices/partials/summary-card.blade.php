{{--
    Thẻ thanh toán nhanh & công nợ trên trang Phòng của tôi (cổng khách thuê).

    @param array{remaining: int, overdue_days: int, count: int} $billing
--}}
@php
    $vnd = fn ($amount) => number_format((int) $amount, 0, ',', '.').' đ';
    $owes = $billing['remaining'] > 0;
    $overdue = $billing['overdue_days'] > 0;
@endphp
@if($billing['count'] > 0)
    <div class="card p-4 sm:p-5 {{ $overdue ? 'border-rose-200 bg-rose-50/50' : ($owes ? 'border-teal-200 bg-teal-50/40' : '') }}">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
            <div class="min-w-0">
                <p class="text-xs font-semibold text-slate-500">Phiếu thu và công nợ</p>
                <p class="hero-metric mt-1 {{ $overdue ? 'text-rose-600' : ($owes ? 'text-slate-900' : 'text-emerald-700') }}">
                    {{ $owes ? $vnd($billing['remaining']) : '0 đ' }}
                </p>
                <p class="text-xs mt-1 {{ $overdue ? 'text-rose-700 font-medium' : ($owes ? 'text-teal-800 font-medium' : 'text-emerald-700') }}">
                    @if($overdue) Quá hạn {{ $billing['overdue_days'] }} ngày
                    @elseif($owes) Còn nợ, chưa đến hạn
                    @else Đã thanh toán đầy đủ @endif
                    <span class="text-slate-400 font-normal">· {{ $billing['count'] }} phiếu thu</span>
                </p>
            </div>
            <a href="{{ route('member.invoices.index') }}" class="btn {{ $owes ? 'btn-primary' : 'btn-outline' }} w-full sm:w-auto shrink-0">
                <i data-lucide="{{ $owes ? 'qr-code' : 'receipt-text' }}" class="w-4 h-4"></i>
                {{ $owes ? 'Thanh toán QR' : 'Xem lịch sử' }}
            </a>
        </div>
    </div>
@endif
