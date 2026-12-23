@extends('layouts.app')

@php
    $status = \App\Enums\Invoice\InvoiceStatus::from($invoice->status);
    $isDraft = \App\Enums\Invoice\InvoiceStatus::isDraft($invoice->status);
    $isVoid = \App\Enums\Invoice\InvoiceStatus::isVoid($invoice->status);
    $canEdit = !$isVoid && $invoice->paid_amount === 0;
    $owner = $invoice->contract->contractTenants->first()?->tenant;
    $vnd = fn ($amount) => number_format((int) $amount, 0, ',', '.').' đ';
    $rows = old('items', $invoice->items->map(fn ($item) => [
        'type' => $item->type, 'description' => $item->description, 'detail' => $item->detail,
        'quantity' => $item->quantity, 'unit' => $item->unit, 'unit_price' => $item->unit_price
    ])->all());
    $breadcrumbs = [
        ['name' => 'Sổ phiếu thu', 'url' => route('manage.invoices.index', ['period' => $invoice->period])],
        ['name' => $invoice->code, 'url' => '#']
    ];
@endphp

@section('title', 'Phiếu thu '.$invoice->code)
@section('subtitle', 'Phòng '.$invoice->room->name.' · '.$invoice->room->property->name.' · kỳ '.$invoice->periodLabel())

@section('title_action')
    <span class="badge {{ $status->color() }}">{{ $status->label() }}</span>
@endsection

@section('page_actions')
    <div class="flex flex-wrap gap-2 w-full sm:w-auto">
        <a href="{{ route('manage.rooms.show', $invoice->room) }}" class="btn btn-outline flex-1 sm:flex-none"><i data-lucide="door-open" class="w-4 h-4"></i> Xem phòng</a>
        @unless($isVoid)
            <a href="{{ route('manage.invoices.pdf', $invoice) }}" class="btn btn-outline flex-1 sm:flex-none"><i data-lucide="file-down" class="w-4 h-4"></i> Tải PDF</a>
            @if($isDraft)
                <button type="button" onclick="window.confirmSubmit('invoice-issue-form', { title: 'Phát hành phiếu thu?', html: '<p class=&quot;text-sm text-slate-600&quot;>Tạo mã QR để khách thanh toán.</p>', confirmText: 'Phát hành' })" class="btn btn-primary w-full sm:w-auto"><i data-lucide="qr-code" class="w-4 h-4"></i> Tạo QR</button>
            @endif
        @endunless
    </div>
@endsection

