@extends('layouts.app')

@php
    $status = \App\Enums\Property\RoomStatus::tryFrom($room->status);
    $contract = $room->activeContract;
    $links = $contract?->liveLinks ?? collect();
    $residentCount = $links->where('approval_status', \App\Enums\Contract\MemberApproval::Approved->value)->count();
    $owner = $links->firstWhere('is_primary', true)?->tenant;
    $document = $contract?->document;
    $documentStatus = $document ? \App\Enums\Contract\ContractDocumentStatus::tryFrom($document->status) : null;
    $isVacant = $room->status === \App\Enums\Property\RoomStatus::Vacant->value;
    $isMaintenance = $room->status === \App\Enums\Property\RoomStatus::Maintenance->value;
    $rentAmount = number_format((int) ($document->rent ?? $room->base_rent), 0, ',', '.').'đ';
    $debt = $invoices->sum(fn ($invoice) => $invoice->remaining());
    $overdueDays = $invoices->max(fn ($invoice) => $invoice->overdueDays()) ?? 0;
    $breadcrumbs = [
        ['name' => 'Phòng trọ', 'url' => route('manage.rooms.index')],
        ['name' => 'Phòng '.$room->name, 'url' => '#']
    ];
    $daysLeft = ($contract && $contract->end_date) ? (int) now()->startOfDay()->diffInDays($contract->end_date, false) : null;
    $unpaidCount = $invoices->filter(fn ($invoice) => $invoice->remaining() > 0)->count();
    $pendingMembers = $links->filter(fn ($link) => !\App\Enums\Contract\MemberApproval::isApproved($link->approval_status))->count();
    $lastPeriod = now()->subMonthNoOverflow()->format('Y-m');
    $furnitureItems = collect($room->furniture ?? []);
    $menuItem = 'flex w-full items-center gap-3 min-h-[44px] px-4 text-sm font-medium text-left hover:bg-slate-50';
@endphp

@section('title', 'Phòng '.$room->name)
@section('subtitle', $room->property->name.' · '.$room->property->address)

