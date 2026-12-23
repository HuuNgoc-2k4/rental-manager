@extends('layouts.app')

@php
    $periodLabel = \App\Models\MeterReading::periodStart($period)->format('m/Y');
    $rows = collect($sheet)->map(function ($row) {
        $meters = collect($row['meters']);
        $invoice = $row['invoice'];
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
            'verify_url' => route('manage.invoices.verify-payment', $invoice),
            'issue_url' => route('manage.invoices.issue', $invoice)
        ] : null;

        return $row;
    });
    $totalRooms = $rows->count();
    $paidRooms = $rows->where('stage', 'paid')->count();
    $unpaidRooms = $rows->where('stage', 'unpaid')->count();
    $readingRooms = $rows->where('stage', 'reading')->count();
    $allMeters = $rows->flatMap(fn ($row) => $row['meters']);
    $totalMeters = $allMeters->count();
    $recordedMeters = $allMeters->filter(fn ($m) => !empty($m['reading']))->count();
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

@section('title', 'Thu tiền tháng')

@section('page_actions')
    <div class="flex flex-wrap gap-2 w-full sm:w-auto">
        @if($rows->isNotEmpty() && ($recognitionEnabled || $onDeviceEnabled))
            <button type="button" onclick="window.openMeterScanner()" class="btn btn-primary flex-1 sm:flex-none">
                <i data-lucide="scan-line" class="w-4 h-4"></i> Quét camera
            </button>
        @endif
        @if($rows->isNotEmpty())
            <button type="button" id="field-walk-toggle" onclick="window.toggleFieldWalkMode()" class="btn btn-outline flex-1 sm:flex-none">
                <i data-lucide="smartphone" class="w-4 h-4"></i> Đi ghi số
            </button>
        @endif
        @if($sepaySyncEnabled)
            <button type="button" id="sepay-sync-btn" data-url="{{ route('manage.payments.sync-sepay') }}" class="btn btn-outline flex-1 sm:flex-none">
                <i data-lucide="refresh-cw" class="w-4 h-4"></i> Đồng bộ SePay
            </button>
        @endif
        <a href="{{ route('manage.invoices.export', ['period' => $period]) }}" class="btn btn-outline flex-1 sm:flex-none">
            <i data-lucide="download" class="w-4 h-4"></i> Xuất Excel
        </a>
    </div>
@endsection

