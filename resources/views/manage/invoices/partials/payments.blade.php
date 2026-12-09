{{--
    Khối thu tiền của hóa đơn đã phát hành: form lập phiếu thu + lịch sử phiếu thu.

    @param \App\Models\Invoice $invoice (đã nạp allPayments)
--}}
@php
    $vnd = fn ($amount) => number_format((int) $amount, 0, ',', '.').' đ';
    $remaining = $invoice->remaining();
@endphp
<div class="card p-4 sm:p-5 space-y-4">
    <div class="flex items-center gap-2">
        <i data-lucide="hand-coins" class="w-4 h-4 text-indigo-500"></i>
        <p class="section-label">Thu tiền</p>
    </div>

    @if($remaining > 0)
        <form method="POST" action="{{ route('manage.invoices.payments.store', $invoice) }}" onsubmit="window.showGlobalLoading()" class="space-y-3">
            @csrf
            <div>
                <label for="pay-amount" class="form-label">Số tiền thu (đ)</label>
                <div class="flex gap-2">
                    <input type="number" inputmode="numeric" step="1" min="1" max="{{ $remaining }}" id="pay-amount" name="amount" required value="{{ old('amount', $remaining) }}" class="form-input tabular-nums flex-1 min-w-0">
                    <button type="button" onclick="document.getElementById('pay-amount').value = {{ $remaining }}" class="btn btn-soft shrink-0 px-4">Thu đủ</button>
                </div>
                <p class="text-[11px] text-slate-400 font-semibold mt-1 ml-1">Còn nợ {{ $vnd($remaining) }}</p>
            </div>
            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label for="pay-method" class="form-label">Hình thức</label>
                    <select id="pay-method" name="method" class="form-input">
                        @foreach([\App\Enums\Payment\PaymentMethod::Cash, \App\Enums\Payment\PaymentMethod::Transfer] as $method)
                            <option value="{{ $method->value }}" @selected(old('method') === $method->value)>{{ $method->label() }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="pay-date" class="form-label">Ngày thu</label>
                    <input type="date" id="pay-date" name="paid_at" required max="{{ now()->toDateString() }}" value="{{ old('paid_at', now()->toDateString()) }}" class="form-input">
                </div>
            </div>
            <div>
                <label for="pay-note" class="form-label">Ghi chú</label>
                <input type="text" id="pay-note" name="note" maxlength="500" value="{{ old('note') }}" class="form-input" placeholder="VD: Chuyển khoản MB, nội dung...">
            </div>
            <button type="submit" class="btn btn-success w-full"><i data-lucide="check" class="w-4 h-4"></i> Lập phiếu thu</button>
        </form>
    @else
        <p class="text-sm font-bold text-emerald-600 flex items-center gap-2"><i data-lucide="circle-check" class="w-4 h-4"></i> Hóa đơn đã thu đủ</p>
    @endif

    @if($invoice->allPayments->isNotEmpty())
        <div class="space-y-2">
            <p class="section-label">Lịch sử thu</p>
            @foreach($invoice->allPayments as $payment)
                @php $voided = $payment->isVoided(); @endphp
                <div class="rounded-xl border border-slate-200 p-3 {{ $voided ? 'bg-slate-50 opacity-70' : 'bg-white' }}">
                    <div class="flex items-start justify-between gap-3">
                        <div class="min-w-0">
                            <p class="text-sm font-bold {{ $voided ? 'line-through text-slate-400' : 'text-slate-900' }} tabular-nums">{{ $vnd($payment->amount) }}</p>
                            <p class="text-[11px] text-slate-500 font-semibold break-words">
                                {{ $payment->code }} · {{ $payment->paid_at->format('d/m/Y') }} · {{ \App\Enums\Payment\PaymentMethod::tryFrom($payment->method)?->label() }}
                            </p>
                            @if($payment->note)<p class="text-xs text-slate-500 font-medium break-words mt-0.5">{{ $payment->note }}</p>@endif
                            @if($voided)<p class="text-xs text-rose-600 font-semibold break-words mt-0.5">Đã hủy: {{ $payment->void_reason }}</p>@endif
                        </div>
                        @unless($voided)
                            <div class="flex gap-1 shrink-0">
                                <a href="{{ route('manage.payments.receipt', $payment) }}" class="btn-icon text-indigo-600 hover:bg-indigo-50" aria-label="Tải phiếu thu"><i data-lucide="file-down" class="w-4 h-4"></i></a>
                                @unless(\App\Enums\Payment\PaymentMethod::isDeposit($payment->method))
                                    <button type="button" onclick="window.voidPayment({{ $payment->id }})" class="btn-icon text-rose-500 hover:bg-rose-50" aria-label="Hủy phiếu thu"><i data-lucide="undo-2" class="w-4 h-4"></i></button>
                                @endunless
                            </div>
                        @endunless
                    </div>
                </div>
            @endforeach
        </div>
    @endif
</div>

    <div id="payment-void-modal" data-close-fn="closeActiveModal" onclick="if (event.target === this) window.closeOverlay('payment-void-modal')"
         class="hidden fixed inset-0 z-50 bg-slate-900/40 backdrop-blur-sm opacity-0 transition-opacity duration-300 flex items-end sm:items-center justify-center sm:p-4">
        <form id="payment-void-form" method="POST" data-panel onsubmit="window.showGlobalLoading()"
              class="bg-white rounded-t-3xl sm:rounded-3xl w-full max-w-md max-h-[92dvh] overflow-y-auto scale-95 transition-transform duration-300 pb-safe">
            @csrf
            @include('partials.modal-header', ['modalId' => 'payment-void-modal', 'icon' => 'undo-2', 'title' => 'Hủy phiếu thu', 'tone' => 'bg-rose-50 text-rose-600'])
            <div class="p-5 sm:p-6 space-y-4">
                <p class="text-xs text-slate-500 font-medium rounded-xl bg-slate-50 p-3">Phiếu bị hủy vẫn được lưu để đối soát; số tiền được cộng lại vào số còn nợ của hóa đơn.</p>
                <div>
                    <label for="payment-void-reason" class="form-label">Lý do hủy</label>
                    <textarea id="payment-void-reason" name="void_reason" required maxlength="500" rows="3" class="form-input"></textarea>
                </div>
            </div>
            <div class="px-5 sm:px-6 py-4 border-t border-slate-100 grid grid-cols-2 sm:flex sm:justify-end gap-3">
                <button type="button" onclick="window.closeOverlay('payment-void-modal')" class="btn btn-secondary">Đóng</button>
                <button type="submit" class="btn btn-primary bg-rose-600 hover:bg-rose-700 shadow-rose-200">Hủy phiếu thu</button>
            </div>
        </form>
    </div>

@push('scripts')
    <script>
        window.voidPayment = function (paymentId) {
            document.getElementById('payment-void-form').action = @js(route('manage.payments.void', ['payment' => '__ID__'])).replace('__ID__', paymentId);
            window.openOverlay('payment-void-modal');
        };
    </script>
@endpush
