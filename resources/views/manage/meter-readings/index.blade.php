@extends('layouts.app')

@php
    $periodLabel = \App\Models\MeterReading::periodStart($period)->format('m/Y');
    $vnd = fn ($amount) => number_format((int) $amount, 0, ',', '.').' đ';
    $rows = collect($sheet)->map(function ($row) {
        $meters = collect($row['meters']);
        $invoice = $row['invoice'];
        $row['metersDone'] = $meters->every(fn ($m) => $m['reading'] || $m['locked']);
        $row['electric'] = $meters->where('meter.type', \App\Enums\Meter\MeterType::Electric->value)->values();
        $row['water'] = $meters->where('meter.type', \App\Enums\Meter\MeterType::Water->value)->values();
        $row['stage'] = match (true) {
            $invoice && $invoice->status === \App\Enums\Invoice\InvoiceStatus::Paid->value => 'paid',
            $invoice && $invoice->status === \App\Enums\Invoice\InvoiceStatus::Issued->value => 'unpaid',
            default => 'reading'
        };
        $row['invoiceJson'] = $invoice ? [
            'id' => $invoice->id,
            'code' => $invoice->code,
            'status' => $invoice->status,
            'total' => $invoice->total,
            'paid_amount' => $invoice->paid_amount,
            'remaining' => $invoice->remaining(),
            'due_date' => $invoice->due_date->format('d/m'),
            'show_url' => route('manage.invoices.show', $invoice),
            'pdf_url' => route('manage.invoices.pdf', $invoice),
            'pay_url' => route('manage.invoices.payments.store', $invoice),
            'issue_url' => route('manage.invoices.issue', $invoice)
        ] : null;

        return $row;
    });
    $totalRooms = $rows->count();
    $paidRooms = $rows->where('stage', 'paid')->count();
    $unpaidRooms = $rows->where('stage', 'unpaid')->count();
    $readingRooms = $rows->where('stage', 'reading')->count();
    $percent = $totalRooms > 0 ? (int) round($paidRooms / $totalRooms * 100) : 0;
    $allPaid = $totalRooms > 0 && $paidRooms === $totalRooms;
    $properties = $rows->groupBy(fn ($row) => $row['room']->property_id);
    $meterTheme = ['electric' => ['zap', 'text-amber-500', 'kWh'], 'water' => ['droplet', 'text-sky-500', 'm³']];
    $filters = [
        'all' => ['Tất cả', $totalRooms],
        'reading' => ['Chưa chốt số', $readingRooms],
        'unpaid' => ['Chờ thu tiền', $unpaidRooms],
        'paid' => ['Đã thu đủ', $paidRooms]
    ];
@endphp

@section('title', 'Thu tiền')

@section('page_actions')
    <a href="{{ route('manage.invoices.export', ['period' => $period]) }}" class="btn btn-outline">
        <i data-lucide="download" class="w-4 h-4"></i> Xuất Excel
    </a>
@endsection

