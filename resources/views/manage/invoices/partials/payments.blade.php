{{--
    Xác nhận đã nhận tiền cho phiếu thu: 1 chạm xác nhận đủ + tùy chọn thu một phần / lịch sử biên lai.

    @param \App\Models\Invoice $invoice (đã nạp allPayments)
--}}
@php
    $vnd = fn ($amount) => number_format((int) $amount, 0, ',', '.').' đ';
    $remaining = $invoice->remaining();
    $sepayEnabled = (bool) ($sepayEnabled ?? false);
@endphp
<div class="card p-4 sm:p-5 space-y-4">
    <h2 class="text-sm font-bold text-slate-900">{{ $sepayEnabled ? 'Thu tiền mặt / lịch sử' : 'Xác nhận thanh toán' }}</h2>

    @if($remaining > 0)
        @unless($sepayEnabled)
            <form id="quick-pay-form" method="POST" action="{{ route('manage.invoices.payments.store', $invoice) }}" onsubmit="window.showGlobalLoading()">
                @csrf
                <button type="button" onclick="window.confirmSubmit('quick-pay-form', { title: 'Xác nhận đã thu đủ?', html: '<p class=&quot;text-sm text-slate-600&quot;>Số tiền: <b>{{ $vnd($remaining) }}</b></p>', confirmText: 'Đã nhận đủ' })" class="btn btn-success w-full">
                    <i data-lucide="check" class="w-4 h-4"></i> Đã thu đủ ({{ $vnd($remaining) }})
                </button>
            </form>
        @endunless

        <details class="rounded-lg border border-slate-200 px-3 py-1">
            <summary class="min-h-[40px] flex items-center text-xs font-semibold text-slate-600 cursor-pointer">{{ $sepayEnabled ? 'Ghi nhận tiền mặt hoặc thu thủ công' : 'Thu một phần hoặc ghi chú thêm' }}</summary>
            <form method="POST" action="{{ route('manage.invoices.payments.store', $invoice) }}" onsubmit="window.showGlobalLoading()" class="space-y-3 pb-2 mt-1">
                @csrf
                <div>
                    <label for="pay-amount" class="form-label">Số tiền thu (đ)</label>
                    <input type="number" inputmode="numeric" step="1" min="1" max="{{ $remaining }}" id="pay-amount" name="amount" required value="{{ old('amount', $remaining) }}" class="form-input tabular-nums">
                </div>
                <div class="grid grid-cols-2 gap-2.5">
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
                    <input type="text" id="pay-note" name="note" maxlength="500" value="{{ old('note') }}" class="form-input" placeholder="Không bắt buộc">
                </div>
                <button type="submit" class="btn btn-primary btn-sm w-full">Lưu khoản thu</button>
            </form>
        </details>
    @else
        <p class="text-sm font-semibold text-emerald-700 flex items-center gap-2"><i data-lucide="circle-check" class="w-4 h-4"></i> Đã thu đủ</p>
    @endif

    @if($invoice->allPayments->isNotEmpty())
        <div class="pt-3 border-t border-slate-100 space-y-2">
            <p class="section-label">Lịch sử thu</p>
            <div class="divide-y divide-slate-100">
                @foreach($invoice->allPayments as $payment)
                    @php $voided = $payment->isVoided(); @endphp
                    <div class="py-2.5 first:pt-0 last:pb-0 {{ $voided ? 'opacity-60' : '' }}">
                        <div class="flex items-start justify-between gap-2">
                            <div class="min-w-0">
                                <p class="text-sm font-semibold {{ $voided ? 'line-through text-slate-400' : 'text-slate-900' }} tabular-nums">{{ $vnd($payment->amount) }}</p>
                                <p class="text-xs text-slate-500 break-words">
                                    {{ $payment->code }} · {{ $payment->paid_at->format('d/m/Y') }}
                                </p>
                                @if($payment->note)<p class="text-xs text-slate-500 break-words mt-0.5">{{ $payment->note }}</p>@endif
                                @if($voided)<p class="text-xs text-rose-600 font-medium break-words mt-0.5">Đã hủy: {{ $payment->void_reason }}</p>@endif
                            </div>
                            @unless($voided)
                                <div class="flex gap-1 shrink-0">
                                    <a href="{{ route('manage.payments.receipt', $payment) }}" class="btn-icon text-slate-500 hover:text-orange-600 hover:bg-orange-50" aria-label="Tải biên lai"><i data-lucide="file-down" class="w-4 h-4"></i></a>
                                    @unless(\App\Enums\Payment\PaymentMethod::isDeposit($payment->method))
                                        <button type="button" onclick="window.voidPayment({{ $payment->id }})" class="btn-icon text-slate-400 hover:text-rose-600 hover:bg-rose-50" aria-label="Hủy biên lai"><i data-lucide="undo-2" class="w-4 h-4"></i></button>
                                    @endunless
                                </div>
                            @endunless
                        </div>
                    </div>
                @endforeach
            </div>
        </div>
    @endif
</div>

<div id="payment-void-modal" data-close-fn="closeActiveModal" onclick="if (event.target === this) window.closeOverlay('payment-void-modal')"
     class="hidden fixed inset-0 z-50 bg-slate-900/40 opacity-0 transition-opacity duration-300 flex items-end sm:items-center justify-center sm:p-4">
    <form id="payment-void-form" method="POST" data-panel onsubmit="window.showGlobalLoading()"
          class="bg-white rounded-t-2xl sm:rounded-2xl w-full max-w-md max-h-[92dvh] overflow-y-auto scale-95 transition-transform duration-300 pb-safe">
        @csrf
        @include('partials.modal-header', ['modalId' => 'payment-void-modal', 'title' => 'Hủy khoản thu'])
        <div class="p-5 sm:p-6 space-y-3">
            <p class="text-xs text-slate-500">Số tiền sẽ cộng lại vào số còn phải thu của phiếu.</p>
            <div>
                <label for="payment-void-reason" class="form-label">Lý do hủy</label>
                <textarea id="payment-void-reason" name="void_reason" required maxlength="500" rows="3" class="form-input"></textarea>
            </div>
        </div>
        <div class="px-5 sm:px-6 py-4 border-t border-slate-100 grid grid-cols-2 sm:flex sm:justify-end gap-2">
            <button type="button" onclick="window.closeOverlay('payment-void-modal')" class="btn btn-secondary">Đóng</button>
            <button type="submit" class="btn btn-danger">Hủy khoản thu</button>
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
