@extends('layouts.app')

@php
    $status = \App\Enums\Invoice\InvoiceStatus::from($invoice->status);
    $isDraft = \App\Enums\Invoice\InvoiceStatus::isDraft($invoice->status);
    $isVoid = \App\Enums\Invoice\InvoiceStatus::isVoid($invoice->status);
    $owner = $invoice->contract->contractTenants->first()?->tenant;
    $vnd = fn ($amount) => number_format((int) $amount, 0, ',', '.').' đ';
    $number = fn ($value) => rtrim(rtrim(number_format((float) $value, 3, ',', '.'), '0'), ',');
    $typeTone = ['rent' => 'bg-indigo-50 text-indigo-600', 'electric' => 'bg-amber-50 text-amber-600', 'water' => 'bg-sky-50 text-sky-600', 'service' => 'bg-slate-100 text-slate-600', 'extra' => 'bg-rose-50 text-rose-600'];
    $rows = old('items', $invoice->items->map(fn ($item) => [
        'type' => $item->type, 'description' => $item->description, 'detail' => $item->detail,
        'quantity' => $item->quantity, 'unit' => $item->unit, 'unit_price' => $item->unit_price
    ])->all());
    $breadcrumbs = [
        ['name' => 'Hóa đơn', 'url' => route('manage.invoices.index', ['period' => $invoice->period])],
        ['name' => $invoice->code, 'url' => '#']
    ];
@endphp

@section('title', 'Hóa đơn '.$invoice->code)
@section('subtitle', 'Phòng '.$invoice->room->name.' · '.$invoice->room->property->name.' · kỳ '.$invoice->periodLabel())

@section('title_action')
    <span class="badge {{ $status->color() }}">{{ $status->label() }}</span>
@endsection

@section('page_actions')
    @unless($isVoid)
        <a href="{{ route('manage.invoices.pdf', $invoice) }}" class="btn btn-soft flex-1 sm:flex-none"><i data-lucide="file-down" class="w-4 h-4"></i> Tải PDF</a>
    @endunless
@endsection