@section('content')
    @include('partials.billing-tabs')

    <div class="space-y-4">
        @unless($hasPaymentAccount)
            <a href="{{ route('manage.payment-accounts.index') }}" class="flex items-center gap-3 rounded-xl border border-amber-200 bg-amber-50 px-4 py-2.5 text-sm text-amber-900 hover:bg-amber-100/70 transition-colors">
                <i data-lucide="qr-code" class="w-4 h-4 text-amber-600 shrink-0"></i>
                <span class="flex-1 min-w-0 break-words font-medium">Chưa cài tài khoản nhận tiền nên phiếu thu chưa có mã QR.</span>
                <span class="text-xs font-semibold whitespace-nowrap">Cài ngay</span>
                <i data-lucide="chevron-right" class="w-4 h-4 text-amber-500 shrink-0"></i>
            </a>
        @endunless

        {{-- Thanh tổng quan kỳ: chọn kỳ + tiến độ thu + tổng tiền --}}
        <div class="card p-4">
            <div class="flex flex-col lg:flex-row lg:items-center gap-4">
                <div class="lg:w-72 shrink-0">
                    @include('partials.period-bar', ['routeName' => 'manage.meter-readings.index'])
                </div>

                <div class="flex-1 min-w-0">
                    <div class="flex items-baseline justify-between gap-3">
                        <p class="text-sm font-semibold text-slate-900">
                            Kỳ {{ $periodLabel }}: <span id="paid-rooms-count" class="{{ $allPaid ? 'text-emerald-600' : 'text-indigo-600' }} tabular-nums">{{ $paidRooms }}</span>/<span class="tabular-nums">{{ $totalRooms }}</span> phòng đã thu
                        </p>
                        <span id="progress-percent" class="text-xs font-semibold tabular-nums {{ $allPaid ? 'text-emerald-600' : 'text-slate-500' }}">{{ $percent }}%</span>
                    </div>
                    <div class="mt-1.5 h-2 rounded-full bg-slate-100 overflow-hidden" role="progressbar" aria-valuenow="{{ $percent }}" aria-valuemin="0" aria-valuemax="100">
                        <div id="progress-bar" class="h-full rounded-full transition-all duration-300 {{ $allPaid ? 'bg-emerald-500' : 'bg-indigo-500' }}" style="width: {{ $percent }}%"></div>
                    </div>
                </div>

                <div class="grid grid-cols-2 gap-4 pt-2 border-t border-slate-100 lg:pt-0 lg:border-t-0 lg:border-l lg:pl-5 shrink-0">
                    <div>
                        <p class="text-xs text-slate-400">Đã thu</p>
                        <p id="summary-paid" class="text-sm sm:text-base font-bold text-emerald-700 tabular-nums whitespace-nowrap">0 đ</p>
                    </div>
                    <div>
                        <p class="text-xs text-slate-400">Còn phải thu</p>
                        <p id="summary-remaining" class="text-sm sm:text-base font-bold text-rose-600 tabular-nums whitespace-nowrap">0 đ</p>
                    </div>
                </div>
            </div>
        </div>

        @if($rows->isEmpty())
            <div class="card">
                @include('partials.empty-state', ['icon' => 'wallet', 'title' => 'Không có phòng cần thu tiền kỳ '.$periodLabel])
            </div>
        @else
            {{-- Thanh lọc và tìm kiếm --}}
            <div class="flex flex-col lg:flex-row lg:items-center gap-2.5">
                <div class="flex items-center gap-1.5 overflow-x-auto -mx-4 px-4 sm:mx-0 sm:px-0 pb-0.5 lg:pb-0" role="group" aria-label="Lọc phòng">
                    @foreach($filters as $key => [$label, $count])
                        <button type="button" data-filter="{{ $key }}" aria-pressed="{{ $key === 'all' ? 'true' : 'false' }}" class="filter-chip chip chip-idle">
                            {{ $label }} <span data-filter-count="{{ $key }}" class="text-xs opacity-75 tabular-nums">{{ $count }}</span>
                        </button>
                    @endforeach
                </div>

                <div class="flex items-center gap-2 lg:ml-auto flex-1 lg:flex-none">
                    <div class="relative flex-1 min-w-0 lg:w-60">
                        <i data-lucide="search" class="w-4 h-4 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none"></i>
                        <label for="room-search" class="sr-only">Tìm phòng</label>
                        <input type="search" id="room-search" placeholder="Tìm phòng, chủ hộ" autocomplete="off" class="form-input pl-9">
                    </div>
                    @if($properties->count() > 1)
                        <label for="property-filter" class="sr-only">Khu trọ</label>
                        <select id="property-filter" class="form-input w-36 sm:w-44 shrink-0">
                            <option value="">Tất cả khu</option>
                            @foreach($properties as $propertyId => $group)
                                <option value="{{ $propertyId }}">{{ $group->first()['room']->property->name }}</option>
                            @endforeach
                        </select>
                    @endif
                </div>
            </div>

            <form id="sheet-form" method="POST" action="{{ route('manage.meter-readings.store') }}" enctype="multipart/form-data" class="space-y-4">
                @csrf
                <input type="hidden" name="period" value="{{ $period }}">

                @foreach($properties as $propertyId => $group)
                    <section data-property="{{ $propertyId }}" class="space-y-2">
                        @if($properties->count() > 1)
                            <h2 class="text-xs font-semibold text-slate-500 break-words">{{ $group->first()['room']->property->name }}</h2>
                        @endif

                        <div class="card overflow-hidden">
                            {{-- Tiêu đề cột trên desktop --}}
                            <div class="hidden lg:grid lg:grid-cols-[minmax(10rem,1fr)_minmax(0,2fr)_minmax(0,2fr)_minmax(13.5rem,1.25fr)] gap-4 px-4 py-2.5 bg-slate-50/80 border-b border-slate-200/80 text-xs font-medium text-slate-500">
                                <span>Phòng</span>
                                <span class="flex items-center gap-1.5"><i data-lucide="zap" class="w-3.5 h-3.5 text-amber-500"></i>Điện (kWh)</span>
                                <span class="flex items-center gap-1.5"><i data-lucide="droplet" class="w-3.5 h-3.5 text-sky-500"></i>Nước (m³)</span>
                                <span class="text-right">Tiền phòng & Thanh toán</span>
                            </div>

                            <div class="divide-y divide-slate-100">
                                @foreach($group as $row)
                                    @php $room = $row['room']; @endphp
                                    <div id="room-{{ $room->id }}"
                                         data-room
                                         data-room-id="{{ $room->id }}"
                                         data-room-name="{{ $room->name }}"
                                         data-room-url="{{ route('manage.rooms.show', $room) }}"
                                         data-generate-url="{{ $row['contract'] ? route('manage.contracts.invoices.store', $row['contract']) : '' }}"
                                         data-has-doc="{{ $row['hasApprovedDocument'] ? '1' : '0' }}"
                                         data-stage="{{ $row['stage'] }}"
                                         data-invoice='@json($row['invoiceJson'])'
                                         data-search="{{ mb_strtolower($room->name.' '.($row['owner'] ?? '')) }}"
                                         class="grid grid-cols-1 lg:grid-cols-[minmax(10rem,1fr)_minmax(0,2fr)_minmax(0,2fr)_minmax(13.5rem,1.25fr)] gap-3 lg:gap-4 px-4 py-3.5 items-start transition-colors scroll-mt-4">

                                        {{-- Cột 1: Phòng và chủ hộ --}}
                                        <div class="flex items-start justify-between gap-2 lg:block min-w-0 lg:pt-1">
                                            <div class="min-w-0">
                                                <a href="{{ route('manage.rooms.show', $room) }}" class="text-sm font-bold text-slate-900 hover:text-indigo-600 break-words">Phòng {{ $room->name }}</a>
                                                <p class="text-xs text-slate-500 break-words mt-0.5">{{ $row['owner'] ?? 'Chưa có chủ hộ' }}</p>
                                            </div>
                                            <div class="lg:hidden shrink-0" data-mobile-badge></div>
                                        </div>

                                        {{-- Cột 2: Điện --}}
                                        <div class="space-y-2.5 min-w-0">
                                            @forelse($row['electric'] as $item)
                                                @include('manage.meter-readings.partials.meter-cell', ['item' => $item, 'room' => $room, 'period' => $period, 'recognitionEnabled' => $recognitionEnabled, 'meterTheme' => $meterTheme])
                                            @empty
                                                <p class="text-xs text-slate-400 lg:pt-2">Không có đồng hồ điện</p>
                                            @endforelse
                                        </div>

                                        {{-- Cột 3: Nước --}}
                                        <div class="space-y-2.5 min-w-0">
                                            @forelse($row['water'] as $item)
                                                @include('manage.meter-readings.partials.meter-cell', ['item' => $item, 'room' => $room, 'period' => $period, 'recognitionEnabled' => $recognitionEnabled, 'meterTheme' => $meterTheme])
                                            @empty
                                                <p class="text-xs text-slate-400 lg:pt-2">Không có đồng hồ nước</p>
                                            @endforelse
                                        </div>

                                        {{-- Cột 4: Tiền & Nút QR / Xác nhận đã thu / Lưu --}}
                                        <div class="lg:text-right pt-2 border-t border-slate-100 lg:pt-0 lg:border-t-0" data-billing-slot></div>
                                    </div>
                                @endforeach
                            </div>
                        </div>
                    </section>
                @endforeach

                <div id="no-match" class="card hidden">
                    @include('partials.empty-state', ['icon' => 'search-x', 'title' => 'Không có phòng phù hợp'])
                </div>

                {{-- Thanh lưu hàng loạt nổi đáy màn hình --}}
                <div id="save-bar" class="hidden sticky bottom-0 z-30 -mx-4 sm:-mx-6 px-4 sm:px-6 py-3 bg-white/95 backdrop-blur border-t border-slate-200 items-center justify-between gap-3">
                    <p class="text-sm text-slate-700 min-w-0">
                        <b id="dirty-count" class="text-indigo-600 tabular-nums">0</b> chỉ số chưa lưu
                        <span class="text-slate-400 hidden sm:inline">(<span id="dirty-rooms-count" class="tabular-nums">0</span> phòng)</span>
                    </p>
                    <div class="flex items-center gap-2 shrink-0">
                        <button type="button" onclick="window.resetAllDirty()" class="btn btn-outline">Hủy đổi</button>
                        <button type="submit" id="save-all-btn" class="btn btn-primary"><i data-lucide="save" class="w-4 h-4"></i> Lưu và tạo QR</button>
                    </div>
                </div>
            </form>
        @endif
    </div>

    {{-- Modal xem ảnh đồng hồ phóng to --}}
    <div id="photo-lightbox" data-close-fn="closeActiveModal" onclick="if (event.target === this) window.closeOverlay('photo-lightbox')"
         class="hidden fixed inset-0 z-50 bg-slate-900/75 opacity-0 transition-opacity duration-200 flex items-center justify-center p-4">
        <div data-panel class="bg-white rounded-2xl w-full max-w-2xl overflow-hidden scale-95 transition-transform duration-200">
            <div class="px-4 py-3 border-b border-slate-100 flex items-center justify-between gap-3">
                <p id="lightbox-caption" class="text-sm font-semibold text-slate-900 break-words min-w-0"></p>
                <button type="button" onclick="window.closeOverlay('photo-lightbox')" aria-label="Đóng" class="btn-icon text-slate-400 hover:text-slate-700 hover:bg-slate-100">
                    <i data-lucide="x" class="w-5 h-5"></i>
                </button>
            </div>
            <div class="bg-slate-950 flex items-center justify-center max-h-[75dvh]">
                <img id="lightbox-image" alt="Ảnh đồng hồ" class="max-w-full max-h-[75dvh] object-contain">
            </div>
        </div>
    </div>

    {{-- Modal xem nhanh mã QR, bảng kê và xác nhận thanh toán --}}
    <div id="qr-modal" data-close-fn="closeActiveModal" onclick="if (event.target === this) window.closeOverlay('qr-modal')"
         class="hidden fixed inset-0 z-50 bg-slate-900/50 opacity-0 transition-opacity duration-200 flex items-end sm:items-center justify-center sm:p-4">
        <div data-panel class="bg-white rounded-t-2xl sm:rounded-2xl w-full max-w-2xl max-h-[92dvh] flex flex-col scale-95 transition-transform duration-200 pb-safe">
            <div class="px-5 py-3.5 border-b border-slate-100 flex items-center justify-between gap-3 shrink-0">
                <div class="min-w-0">
                    <h3 id="qr-modal-title" class="text-base font-bold text-slate-900 break-words">Phiếu thu</h3>
                    <p id="qr-modal-sub" class="text-xs text-slate-500 break-words"></p>
                </div>
                <button type="button" onclick="window.closeOverlay('qr-modal')" aria-label="Đóng" class="btn-icon -mr-1 text-slate-400 hover:text-slate-700 hover:bg-slate-100">
                    <i data-lucide="x" class="w-5 h-5"></i>
                </button>
            </div>
            <div id="qr-modal-body" class="flex-1 overflow-y-auto p-5">
                <p class="text-sm text-slate-400 text-center py-8">Đang tải...</p>
            </div>
        </div>
    </div>
