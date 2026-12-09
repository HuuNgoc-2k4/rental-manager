{{--
    Thẻ công nợ ở "Phòng của tôi" (chỉ đọc).

    @param array{remaining: int, overdue_days: int, count: int} $billing
--}}
@php
    $vnd = fn ($amount) => number_format((int) $amount, 0, ',', '.').' đ';
    $owes = $billing['remaining'] > 0;
    $overdue = $billing['overdue_days'] > 0;
@endphp
@if($billing['count'] > 0)
    <a href="{{ route('member.invoices.index') }}" class="card p-4 flex items-center gap-3 hover:border-indigo-200 transition-colors {{ $overdue ? 'border-rose-200 bg-rose-50/40' : '' }}">
        <span class="w-10 h-10 rounded-xl flex items-center justify-center shrink-0 {{ $overdue ? 'bg-rose-100 text-rose-600' : ($owes ? 'bg-amber-100 text-amber-600' : 'bg-emerald-50 text-emerald-600') }}"><i data-lucide="receipt-text" class="w-5 h-5"></i></span>
        <div class="min-w-0 flex-1">
            <p class="text-sm font-bold text-slate-800">Phiếu thu & công nợ</p>
            <p class="text-xs font-semibold mt-0.5 break-words {{ $overdue ? 'text-rose-600' : 'text-slate-500' }}">
                @if($overdue) Quá hạn {{ $billing['overdue_days'] }} ngày
                @elseif($owes) Còn nợ, chưa đến hạn
                @else Bạn đã thanh toán đủ @endif
            </p>
        </div>
        @if($owes)<p class="text-base font-bold tabular-nums shrink-0 {{ $overdue ? 'text-rose-600' : 'text-slate-900' }}">{{ $vnd($billing['remaining']) }}</p>@endif
        <i data-lucide="chevron-right" class="w-5 h-5 text-slate-300 shrink-0"></i>
    </a>
@endif
