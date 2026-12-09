@extends('layouts.app')

@php
    $vnd = fn ($amount) => number_format((int) $amount, 0, ',', '.').' đ';
    $settlement = $overview['settlement'];
    $deposit = $overview['deposit'];
    $debt = $overview['debt'];
    $invoices = $overview['invoices'];
    $room = $contract->room;
    $breadcrumbs = [['name' => 'Công nợ', 'url' => route('manage.debts.index')], ['name' => 'Tất toán phòng '.$room->name, 'url' => '#']];
@endphp

@section('title', 'Tất toán phòng '.$room->name)
@section('subtitle', $room->property->name.' · '.($overview['owner'] ?? '—').' · trả phòng '.$contract->ended_at?->format('d/m/Y'))

@section('content')
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-4 sm:gap-5 items-start">
        {{-- Các bước + phiếu thu --}}
        <div class="lg:col-span-2 space-y-4 sm:space-y-5">
            <div class="card p-4 sm:p-5 space-y-4">
                <div class="flex items-center gap-2"><i data-lucide="list-checks" class="w-4 h-4 text-indigo-500"></i><p class="section-label">Các bước</p></div>
                <ol class="space-y-3 text-sm font-medium text-slate-600">
                    <li class="flex gap-3"><span class="w-6 h-6 rounded-full bg-indigo-50 text-indigo-700 text-xs font-bold flex items-center justify-center shrink-0">1</span>
                        <span class="min-w-0 break-words">Chốt chỉ số điện nước cuối cùng của phòng (kỳ {{ $overview['finalPeriod'] ? \App\Models\MeterReading::periodStart($overview['finalPeriod'])->format('m/Y') : '—' }}).
                            <a href="{{ route('manage.meter-readings.index', ['period' => $overview['finalPeriod']]) }}#room-{{ $room->id }}" class="font-bold text-indigo-600 hover:underline">Mở bảng chốt số →</a></span></li>
                    <li class="flex gap-3"><span class="w-6 h-6 rounded-full bg-indigo-50 text-indigo-700 text-xs font-bold flex items-center justify-center shrink-0">2</span>
                        <span class="min-w-0">Lập và chốt phiếu thu kỳ cuối (tiền phòng tính theo số ngày ở thực tế).</span></li>
                    <li class="flex gap-3"><span class="w-6 h-6 rounded-full bg-indigo-50 text-indigo-700 text-xs font-bold flex items-center justify-center shrink-0">3</span>
                        <span class="min-w-0">Thu nợ còn lại hoặc tất toán: trừ nợ và hư hỏng vào tiền cọc, hoàn phần còn lại.</span></li>
                </ol>
                @unless($settlement)
                    <form method="POST" action="{{ route('manage.contracts.invoices.store', $contract) }}" onsubmit="window.showGlobalLoading()" class="flex gap-2">
                        @csrf
                        <label for="final-period" class="sr-only">Kỳ phiếu thu</label>
                        <input type="month" id="final-period" name="period" required value="{{ $overview['finalPeriod'] }}" max="{{ now()->format('Y-m') }}" class="form-input flex-1 min-w-0">
                        <button type="submit" class="btn btn-primary shrink-0"><i data-lucide="plus" class="w-4 h-4"></i> Lập phiếu thu</button>
                    </form>
                @endunless
            </div>

            <div class="card p-4 sm:p-5 space-y-3">
                <div class="flex items-center gap-2"><i data-lucide="receipt-text" class="w-4 h-4 text-indigo-500"></i><p class="section-label">Phiếu thu của hợp đồng</p></div>
                @forelse($invoices as $invoice)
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
                @empty
                    <p class="text-sm font-semibold text-slate-400 text-center py-2">Chưa có phiếu thu nào.</p>
                @endforelse
            </div>
        </div>

        {{-- Tất toán cọc --}}
        <div class="card p-4 sm:p-5 space-y-4">
            <div class="flex items-center gap-2"><i data-lucide="piggy-bank" class="w-4 h-4 text-indigo-500"></i><p class="section-label">Tất toán tiền cọc</p></div>

            @if($settlement)
                <dl class="space-y-2 text-sm font-semibold text-slate-500">
                    <div class="flex justify-between gap-3"><dt>Tiền cọc</dt><dd class="font-bold text-slate-800 tabular-nums">{{ $vnd($settlement->deposit_amount) }}</dd></div>
                    <div class="flex justify-between gap-3"><dt>Trừ nợ phiếu thu</dt><dd class="font-bold text-slate-800 tabular-nums">− {{ $vnd($settlement->debt_deducted) }}</dd></div>
                    <div class="flex justify-between gap-3"><dt>Trừ hư hỏng</dt><dd class="font-bold text-slate-800 tabular-nums">− {{ $vnd($settlement->damage_deducted) }}</dd></div>
                    <div class="flex justify-between gap-3 border-t border-slate-100 pt-2"><dt>Hoàn lại khách</dt><dd class="font-bold text-emerald-600 tabular-nums">{{ $vnd($settlement->refund_amount) }}</dd></div>
                    @if($settlement->shortfall > 0)
                        <div class="flex justify-between gap-3"><dt>Khách còn thiếu</dt><dd class="font-bold text-rose-600 tabular-nums">{{ $vnd($settlement->shortfall) }}</dd></div>
                    @endif
                </dl>
                @if($settlement->damage_note)<p class="text-xs text-slate-500 font-medium break-words">Hư hỏng: {{ $settlement->damage_note }}</p>@endif
                <p class="text-xs text-slate-400 font-semibold">Tất toán lúc {{ $settlement->settled_at->format('H:i d/m/Y') }}.</p>
            @else
                <form id="settle-form" method="POST" action="{{ route('manage.contracts.settlement.store', $contract) }}" onsubmit="window.showGlobalLoading()" class="space-y-4"
                      data-deposit="{{ $deposit }}" data-debt="{{ $debt }}">
                    @csrf
                    <dl class="space-y-2 text-sm font-semibold text-slate-500">
                        <div class="flex justify-between gap-3"><dt>Tiền cọc (theo hợp đồng)</dt><dd class="font-bold text-slate-800 tabular-nums">{{ $vnd($deposit) }}</dd></div>
                        <div class="flex justify-between gap-3"><dt>Nợ phiếu thu còn lại</dt><dd class="font-bold text-rose-600 tabular-nums">{{ $vnd($debt) }}</dd></div>
                    </dl>
                    <div>
                        <label for="damage_amount" class="form-label">Tiền hư hỏng (đ)</label>
                        <input type="number" inputmode="numeric" step="1" min="0" id="damage_amount" name="damage_amount" value="{{ old('damage_amount', 0) }}" class="form-input tabular-nums">
                    </div>
                    <div>
                        <label for="damage_note" class="form-label">Ghi chú hư hỏng</label>
                        <input type="text" id="damage_note" name="damage_note" maxlength="500" value="{{ old('damage_note') }}" class="form-input" placeholder="VD: Hỏng khóa cửa, vỡ gương">
                    </div>
                    <label class="flex items-start gap-3 min-h-[44px] text-sm font-semibold text-slate-600">
                        <input type="checkbox" name="lock_accounts" value="1" checked class="mt-1 w-4 h-4 rounded border-slate-300">
                        <span class="min-w-0">Khóa tài khoản cả hộ sau khi tất toán</span>
                    </label>
                    <div class="rounded-xl bg-slate-50 p-3 space-y-1 text-sm font-semibold">
                        <div class="flex justify-between gap-3"><span class="text-slate-500">Hoàn lại khách</span><b id="preview-refund" class="text-emerald-600 tabular-nums">—</b></div>
                        <div class="flex justify-between gap-3"><span class="text-slate-500">Khách còn thiếu</span><b id="preview-shortfall" class="text-rose-600 tabular-nums">—</b></div>
                    </div>
                    @if($overview['hasDraft'])
                        <p class="text-xs font-semibold text-amber-700 rounded-xl bg-amber-50 p-3">Còn phiếu thu nháp. Hãy chốt hoặc hủy trước khi tất toán.</p>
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

            // Xem trước đúng công thức của service: nợ trừ trước, rồi hư hỏng, còn lại hoàn khách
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
                window.confirmSubmit('settle-form', { title: 'Tất toán hợp đồng?', html: '<p class="text-sm text-slate-600 break-words">Tiền cọc được trừ vào phiếu thu còn nợ và hư hỏng. Không hoàn tác được.</p>', confirmText: 'Tất toán' });
            };
        </script>
    @endunless
@endpush