@endsection

@push('scripts')
<script>
(function () {
    const form = document.getElementById('sheet-form');
    if (!form) return;

    const HIGH_FACTOR = 2;
    const LOW_FACTOR = 0.5;
    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
    const period = form.querySelector('[name="period"]').value;
    const storeUrl = form.action;

    const rooms = Array.from(form.querySelectorAll('[data-room]'));
    const meters = Array.from(form.querySelectorAll('[data-meter]'));
    const saveBar = document.getElementById('save-bar');
    const dirtyCountEl = document.getElementById('dirty-count');
    const dirtyRoomsEl = document.getElementById('dirty-rooms-count');
    const paidRoomsEl = document.getElementById('paid-rooms-count');
    const progressPercentEl = document.getElementById('progress-percent');
    const progressBarEl = document.getElementById('progress-bar');
    const summaryPaidEl = document.getElementById('summary-paid');
    const summaryRemainingEl = document.getElementById('summary-remaining');

    const chips = Array.from(document.querySelectorAll('[data-filter]'));
    const searchInput = document.getElementById('room-search');
    const propertySelect = document.getElementById('property-filter');
    const noMatch = document.getElementById('no-match');
    let currentFilter = 'all';
    let saving = false;

    const num = (v) => (v === '' || v === null || v === undefined ? null : parseFloat(v));
    const round3 = (v) => Math.round(v * 1000) / 1000;
    const esc = (v) => window.escapeHtml(v);

    const getInvoice = (roomEl) => {
        try { return JSON.parse(roomEl.dataset.invoice || 'null'); } catch (e) { return null; }
    };
    const setInvoice = (roomEl, inv) => {
        roomEl.dataset.invoice = JSON.stringify(inv || null);
    };

    const isDirty = (box) => {
        const input = box.querySelector('[data-reading-input]');
        const file = box.querySelector('[data-image-input]');
        const value = num(input.value);
        if (value === null) return false;
        const original = num(box.dataset.original);
        return original === null || value !== original || file.files.length > 0;
    };

    const hintOf = (box, diff) => {
        const average = num(box.dataset.average);
        if (diff < 0) return ['rose', 'Nhỏ hơn kỳ trước. Nếu đã thay đồng hồ, khai báo ở trang phòng.'];
        if (average === null || average <= 0) return null;
        if (diff > average * HIGH_FACTOR) return ['amber', 'Cao bất thường so với trung bình ' + average + '.'];
        if (diff < average * LOW_FACTOR) return ['amber', 'Thấp bất thường so với trung bình ' + average + '.'];
        return null;
    };

    const toast = (icon, title) => {
        if (typeof Swal !== 'undefined') {
            Swal.fire({ toast: true, position: 'top-end', icon, title, showConfirmButton: false, timer: 2400, customClass: { popup: 'rounded-xl' } });
        }
    };

    const stageOf = (roomEl) => {
        const inv = getInvoice(roomEl);
        if (inv && inv.status === 'paid') return 'paid';
        if (inv && inv.status === 'issued') return 'unpaid';
        return 'reading';
    };

    const renderRoomBilling = (roomEl) => {
        const roomMeters = Array.from(roomEl.querySelectorAll('[data-meter]'));
        const dirty = roomMeters.some(isDirty);
        const inv = getInvoice(roomEl);
        const stage = stageOf(roomEl);
        const hasDoc = roomEl.dataset.hasDoc === '1';
        const roomId = roomEl.dataset.roomId;
        const roomName = roomEl.dataset.roomName;
        const roomUrl = roomEl.dataset.roomUrl;

        roomEl.dataset.stage = stage;
        roomEl.classList.toggle('bg-indigo-50/35', dirty);

        const mobileBadge = roomEl.querySelector('[data-mobile-badge]');
        if (mobileBadge) {
            if (dirty) mobileBadge.innerHTML = '<span class="badge bg-indigo-50 text-indigo-700 ring-indigo-600/20">Chưa lưu</span>';
            else if (stage === 'paid') mobileBadge.innerHTML = '<span class="badge bg-emerald-50 text-emerald-700 ring-emerald-600/20"><i data-lucide="check" class="w-3 h-3"></i>Đã thu</span>';
            else if (stage === 'unpaid') mobileBadge.innerHTML = '<span class="badge bg-amber-50 text-amber-700 ring-amber-600/20">Chờ thu</span>';
            else if (!hasDoc) mobileBadge.innerHTML = '<span class="badge bg-rose-50 text-rose-700 ring-rose-600/20">Chưa duyệt HĐ</span>';
            else mobileBadge.innerHTML = '<span class="badge bg-slate-100 text-slate-600 ring-slate-500/20">Chưa chốt số</span>';
        }

        const slot = roomEl.querySelector('[data-billing-slot]');
        if (dirty) {
            const label = inv ? 'Lưu cập nhật' : (hasDoc ? 'Lưu & tạo QR' : 'Lưu chỉ số');
            slot.innerHTML = `
                <div class="flex items-center lg:justify-end gap-1.5 lg:pt-4">
                    <button type="button" onclick="window.resetRoom(this)" title="Hoàn tác" class="btn btn-outline btn-sm lg:w-9 lg:px-0 flex-1 lg:flex-none">
                        <i data-lucide="rotate-ccw" class="w-3.5 h-3.5"></i><span class="lg:hidden">Hoàn tác</span>
                    </button>
                    <button type="button" onclick="window.saveRoom(this)" class="btn btn-primary btn-sm flex-1 lg:flex-none">
                        <i data-lucide="check" class="w-3.5 h-3.5"></i> ${label}
                    </button>
                </div>`;
            return;
        }

        if (stage === 'paid' && inv) {
            slot.innerHTML = `
                <div class="flex items-center justify-between lg:flex-col lg:items-end gap-2 lg:pt-1">
                    <div>
                        <p class="text-sm font-bold text-slate-900 tabular-nums">${window.formatVnd(inv.total)}</p>
                        <span class="badge bg-emerald-50 text-emerald-700 ring-emerald-600/20 mt-1"><i data-lucide="check" class="w-3 h-3"></i>Đã thu đủ</span>
                    </div>
                    <button type="button" onclick="window.openInvoiceModal(${roomId})" class="btn btn-outline btn-sm">Chi tiết</button>
                </div>`;
            return;
        }

        if (stage === 'unpaid' && inv) {
            const partialNote = inv.paid_amount > 0
                ? `<p class="text-[11px] text-slate-500 tabular-nums">Đã thu ${window.formatVnd(inv.paid_amount)} / ${window.formatVnd(inv.total)}</p>`
                : `<p class="text-[11px] text-slate-400">Hạn ${esc(inv.due_date)}</p>`;
            slot.innerHTML = `
                <div class="flex flex-col sm:flex-row lg:flex-col sm:items-center lg:items-end justify-between gap-2">
                    <div class="lg:text-right">
                        <p class="text-base font-bold text-slate-900 tabular-nums">${window.formatVnd(inv.remaining)}</p>
                        ${partialNote}
                    </div>
                    <div class="grid grid-cols-2 sm:flex items-center gap-1.5">
                        <button type="button" onclick="window.openInvoiceModal(${roomId})" class="btn btn-outline btn-sm">
                            <i data-lucide="qr-code" class="w-3.5 h-3.5"></i> QR
                        </button>
                        <button type="button" onclick="window.confirmQuickPay(${roomId})" class="btn btn-success btn-sm">
                            <i data-lucide="check" class="w-3.5 h-3.5"></i> Đã thu
                        </button>
                    </div>
                </div>`;
            return;
        }

        if (!hasDoc) {
            slot.innerHTML = `
                <div class="flex items-center justify-between lg:flex-col lg:items-end gap-1 lg:pt-2">
                    <span class="badge bg-amber-50 text-amber-700 ring-amber-600/20">Chưa duyệt HĐ</span>
                    <a href="${roomUrl}" class="text-xs font-medium text-indigo-600 hover:underline">Mở phòng ${esc(roomName)}</a>
                </div>`;
            return;
        }

        // Phiếu nháp cũ (tạo trước khi đổi cơ chế) -> cho bấm Tạo QR ngay
        if (inv && inv.status === 'draft') {
            slot.innerHTML = `
                <div class="flex flex-col sm:flex-row lg:flex-col sm:items-center lg:items-end justify-between gap-2">
                    <div class="lg:text-right">
                        <p class="text-base font-bold text-slate-900 tabular-nums">${window.formatVnd(inv.total)}</p>
                        <p class="text-[11px] text-slate-400">Bản nháp cũ</p>
                    </div>
                    <div class="grid grid-cols-2 sm:flex items-center gap-1.5">
                        <a href="${inv.show_url}" class="btn btn-outline btn-sm">Chi tiết</a>
                        <button type="button" onclick="window.issueOldDraft(${roomId}, this)" class="btn btn-primary btn-sm">
                            <i data-lucide="qr-code" class="w-3.5 h-3.5"></i> Tạo QR
                        </button>
                    </div>
                </div>`;
            return;
        }

        // Đã chốt đủ điện nước từ trước nhưng chưa có phiếu thu -> cho bấm Tạo QR 1 chạm
        const allSaved = roomMeters.every((box) => num(box.dataset.original) !== null);
        if (allSaved && roomEl.dataset.generateUrl) {
            slot.innerHTML = `
                <div class="flex items-center justify-between lg:justify-end gap-2 lg:pt-2">
                    <span class="text-xs text-slate-500 lg:hidden">Đã đủ chỉ số</span>
                    <button type="button" onclick="window.generateRoomInvoice(${roomId}, this)" class="btn btn-primary btn-sm">
                        <i data-lucide="qr-code" class="w-3.5 h-3.5"></i> Tạo phiếu & QR
                    </button>
                </div>`;
            return;
        }

        slot.innerHTML = `
            <div class="flex items-center justify-between lg:justify-end lg:pt-3">
                <span class="text-xs text-slate-400">Nhập đủ điện nước để tạo QR</span>
            </div>`;
    };

    const updateSummary = () => {
        let totalRooms = rooms.length;
        let counts = { all: totalRooms, reading: 0, unpaid: 0, paid: 0 };
        let paidSum = 0;
        let remainingSum = 0;
        let dirtyMeters = 0;
        let dirtyRooms = 0;

        rooms.forEach((roomEl) => {
            const stage = roomEl.dataset.stage || 'reading';
            counts[stage] = (counts[stage] || 0) + 1;

            const inv = getInvoice(roomEl);
            if (inv) {
                paidSum += Number(inv.paid_amount || 0);
                remainingSum += Number(inv.remaining || 0);
            }

            const roomDirty = Array.from(roomEl.querySelectorAll('[data-meter]')).filter(isDirty).length;
            if (roomDirty > 0) {
                dirtyMeters += roomDirty;
                dirtyRooms++;
            }
        });

        const pct = totalRooms > 0 ? Math.round(counts.paid / totalRooms * 100) : 0;
        const allPaid = totalRooms > 0 && counts.paid === totalRooms;

        if (paidRoomsEl) {
            paidRoomsEl.textContent = counts.paid;
            paidRoomsEl.className = (allPaid ? 'text-emerald-600' : 'text-indigo-600') + ' tabular-nums';
        }
        if (progressPercentEl) {
            progressPercentEl.textContent = pct + '%';
            progressPercentEl.className = 'text-xs font-semibold tabular-nums ' + (allPaid ? 'text-emerald-600' : 'text-slate-500');
        }
        if (progressBarEl) {
            progressBarEl.style.width = pct + '%';
            progressBarEl.className = 'h-full rounded-full transition-all duration-300 ' + (allPaid ? 'bg-emerald-500' : 'bg-indigo-500');
        }
        if (summaryPaidEl) summaryPaidEl.textContent = window.formatVnd(paidSum);
        if (summaryRemainingEl) {
            summaryRemainingEl.textContent = window.formatVnd(remainingSum);
            summaryRemainingEl.className = 'text-sm sm:text-base font-bold tabular-nums whitespace-nowrap ' + (remainingSum > 0 ? 'text-rose-600' : 'text-slate-400');
        }

        document.querySelectorAll('[data-filter-count]').forEach((el) => {
            el.textContent = counts[el.dataset.filterCount] ?? 0;
        });

        dirtyCountEl.textContent = dirtyMeters;
        if (dirtyRoomsEl) dirtyRoomsEl.textContent = dirtyRooms;
        saveBar.classList.toggle('hidden', dirtyMeters === 0);
        saveBar.classList.toggle('flex', dirtyMeters > 0);
    };

    const refreshMeter = (box) => {
        const input = box.querySelector('[data-reading-input]');
        const pill = box.querySelector('[data-consumption-pill]');
        const out = box.querySelector('[data-consumption]');
        const hint = box.querySelector('[data-hint]');
        const value = num(input.value);
        const unit = box.dataset.unit;

        if (value === null) {
            out.textContent = '-';
            pill.className = 'inline-flex items-center justify-center min-w-[4.75rem] px-2 h-11 sm:h-10 rounded-lg bg-slate-100 text-slate-400 text-xs font-semibold tabular-nums whitespace-nowrap shrink-0';
            hint.classList.add('hidden');
        } else {
            const diff = round3(value - parseFloat(box.dataset.previous));
            out.textContent = (diff >= 0 ? '+' : '') + diff + ' ' + unit;
            const warning = hintOf(box, diff);
            const pillTone = diff < 0
                ? 'bg-rose-50 text-rose-700 ring-1 ring-inset ring-rose-600/20'
                : (warning ? 'bg-amber-50 text-amber-800 ring-1 ring-inset ring-amber-600/20' : 'bg-emerald-50 text-emerald-700 ring-1 ring-inset ring-emerald-600/20');
            pill.className = 'inline-flex items-center justify-center min-w-[4.75rem] px-2 h-11 sm:h-10 rounded-lg text-xs font-semibold tabular-nums whitespace-nowrap shrink-0 ' + pillTone;

            hint.classList.toggle('hidden', !warning);
            if (warning) {
                hint.className = 'text-xs rounded-md px-2 py-1 break-words ' + (warning[0] === 'rose' ? 'bg-rose-50 text-rose-700' : 'bg-amber-50 text-amber-800');
                hint.textContent = warning[1];
            }
        }

        const dirty = isDirty(box);
        box.classList.toggle('border-indigo-200', dirty);
        box.classList.toggle('bg-white', dirty);
        box.classList.toggle('border-transparent', !dirty);

        renderRoomBilling(box.closest('[data-room]'));
        updateSummary();
        if (typeof lucide !== 'undefined') lucide.createIcons();
    };

    const setThumb = (box, url) => {
        const btn = box.querySelector('[data-thumb-btn]');
        const img = box.querySelector('[data-thumb-img]');
        if (url) {
            img.src = url;
            btn.classList.remove('hidden');
        } else {
            img.removeAttribute('src');
            btn.classList.add('hidden');
        }
    };

    const showMeterError = (box, message) => {
        const err = box.querySelector('[data-error]');
        const input = box.querySelector('[data-reading-input]');
        err.textContent = message || '';
        err.classList.toggle('hidden', !message);
        input.classList.toggle('border-rose-400', !!message);
    };

    const saveBoxes = async (targetBoxes, triggerBtn = null) => {
        const dirtyBoxes = targetBoxes.filter(isDirty);
        if (dirtyBoxes.length === 0 || saving) return;

        saving = true;
        if (triggerBtn) {
            triggerBtn.disabled = true;
            triggerBtn.classList.add('opacity-70');
        }

        const body = new FormData();
        body.append('_token', csrfToken);
        body.append('period', period);
        dirtyBoxes.forEach((box) => {
            const id = box.dataset.meterId;
            const input = box.querySelector('[data-reading-input]');
            const file = box.querySelector('[data-image-input]');
            const suggested = box.querySelector('[data-suggested-input]');
            body.append(`readings[${id}][value]`, input.value);
            if (suggested && suggested.value !== '') body.append(`readings[${id}][suggested]`, suggested.value);
            if (file && file.files.length > 0) body.append(`readings[${id}][image]`, file.files[0]);
            showMeterError(box, '');
        });

        try {
            const response = await fetch(storeUrl, {
                method: 'POST',
                body,
                headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': csrfToken }
            });
            const result = await response.json();

            const savedReadings = result.readings || {};
            const syncedInvoices = result.invoices || {};
            const errors = result.errors || {};

            Object.entries(syncedInvoices).forEach(([roomId, inv]) => {
                const roomEl = document.getElementById('room-' + roomId);
                if (roomEl) setInvoice(roomEl, inv);
            });

            dirtyBoxes.forEach((box) => {
                const id = box.dataset.meterId;
                if (savedReadings[id]) {
                    const data = savedReadings[id];
                    box.dataset.original = data.reading;
                    box.querySelector('[data-reading-input]').value = data.reading;
                    const file = box.querySelector('[data-image-input]');
                    if (file) file.value = '';
                    const photoBtn = box.querySelector('[data-photo-button]');
                    photoBtn.classList.remove('bg-emerald-50', 'text-emerald-700', 'border-emerald-300');
                    if (data.image_url) {
                        box.dataset.savedImage = data.image_url;
                        setThumb(box, data.image_url);
                    }
                    const recStatus = box.querySelector('[data-recognize-status]');
                    if (recStatus) recStatus.classList.add('hidden');
                    showMeterError(box, '');
                } else if (errors[id]) {
                    showMeterError(box, errors[id]);
                }
                refreshMeter(box);
            });

            if (Object.keys(errors).length > 0) {
                toast('warning', result.saved > 0 ? `Đã lưu ${result.saved} chỉ số, còn dòng lỗi.` : (result.message || 'Có chỉ số chưa hợp lệ.'));
            } else if (result.status) {
                toast('success', result.message || 'Đã lưu và cập nhật phiếu thu.');
            } else {
                toast('error', result.message || 'Không lưu được chỉ số.');
            }
            applyFilter();
        } catch (e) {
            toast('error', 'Lỗi kết nối, vui lòng thử lại.');
        } finally {
            saving = false;
            if (triggerBtn) {
                triggerBtn.disabled = false;
                triggerBtn.classList.remove('opacity-70');
            }
        }
    };

    const resetBox = (box) => {
        const orig = box.dataset.original ?? '';
        box.querySelector('[data-reading-input]').value = orig;
        const file = box.querySelector('[data-image-input]');
        if (file) file.value = '';
        const photoBtn = box.querySelector('[data-photo-button]');
        photoBtn.classList.remove('bg-emerald-50', 'text-emerald-700', 'border-emerald-300');
        setThumb(box, box.dataset.savedImage || '');
        const recStatus = box.querySelector('[data-recognize-status]');
        if (recStatus) recStatus.classList.add('hidden');
        showMeterError(box, '');
        refreshMeter(box);
    };

    /** Gửi xác nhận nhận tiền (đủ hoặc một phần) qua AJAX và khóa ô chỉ số của phòng. */
    const submitPayment = async (roomId, amount = null, note = '') => {
        const roomEl = document.getElementById('room-' + roomId);
        const inv = getInvoice(roomEl);
        if (!inv) return false;

        const payload = {};
        if (amount !== null) payload.amount = amount;
        if (note) payload.note = note;

        try {
            const response = await fetch(inv.pay_url, {
                method: 'POST',
                headers: { 'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrfToken },
                body: JSON.stringify(payload)
            });
            const result = await response.json();
            if (!result.status) {
                toast('error', result.message || 'Không xác nhận được thanh toán.');
                return false;
            }

            Object.assign(inv, result.invoice);
            setInvoice(roomEl, inv);

            // Khóa ô nhập chỉ số trên giao diện vì phòng đã có tiền thu
            roomEl.querySelectorAll('[data-meter] [data-reading-input]').forEach((el) => { el.disabled = true; });
            roomEl.querySelectorAll('[data-meter] [data-image-input]').forEach((el) => { el.disabled = true; });

            renderRoomBilling(roomEl);
            updateSummary();
            applyFilter();
            if (typeof lucide !== 'undefined') lucide.createIcons();
            toast('success', result.message || 'Đã xác nhận thu tiền.');
            return true;
        } catch (e) {
            toast('error', 'Lỗi kết nối, vui lòng thử lại.');
            return false;
        }
    };

    window.confirmQuickPay = function (roomId) {
        const roomEl = document.getElementById('room-' + roomId);
        const inv = getInvoice(roomEl);
        if (!inv) return;

        window.swalConfirm.fire({
            icon: 'question',
            iconColor: '#059669',
            title: 'Xác nhận đã thu tiền?',
            html: `<p class="text-sm text-slate-600">Phòng <b>${esc(roomEl.dataset.roomName)}</b>: <b class="text-slate-900">${window.formatVnd(inv.remaining)}</b></p>`,
            showCancelButton: true,
            confirmButtonText: 'Đã nhận đủ',
            cancelButtonText: 'Hủy'
        }).then((r) => {
            if (r.isConfirmed) submitPayment(roomId);
        });
    };

    /** Tạo phiếu thu & QR cho phòng đã có sẵn chỉ số từ trước. */
    window.generateRoomInvoice = async function (roomId, btn) {
        const roomEl = document.getElementById('room-' + roomId);
        const url = roomEl?.dataset.generateUrl;
        if (!url) return;
        btn.disabled = true;
        try {
            const res = await fetch(url, {
                method: 'POST',
                headers: { 'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrfToken },
                body: JSON.stringify({ period })
            });
            const result = await res.json();
            if (!result.status || !result.invoice) {
                toast('error', result.message || 'Không tạo được phiếu thu.');
                btn.disabled = false;
                return;
            }
            setInvoice(roomEl, result.invoice);
            renderRoomBilling(roomEl);
            updateSummary();
            applyFilter();
            if (typeof lucide !== 'undefined') lucide.createIcons();
            toast('success', result.message || 'Đã tạo phiếu thu và mã QR.');
            window.openInvoiceModal(roomId);
        } catch (e) {
            toast('error', 'Lỗi kết nối, vui lòng thử lại.');
            btn.disabled = false;
        }
    };

    /** Phát hành bản nháp cũ để tạo mã QR ngay. */
    window.issueOldDraft = async function (roomId, btn) {
        const roomEl = document.getElementById('room-' + roomId);
        const inv = getInvoice(roomEl);
        if (!inv || !inv.issue_url) return;
        btn.disabled = true;
        try {
            const res = await fetch(inv.issue_url, {
                method: 'POST',
                headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': csrfToken }
            });
            const result = await res.json();
            if (!result.status || !result.invoice) {
                toast('error', result.message || 'Không tạo được QR.');
                btn.disabled = false;
                return;
            }
            setInvoice(roomEl, result.invoice);
            renderRoomBilling(roomEl);
            updateSummary();
            applyFilter();
            if (typeof lucide !== 'undefined') lucide.createIcons();
            toast('success', 'Đã tạo mã QR.');
            window.openInvoiceModal(roomId);
        } catch (e) {
            toast('error', 'Lỗi kết nối, vui lòng thử lại.');
            btn.disabled = false;
        }
    };

    window.openInvoiceModal = async function (roomId) {
        const roomEl = document.getElementById('room-' + roomId);
        const inv = getInvoice(roomEl);
        if (!inv) return;

        const titleEl = document.getElementById('qr-modal-title');
        const subEl = document.getElementById('qr-modal-sub');
        const bodyEl = document.getElementById('qr-modal-body');

        titleEl.textContent = `Phòng ${roomEl.dataset.roomName} · ${inv.code}`;
        subEl.textContent = 'Đang tải chi tiết...';
        bodyEl.innerHTML = '<p class="text-sm text-slate-400 text-center py-8">Đang tải...</p>';
        window.openOverlay('qr-modal');

        try {
            const res = await fetch(inv.show_url, { headers: { 'Accept': 'application/json' } });
            const data = await res.json();
            subEl.textContent = `${data.property_name}${data.owner_name ? ' · ' + data.owner_name : ''} · Kỳ ${data.period_label} · Hạn ${data.due_date}`;

            const itemsHtml = data.items.map((item) => `
                <div class="py-2 first:pt-0 flex items-start justify-between gap-3">
                    <div class="min-w-0 flex-1">
                        <p class="text-sm font-medium text-slate-900 break-words">${esc(item.description)}</p>
                        <p class="text-xs text-slate-500 break-words">${item.quantity}${item.unit ? ' ' + esc(item.unit) : ''} × ${window.formatVnd(item.unit_price)}${item.detail ? ' · ' + esc(item.detail) : ''}</p>
                    </div>
                    <p class="text-sm font-semibold text-slate-900 tabular-nums whitespace-nowrap">${window.formatVnd(item.amount)}</p>
                </div>`).join('');

            const qrBlock = data.remaining > 0
                ? (data.qr
                    ? `<div class="rounded-xl border border-slate-200 p-4 space-y-3 text-center">
                            <img src="${data.qr.image}" alt="QR thanh toán" class="mx-auto w-48 h-48 rounded-lg border border-slate-100">
                            <dl class="divide-y divide-slate-100 text-xs text-left">
                                <div class="flex justify-between gap-2 py-1.5"><dt class="text-slate-500">${data.qr.account_type === 'wallet' ? 'Ví' : 'Ngân hàng'}</dt><dd class="font-semibold text-slate-900 text-right">${esc(data.qr.bank_name)}</dd></div>
                                <div class="flex items-center justify-between gap-2 py-1.5"><dt class="text-slate-500">Số TK</dt><dd class="flex items-center gap-1"><b class="text-slate-900 tabular-nums">${esc(data.qr.account_number)}</b><button type="button" onclick="window.copyText(${JSON.stringify(data.qr.account_number)})" class="p-1 text-slate-400 hover:text-indigo-600"><i data-lucide="copy" class="w-3.5 h-3.5"></i></button></dd></div>
                                <div class="flex justify-between gap-2 py-1.5"><dt class="text-slate-500">Chủ TK</dt><dd class="font-semibold text-slate-900 text-right">${esc(data.qr.account_name)}</dd></div>
                                <div class="flex items-center justify-between gap-2 py-1.5"><dt class="text-slate-500">Nội dung</dt><dd class="flex items-center gap-1"><b class="text-slate-900">${esc(data.qr.content)}</b><button type="button" onclick="window.copyText(${JSON.stringify(data.qr.content)})" class="p-1 text-slate-400 hover:text-indigo-600"><i data-lucide="copy" class="w-3.5 h-3.5"></i></button></dd></div>
                            </dl>
                       </div>`
                    : `<a href="${data.payment_account_url}" class="block rounded-xl border border-amber-200 bg-amber-50 p-4 text-center text-sm font-medium text-amber-900 hover:bg-amber-100/70">Chưa cài tài khoản nhận tiền. Bấm để cài QR.</a>`)
                : `<div class="rounded-xl border border-emerald-200 bg-emerald-50 p-5 text-center space-y-1">
                        <i data-lucide="circle-check" class="w-8 h-8 text-emerald-600 mx-auto"></i>
                        <p class="text-sm font-bold text-emerald-900">Đã thu đủ ${window.formatVnd(data.total)}</p>
                   </div>`;

            const payActionBlock = data.remaining > 0 ? `
                <div class="space-y-2.5 pt-3 border-t border-slate-100">
                    <button type="button" id="modal-pay-full" class="btn btn-success w-full">
                        <i data-lucide="check" class="w-4 h-4"></i> Xác nhận đã thu đủ (${window.formatVnd(data.remaining)})
                    </button>
                    <details class="rounded-lg border border-slate-200 p-3">
                        <summary class="text-xs font-semibold text-slate-600 cursor-pointer">Thu một phần / ghi chú</summary>
                        <div class="mt-3 space-y-2.5">
                            <input type="number" id="modal-partial-amount" min="1" max="${data.remaining}" value="${data.remaining}" class="form-input tabular-nums" placeholder="Số tiền thu">
                            <input type="text" id="modal-partial-note" maxlength="500" class="form-input" placeholder="Ghi chú (không bắt buộc)">
                            <button type="button" id="modal-pay-partial" class="btn btn-primary btn-sm w-full">Lưu khoản thu</button>
                        </div>
                    </details>
                </div>` : '';

            bodyEl.innerHTML = `
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 items-start">
                    <div class="space-y-3">
                        ${qrBlock}
                        <div class="grid grid-cols-2 gap-2">
                            <a href="${data.pdf_url}" class="btn btn-outline btn-sm"><i data-lucide="file-down" class="w-3.5 h-3.5"></i> Tải PDF</a>
                            <a href="${data.show_url}" class="btn btn-outline btn-sm"><i data-lucide="pencil" class="w-3.5 h-3.5"></i> ${data.paid_amount === 0 ? 'Sửa / Phát sinh' : 'Xem chi tiết'}</a>
                        </div>
                    </div>
                    <div class="space-y-3">
                        <div class="divide-y divide-slate-100">${itemsHtml}</div>
                        <div class="pt-2.5 border-t border-slate-200 space-y-1 text-sm">
                            <div class="flex justify-between"><span class="text-slate-500">Tổng cộng</span><b class="text-slate-900 tabular-nums">${window.formatVnd(data.total)}</b></div>
                            ${data.paid_amount > 0 ? `<div class="flex justify-between"><span class="text-slate-500">Đã thu</span><b class="text-emerald-700 tabular-nums">${window.formatVnd(data.paid_amount)}</b></div>` : ''}
                            ${data.remaining > 0 ? `<div class="flex justify-between"><span class="text-slate-600 font-semibold">Còn phải thu</span><b class="text-rose-600 tabular-nums">${window.formatVnd(data.remaining)}</b></div>` : ''}
                        </div>
                        ${payActionBlock}
                    </div>
                </div>`;

            if (typeof lucide !== 'undefined') lucide.createIcons();

            document.getElementById('modal-pay-full')?.addEventListener('click', async (e) => {
                e.currentTarget.disabled = true;
                if (await submitPayment(roomId)) window.closeOverlay('qr-modal');
                else e.currentTarget.disabled = false;
            });

            document.getElementById('modal-pay-partial')?.addEventListener('click', async (e) => {
                const amt = parseInt(document.getElementById('modal-partial-amount').value, 10);
                const note = document.getElementById('modal-partial-note').value.trim();
                if (!amt || amt < 1) { toast('error', 'Nhập số tiền hợp lệ.'); return; }
                e.currentTarget.disabled = true;
                if (await submitPayment(roomId, amt, note)) window.closeOverlay('qr-modal');
                else e.currentTarget.disabled = false;
            });
        } catch (e) {
            bodyEl.innerHTML = '<p class="text-sm text-rose-600 text-center py-6">Không tải được thông tin phiếu thu.</p>';
        }
    };

    window.saveRoom = function (btn) {
        const roomEl = btn.closest('[data-room]');
        saveBoxes(Array.from(roomEl.querySelectorAll('[data-meter]')), btn);
    };

    window.resetRoom = function (btn) {
        const roomEl = btn.closest('[data-room]');
        roomEl.querySelectorAll('[data-meter]').forEach(resetBox);
    };

    window.resetAllDirty = function () {
        meters.filter(isDirty).forEach(resetBox);
    };

    window.openPhotoLightbox = function (url, caption) {
        if (!url) return;
        document.getElementById('lightbox-image').src = url;
        document.getElementById('lightbox-caption').textContent = caption || 'Ảnh đồng hồ';
        window.openOverlay('photo-lightbox');
    };

    window.openMeterPhoto = function (btn) {
        const box = btn.closest('[data-meter]');
        const img = btn.querySelector('[data-thumb-img]');
        if (img && img.src) window.openPhotoLightbox(img.src, box.dataset.caption);
    };

    meters.forEach((box) => {
        const input = box.querySelector('[data-reading-input]');
        const fileInput = box.querySelector('[data-image-input]');

        input.addEventListener('input', () => {
            showMeterError(box, '');
            refreshMeter(box);
        });

        input.addEventListener('keydown', (event) => {
            if (event.key !== 'Enter') return;
            event.preventDefault();
            const visible = Array.from(form.querySelectorAll('[data-reading-input]')).filter((el) => el.offsetParent !== null && !el.disabled);
            const next = visible[visible.indexOf(input) + 1];
            if (next) { next.focus(); next.select(); } else { input.blur(); }
        });

        fileInput.addEventListener('change', () => {
            const picked = fileInput.files.length > 0;
            const photoBtn = box.querySelector('[data-photo-button]');
            photoBtn.classList.toggle('bg-emerald-50', picked);
            photoBtn.classList.toggle('text-emerald-700', picked);
            photoBtn.classList.toggle('border-emerald-300', picked);
            setThumb(box, picked ? URL.createObjectURL(fileInput.files[0]) : (box.dataset.savedImage || ''));
            refreshMeter(box);
        });

        refreshMeter(box);
    });

    rooms.forEach(renderRoomBilling);
    updateSummary();
    if (typeof lucide !== 'undefined') lucide.createIcons();

    form.addEventListener('submit', (event) => {
        event.preventDefault();
        saveBoxes(meters, document.getElementById('save-all-btn'));
    });

    document.addEventListener('keydown', (event) => {
        if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 's') {
            if (meters.some(isDirty)) {
                event.preventDefault();
                saveBoxes(meters, document.getElementById('save-all-btn'));
            }
        }
    });

    window.addEventListener('beforeunload', (event) => {
        if (saving || !meters.some(isDirty)) return;
        event.preventDefault();
        event.returnValue = '';
    });

    const applyFilter = () => {
        const keyword = searchInput.value.trim().toLowerCase();
        const property = propertySelect ? propertySelect.value : '';
        let shown = 0;

        rooms.forEach((roomEl) => {
            const visible = (currentFilter === 'all' || roomEl.dataset.stage === currentFilter)
                && (keyword === '' || roomEl.dataset.search.includes(keyword))
                && (property === '' || roomEl.closest('[data-property]').dataset.property === property);
            roomEl.classList.toggle('hidden', !visible);
            if (visible) shown++;
        });
        form.querySelectorAll('[data-property]').forEach((section) => {
            section.classList.toggle('hidden', !section.querySelector('[data-room]:not(.hidden)'));
        });
        noMatch.classList.toggle('hidden', shown > 0);

        chips.forEach((chip) => {
            const active = chip.dataset.filter === currentFilter;
            chip.setAttribute('aria-pressed', active);
            chip.classList.toggle('chip-active', active);
            chip.classList.toggle('chip-idle', !active);
        });
    };

    chips.forEach((chip) => chip.addEventListener('click', () => { currentFilter = chip.dataset.filter; applyFilter(); }));
    searchInput.addEventListener('input', applyFilter);
    if (propertySelect) propertySelect.addEventListener('change', applyFilter);
    applyFilter();

    const firstError = form.querySelector('[data-error]:not(.hidden)');
    if (firstError) firstError.closest('[data-room]')?.scrollIntoView({ block: 'center' });

    meters.filter((box) => box.dataset.recognizeUrl).forEach((box) => {
        const fileInput = box.querySelector('[data-image-input]');
        const input = box.querySelector('[data-reading-input]');
        const suggested = box.querySelector('[data-suggested-input]');
        const status = box.querySelector('[data-recognize-status]');

        const showStatus = (tone, lines) => {
            status.className = 'text-xs rounded-md px-2 py-1.5 break-words space-y-0.5 ' + tone;
            status.replaceChildren(...lines.map((text) => {
                const p = document.createElement('p');
                p.textContent = text;
                return p;
            }));
        };

        fileInput.addEventListener('change', async () => {
            if (!fileInput.files.length) return;
            suggested.value = '';
            showStatus('bg-slate-100 text-slate-600', ['Đang đọc chỉ số từ ảnh...']);

            const body = new FormData();
            body.append('image', fileInput.files[0]);
            body.append('period', box.dataset.period);

            try {
                const response = await fetch(box.dataset.recognizeUrl, {
                    method: 'POST',
                    body,
                    headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': csrfToken }
                });
                const result = await response.json();
                if (!result.status) {
                    showStatus('bg-rose-50 text-rose-700', [result.message]);
                    return;
                }
                input.value = result.reading;
                suggested.value = result.reading;
                refreshMeter(box);
                const warned = result.warnings.length > 0;
                showStatus(warned ? 'bg-amber-50 text-amber-800' : 'bg-emerald-50 text-emerald-700', [result.message].concat(result.warnings));
            } catch (e) {
                showStatus('bg-rose-50 text-rose-700', ['Không đọc được ảnh, hãy nhập tay.']);
            }
        });
    });
})();
</script>
@endpush