@section('content')
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-4 sm:gap-5 items-start">
        {{-- Các dòng hóa đơn --}}
        <div class="lg:col-span-2 card p-4 sm:p-5 space-y-4">
            <div class="flex items-center gap-2">
                <i data-lucide="receipt-text" class="w-4 h-4 text-indigo-500"></i>
                <p class="section-label flex-1">Chi tiết hóa đơn</p>
            </div>

            @if($isDraft)
                <form id="invoice-form" method="POST" action="{{ route('manage.invoices.update', $invoice) }}" onsubmit="window.showGlobalLoading()" class="space-y-4">
                    @csrf @method('PUT')
                    <div id="item-rows" class="space-y-3">
                        @foreach($rows as $i => $row)
                            @include('manage.invoices.partials.item-row', ['index' => $i, 'row' => $row])
                        @endforeach
                    </div>
                    <button type="button" onclick="window.addInvoiceRow()" class="btn btn-soft w-full sm:w-auto"><i data-lucide="plus" class="w-4 h-4"></i> Thêm dòng phát sinh / giảm trừ</button>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 sm:gap-4">
                        <div>
                            <label for="due_date" class="form-label">Hạn thu</label>
                            <input type="date" id="due_date" name="due_date" required value="{{ old('due_date', $invoice->due_date->toDateString()) }}" class="form-input">
                        </div>
                        <div>
                            <label for="note" class="form-label">Ghi chú</label>
                            <input type="text" id="note" name="note" maxlength="1000" value="{{ old('note', $invoice->note) }}" class="form-input" placeholder="Hiện trên hóa đơn">
                        </div>
                    </div>
                    <div class="flex items-center justify-between gap-3 rounded-xl bg-slate-50 p-3">
                        <p class="text-sm font-bold text-slate-600">Tổng cộng</p>
                        <p id="invoice-total" class="text-lg font-bold text-slate-900 tabular-nums">{{ $vnd($invoice->total) }}</p>
                    </div>
                </form>

                <template id="item-row-template">
                    @include('manage.invoices.partials.item-row', ['index' => '__INDEX__', 'row' => ['type' => 'extra', 'description' => '', 'detail' => '', 'quantity' => 1, 'unit' => '', 'unit_price' => 0]])
                </template>
            @else
                <div class="space-y-2">
                    @foreach($invoice->items as $item)
                        <div class="rounded-xl border border-slate-200 bg-white p-3 flex items-start gap-3">
                            <span class="w-9 h-9 rounded-xl flex items-center justify-center shrink-0 text-xs font-bold {{ $typeTone[$item->type] ?? $typeTone['extra'] }}">{{ mb_substr(\App\Enums\Invoice\InvoiceItemType::tryFrom($item->type)?->label() ?? '?', 0, 1) }}</span>
                            <div class="min-w-0 flex-1">
                                <p class="text-sm font-bold text-slate-800 break-words">{{ $item->description }}</p>
                                <p class="text-xs text-slate-500 font-semibold break-words">
                                    {{ $number($item->quantity) }}@if($item->unit) {{ $item->unit }}@endif × {{ $vnd($item->unit_price) }}@if($item->detail) · {{ $item->detail }}@endif
                                </p>
                            </div>
                            <p class="text-sm font-bold text-slate-900 tabular-nums whitespace-nowrap">{{ $vnd($item->amount) }}</p>
                        </div>
                    @endforeach
                </div>
                <div class="flex items-center justify-between gap-3 rounded-xl bg-slate-50 p-3">
                    <p class="text-sm font-bold text-slate-600">Tổng cộng</p>
                    <p class="text-lg font-bold text-slate-900 tabular-nums">{{ $vnd($invoice->total) }}</p>
                </div>
                @if($invoice->note)
                    <p class="text-sm font-medium text-slate-600 break-words"><b>Ghi chú:</b> {{ $invoice->note }}</p>
                @endif
            @endif
        </div>

        {{-- Thông tin + thao tác --}}
        <div class="space-y-4 sm:space-y-5">
            <div class="card p-4 sm:p-5 space-y-3">
                <div class="flex items-center gap-2">
                    <i data-lucide="info" class="w-4 h-4 text-indigo-500"></i>
                    <p class="section-label">Thông tin</p>
                </div>
                <dl class="space-y-2 text-xs font-semibold text-slate-500">
                    <div class="flex justify-between gap-3"><dt>Chủ hộ</dt><dd class="font-bold text-slate-800 text-right break-words min-w-0">{{ $owner?->full_name ?? '—' }}</dd></div>
                    <div class="flex justify-between gap-3"><dt>Tính tiền</dt><dd class="font-bold text-slate-800 text-right">{{ $invoice->period_start->format('d/m') }} – {{ $invoice->period_end->format('d/m/Y') }}</dd></div>
                    <div class="flex justify-between gap-3"><dt>Hạn thu</dt><dd class="font-bold text-slate-800">{{ $invoice->due_date->format('d/m/Y') }}</dd></div>
                    @unless($isDraft || $isVoid)
                        <div class="flex justify-between gap-3"><dt>Đã thu</dt><dd class="font-bold text-emerald-600 tabular-nums">{{ $vnd($invoice->paid_amount) }}</dd></div>
                        <div class="flex justify-between gap-3"><dt>Còn nợ</dt><dd class="font-bold {{ $invoice->remaining() > 0 ? 'text-rose-600' : 'text-slate-800' }} tabular-nums">{{ $vnd($invoice->remaining()) }}</dd></div>
                    @endunless
                </dl>
                @if($isVoid)
                    <div class="rounded-xl bg-rose-50 border border-rose-100 p-3">
                        <p class="text-[11px] font-bold text-rose-700 uppercase tracking-widest">Lý do hủy</p>
                        <p class="text-sm font-medium text-rose-800 mt-1 break-words">{{ $invoice->void_reason }}</p>
                    </div>
                @endif
                <a href="{{ route('manage.rooms.show', $invoice->room) }}" class="btn btn-outline border-2 w-full"><i data-lucide="door-open" class="w-4 h-4"></i> Chi tiết phòng</a>
            </div>

            @unless($isVoid)
                {{-- Chỗ cho khối thu tiền --}}
                @stack('invoice-payments')

                <div class="card p-4 sm:p-5 space-y-3">
                    <div class="flex items-center gap-2">
                        <i data-lucide="sliders-horizontal" class="w-4 h-4 text-indigo-500"></i>
                        <p class="section-label">Thao tác</p>
                    </div>
                    <div class="grid grid-cols-1 gap-2">
                        @if($isDraft)
                            <button type="submit" form="invoice-form" class="btn btn-primary"><i data-lucide="save" class="w-4 h-4"></i> Lưu bản nháp</button>
                            <button type="button" onclick="window.confirmSubmit('invoice-issue-form', { title: 'Phát hành hóa đơn?', html: '<p class=&quot;text-sm text-slate-600&quot;>Sau khi phát hành không sửa được hóa đơn và chỉ số kỳ này bị khóa.</p>', confirmText: 'Phát hành' })" class="btn btn-success"><i data-lucide="send" class="w-4 h-4"></i> Phát hành</button>
                            <button type="button" onclick="window.confirmSubmit('invoice-recalc-form', { title: 'Tính lại hóa đơn?', html: '<p class=&quot;text-sm text-slate-600&quot;>Các dòng tự tính được lập lại theo chỉ số và hợp đồng mới nhất; dòng phát sinh thêm tay được giữ, các chỉnh sửa chưa lưu sẽ mất.</p>', confirmText: 'Tính lại' })" class="btn btn-soft"><i data-lucide="refresh-cw" class="w-4 h-4"></i> Tính lại từ chỉ số</button>
                        @endif
                        @if($invoice->paid_amount === 0)
                            <button type="button" onclick="window.openOverlay('void-modal')" class="btn btn-danger-soft"><i data-lucide="ban" class="w-4 h-4"></i> Hủy hóa đơn</button>
                        @endif
                    </div>
                </div>

                <form id="invoice-issue-form" method="POST" action="{{ route('manage.invoices.issue', $invoice) }}" class="hidden">@csrf</form>
                <form id="invoice-recalc-form" method="POST" action="{{ route('manage.invoices.recalculate', $invoice) }}" class="hidden">@csrf</form>
            @endunless
        </div>
    </div>

    @unless($isVoid)
        <div id="void-modal" data-close-fn="closeActiveModal" onclick="if (event.target === this) window.closeOverlay('void-modal')"
             class="hidden fixed inset-0 z-50 bg-slate-900/40 backdrop-blur-sm opacity-0 transition-opacity duration-300 flex items-end sm:items-center justify-center sm:p-4">
            <form method="POST" action="{{ route('manage.invoices.void', $invoice) }}" data-panel onsubmit="window.showGlobalLoading()"
                  class="bg-white rounded-t-3xl sm:rounded-3xl w-full max-w-md max-h-[92dvh] overflow-y-auto scale-95 transition-transform duration-300 pb-safe">
                @csrf
                @include('partials.modal-header', ['modalId' => 'void-modal', 'icon' => 'ban', 'title' => 'Hủy hóa đơn', 'tone' => 'bg-rose-50 text-rose-600'])
                <div class="p-5 sm:p-6 space-y-4">
                    <p class="text-xs text-slate-500 font-medium rounded-xl bg-slate-50 p-3">Hóa đơn hủy vẫn được lưu để đối soát; sau đó bạn có thể lập lại hóa đơn kỳ này.</p>
                    <div>
                        <label for="void_reason" class="form-label">Lý do hủy</label>
                        <textarea id="void_reason" name="void_reason" required maxlength="500" rows="3" class="form-input"></textarea>
                    </div>
                </div>
                <div class="px-5 sm:px-6 py-4 border-t border-slate-100 grid grid-cols-2 sm:flex sm:justify-end gap-3">
                    <button type="button" onclick="window.closeOverlay('void-modal')" class="btn btn-secondary">Đóng</button>
                    <button type="submit" class="btn btn-primary bg-rose-600 hover:bg-rose-700 shadow-rose-200">Hủy hóa đơn</button>
                </div>
            </form>
        </div>
    @endunless
@endsection

@push('scripts')
    @if($isDraft)
        <script>
            let nextIndex = {{ count($rows) }};

            // Tổng cộng cập nhật ngay khi sửa số lượng / đơn giá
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
