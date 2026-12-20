@extends('layouts.app')

@php
    $vnd = fn ($amount) => number_format((int) $amount, 0, ',', '.').' đ';
    $settlement = $overview['settlement'];
    $deposit = $overview['deposit'];
    $debt = $overview['debt'];
    $invoices = $overview['invoices'];
    $room = $contract->room;
    $breadcrumbs = [['name' => 'Công nợ', 'url' => route('manage.debts.index')], ['name' => 'Tất toán phòng '.$room->name, 'url' => '#']];
    $finalPeriodLabel = $overview['finalPeriod'] ? \App\Models\MeterReading::periodStart($overview['finalPeriod'])->format('m/Y') : '-';
@endphp

@section('title', 'Tất toán phòng '.$room->name)
@section('subtitle', $room->property->name.' · '.($overview['owner'] ?? '-').' · trả phòng '.$contract->ended_at?->format('d/m/Y'))

@section('content')
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-4 items-start">
        <div class="lg:col-span-2 space-y-4">
            @unless($settlement)
                <div class="card p-4 sm:p-5 space-y-3">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <h2 class="text-sm font-bold text-slate-900">Phiếu thu kỳ cuối ({{ $finalPeriodLabel }})</h2>
                        <a href="{{ route('manage.meter-readings.index', ['period' => $overview['finalPeriod']]) }}#room-{{ $room->id }}" class="text-xs font-semibold text-indigo-600 hover:underline">Mở bảng chốt số</a>
                    </div>
                    <p class="text-xs text-slate-500">Chốt số điện nước kỳ cuối, lập và chốt phiếu thu trước khi tất toán cọc.</p>
                    <form method="POST" action="{{ route('manage.contracts.invoices.store', $contract) }}" onsubmit="window.showGlobalLoading()" class="flex gap-2">
                        @csrf
                        <label for="final-period" class="sr-only">Kỳ phiếu thu</label>
                        <input type="month" id="final-period" name="period" required value="{{ $overview['finalPeriod'] }}" max="{{ now()->format('Y-m') }}" class="form-input flex-1 sm:max-w-[13rem] min-w-0">
                        <button type="submit" class="btn btn-primary shrink-0"><i data-lucide="plus" class="w-4 h-4"></i> Lập phiếu thu</button>
                    </form>
                </div>
            @endunless

            <div class="card overflow-hidden">
                <div class="card-header">
                    <h2 class="text-sm font-bold text-slate-900">Phiếu thu của hợp đồng</h2>
                </div>
                @if($invoices->isEmpty())
                    @include('partials.empty-state', ['icon' => 'receipt-text', 'title' => 'Chưa có phiếu thu nào'])
                @else
                    <div class="divide-y divide-slate-100">
                        @foreach($invoices as $invoice)
                            @php $status = \App\Enums\Invoice\InvoiceStatus::from($invoice->status); @endphp
                            <a href="{{ route('manage.invoices.show', $invoice) }}" class="flex items-center gap-3 px-4 py-3 hover:bg-slate-50 transition-colors">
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
        </div>

        {{-- Tất toán cọc --}}
        <div class="card p-4 sm:p-5 space-y-4">
            <h2 class="text-sm font-bold text-slate-900">Tất toán tiền cọc</h2>

            @if($settlement)
                <dl class="divide-y divide-slate-100 text-sm">
                    <div class="flex justify-between gap-3 py-2 first:pt-0"><dt class="text-slate-500">Tiền cọc</dt><dd class="font-semibold text-slate-900 tabular-nums">{{ $vnd($settlement->deposit_amount) }}</dd></div>
                    <div class="flex justify-between gap-3 py-2"><dt class="text-slate-500">Trừ nợ phiếu thu</dt><dd class="font-semibold text-slate-900 tabular-nums">- {{ $vnd($settlement->debt_deducted) }}</dd></div>
                    <div class="flex justify-between gap-3 py-2"><dt class="text-slate-500">Trừ hư hỏng</dt><dd class="font-semibold text-slate-900 tabular-nums">- {{ $vnd($settlement->damage_deducted) }}</dd></div>
                    <div class="flex justify-between gap-3 py-2"><dt class="font-semibold text-slate-700">Hoàn lại khách</dt><dd class="font-bold text-emerald-700 tabular-nums">{{ $vnd($settlement->refund_amount) }}</dd></div>
                    @if($settlement->shortfall > 0)
                        <div class="flex justify-between gap-3 py-2 last:pb-0"><dt class="font-semibold text-slate-700">Khách còn thiếu</dt><dd class="font-bold text-rose-600 tabular-nums">{{ $vnd($settlement->shortfall) }}</dd></div>
                    @endif
                </dl>
                @if($settlement->damage_note)<p class="text-xs text-slate-500 break-words">Hư hỏng: {{ $settlement->damage_note }}</p>@endif
                <p class="text-xs text-slate-400">Đã tất toán lúc {{ $settlement->settled_at->format('H:i d/m/Y') }}.</p>
            @else
                <form id="settle-form" method="POST" action="{{ route('manage.contracts.settlement.store', $contract) }}" onsubmit="window.showGlobalLoading()" class="space-y-3.5"
                      data-deposit="{{ $deposit }}" data-debt="{{ $debt }}">
                    @csrf
                    <dl class="divide-y divide-slate-100 text-sm">
                        <div class="flex justify-between gap-3 py-2 first:pt-0"><dt class="text-slate-500">Tiền cọc</dt><dd class="font-semibold text-slate-900 tabular-nums">{{ $vnd($deposit) }}</dd></div>
                        <div class="flex justify-between gap-3 py-2"><dt class="text-slate-500">Nợ còn lại</dt><dd class="font-semibold text-rose-600 tabular-nums">{{ $vnd($debt) }}</dd></div>
                    </dl>
                    <div>
                        <label for="damage_amount" class="form-label">Tiền hư hỏng (đ)</label>
                        <input type="number" inputmode="numeric" step="1" min="0" id="damage_amount" name="damage_amount" value="{{ old('damage_amount', 0) }}" class="form-input tabular-nums">
                    </div>
                    <div>
                        <label for="damage_note" class="form-label">Ghi chú hư hỏng</label>
                        <input type="text" id="damage_note" name="damage_note" maxlength="500" value="{{ old('damage_note') }}" class="form-input" placeholder="VD: Hỏng khóa cửa">
                    </div>
                    <label class="flex items-center gap-2.5 min-h-[40px] text-sm text-slate-700 cursor-pointer">
                        <input type="checkbox" name="lock_accounts" value="1" checked class="form-check">
                        <span class="min-w-0">Khóa tài khoản cả hộ</span>
                    </label>
                    <div class="rounded-lg bg-slate-50 border border-slate-100 p-3 space-y-1.5 text-sm">
                        <div class="flex justify-between gap-3"><span class="text-slate-600">Hoàn lại khách</span><b id="preview-refund" class="text-emerald-700 tabular-nums">-</b></div>
                        <div class="flex justify-between gap-3"><span class="text-slate-600">Khách còn thiếu</span><b id="preview-shortfall" class="text-rose-600 tabular-nums">-</b></div>
                    </div>
                    @if($overview['hasDraft'])
                        <p class="text-xs font-medium text-amber-800 rounded-lg bg-amber-50 border border-amber-200 p-3">Còn phiếu thu nháp, hãy chốt hoặc hủy trước.</p>
                    @endif
                    <button type="button" onclick="window.settleContract()" class="btn btn-primary w-full"><i data-lucide="badge-check" class="w-4 h-4"></i> Tất toán</button>
                </form>
            @endif
        </div>
    </div>
@endsection

@push('scripts')
    @unless($settlement)
        <script>
            const form = document.getElementById('settle-form');
            const deposit = parseInt(form.dataset.deposit);
            const debt = parseInt(form.dataset.debt);

            const preview = function () {
                const damage = Math.max(0, parseInt(document.getElementById('damage_amount').value) || 0);
                const debtDeducted = Math.min(deposit, debt);
                const damageDeducted = Math.min(damage, deposit - debtDeducted);
                document.getElementById('preview-refund').textContent = window.formatVnd(deposit - debtDeducted - damageDeducted);
                document.getElementById('preview-shortfall').textContent = window.formatVnd((debt - debtDeducted) + (damage - damageDeducted));
            };

            document.getElementById('damage_amount').addEventListener('input', preview);
            preview();

            window.settleContract = function () {
                window.confirmSubmit('settle-form', { title: 'Tất toán hợp đồng?', html: '<p class="text-sm text-slate-600 break-words">Tiền cọc sẽ trừ vào nợ và hư hỏng, thao tác không hoàn tác được.</p>', confirmText: 'Tất toán' });
            };
        </script>
    @endunless
@endpush
