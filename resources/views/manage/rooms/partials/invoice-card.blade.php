{{--
    Phiếu thu và công nợ của hợp đồng đang hiệu lực trên chi tiết phòng.

    @param \App\Models\Contract $contract
    @param \Illuminate\Support\Collection $invoices phiếu thu hợp đồng (mới nhất trước, không gồm đã hủy)
--}}
@php
    $vnd = fn ($amount) => number_format((int) $amount, 0, ',', '.').' đ';
    $defaultPeriod = now()->subMonthNoOverflow()->format('Y-m');
@endphp
<div id="invoices" class="card overflow-hidden scroll-mt-4">
    <div class="card-header">
        <h2 class="text-sm font-bold text-slate-900">Phiếu thu</h2>
        @if($invoices->isNotEmpty())
            <a href="{{ route('manage.meter-readings.index', ['period' => $invoices->first()->period]) }}#room-{{ $contract->room_id }}" class="text-xs font-semibold text-indigo-600 hover:text-indigo-700">Mở Thu tiền</a>
        @endif
    </div>

    <div class="p-4 border-b border-slate-100">
        @if(!$contract->document?->isApproved())
            <p class="text-xs text-slate-500 break-words">Cần hợp đồng được chủ hộ duyệt để lập phiếu thu.</p>
        @else
            <form method="POST" action="{{ route('manage.contracts.invoices.store', $contract) }}" onsubmit="window.showGlobalLoading()" class="flex gap-2">
                @csrf
                <label for="invoice-period" class="sr-only">Kỳ phiếu thu</label>
                <input type="month" id="invoice-period" name="period" required value="{{ $defaultPeriod }}" max="{{ now()->format('Y-m') }}" class="form-input flex-1 sm:max-w-[13rem] min-w-0">
                <button type="submit" class="btn btn-primary shrink-0"><i data-lucide="plus" class="w-4 h-4"></i> Lập phiếu thu</button>
            </form>
        @endif
    </div>

    @if($invoices->isEmpty())
        <p class="text-sm text-slate-400 text-center py-6">Chưa có phiếu thu.</p>
    @else
        <div class="divide-y divide-slate-100">
            @foreach($invoices->take(6) as $invoice)
                @php $status = \App\Enums\Invoice\InvoiceStatus::from($invoice->status); @endphp
                <a href="{{ route('manage.invoices.show', $invoice) }}" class="flex items-center gap-3 px-4 py-3 min-h-[52px] hover:bg-slate-50 transition-colors">
                    <div class="min-w-0 flex-1 flex items-center gap-2 flex-wrap">
                        <span class="text-sm font-semibold text-slate-900">Kỳ {{ $invoice->periodLabel() }}</span>
                        <span class="badge {{ $status->color() }}">{{ $status->label() }}</span>
                    </div>
                    <div class="text-right shrink-0">
                        <p class="text-sm font-semibold text-slate-900 tabular-nums">{{ $vnd($invoice->total) }}</p>
                        @if($invoice->remaining() > 0)<p class="text-xs font-medium text-rose-600 tabular-nums">Còn {{ $vnd($invoice->remaining()) }}</p>@endif
                    </div>
                    <i data-lucide="chevron-right" class="w-4 h-4 text-slate-300 shrink-0"></i>
                </a>
            @endforeach
        </div>
    @endif
</div>