@section('content')
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-4 items-start">
        {{-- Cột trái (7/12): Bảng kê chi tiết các khoản --}}
        <div class="lg:col-span-7">
            <x-ui.card title="Chi tiết các khoản" :padded="true">
                <x-slot:actions>
                    @if($canEdit)
                        <button type="button" onclick="window.confirmSubmit('invoice-recalc-form', { title: 'Tính lại từ chỉ số?', html: '<p class=&quot;text-sm text-slate-600&quot;>Cập nhật lại tiền phòng, điện nước theo dữ liệu mới nhất. Khoản phát sinh thêm tay vẫn giữ.</p>', confirmText: 'Tính lại' })" class="btn btn-outline btn-sm">
                            <i data-lucide="refresh-cw" class="w-3.5 h-3.5"></i> Tính lại
                        </button>
                    @endif
                </x-slot:actions>

                @if($canEdit)
                    <form id="invoice-form" method="POST" action="{{ route('manage.invoices.update', $invoice) }}" onsubmit="window.showGlobalLoading()" class="space-y-4">
                        @csrf @method('PUT')
                        <div id="item-rows" class="space-y-3">
                            @foreach($rows as $i => $row)
                                @include('manage.invoices.partials.item-row', ['index' => $i, 'row' => $row])
                            @endforeach
                        </div>

                        <button type="button" onclick="window.addInvoiceRow()" class="btn btn-outline w-full sm:w-auto"><i data-lucide="plus" class="w-4 h-4"></i> Thêm phát sinh / giảm trừ</button>

                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 pt-3 border-t border-slate-100">
                            <div>
                                <label for="due_date" class="form-label">Hạn thu</label>
                                <input type="date" id="due_date" name="due_date" required value="{{ old('due_date', $invoice->due_date->toDateString()) }}" class="form-input">
                            </div>
                            <div>
                                <label for="note" class="form-label">Ghi chú</label>
                                <input type="text" id="note" name="note" maxlength="1000" value="{{ old('note', $invoice->note) }}" class="form-input" placeholder="Hiện trên phiếu thu">
                            </div>
                        </div>

                        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 pt-3.5 border-t border-slate-200">
                            <div class="flex items-baseline justify-between sm:justify-start gap-3">
                                <span class="text-sm font-medium text-slate-500">Tổng cộng</span>
                                <span id="invoice-total" class="hero-metric text-slate-900">{{ $vnd($invoice->total) }}</span>
                            </div>
                            <button type="submit" class="btn btn-primary w-full sm:w-auto"><i data-lucide="save" class="w-4 h-4"></i> Lưu thay đổi</button>
                        </div>
                    </form>

                    <template id="item-row-template">
                        @include('manage.invoices.partials.item-row', ['index' => '__INDEX__', 'row' => ['type' => 'extra', 'description' => '', 'detail' => '', 'quantity' => 1, 'unit' => '', 'unit_price' => 0]])
                    </template>
                @else
                    @include('partials.invoice-lines', ['invoice' => $invoice])
                @endif
            </x-ui.card>
        </div>

        {{-- Cột phải (5/12): QR VietQR, SePay, Thu tiền & Thông tin phiếu --}}
        <div class="lg:col-span-5 space-y-4">
            @unless($isVoid || $isDraft)
                @if($qr)
                    @include('partials.payment-qr', [
                        'qr' => $qr,
                        'verifyUrl' => route('manage.invoices.verify-payment', $invoice),
                        'sepayMode' => $sepayMode,
                        'verifyCooldown' => $verifyCooldown,
                        'verifyLabel' => 'Xác nhận đã chuyển khoản'
                    ])
                @elseif($invoice->remaining() > 0)
                    <x-ui.alert tone="warning" icon="qr-code" :href="route('manage.payment-accounts.index')" actionLabel="Cài ngay">
                        Cài tài khoản nhận tiền để hiện mã QR.
                    </x-ui.alert>
                @endif

                @include('manage.invoices.partials.payments', ['invoice' => $invoice, 'sepayEnabled' => $sepayMode !== \App\Services\Manage\SepayService::MODE_OFF])
            @endunless

            <x-ui.card title="Thông tin phiếu">
                <dl class="divide-y divide-slate-100 text-sm">
                    <div class="flex justify-between gap-3 py-2 first:pt-0"><dt class="text-slate-500">Chủ hộ</dt><dd class="font-semibold text-slate-900 text-right break-words min-w-0">{{ $owner?->full_name ?? '-' }}</dd></div>
                    <div class="flex justify-between gap-3 py-2"><dt class="text-slate-500">Kỳ tính</dt><dd class="font-medium text-slate-800 tabular-nums">{{ $invoice->period_start->format('d/m') }}-{{ $invoice->period_end->format('d/m/Y') }}</dd></div>
                    <div class="flex justify-between gap-3 py-2"><dt class="text-slate-500">Hạn thu</dt><dd class="font-medium text-slate-800 tabular-nums">{{ $invoice->due_date->format('d/m/Y') }}</dd></div>
                    @unless($isDraft || $isVoid)
                        <div class="flex justify-between gap-3 py-2"><dt class="text-slate-500">Đã thu</dt><dd class="font-semibold text-emerald-700 tabular-nums">{{ $vnd($invoice->paid_amount) }}</dd></div>
                        <div class="flex justify-between gap-3 py-2 last:pb-0"><dt class="text-slate-500">Còn nợ</dt><dd class="font-bold {{ $invoice->remaining() > 0 ? 'text-rose-600' : 'text-slate-900' }} tabular-nums">{{ $vnd($invoice->remaining()) }}</dd></div>
                    @endunless
                </dl>

                @if($isVoid)
                    <div class="mt-3 rounded-xl bg-rose-50 border border-rose-200 p-3">
                        <p class="text-xs font-semibold text-rose-700">Lý do hủy</p>
                        <p class="text-sm text-rose-800 mt-0.5 break-words">{{ $invoice->void_reason }}</p>
                    </div>
                @elseif($invoice->paid_amount === 0)
                    <div class="mt-3 pt-3 border-t border-slate-100">
                        <button type="button" onclick="window.openOverlay('void-modal')" class="btn btn-danger-soft w-full"><i data-lucide="ban" class="w-4 h-4"></i> Hủy phiếu thu</button>
                    </div>
                @endif
            </x-ui.card>
        </div>
    </div>

    @unless($isVoid)
        <form id="invoice-issue-form" method="POST" action="{{ route('manage.invoices.issue', $invoice) }}" class="hidden">@csrf</form>
        <form id="invoice-recalc-form" method="POST" action="{{ route('manage.invoices.recalculate', $invoice) }}" class="hidden">@csrf</form>

        <x-ui.modal id="void-modal" title="Hủy phiếu thu" size="max-w-md" :formAction="route('manage.invoices.void', $invoice)">
            <p class="text-xs text-slate-500">Phiếu hủy vẫn lưu lịch sử, bạn có thể tạo lại phiếu mới cho kỳ này.</p>
            <div>
                <label for="void_reason" class="form-label">Lý do hủy</label>
                <textarea id="void_reason" name="void_reason" required maxlength="500" rows="3" class="form-input"></textarea>
            </div>
            <x-slot:footer>
                <button type="button" onclick="window.closeOverlay('void-modal')" class="btn btn-secondary">Đóng</button>
                <button type="submit" class="btn btn-danger">Hủy phiếu thu</button>
            </x-slot:footer>
        </x-ui.modal>
    @endunless
@endsection

@push('scripts')
    @if($canEdit)
        <script>
            let nextIndex = {{ count($rows) }};

            const recompute = function () {
                let total = 0;
                document.querySelectorAll('#item-rows [data-item-row]').forEach(function (row) {
                    const amount = Math.round((parseFloat(row.querySelector('[data-qty]').value) || 0) * (parseInt(row.querySelector('[data-price]').value) || 0));
                    row.querySelector('[data-amount]').textContent = window.formatVnd(amount);
                    total += amount;
                });
                document.getElementById('invoice-total').textContent = window.formatVnd(total);
            };

            window.addInvoiceRow = function () {
                const html = document.getElementById('item-row-template').innerHTML.replaceAll('__INDEX__', nextIndex++);
                document.getElementById('item-rows').insertAdjacentHTML('beforeend', html);
                if (typeof lucide !== 'undefined') lucide.createIcons();
                recompute();
            };

            window.removeInvoiceRow = function (button) {
                button.closest('[data-item-row]').remove();
                recompute();
            };

            document.getElementById('item-rows').addEventListener('input', recompute);
            recompute();
        </script>
    @endif
@endpush