@section('content')
    @include('partials.billing-tabs')

    <div class="space-y-4">
        @unless($hasPaymentAccount)
            <x-ui.alert tone="warning" icon="qr-code" :href="route('manage.payment-accounts.index')" actionLabel="Cài ngay">
                Chưa cài tài khoản nhận tiền nên phiếu thu chưa có mã QR.
            </x-ui.alert>
        @endunless

        {{-- Thanh tổng quan kỳ: chọn kỳ + tiến độ thu + tổng tiền --}}
        <div class="card p-3.5 sm:p-4">
            <div class="flex flex-col lg:flex-row lg:items-center gap-3 lg:gap-4">
                <div class="lg:w-72 shrink-0">
                    @include('partials.period-bar', ['routeName' => 'manage.meter-readings.index'])
                </div>

                <div class="flex-1 min-w-0">
                    <div class="flex items-baseline justify-between gap-3">
                        <p class="text-sm font-semibold text-slate-900">
                            Kỳ {{ $periodLabel }}: <span id="paid-rooms-count" class="{{ $allPaid ? 'text-emerald-600' : 'text-teal-700' }} tabular-nums">{{ $paidRooms }}</span>/<span class="tabular-nums">{{ $totalRooms }}</span> phòng đã thu
                            <span class="text-xs font-normal text-slate-400 ml-1.5 tabular-nums">({{ $recordedMeters }}/{{ $totalMeters }} đồng hồ đã chốt)</span>
                        </p>
                        <span id="progress-percent" class="text-xs font-semibold tabular-nums {{ $allPaid ? 'text-emerald-600' : 'text-slate-500' }}">{{ $percent }}%</span>
                    </div>
                    <div class="mt-2 h-2 rounded-full bg-slate-100 overflow-hidden" role="progressbar" aria-valuenow="{{ $percent }}" aria-valuemin="0" aria-valuemax="100">
                        <div id="progress-bar" class="h-full rounded-full transition-all duration-300 {{ $allPaid ? 'bg-emerald-500' : 'bg-teal-600' }}" style="width: {{ $percent }}%"></div>
                    </div>
                    @if($recognitionEnabled || $onDeviceEnabled)
                        <p class="text-[11px] text-teal-700 mt-1.5 flex items-start gap-1 break-words">
                            <i data-lucide="scan-line" class="w-3.5 h-3.5 shrink-0 mt-px"></i> AI nhận diện đồng hồ đang bật: bấm Quét camera hoặc biểu tượng máy ảnh ở từng ô, đưa ô số vào khung là tự đọc.
                        </p>
                    @endif
                </div>

                <div class="grid grid-cols-2 gap-5 pt-2 border-t border-slate-100 lg:pt-0 lg:border-t-0 lg:border-l lg:pl-5 shrink-0">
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
                <x-ui.empty-state icon="wallet" :title="'Không có phòng cần thu tiền kỳ '.$periodLabel" text="Các phòng đang thuê trong kỳ này sẽ tự động hiển thị tại đây." />
            </div>
        @else
            {{-- Thanh lọc và tìm kiếm --}}
            <div class="flex flex-col lg:flex-row lg:items-center gap-2.5">
                <div class="flex items-center gap-1.5 overflow-x-auto -mx-3.5 px-3.5 sm:mx-0 sm:px-0 pb-0.5 lg:pb-0" role="group" aria-label="Lọc phòng">
                    @foreach($filters as $key => [$label, $count])
                        <button type="button" data-filter="{{ $key }}" aria-pressed="{{ $key === 'all' ? 'true' : 'false' }}" class="filter-chip chip chip-idle">
                            {{ $label }} <span data-filter-count="{{ $key }}" class="text-xs opacity-75 tabular-nums">{{ $count }}</span>
                        </button>
                    @endforeach
                </div>

                <div class="flex items-center gap-2 lg:ml-auto flex-1 lg:flex-none">
                    <div class="relative flex-1 min-w-0 lg:w-56">
                        <i data-lucide="search" class="w-4 h-4 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none"></i>
                        <label for="room-search" class="sr-only">Tìm phòng</label>
                        <input type="search" id="room-search" placeholder="Tìm phòng, chủ hộ" autocomplete="off" class="form-input pl-9">
                    </div>
                    @if($properties->count() > 1)
                        <label for="property-filter" class="sr-only">Khu trọ</label>
                        <select id="property-filter" class="form-input w-36 sm:w-40 shrink-0">
                            <option value="">Tất cả khu</option>
                            @foreach($properties as $propertyId => $group)
                                <option value="{{ $propertyId }}">{{ $group->first()['room']->property->name }}</option>
                            @endforeach
                        </select>
                    @endif
                </div>
            </div>

            {{-- Thanh điều hướng chế độ Đi ghi số từng phòng (Field-Walk Mode) --}}
            <div id="field-walk-bar" class="hidden card border-teal-200 bg-teal-50/70 p-3 flex flex-col sm:flex-row sm:items-center justify-between gap-2.5">
                <div class="flex items-center gap-2 min-w-0">
                    <span class="w-7 h-7 rounded-lg bg-teal-700 text-white flex items-center justify-center shrink-0">
                        <i data-lucide="scan-line" class="w-4 h-4"></i>
                    </span>
                    <div class="min-w-0">
                        <p id="field-walk-position" class="text-sm font-bold text-teal-950 truncate">Chế độ đi ghi số</p>
                        <p class="text-xs text-teal-800/80">Chụp ảnh hoặc nhập chỉ số, sau đó bấm Lưu và sang phòng kế tiếp.</p>
                    </div>
                </div>
                <div class="flex items-center gap-1.5 shrink-0">
                    <button type="button" id="field-walk-prev" onclick="window.stepFieldWalk(-1)" class="btn btn-outline btn-sm">Trước</button>
                    <button type="button" id="field-walk-save-next" onclick="window.saveAndNextFieldWalk()" class="btn btn-primary btn-sm flex-1 sm:flex-none">Lưu &amp; Tiếp</button>
                    <button type="button" id="field-walk-next" onclick="window.stepFieldWalk(1)" class="btn btn-outline btn-sm">Sau</button>
                </div>
            </div>

            <form id="sheet-form" method="POST" action="{{ route('manage.meter-readings.store') }}" enctype="multipart/form-data" data-sepay-enabled="{{ $sepayEnabled ? '1' : '0' }}">
                @csrf
                <input type="hidden" name="period" value="{{ $period }}">

                <div id="sheet-card" class="card overflow-hidden">
                    <div class="hidden lg:grid lg:grid-cols-[minmax(9rem,1fr)_minmax(19.5rem,1.4fr)_minmax(19.5rem,1.4fr)_minmax(14rem,1.2fr)] gap-4 px-4 py-2.5 bg-slate-50/90 border-b border-slate-200/80 text-xs font-medium text-slate-500">
                        <span>Phòng</span>
                        <span class="flex items-center gap-1.5"><i data-lucide="zap" class="w-3.5 h-3.5 text-amber-500"></i>Điện (kWh)</span>
                        <span class="flex items-center gap-1.5"><i data-lucide="droplet" class="w-3.5 h-3.5 text-sky-500"></i>Nước (m³)</span>
                        <span class="text-right">Thanh toán</span>
                    </div>

                    @foreach($properties as $propertyId => $group)
                        <div data-property="{{ $propertyId }}" class="divide-y divide-slate-100 {{ !$loop->first ? 'border-t border-slate-200/80' : '' }}">
                            @if($properties->count() > 1)
                                <div class="px-4 py-1.5 bg-slate-50/60 text-xs font-semibold text-slate-500 break-words">
                                    {{ $group->first()['room']->property->name }}
                                </div>
                            @endif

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
                                     class="grid grid-cols-1 lg:grid-cols-[minmax(9rem,1fr)_minmax(19.5rem,1.4fr)_minmax(19.5rem,1.4fr)_minmax(14rem,1.2fr)] gap-2.5 lg:gap-4 px-4 py-3.5 lg:items-center hover:bg-slate-50/60 transition-colors scroll-mt-4">

                                    {{-- Cột 1: Phòng và chủ hộ --}}
                                    <div class="flex items-center justify-between gap-2 lg:block min-w-0">
                                        <div class="min-w-0">
                                            <a href="{{ route('manage.rooms.show', $room) }}" class="text-sm font-semibold text-slate-900 hover:text-teal-700 break-words">Phòng {{ $room->name }}</a>
                                            <p class="text-xs text-slate-500 break-words">{{ $row['owner'] ?? 'Chưa có chủ hộ' }}</p>
                                        </div>
                                        <div class="lg:hidden shrink-0" data-mobile-badge></div>
                                    </div>

                                    {{-- Cột 2: Điện --}}
                                    <div class="space-y-2 min-w-0">
                                        @forelse($row['electric'] as $item)
                                            @include('manage.meter-readings.partials.meter-cell', ['item' => $item, 'room' => $room, 'period' => $period, 'recognitionEnabled' => $recognitionEnabled, 'onDeviceEnabled' => $onDeviceEnabled, 'meterTheme' => $meterTheme])
                                        @empty
                                            <span class="text-xs text-slate-400">Không có đồng hồ điện</span>
                                        @endforelse
                                    </div>

                                    {{-- Cột 3: Nước --}}
                                    <div class="space-y-2 min-w-0">
                                        @forelse($row['water'] as $item)
                                            @include('manage.meter-readings.partials.meter-cell', ['item' => $item, 'room' => $room, 'period' => $period, 'recognitionEnabled' => $recognitionEnabled, 'onDeviceEnabled' => $onDeviceEnabled, 'meterTheme' => $meterTheme])
                                        @empty
                                            <span class="text-xs text-slate-400">Không có đồng hồ nước</span>
                                        @endforelse
                                    </div>

                                    {{-- Cột 4: Tiền & Nút QR / Đã thu / Lưu --}}
                                    <div class="pt-2 border-t border-slate-100 lg:pt-0 lg:border-t-0" data-billing-slot></div>
                                </div>
                            @endforeach
                        </div>
                    @endforeach
                </div>

                <div id="no-match" class="card hidden mt-4">
                    <x-ui.empty-state icon="search-x" title="Không có phòng phù hợp" />
                </div>

                {{-- Thanh lưu hàng loạt nổi đáy màn hình --}}
                <div id="save-bar" class="hidden sticky bottom-0 z-30 mt-4 -mx-3.5 sm:-mx-6 px-3.5 sm:px-6 py-3 bg-white/95 backdrop-blur border-t border-slate-200 shadow-[0_-4px_16px_-4px_rgba(15,23,42,0.08)] flex-col sm:flex-row sm:items-center justify-between gap-2.5 sm:gap-3">
                    <p class="text-sm text-slate-700 min-w-0">
                        <b id="dirty-count" class="text-teal-700 tabular-nums">0</b> chỉ số chưa lưu
                        <span class="text-slate-400">(<span id="dirty-rooms-count" class="tabular-nums">0</span> phòng)</span>
                    </p>
                    <div class="grid grid-cols-2 sm:flex items-center gap-2 shrink-0">
                        <button type="button" onclick="window.resetAllDirty()" class="btn btn-outline">Hủy đổi</button>
                        <button type="submit" id="save-all-btn" class="btn btn-primary"><i data-lucide="save" class="w-4 h-4"></i> Lưu và tạo QR</button>
                    </div>
                </div>
            </form>
        @endif
    </div>

    {{-- Modal xem nhanh mã QR, bảng kê và xác nhận thanh toán --}}
    <div id="qr-modal" data-close-fn="closeActiveModal" onclick="if (event.target === this) window.closeOverlay('qr-modal')"
         class="hidden fixed inset-0 z-50 bg-slate-900/50 backdrop-blur-[1px] opacity-0 transition-opacity duration-200 flex items-end sm:items-center justify-center sm:p-4">
        <div data-panel class="bg-white rounded-t-2xl sm:rounded-2xl w-full max-w-2xl max-h-[92dvh] flex flex-col shadow-2xl scale-95 transition-transform duration-200 pb-safe overflow-hidden">
            <div class="sm:hidden flex justify-center pt-2 pb-0.5 bg-white shrink-0"><span class="w-10 h-1 rounded-full bg-slate-200"></span></div>
            <div class="px-5 py-3.5 border-b border-slate-100 flex items-center justify-between gap-3 shrink-0">
                <div class="min-w-0">
                    <h3 id="qr-modal-title" class="text-base font-bold text-slate-900 break-words">Phiếu thu</h3>
                    <p id="qr-modal-sub" class="text-xs text-slate-500 break-words"></p>
                </div>
                <button type="button" onclick="window.closeOverlay('qr-modal')" aria-label="Đóng" class="btn-icon -mr-1 text-slate-400 hover:text-slate-700 hover:bg-slate-100">
                    <i data-lucide="x" class="w-5 h-5"></i>
                </button>
            </div>
            <div id="qr-modal-body" class="flex-1 overflow-y-auto thin-scroll p-5"></div>
        </div>
    </div>

    @if($rows->isNotEmpty() && ($recognitionEnabled || $onDeviceEnabled))
        @include('manage.meter-readings.partials.camera-scanner', ['recognitionEnabled' => $recognitionEnabled, 'onDeviceEnabled' => $onDeviceEnabled, 'modelVersion' => $modelVersion, 'period' => $period])
    @endif
@endsection

@push('scripts')
<script src="{{ asset('js/pages/meter-sheet.js') }}?v={{ filemtime(public_path('js/pages/meter-sheet.js')) }}"></script>
@if($rows->isNotEmpty() && ($recognitionEnabled || $onDeviceEnabled))
    @if($onDeviceEnabled)
        <script src="{{ asset('vendor/onnxruntime-web/ort.wasm.min.js') }}"></script>
        <script src="{{ asset('js/pages/meter-vision.js') }}?v={{ filemtime(public_path('js/pages/meter-vision.js')) }}"></script>
    @endif
    <script src="{{ asset('js/pages/meter-camera.js') }}?v={{ filemtime(public_path('js/pages/meter-camera.js')) }}"></script>
@endif
@endpush
