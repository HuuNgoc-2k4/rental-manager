{{--
    Thẻ phiếu thu / công nợ của hợp đồng đang hiệu lực trên chi tiết phòng.

    @param \App\Models\Contract $contract
    @param \Illuminate\Support\Collection $invoices phiếu thu hợp đồng (mới nhất trước, không gồm đã hủy)
--}}
@php
    $vnd = fn ($amount) => number_format((int) $amount, 0, ',', '.').' đ';
    $debt = $invoices->sum(fn ($invoice) => $invoice->remaining());
    $overdueDays = $invoices->max(fn ($invoice) => $invoice->overdueDays());
    $defaultPeriod = now()->subMonthNoOverflow()->format('Y-m');
@endphp
<div class="lg:col-span-2 card p-4 sm:p-5 space-y-4">
    <div class="flex items-center gap-2">
        <i data-lucide="receipt-text" class="w-4 h-4 text-indigo-500"></i>
        <p class="section-label flex-1">Phiếu thu & công nợ</p>
    </div>

    @if($debt > 0)
        <div class="flex items-center justify-between gap-3 rounded-xl p-3 {{ $overdueDays > 0 ? 'bg-rose-50' : 'bg-amber-50' }}">
            <p class="text-sm font-bold {{ $overdueDays > 0 ? 'text-rose-700' : 'text-amber-700' }}">Còn nợ{{ $overdueDays > 0 ? ' · quá hạn '.$overdueDays.' ngày' : '' }}</p>
            <p class="text-base font-bold tabular-nums {{ $overdueDays > 0 ? 'text-rose-700' : 'text-amber-700' }}">{{ $vnd($debt) }}</p>
        </div>
    @endif

    @if(!$contract->document?->isApproved())
        <p class="text-xs text-slate-500 font-medium rounded-xl bg-slate-50 p-3 break-words">Phiếu thu được lập từ văn bản hợp đồng đã duyệt. Hãy lập hợp đồng và để chủ hộ duyệt trước.</p>
    @else
        <form method="POST" action="{{ route('manage.contracts.invoices.store', $contract) }}" onsubmit="window.showGlobalLoading()" class="flex gap-2">
            @csrf
            <label for="invoice-period" class="sr-only">Kỳ phiếu thu</label>
            <input type="month" id="invoice-period" name="period" required value="{{ $defaultPeriod }}" max="{{ now()->format('Y-m') }}" class="form-input flex-1 min-w-0">
            <button type="submit" class="btn btn-primary shrink-0"><i data-lucide="plus" class="w-4 h-4"></i> Lập phiếu thu</button>
        </form>
    @endif

    @if($invoices->isEmpty())
        <p class="text-sm font-semibold text-slate-400 text-center py-2">Chưa có phiếu thu nào.</p>
    @else
        <div class="space-y-2">
            @foreach($invoices->take(6) as $invoice)
                @php $status = \App\Enums\Invoice\InvoiceStatus::from($invoice->status); @endphp
                <a href="{{ route('manage.invoices.show', $invoice) }}" class="flex items-center gap-3 rounded-xl border border-slate-200 bg-white p-3 hover:border-indigo-200 transition-colors">
                    <div class="min-w-0 flex-1">
                        <p class="text-sm font-bold text-slate-800">Kỳ {{ $invoice->periodLabel() }}</p>
                        <span class="badge {{ $status->color() }} mt-1">{{ $status->label() }}</span>
                    </div>
                    <div class="text-right shrink-0">
                        <p class="text-sm font-bold text-slate-900 tabular-nums">{{ $vnd($invoice->total) }}</p>
                        @if($invoice->remaining() > 0)<p class="text-xs font-semibold text-rose-600 tabular-nums">Còn {{ $vnd($invoice->remaining()) }}</p>@endif
                    </div>
                </a>
            @endforeach
        </div>
        <a href="{{ route('manage.invoices.index', ['period' => $invoices->first()->period]) }}" class="text-xs font-bold text-indigo-600 hover:underline">Xem tất cả phiếu thu →</a>
    @endif
</div>