@section('content')
    {{-- Đầu trang: trạng thái và việc chính theo trạng thái --}}
    <div class="card p-4 sm:p-5 mb-3">
        <div class="flex flex-col sm:flex-row sm:items-center gap-3">
            <div class="flex items-center gap-2 flex-wrap min-w-0 sm:flex-1">
                @if($status)<span class="badge {{ $status->color() }}">{{ $status->label() }}</span>@endif
                @if($documentStatus)<span class="badge {{ $documentStatus->color() }}">Hợp đồng {{ mb_strtolower($documentStatus->label()) }}</span>@endif
                <span class="text-sm text-slate-500 break-words min-w-0">{{ implode(' · ', array_filter([$room->room_type, $room->area ? str_replace('.', ',', (string) (float) $room->area).' m²' : null])) }}</span>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                @if($contract)
                    @if(!$document)
                        <button type="button" onclick="window.generateDocument()" class="btn btn-primary flex-1 sm:flex-none"><i data-lucide="file-plus-2" class="w-4 h-4"></i> Lập hợp đồng</button>
                    @else
                        <a href="{{ route('manage.contracts.documents.show', $document) }}" class="btn btn-primary flex-1 sm:flex-none"><i data-lucide="file-text" class="w-4 h-4"></i> Xem hợp đồng</a>
                    @endif
                    <a href="#invoices" class="btn btn-outline flex-1 sm:flex-none"><i data-lucide="receipt-text" class="w-4 h-4"></i> Phiếu thu</a>
                @elseif($isVacant)
                    <button type="button" onclick="window.openOverlay('rent-modal')" class="btn btn-primary flex-1 sm:flex-none"><i data-lucide="key-square" class="w-4 h-4"></i> Cho thuê phòng</button>
                @elseif($isMaintenance)
                    <button type="button" onclick="window.setRoomStatus('vacant')" class="btn btn-primary flex-1 sm:flex-none"><i data-lucide="door-open" class="w-4 h-4"></i> Đánh dấu phòng trống</button>
                @endif

                <details id="room-actions" class="relative ml-auto">
                    <summary class="btn btn-outline cursor-pointer list-none [&::-webkit-details-marker]:hidden"><i data-lucide="ellipsis" class="w-4 h-4"></i> Thao tác</summary>
                    <div class="absolute right-0 top-full mt-1 w-64 max-w-[calc(100vw-2rem)] bg-white rounded-xl border border-slate-200 shadow-lg py-1 z-30">
                        @if($contract)
                            <button type="button" onclick="window.openOverlay('member-modal')" class="{{ $menuItem }} text-slate-700"><i data-lucide="user-plus" class="w-4 h-4 text-slate-400"></i> Thêm người ở cùng</button>
                            @if($contract->end_date)
                                <button type="button" onclick="window.openOverlay('extend-modal')" class="{{ $menuItem }} text-slate-700"><i data-lucide="calendar-plus" class="w-4 h-4 text-slate-400"></i> Gia hạn hợp đồng</button>
                            @endif
                            <button type="button" onclick="window.openOverlay('transfer-modal')" class="{{ $menuItem }} text-slate-700"><i data-lucide="arrow-right-left" class="w-4 h-4 text-slate-400"></i> Đổi phòng</button>
                            <button type="button" onclick="window.checkoutRoom()" class="{{ $menuItem }} text-amber-700"><i data-lucide="door-open" class="w-4 h-4"></i> Trả phòng</button>
                            <div class="my-1 border-t border-slate-100"></div>
                        @endif
                        <button type="button" onclick="window.openOverlay('room-edit-modal')" class="{{ $menuItem }} text-slate-700"><i data-lucide="pencil" class="w-4 h-4 text-slate-400"></i> Sửa phòng</button>
                        <button type="button" onclick="window.openOverlay('furniture-modal')" class="{{ $menuItem }} text-slate-700"><i data-lucide="armchair" class="w-4 h-4 text-slate-400"></i> Sửa nội thất</button>
                        @if(!$contract && !$isMaintenance)
                            <button type="button" onclick="window.setRoomStatus('maintenance')" class="{{ $menuItem }} text-slate-700"><i data-lucide="wrench" class="w-4 h-4 text-slate-400"></i> Đánh dấu đang sửa</button>
                        @endif
                        <button type="button" onclick="window.deleteRoom()" class="{{ $menuItem }} text-rose-600"><i data-lucide="trash-2" class="w-4 h-4"></i> Xóa phòng</button>
                    </div>
                </details>
            </div>
        </div>
    </div>

    {{-- Số liệu chính --}}
    <div class="grid grid-cols-2 xl:grid-cols-4 gap-2 mb-3">
        @if($contract)
            @include('manage.rooms.partials.stat-tile', [
                'icon' => 'wallet',
                'label' => 'Công nợ',
                'value' => $debt > 0 ? number_format($debt, 0, ',', '.').' đ' : 'Không nợ',
                'sub' => $debt > 0 ? ($overdueDays > 0 ? 'Quá hạn '.$overdueDays.' ngày' : $unpaidCount.' phiếu chưa thu') : 'Đã thu đủ',
                'tone' => $debt > 0 ? ($overdueDays > 0 ? 'rose' : 'amber') : 'emerald',
                'href' => '#invoices'
            ])
            @include('manage.rooms.partials.stat-tile', [
                'icon' => 'banknote',
                'label' => 'Giá thuê',
                'value' => $rentAmount.'/tháng',
                'sub' => $document ? 'Cọc '.number_format((int) $document->deposit, 0, ',', '.').'đ' : null
            ])
            @include('manage.rooms.partials.stat-tile', [
                'icon' => 'users',
                'label' => 'Người ở',
                'value' => $residentCount.' người',
                'sub' => $owner ? 'Chủ hộ '.$owner->full_name : null
            ])
            @include('manage.rooms.partials.stat-tile', [
                'icon' => 'calendar-clock',
                'label' => 'Hết hạn hợp đồng',
                'value' => $contract->end_date?->format('d/m/Y') ?? 'Không thời hạn',
                'sub' => $daysLeft === null ? 'Từ '.$contract->start_date->format('d/m/Y') : ($daysLeft < 0 ? 'Đã quá hạn '.abs($daysLeft).' ngày' : 'Còn '.$daysLeft.' ngày'),
                'tone' => $daysLeft !== null && $daysLeft <= 30 ? ($daysLeft < 0 ? 'rose' : 'amber') : 'slate'
            ])
        @else
            @include('manage.rooms.partials.stat-tile', ['icon' => 'banknote', 'label' => 'Giá niêm yết', 'value' => $rentAmount.'/tháng'])
            @include('manage.rooms.partials.stat-tile', ['icon' => 'ruler', 'label' => 'Diện tích', 'value' => $room->area ? str_replace('.', ',', (string) (float) $room->area).' m²' : 'Chưa có'])
            @include('manage.rooms.partials.stat-tile', ['icon' => 'door-closed', 'label' => 'Loại phòng', 'value' => $room->room_type ?: 'Chưa có'])
            @include('manage.rooms.partials.stat-tile', [
                'icon' => 'armchair',
                'label' => 'Nội thất',
                'value' => $furnitureItems->isNotEmpty() ? $furnitureItems->count().' món' : 'Chưa khai báo',
                'sub' => $furnitureItems->where('condition', 'broken')->count() ? $furnitureItems->where('condition', 'broken')->count().' món hỏng' : null,
                'tone' => $furnitureItems->where('condition', 'broken')->count() ? 'rose' : 'slate'
            ])
        @endif
    </div>

    {{-- Cần xử lý --}}
    @php
        $alerts = [];
        if ($contract) {
            if (!$document) {
                $alerts[] = ['amber', 'Chưa lập hợp đồng cho phòng này.', 'Lập hợp đồng', 'button', 'window.generateDocument()'];
            } elseif ($documentStatus === \App\Enums\Contract\ContractDocumentStatus::Rejected) {
                $alerts[] = ['rose', 'Chủ hộ yêu cầu sửa hợp đồng.', 'Sửa hợp đồng', 'link', route('manage.contracts.documents.show', $document)];
            } elseif (!$document->isApproved()) {
                $alerts[] = ['amber', 'Hợp đồng chưa được chủ hộ duyệt.', 'Xem hợp đồng', 'link', route('manage.contracts.documents.show', $document)];
            }
            if ($pendingMembers > 0) {
                $alerts[] = ['amber', $pendingMembers.' người ở cùng đang chờ duyệt.', 'Duyệt', 'link', route('manage.tenants.index').'#approvals'];
            }
            if ($daysLeft !== null && $daysLeft <= 30) {
                $alerts[] = [$daysLeft < 0 ? 'rose' : 'amber', $daysLeft < 0 ? 'Hợp đồng đã hết hạn '.abs($daysLeft).' ngày.' : 'Hợp đồng hết hạn sau '.$daysLeft.' ngày.', 'Gia hạn', 'button', "window.openOverlay('extend-modal')"];
            }
            if ($document?->isApproved() && $contract->start_date->lt(now()->startOfMonth()) && !$invoices->contains('period', $lastPeriod)) {
                $alerts[] = ['slate', 'Chưa lập phiếu thu kỳ '.\App\Models\MeterReading::periodStart($lastPeriod)->format('m/Y').'.', 'Lập phiếu thu', 'link', '#invoices'];
            }
        }
        $alertTone = [
            'rose' => 'border-rose-200 bg-rose-50 text-rose-800',
            'amber' => 'border-amber-200 bg-amber-50 text-amber-800',
            'slate' => 'border-slate-200 bg-slate-50 text-slate-700'
        ];
    @endphp
    @if($alerts)
        <div class="space-y-2 mb-3">
            @foreach($alerts as [$tone, $message, $label, $kind, $target])
                <div class="flex flex-wrap items-center gap-x-3 gap-y-1 rounded-lg border px-3 py-2 text-sm {{ $alertTone[$tone] }}">
                    <i data-lucide="{{ $tone === 'slate' ? 'info' : 'triangle-alert' }}" class="w-4 h-4 shrink-0"></i>
                    <span class="flex-1 min-w-0 break-words font-medium">{{ $message }}</span>
                    @if($kind === 'link')
                        <a href="{{ $target }}" class="font-bold underline underline-offset-2 whitespace-nowrap">{{ $label }}</a>
                    @else
                        <button type="button" onclick="{{ $target }}" class="font-bold underline underline-offset-2 whitespace-nowrap">{{ $label }}</button>
                    @endif
                </div>
            @endforeach
        </div>
    @endif

    <div class="grid grid-cols-1 xl:grid-cols-3 gap-4 items-start">
        <div class="xl:col-span-2 space-y-4 min-w-0">
            @if($contract)
                @include('manage.rooms.partials.trend-card', ['trend' => $trend])
                @include('manage.rooms.partials.invoice-card', ['contract' => $contract, 'invoices' => $invoices])
            @elseif($room->lastEndedContract && !$room->lastEndedContract->settlement)
                <div class="card p-4 sm:p-5 flex flex-col sm:flex-row sm:items-center gap-3">
                    <div class="min-w-0 flex-1">
                        <p class="font-bold text-slate-900">Hợp đồng gần nhất chưa tất toán</p>
                        <p class="text-sm text-slate-500 break-words">Trả phòng {{ $room->lastEndedContract->ended_at?->format('d/m/Y') }}. Thu nợ và trả cọc ở bước tất toán.</p>
                    </div>
                    <a href="{{ route('manage.contracts.settlement.show', $room->lastEndedContract) }}" class="btn btn-primary"><i data-lucide="badge-check" class="w-4 h-4"></i> Tất toán</a>
                </div>
            @else
                <div class="card">@include('partials.empty-state', ['icon' => $isMaintenance ? 'wrench' : 'door-open', 'title' => $isMaintenance ? 'Phòng đang sửa' : 'Phòng đang trống'])</div>
            @endif

            @include('manage.rooms.partials.meter-card', ['room' => $room, 'trend' => $trend])
        </div>

        <div class="space-y-4 min-w-0">
            @if($contract)
                {{-- Người ở --}}
                <div class="card p-4 sm:p-5">
                    <div class="flex items-center justify-between gap-3">
                        <h2 class="font-bold text-slate-900">Người ở <span class="text-sm font-medium text-slate-500">{{ $links->count() }}</span></h2>
                        <button type="button" onclick="window.openOverlay('member-modal')" class="btn btn-secondary px-3"><i data-lucide="user-plus" class="w-4 h-4"></i> Thêm</button>
                    </div>
                    <div class="divide-y divide-slate-100 mt-2">
                        @foreach($links as $link)
                            @php
                                $tenant = $link->tenant;
                                $approval = \App\Enums\Contract\MemberApproval::tryFrom($link->approval_status);
                                $isApproved = \App\Enums\Contract\MemberApproval::isApproved($link->approval_status);
                                $infoStatus = \App\Enums\Tenant\TenantInfoStatus::tryFrom($tenant->info_status);
                                $personal = array_filter([
                                    $tenant->phone ?: 'Chưa có SĐT',
                                    $tenant->date_of_birth?->format('d/m/Y'),
                                    $tenant->maskedIdNumber(),
                                    $tenant->permanent_address
                                ]);
                            @endphp
                            <div class="py-3 space-y-2">
                                <div class="flex items-start gap-3 min-w-0">
                                    @include('partials.avatar', ['name' => $tenant->full_name, 'size' => 'w-9 h-9 text-xs'])
                                    <div class="min-w-0">
                                        <p class="text-sm font-semibold text-slate-900 break-words">
                                            {{ $tenant->full_name }}
                                            <span class="text-xs font-medium text-slate-500">{{ $link->is_primary ? 'Chủ hộ' : 'Thành viên' }}</span>
                                        </p>
                                        <p class="text-xs text-slate-500 break-words">{{ implode(' · ', $personal) }}</p>
                                        @if(($approval && !$isApproved) || $infoStatus || $tenant->user_id)
                                            <div class="flex flex-wrap gap-1.5 mt-1.5">
                                                @if($approval && !$isApproved)<span class="badge {{ $approval->color() }}">{{ $approval->label() }}</span>@endif
                                                @if($infoStatus)<span class="badge {{ $infoStatus->color() }}">{{ $infoStatus->label() }}</span>@endif
                                                @if($tenant->user_id)<span class="badge bg-emerald-50 text-emerald-700 ring-emerald-600/20">Có tài khoản</span>@endif
                                            </div>
                                        @endif
                                    </div>
                                </div>
                                <div class="flex gap-2 pl-12">
                                    @if($isApproved && !$tenant->user_id && $tenant->phone)
                                        <button type="button" onclick="window.issueAccount({{ $tenant->id }}, @js($tenant->full_name))" class="btn btn-soft px-3"><i data-lucide="key-round" class="w-4 h-4"></i> Cấp TK</button>
                                    @endif
                                    @if(!$link->is_primary)
                                        <button type="button" onclick="window.leaveRoom({{ $link->id }})" class="btn btn-secondary px-3"><i data-lucide="log-out" class="w-4 h-4"></i> Rời đi</button>
                                    @endif
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>

                {{-- Hợp đồng --}}
                <div class="card p-4 sm:p-5 space-y-4">
                    <div class="flex items-center justify-between gap-3">
                        <h2 class="font-bold text-slate-900">Hợp đồng</h2>
                        @if($documentStatus)<span class="badge {{ $documentStatus->color() }}">{{ $documentStatus->label() }}</span>@endif
                    </div>

                    <dl class="grid grid-cols-2 gap-x-4 gap-y-3 text-sm">
                        @if($document)
                            <div class="min-w-0"><dt class="text-xs text-slate-500">Số hợp đồng</dt><dd class="font-semibold text-slate-900 break-words">{{ $document->code }}</dd></div>
                            <div><dt class="text-xs text-slate-500">Hạn đóng tiền</dt><dd class="font-semibold text-slate-900">Ngày {{ $document->payment_day }} hằng tháng</dd></div>
                        @endif
                        <div><dt class="text-xs text-slate-500">Bắt đầu</dt><dd class="font-semibold text-slate-900">{{ $contract->start_date->format('d/m/Y') }}</dd></div>
                        <div><dt class="text-xs text-slate-500">Hết hạn</dt><dd class="font-semibold text-slate-900">{{ $contract->end_date?->format('d/m/Y') ?? 'Không thời hạn' }}</dd></div>
                        @if($contract->previousContract)
                            <div class="min-w-0"><dt class="text-xs text-slate-500">Chuyển từ phòng</dt><dd class="font-semibold text-slate-900 break-words">{{ $contract->previousContract->room->name }}</dd></div>
                        @endif
                    </dl>

                    @if($documentStatus === \App\Enums\Contract\ContractDocumentStatus::Rejected && $document->reject_reason)
                        <div class="rounded-lg bg-rose-50 border border-rose-100 p-3">
                            <p class="text-xs font-semibold text-rose-700">Chủ hộ yêu cầu sửa</p>
                            <p class="text-sm text-rose-800 mt-1 break-words whitespace-pre-line">{{ $document->reject_reason }}</p>
                        </div>
                    @endif

                    @if($document)
                        <div class="flex flex-wrap gap-2">
                            @if($document->isApproved())
                                <a href="{{ route('manage.contracts.documents.pdf', $document) }}" class="btn btn-outline flex-1"><i data-lucide="file-down" class="w-4 h-4"></i> Tải PDF</a>
                                <a href="{{ route('manage.contracts.documents.word', $document) }}" class="btn btn-outline flex-1"><i data-lucide="file-type" class="w-4 h-4"></i> Tải Word</a>
                            @else
                                <a href="{{ route('manage.contracts.documents.show', $document) }}" class="btn btn-outline flex-1"><i data-lucide="pencil" class="w-4 h-4"></i> Xem và sửa</a>
                            @endif
                        </div>
                    @endif
                </div>
            @endif

            {{-- Thông tin phòng và nội thất: phòng trống mở sẵn, phòng đang thuê thu gọn --}}
            <details class="card group" @if(!$contract) open @endif>
                <summary class="flex items-center gap-2 min-h-[52px] px-4 cursor-pointer list-none [&::-webkit-details-marker]:hidden">
                    <span class="flex-1 font-bold text-slate-900">Thông tin phòng và nội thất</span>
                    <i data-lucide="chevron-down" class="w-4 h-4 text-slate-400 transition-transform group-open:rotate-180"></i>
                </summary>
                <div class="px-4 pb-4 border-t border-slate-100 pt-3">
                    @include('partials.room-info', ['room' => $room, 'document' => $document, 'residentCount' => $residentCount, 'canEditFurniture' => true, 'bare' => true])
                </div>
            </details>
        </div>
    </div>

    {{-- Forms ẩn cho các thao tác xác nhận bằng Swal --}}
    <form id="room-status-form" method="POST" action="{{ route('manage.rooms.status', $room) }}" class="hidden">@csrf @method('PATCH')<input type="hidden" name="status"></form>
    <form id="room-delete-form" method="POST" action="{{ route('manage.rooms.destroy', $room) }}" class="hidden">@csrf @method('DELETE')</form>
    <form id="link-leave-form" method="POST" class="hidden">@csrf @method('DELETE')</form>
    <form id="account-form" method="POST" class="hidden">@csrf</form>
    @if($contract)
        <form id="checkout-form" method="POST" action="{{ route('manage.contracts.checkout', $contract) }}" class="hidden">@csrf<input type="hidden" name="ended_at"></form>
        <form id="document-generate-form" method="POST" action="{{ route('manage.contracts.documents.store', $contract) }}" class="hidden">@csrf</form>
    @endif

    {{-- Modal sửa phòng --}}
    <div id="room-edit-modal" data-close-fn="closeActiveModal" onclick="if (event.target === this) window.closeOverlay('room-edit-modal')"
         class="hidden fixed inset-0 z-50 bg-slate-900/40 opacity-0 transition-opacity duration-300 flex items-end sm:items-center justify-center sm:p-4">
        <form method="POST" action="{{ route('manage.rooms.update', $room) }}" data-panel onsubmit="window.showGlobalLoading()"
              class="bg-white rounded-t-2xl sm:rounded-2xl w-full max-w-lg max-h-[92dvh] overflow-y-auto scale-95 transition-transform duration-300 pb-safe">
            @csrf @method('PUT')
            @include('partials.modal-header', ['modalId' => 'room-edit-modal', 'icon' => 'settings-2', 'title' => 'Sửa phòng '.$room->name])
            <div class="p-5 sm:p-6 space-y-4">
                <div class="grid grid-cols-2 gap-3 sm:gap-4">
                    <div>
                        <label for="room-name" class="form-label">Tên / số phòng</label>
                        <input type="text" id="room-name" name="name" required maxlength="50" value="{{ old('name', $room->name) }}" class="form-input">
                    </div>
                    <div>
                        <label for="room-area" class="form-label">Diện tích (m²)</label>
                        <input type="number" step="0.01" id="room-area" name="area" value="{{ old('area', $room->area) }}" class="form-input">
                    </div>
                    <div class="col-span-2">
                        <label for="room-type" class="form-label">Loại phòng</label>
                        <input type="text" id="room-type" name="room_type" maxlength="50" list="room-type-options" value="{{ old('room_type', $room->room_type) }}" placeholder="VD: Phòng đơn, Có gác lửng, Studio" class="form-input">
                    </div>
                </div>
                <div>
                    <label for="room-rent" class="form-label">Giá thuê mặc định (đ/tháng)</label>
                    <input type="number" id="room-rent" name="base_rent" required min="0" value="{{ old('base_rent', $room->base_rent) }}" class="form-input">
                </div>
                @include('manage.rooms.partials.meter-fields', ['prefix' => 'room', 'meters' => $room->currentMeters->keyBy('type')])
                <p class="text-xs text-slate-500 -mt-2 break-words">Đồng hồ mới (chỉ số về 0): dùng nút Thay đồng hồ để giữ lịch sử.</p>
                <div>
                    <label for="room-note" class="form-label">Ghi chú nội bộ</label>
                    <textarea id="room-note" name="note" rows="2" maxlength="2000" placeholder="Người thuê không thấy ghi chú này" class="form-input">{{ old('note', $room->note) }}</textarea>
                </div>
            </div>
            <div class="px-5 sm:px-6 py-4 border-t border-slate-100 grid grid-cols-2 sm:flex sm:justify-end gap-3">
                <button type="button" onclick="window.closeOverlay('room-edit-modal')" class="btn btn-secondary">Đóng</button>
                <button type="submit" class="btn btn-primary"><i data-lucide="save" class="w-4 h-4"></i> Lưu phòng</button>
            </div>
        </form>
    </div>

    <datalist id="room-type-options">
        @foreach(\App\Models\Room::ROOM_TYPE_SUGGESTIONS as $suggestion)<option value="{{ $suggestion }}">@endforeach
    </datalist>
    <datalist id="furniture-name-options">
        @foreach(\App\Models\Room::FURNITURE_SUGGESTIONS as $suggestion)<option value="{{ $suggestion }}">@endforeach
    </datalist>

    {{-- Modal sửa nội thất & hiện trạng --}}
    @php $furnitureRows = old('furniture', $room->furniture ?? []); @endphp
    <div id="furniture-modal" data-close-fn="closeActiveModal" onclick="if (event.target === this) window.closeOverlay('furniture-modal')"
         class="hidden fixed inset-0 z-50 bg-slate-900/40 opacity-0 transition-opacity duration-300 flex items-end sm:items-center justify-center sm:p-4">
        <form method="POST" action="{{ route('manage.rooms.furniture', $room) }}" data-panel onsubmit="window.showGlobalLoading()"
              class="bg-white rounded-t-2xl sm:rounded-2xl w-full max-w-3xl max-h-[92dvh] overflow-y-auto scale-95 transition-transform duration-300 pb-safe">
            @csrf @method('PUT')
            @include('partials.modal-header', ['modalId' => 'furniture-modal', 'icon' => 'armchair', 'title' => 'Nội thất phòng '.$room->name])
            <div class="p-5 sm:p-6 space-y-4">
                <p class="text-xs text-slate-500 break-words">Danh sách này được chụp vào biên bản bàn giao khi lập hợp đồng.</p>
                <div id="furniture-rows" class="space-y-3">
                    @foreach($furnitureRows as $index => $item)
                        @include('manage.rooms.partials.furniture-row', ['index' => $index, 'item' => $item])
                    @endforeach
                </div>
                <p id="furniture-empty" class="{{ empty($furnitureRows) ? '' : 'hidden' }} text-sm text-slate-500 text-center py-4">Chưa có món nào.</p>
                <button type="button" onclick="window.addFurnitureRow()" class="btn btn-soft w-full"><i data-lucide="plus" class="w-4 h-4"></i> Thêm món</button>
            </div>
            <div class="px-5 sm:px-6 py-4 border-t border-slate-100 grid grid-cols-2 sm:flex sm:justify-end gap-3">
                <button type="button" onclick="window.closeOverlay('furniture-modal')" class="btn btn-secondary">Đóng</button>
                <button type="submit" class="btn btn-primary"><i data-lucide="save" class="w-4 h-4"></i> Lưu nội thất</button>
            </div>
        </form>
    </div>
    <template id="furniture-row-template">@include('manage.rooms.partials.furniture-row', ['index' => '__INDEX__', 'item' => []])</template>

    @if(!$contract && $isVacant)
        {{-- Modal cho thuê phòng --}}
        <div id="rent-modal" data-close-fn="closeActiveModal" onclick="if (event.target === this) window.closeOverlay('rent-modal')"
             class="hidden fixed inset-0 z-50 bg-slate-900/40 opacity-0 transition-opacity duration-300 flex items-end sm:items-center justify-center sm:p-4">
            <form method="POST" action="{{ route('manage.rooms.rent', $room) }}" data-panel onsubmit="window.showGlobalLoading()"
                  class="bg-white rounded-t-2xl sm:rounded-2xl w-full max-w-lg max-h-[92dvh] overflow-y-auto scale-95 transition-transform duration-300 pb-safe">
                @csrf
                @include('partials.modal-header', ['modalId' => 'rent-modal', 'icon' => 'key-square', 'title' => 'Cho thuê phòng '.$room->name])
                <div class="p-5 sm:p-6 space-y-4">
                    <div>
                        <label for="rent-tenant" class="form-label">Chủ hộ</label>
                        <select id="rent-tenant" name="tenant_id" onchange="document.getElementById('rent-new-tenant').classList.toggle('hidden', !!this.value)" class="form-input">
                            <option value="">Tạo người mới</option>
                            @foreach($availableTenants as $t)
                                <option value="{{ $t->id }}">{{ $t->full_name }}{{ $t->phone ? ' · '.$t->phone : '' }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div id="rent-new-tenant" class="grid grid-cols-1 sm:grid-cols-2 gap-4 rounded-lg bg-slate-50 p-3">
                        <div>
                            <label for="rent-name" class="form-label">Họ và tên người mới</label>
                            <input type="text" id="rent-name" name="full_name" maxlength="255" class="form-input bg-white">
                        </div>
                        <div>
                            <label for="rent-phone" class="form-label">Số điện thoại</label>
                            <input type="text" id="rent-phone" name="phone" inputmode="numeric" class="form-input bg-white">
                        </div>
                    </div>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label for="rent-start" class="form-label">Ngày vào ở</label>
                            <input type="date" id="rent-start" name="start_date" required value="{{ now()->toDateString() }}" class="form-input">
                        </div>
                        <div>
                            <label for="rent-end" class="form-label">Hết hạn dự kiến</label>
                            <input type="date" id="rent-end" name="end_date" class="form-input">
                        </div>
                    </div>
                    <label class="flex items-start gap-3 rounded-lg border border-slate-200 p-3 text-sm text-slate-600 cursor-pointer">
                        <input type="checkbox" name="issue_account" value="1" checked class="form-check mt-0.5">
                        <span class="break-words min-w-0">
                            <span class="block font-bold text-slate-800">Cấp tài khoản cho chủ hộ</span>
                            Cần số điện thoại. Mật khẩu tạm chỉ hiện một lần.
                        </span>
                    </label>
                </div>
                <div class="px-5 sm:px-6 py-4 border-t border-slate-100 grid grid-cols-2 sm:flex sm:justify-end gap-3">
                    <button type="button" onclick="window.closeOverlay('rent-modal')" class="btn btn-secondary">Đóng</button>
                    <button type="submit" class="btn btn-primary"><i data-lucide="check" class="w-4 h-4"></i> Cho thuê</button>
                </div>
            </form>
        </div>
    @endif

    @if($contract)
        {{-- Modal thêm người ở cùng --}}
        <div id="member-modal" data-close-fn="closeActiveModal" onclick="if (event.target === this) window.closeOverlay('member-modal')"
             class="hidden fixed inset-0 z-50 bg-slate-900/40 opacity-0 transition-opacity duration-300 flex items-end sm:items-center justify-center sm:p-4">
            <form method="POST" action="{{ route('manage.contracts.members.store', $contract) }}" data-panel onsubmit="window.showGlobalLoading()"
                  class="bg-white rounded-t-2xl sm:rounded-2xl w-full max-w-lg max-h-[92dvh] overflow-y-auto scale-95 transition-transform duration-300 pb-safe">
                @csrf
                @include('partials.modal-header', ['modalId' => 'member-modal', 'icon' => 'user-plus', 'title' => 'Thêm người ở cùng'])
                <div class="p-5 sm:p-6 space-y-4">
                    <div>
                        <label for="member-tenant" class="form-label">Chọn người có sẵn</label>
                        <select id="member-tenant" name="tenant_id" class="form-input">
                            <option value="">Tạo người mới</option>
                            @foreach($availableTenants as $t)
                                <option value="{{ $t->id }}">{{ $t->full_name }}{{ $t->phone ? ' · '.$t->phone : '' }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 rounded-lg bg-slate-50 p-3">
                        <div>
                            <label for="member-name" class="form-label">Họ và tên người mới</label>
                            <input type="text" id="member-name" name="full_name" maxlength="255" class="form-input bg-white">
                        </div>
                        <div>
                            <label for="member-phone" class="form-label">Số điện thoại</label>
                            <input type="text" id="member-phone" name="phone" inputmode="numeric" class="form-input bg-white">
                        </div>
                    </div>
                </div>
                <div class="px-5 sm:px-6 py-4 border-t border-slate-100 grid grid-cols-2 sm:flex sm:justify-end gap-3">
                    <button type="button" onclick="window.closeOverlay('member-modal')" class="btn btn-secondary">Đóng</button>
                    <button type="submit" class="btn btn-primary"><i data-lucide="user-plus" class="w-4 h-4"></i> Thêm</button>
                </div>
            </form>
        </div>

        {{-- Modal gia hạn --}}
        @if($contract->end_date)
            <div id="extend-modal" data-close-fn="closeActiveModal" onclick="if (event.target === this) window.closeOverlay('extend-modal')"
                 class="hidden fixed inset-0 z-50 bg-slate-900/40 opacity-0 transition-opacity duration-300 flex items-end sm:items-center justify-center sm:p-4">
                <form method="POST" action="{{ route('manage.contracts.extend', $contract) }}" data-panel onsubmit="window.showGlobalLoading()"
                      class="bg-white rounded-t-2xl sm:rounded-2xl w-full max-w-md max-h-[92dvh] overflow-y-auto scale-95 transition-transform duration-300 pb-safe">
                    @csrf
                    @include('partials.modal-header', ['modalId' => 'extend-modal', 'icon' => 'calendar-plus', 'title' => 'Gia hạn hợp đồng'])
                    <div class="p-5 sm:p-6 space-y-4">
                        <p class="text-sm text-slate-600 break-words">Hết hạn hiện tại: <b>{{ $contract->end_date->format('d/m/Y') }}</b>. Văn bản hợp đồng đổi theo ngày mới.</p>
                        <div>
                            <label for="extend-end-date" class="form-label">Ngày hết hạn mới</label>
                            <input type="date" id="extend-end-date" name="end_date" required min="{{ $contract->end_date->copy()->addDay()->toDateString() }}" class="form-input">
                        </div>
                    </div>
                    <div class="px-5 sm:px-6 py-4 border-t border-slate-100 grid grid-cols-2 sm:flex sm:justify-end gap-3">
                        <button type="button" onclick="window.closeOverlay('extend-modal')" class="btn btn-secondary">Đóng</button>
                        <button type="submit" class="btn btn-primary"><i data-lucide="calendar-plus" class="w-4 h-4"></i> Gia hạn</button>
                    </div>
                </form>
            </div>
        @endif

        {{-- Modal đổi phòng --}}
        <div id="transfer-modal" data-close-fn="closeActiveModal" onclick="if (event.target === this) window.closeOverlay('transfer-modal')"
             class="hidden fixed inset-0 z-50 bg-slate-900/40 opacity-0 transition-opacity duration-300 flex items-end sm:items-center justify-center sm:p-4">
            <form method="POST" action="{{ route('manage.contracts.transfer', $contract) }}" data-panel onsubmit="window.showGlobalLoading()"
                  class="bg-white rounded-t-2xl sm:rounded-2xl w-full max-w-md max-h-[92dvh] overflow-y-auto scale-95 transition-transform duration-300 pb-safe">
                @csrf
                @include('partials.modal-header', ['modalId' => 'transfer-modal', 'icon' => 'arrow-right-left', 'title' => 'Đổi phòng'])
                <div class="p-5 sm:p-6 space-y-4">
                    <p class="text-sm text-slate-600 break-words">Hợp đồng phòng {{ $room->name }} kết thúc vào ngày chuyển, hộ sang phòng mới với hợp đồng mới. Nhớ chốt số điện nước phòng cũ. Cọc và công nợ phòng cũ xử lý ở bước tất toán.</p>
                    @if($transferTargets->isEmpty())
                        <p class="text-sm font-semibold text-amber-700 rounded-lg bg-amber-50 p-3">Hiện không có phòng trống nào để chuyển.</p>
                    @else
                        <div>
                            <label for="transfer-room" class="form-label">Phòng mới</label>
                            <select id="transfer-room" name="room_id" required class="form-input">
                                <option value="">Chọn phòng trống</option>
                                @foreach($transferTargets->groupBy('property_id') as $group)
                                    <optgroup label="{{ $group->first()->property->name }}">
                                        @foreach($group as $target)
                                            <option value="{{ $target->id }}">{{ $target->name }} · {{ number_format($target->base_rent, 0, ',', '.') }} đ</option>
                                        @endforeach
                                    </optgroup>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label for="transfer-date" class="form-label">Ngày chuyển</label>
                            <input type="date" id="transfer-date" name="moved_at" required value="{{ now()->toDateString() }}" min="{{ $contract->start_date->toDateString() }}" max="{{ now()->toDateString() }}" class="form-input">
                        </div>
                    @endif
                </div>
                <div class="px-5 sm:px-6 py-4 border-t border-slate-100 grid grid-cols-2 sm:flex sm:justify-end gap-3">
                    <button type="button" onclick="window.closeOverlay('transfer-modal')" class="btn btn-secondary">Đóng</button>
                    @if($transferTargets->isNotEmpty())
                        <button type="submit" class="btn btn-primary"><i data-lucide="arrow-right-left" class="w-4 h-4"></i> Đổi phòng</button>
                    @endif
                </div>
            </form>
        </div>
    @endif

    {{-- Modal thay đồng hồ --}}
    <div id="meter-modal" data-close-fn="closeActiveModal" onclick="if (event.target === this) window.closeOverlay('meter-modal')"
         class="hidden fixed inset-0 z-50 bg-slate-900/40 opacity-0 transition-opacity duration-300 flex items-end sm:items-center justify-center sm:p-4">
        <form method="POST" action="{{ route('manage.rooms.meters.replace', $room) }}" data-panel onsubmit="window.showGlobalLoading()"
              class="bg-white rounded-t-2xl sm:rounded-2xl w-full max-w-md max-h-[92dvh] overflow-y-auto scale-95 transition-transform duration-300 pb-safe">
            @csrf
            <input type="hidden" name="type" id="meter-type">
            @include('partials.modal-header', ['modalId' => 'meter-modal', 'icon' => 'gauge', 'title' => 'Thay đồng hồ', 'titleId' => 'meter-modal-title'])
            <div class="p-5 sm:p-6 space-y-4">
                <p class="text-xs text-slate-500">Nhập chỉ số cuối đồng hồ cũ để tính nốt tiêu thụ. Đồng hồ mới bắt đầu từ chỉ số đầu bạn nhập.</p>
                <div class="grid grid-cols-2 gap-3">
                    <div class="col-span-2">
                        <label for="meter-final" class="form-label">Chỉ số cuối đồng hồ cũ</label>
                        <input type="number" step="any" id="meter-final" name="final_reading" required min="0" class="form-input">
                    </div>
                    <div>
                        <label for="meter-int" class="form-label">Chữ số nguyên</label>
                        <input type="number" id="meter-int" name="integer_digits" required min="1" max="10" class="form-input">
                    </div>
                    <div>
                        <label for="meter-dec" class="form-label">Chữ số thập phân</label>
                        <input type="number" id="meter-dec" name="decimal_digits" required min="0" max="3" class="form-input">
                    </div>
                    <div class="col-span-2 sm:col-span-1">
                        <label for="meter-init" class="form-label">Chỉ số đầu</label>
                        <input type="number" step="any" id="meter-init" name="initial_reading" required min="0" value="0" class="form-input">
                    </div>
                    <div class="col-span-2 sm:col-span-1">
                        <label for="meter-date" class="form-label">Ngày thay</label>
                        <input type="date" id="meter-date" name="replaced_at" required max="{{ now()->toDateString() }}" value="{{ now()->toDateString() }}" class="form-input">
                    </div>
                </div>
            </div>
            <div class="px-5 sm:px-6 py-4 border-t border-slate-100 grid grid-cols-2 sm:flex sm:justify-end gap-3">
                <button type="button" onclick="window.closeOverlay('meter-modal')" class="btn btn-secondary">Đóng</button>
                <button type="submit" class="btn btn-primary"><i data-lucide="refresh-cw" class="w-4 h-4"></i> Thay đồng hồ</button>
            </div>
        </form>
    </div>
@endsection

@push('scripts')
<script>
    // Đóng menu Thao tác sau khi chọn một mục hoặc bấm ra ngoài
    document.addEventListener('click', function (event) {
        const menu = document.getElementById('room-actions');
        if (menu && menu.open && (!menu.contains(event.target) || event.target.closest('button'))) menu.open = false;
    });

    const roomName = window.escapeHtml(@js($room->name));
    const linkUrls = {
        leave: @js(route('manage.members.leave', ['link' => '__ID__'])),
        account: @js(route('manage.tenants.account', ['tenant' => '__ID__']))
    };

    // Chỉ số dòng tăng dần, không tái dùng chỉ số đã xóa để tên field không trùng nhau.
    let nextFurnitureIndex = {{ count($furnitureRows) }};

    window.addFurnitureRow = function () {
        const html = document.getElementById('furniture-row-template').innerHTML.replaceAll('__INDEX__', nextFurnitureIndex++);
        const rows = document.getElementById('furniture-rows');
        rows.insertAdjacentHTML('beforeend', html);
        window.enhanceSelects(rows.lastElementChild);
        document.getElementById('furniture-empty').classList.add('hidden');
        if (typeof lucide !== 'undefined') lucide.createIcons();
    };

    window.removeFurnitureRow = function (button) {
        button.closest('[data-row]').remove();
        document.getElementById('furniture-empty').classList.toggle('hidden', document.querySelectorAll('#furniture-rows [data-row]').length > 0);
    };

    window.setRoomStatus = function (status) {
        document.getElementById('room-status-form').querySelector('[name="status"]').value = status;
        window.confirmSubmit('room-status-form', { title: status === 'vacant' ? 'Đánh dấu phòng trống?' : 'Đánh dấu phòng đang sửa?', html: '<p class="text-sm text-slate-600">Phòng ' + roomName + '</p>' });
    };

    window.deleteRoom = function () {
        window.confirmSubmit('room-delete-form', { title: 'Xóa phòng?', html: '<p class="text-sm text-slate-600 break-words">Phòng ' + roomName + ' chỉ xóa được khi chưa từng có hợp đồng.</p>', confirmText: 'Xóa phòng', danger: true });
    };

    window.openMeterModal = function (type, label, integerDigits, decimalDigits, lastReading) {
        document.getElementById('meter-type').value = type;
        document.getElementById('meter-modal-title').textContent = 'Thay đồng hồ ' + String(label).toLowerCase();
        document.getElementById('meter-int').value = integerDigits;
        document.getElementById('meter-dec').value = decimalDigits;
        document.getElementById('meter-init').value = 0;
        document.getElementById('meter-final').value = lastReading;
        window.openOverlay('meter-modal');
    };

    window.leaveRoom = function (linkId) {
        document.getElementById('link-leave-form').action = linkUrls.leave.replace('__ID__', linkId);
        window.confirmSubmit('link-leave-form', { title: 'Người này rời phòng?', html: '<p class="text-sm text-slate-600 break-words">Tài khoản của họ (nếu có) sẽ bị khóa.</p>', confirmText: 'Xác nhận rời đi', danger: true });
    };

    window.issueAccount = function (tenantId, name) {
        document.getElementById('account-form').action = linkUrls.account.replace('__ID__', tenantId);
        window.confirmSubmit('account-form', { title: 'Cấp tài khoản?', html: '<p class="text-sm text-slate-600 break-words">Cấp tài khoản cho <b>' + window.escapeHtml(name) + '</b>. Mật khẩu tạm chỉ hiện một lần.</p>' });
    };

    window.generateDocument = function () {
        window.confirmSubmit('document-generate-form', { title: 'Lập hợp đồng phòng ' + roomName + '?', html: '<p class="text-sm text-slate-600 break-words">Hệ thống điền sẵn thông tin chủ hộ, người ở cùng, giá phòng và dịch vụ. Bạn sửa lại trước khi gửi chủ hộ duyệt.</p>', confirmText: 'Lập hợp đồng' });
    };

    window.checkoutRoom = function () {
        document.getElementById('checkout-form').querySelector('[name="ended_at"]').value = new Date().toISOString().slice(0, 10);
        window.confirmSubmit('checkout-form', { title: 'Trả phòng ' + roomName + '?', html: '<p class="text-sm text-slate-600 break-words">Hợp đồng kết thúc hôm nay, phòng chuyển về trống. Nhớ chốt số điện nước cuối rồi lập phiếu thu kỳ cuối ở bước tất toán. Tài khoản của hộ vẫn mở để xem công nợ.</p>', confirmText: 'Trả phòng', danger: true });
    };
</script>
@endpush
