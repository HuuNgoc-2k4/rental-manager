{{--
    Phiếu thu và công nợ của hợp đồng đang hiệu lực trên chi tiết phòng.

    @param \App\Models\Contract $contract
    @param \Illuminate\Support\Collection $invoices phiếu thu hợp đồng (mới nhất trước, không gồm đã hủy)
--}}
@php
    $vnd = fn ($amount) => number_format((int) $amount, 0, ',', '.').' đ';
    $defaultPeriod = now()->subMonthNoOverflow()->format('Y-m');
@endphp
<div id="invoices" class="card p-4 sm:p-5 space-y-3 scroll-mt-4">
    <div class="flex items-center justify-between gap-3">
        <h2 class="font-bold text-slate-900">Phiếu thu</h2>
        @if($invoices->isNotEmpty())
            <a href="{{ route('manage.invoices.index', ['period' => $invoices->first()->period]) }}" class="text-sm font-semibold text-indigo-600 hover:underline">Xem tất cả</a>
        @endif
    </div>

    @if(!$contract->document?->isApproved())
        <p class="text-sm text-slate-500 break-words">Cần lập hợp đồng và được chủ hộ duyệt trước khi lập phiếu thu.</p>
    @else
        <form method="POST" action="{{ route('manage.contracts.invoices.store', $contract) }}" onsubmit="window.showGlobalLoading()" class="flex gap-2">
            @csrf
            <label for="invoice-period" class="sr-only">Kỳ phiếu thu</label>
            <input type="month" id="invoice-period" name="period" required value="{{ $defaultPeriod }}" max="{{ now()->format('Y-m') }}" class="form-input flex-1 min-w-0">
            <button type="submit" class="btn btn-primary shrink-0"><i data-lucide="plus" class="w-4 h-4"></i> Lập phiếu thu</button>
        </form>
    @endif

    @if($invoices->isEmpty())
        <p class="text-sm text-slate-500 text-center py-2">Chưa có phiếu thu nào.</p>
    @else
        <div class="divide-y divide-slate-100 border-t border-slate-100">
            @foreach($invoices->take(6) as $invoice)
                @php $status = \App\Enums\Invoice\InvoiceStatus::from($invoice->status); @endphp
                <a href="{{ route('manage.invoices.show', $invoice) }}" class="flex items-center gap-3 py-3 min-h-[52px] hover:bg-slate-50 -mx-4 px-4 sm:-mx-5 sm:px-5">
                    <div class="min-w-0 flex-1">
                        <p class="text-sm font-semibold text-slate-900">Kỳ {{ $invoice->periodLabel() }}</p>
                        <span class="badge {{ $status->color() }} mt-1">{{ $status->label() }}</span>
                    </div>
                    <div class="text-right shrink-0">
                        <p class="text-sm font-bold text-slate-900 tabular-nums">{{ $vnd($invoice->total) }}</p>
                        @if($invoice->remaining() > 0)<p class="text-xs font-semibold text-rose-600 tabular-nums">Còn {{ $vnd($invoice->remaining()) }}</p>@endif
                    </div>
                </a>
            @endforeach
        </div>
    @endif
</div>
