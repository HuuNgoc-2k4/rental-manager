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
        ['name' => 'Nhà & Phòng', 'url' => route('manage.rooms.index')],
        ['name' => 'Phòng '.$room->name, 'url' => '#']
    ];
    $daysLeft = ($contract && $contract->end_date) ? (int) now()->startOfDay()->diffInDays($contract->end_date, false) : null;
    $unpaidCount = $invoices->filter(fn ($invoice) => $invoice->remaining() > 0)->count();
    $pendingMembers = $links->filter(fn ($link) => !\App\Enums\Contract\MemberApproval::isApproved($link->approval_status))->count();
    $lastPeriod = now()->subMonthNoOverflow()->format('Y-m');
    $furnitureItems = collect($room->furniture ?? []);
    $brokenCount = $furnitureItems->where('condition', 'broken')->count();
    $subtitleParts = array_filter([
        $room->property->name,
        $room->room_type,
        $room->area ? str_replace('.', ',', (string) (float) $room->area).' m²' : null
    ]);
    $menuItem = 'flex w-full items-center gap-2.5 min-h-[42px] px-3.5 text-sm font-medium text-left hover:bg-slate-50';
    $pastContracts = $pastContracts ?? collect();

    $alerts = [];
    if ($contract) {
        if (!$document) {
            $alerts[] = ['warning', 'Chưa lập hợp đồng cho phòng này.', 'Lập hợp đồng', 'button', 'window.generateDocument()'];
        } elseif ($documentStatus === \App\Enums\Contract\ContractDocumentStatus::Rejected) {
            $alerts[] = ['danger', 'Chủ hộ yêu cầu sửa hợp đồng.', 'Sửa ngay', 'link', route('manage.contracts.documents.show', [$document, 'edit' => 1])];
        } elseif (!$document->isApproved()) {
            $alerts[] = ['warning', 'Hợp đồng đang chờ chủ hộ duyệt.', 'Xem hợp đồng', 'link', route('manage.contracts.documents.show', $document)];
        }
        if ($pendingMembers > 0) {
            $alerts[] = ['warning', $pendingMembers.' người ở cùng chờ duyệt.', 'Duyệt', 'link', route('manage.tenants.index').'#approvals'];
        }
        if ($daysLeft !== null && $daysLeft <= 30) {
            $alerts[] = [$daysLeft < 0 ? 'danger' : 'warning', $daysLeft < 0 ? 'Hợp đồng đã hết hạn '.abs($daysLeft).' ngày.' : 'Hợp đồng hết hạn sau '.$daysLeft.' ngày.', 'Gia hạn', 'button', "window.openOverlay('extend-modal')"];
        }
        if ($document?->isApproved() && $contract->start_date->lt(now()->startOfMonth()) && !$invoices->contains('period', $lastPeriod)) {
            $alerts[] = ['info', 'Chưa lập phiếu thu kỳ '.\App\Models\MeterReading::periodStart($lastPeriod)->format('m/Y').'.', 'Lập phiếu thu', 'link', '#invoices'];
        }
    }
@endphp

@section('title', 'Phòng '.$room->name)
@section('subtitle', implode(' · ', $subtitleParts))

@section('title_action')
    @if($status)<span class="badge {{ $status->color() }}">{{ $status->label() }}</span>@endif
@endsection

@section('page_actions')
    <div class="flex items-center gap-2 w-full sm:w-auto">
        @if($contract)
            @if(!$document)
                <button type="button" onclick="window.generateDocument()" class="btn btn-primary flex-1 sm:flex-none"><i data-lucide="file-plus-2" class="w-4 h-4"></i> Lập hợp đồng</button>
            @else
                <a href="{{ route('manage.contracts.documents.show', $document) }}" class="btn btn-primary flex-1 sm:flex-none"><i data-lucide="file-text" class="w-4 h-4"></i> Xem hợp đồng</a>
            @endif
        @elseif($isVacant)
            <button type="button" onclick="window.openOverlay('rent-modal')" class="btn btn-primary flex-1 sm:flex-none"><i data-lucide="key-square" class="w-4 h-4"></i> Cho thuê phòng</button>
        @elseif($isMaintenance)
            <button type="button" onclick="window.setRoomStatus('vacant')" class="btn btn-primary flex-1 sm:flex-none"><i data-lucide="door-open" class="w-4 h-4"></i> Đánh dấu trống</button>
        @endif

        <details id="room-actions" class="relative shrink-0">
            <summary class="btn btn-outline cursor-pointer list-none [&::-webkit-details-marker]:hidden"><i data-lucide="ellipsis" class="w-4 h-4"></i> Thao tác</summary>
            <div class="absolute right-0 top-full mt-1.5 w-56 max-w-[calc(100vw-2rem)] bg-white rounded-2xl border border-slate-200 shadow-xl py-1.5 z-30">
                @if($contract)
                    @if($contract->end_date)
                        <button type="button" onclick="window.openOverlay('extend-modal')" class="{{ $menuItem }} text-slate-700"><i data-lucide="calendar-plus" class="w-4 h-4 text-slate-400"></i> Gia hạn hợp đồng</button>
                    @endif
                    <button type="button" onclick="window.openOverlay('transfer-modal')" class="{{ $menuItem }} text-slate-700"><i data-lucide="arrow-right-left" class="w-4 h-4 text-slate-400"></i> Đổi phòng</button>
                    <button type="button" onclick="window.checkoutRoom()" class="{{ $menuItem }} text-amber-800"><i data-lucide="door-open" class="w-4 h-4"></i> Trả phòng</button>
                    <div class="my-1 border-t border-slate-100"></div>
                @endif
                <button type="button" onclick="window.openOverlay('room-edit-modal')" class="{{ $menuItem }} text-slate-700"><i data-lucide="pencil" class="w-4 h-4 text-slate-400"></i> Sửa phòng</button>
                @if(!$contract && !$isMaintenance)
                    <button type="button" onclick="window.setRoomStatus('maintenance')" class="{{ $menuItem }} text-slate-700"><i data-lucide="wrench" class="w-4 h-4 text-slate-400"></i> Đánh dấu đang sửa</button>
                @endif
                <button type="button" onclick="window.deleteRoom()" class="{{ $menuItem }} text-rose-600"><i data-lucide="trash-2" class="w-4 h-4"></i> Xóa phòng</button>
            </div>
        </details>
    </div>
@endsection

@section('content')
    <div class="space-y-4">
        {{-- Số liệu chính --}}
        <div class="grid grid-cols-2 lg:grid-cols-4 gap-2.5 sm:gap-3">
            @if($contract)
                @include('manage.rooms.partials.stat-tile', [
                    'label' => 'Công nợ',
                    'value' => $debt > 0 ? number_format($debt, 0, ',', '.').' đ' : 'Không nợ',
                    'sub' => $debt > 0 ? ($overdueDays > 0 ? 'Quá hạn '.$overdueDays.' ngày' : $unpaidCount.' phiếu chưa thu') : 'Đã thu đủ',
                    'tone' => $debt > 0 ? ($overdueDays > 0 ? 'rose' : 'amber') : 'emerald',
                    'href' => '#tab-overview'
                ])
                @include('manage.rooms.partials.stat-tile', [
                    'label' => 'Giá thuê',
                    'value' => $rentAmount.'/tháng',
                    'sub' => $document ? 'Cọc '.number_format((int) $document->deposit, 0, ',', '.').'đ' : null
                ])
                @include('manage.rooms.partials.stat-tile', [
                    'label' => 'Người ở',
                    'value' => $residentCount.' người',
                    'sub' => $owner ? $owner->full_name : null
                ])
                @include('manage.rooms.partials.stat-tile', [
                    'label' => 'Hết hạn hợp đồng',
                    'value' => $contract->end_date?->format('d/m/Y') ?? 'Không thời hạn',
                    'sub' => $daysLeft === null ? 'Từ '.$contract->start_date->format('d/m/Y') : ($daysLeft < 0 ? 'Quá hạn '.abs($daysLeft).' ngày' : 'Còn '.$daysLeft.' ngày'),
                    'tone' => $daysLeft !== null && $daysLeft <= 30 ? ($daysLeft < 0 ? 'rose' : 'amber') : 'slate'
                ])
            @else
                @include('manage.rooms.partials.stat-tile', ['label' => 'Giá niêm yết', 'value' => $rentAmount.'/tháng'])
                @include('manage.rooms.partials.stat-tile', ['label' => 'Diện tích', 'value' => $room->area ? str_replace('.', ',', (string) (float) $room->area).' m²' : 'Chưa có'])
                @include('manage.rooms.partials.stat-tile', ['label' => 'Loại phòng', 'value' => $room->room_type ?: 'Chưa có'])
                @include('manage.rooms.partials.stat-tile', [
                    'label' => 'Nội thất',
                    'value' => $furnitureItems->isNotEmpty() ? $furnitureItems->count().' món' : 'Chưa khai báo',
                    'sub' => $brokenCount ? $brokenCount.' hỏng' : null,
                    'tone' => $brokenCount ? 'rose' : 'slate'
                ])
            @endif
        </div>

        {{-- Cảnh báo cần xử lý --}}
        @if($alerts)
            <div class="space-y-2">
                @foreach($alerts as [$tone, $message, $label, $kind, $target])
                    <x-ui.alert :tone="$tone">
                        {{ $message }}
                        <x-slot:action>
                            @if($kind === 'link')
                                <a href="{{ $target }}" class="inline-flex items-center min-h-[36px] px-2.5 text-xs font-semibold underline underline-offset-2 whitespace-nowrap">{{ $label }}</a>
                            @else
                                <button type="button" onclick="{{ $target }}" class="inline-flex items-center min-h-[36px] px-2.5 text-xs font-semibold underline underline-offset-2 whitespace-nowrap">{{ $label }}</button>
                            @endif
                        </x-slot:action>
                    </x-ui.alert>
                @endforeach
            </div>
        @endif

        {{-- Thanh 4 Sub-tabs chia không gian làm việc gọn gàng --}}
        <nav class="border-b border-slate-200/90 -mx-3.5 px-3.5 sm:mx-0 sm:px-0 overflow-x-auto overflow-y-hidden" aria-label="Mục trong phòng">
            <div class="flex" role="tablist">
                <button type="button" role="tab" data-room-tab="overview" onclick="window.switchRoomTab('overview')" class="tab tab-active">
                    <i data-lucide="receipt-text" class="w-4 h-4"></i> Tổng quan &amp; Phiếu thu
                </button>
                <button type="button" role="tab" data-room-tab="residents" onclick="window.switchRoomTab('residents')" class="tab tab-idle">
                    <i data-lucide="users" class="w-4 h-4"></i> Người ở &amp; Hợp đồng
                    @if($contract)<span class="text-xs opacity-70 tabular-nums">({{ $links->count() }})</span>@endif
                </button>
                <button type="button" role="tab" data-room-tab="meters" onclick="window.switchRoomTab('meters')" class="tab tab-idle">
                    <i data-lucide="zap" class="w-4 h-4"></i> Điện nước &amp; Đồng hồ
                </button>
                <button type="button" role="tab" data-room-tab="furniture" onclick="window.switchRoomTab('furniture')" class="tab tab-idle">
                    <i data-lucide="sofa" class="w-4 h-4"></i> Nội thất &amp; Lịch sử
                    @if($brokenCount > 0)<span class="min-w-[18px] h-[18px] px-1 rounded-full bg-rose-500 text-white text-[10px] font-bold inline-flex items-center justify-center tabular-nums">{{ $brokenCount }}</span>@endif
                </button>
            </div>
        </nav>

        {{-- TAB 1: Tổng quan & Phiếu thu --}}
        <div data-room-panel="overview" id="tab-overview" class="grid grid-cols-1 xl:grid-cols-3 gap-4 items-start">
            <div class="xl:col-span-2 space-y-4 min-w-0">
                @if($contract)
                    @include('manage.rooms.partials.invoice-card', ['contract' => $contract, 'invoices' => $invoices])
                    @include('manage.rooms.partials.trend-card', ['trend' => $trend])
                @elseif($room->lastEndedContract && !$room->lastEndedContract->settlement)
                    <div class="card p-5 flex flex-col sm:flex-row sm:items-center gap-3 border-amber-200 bg-amber-50/50">
                        <div class="min-w-0 flex-1">
                            <p class="text-sm font-bold text-slate-900">Hợp đồng trước chưa tất toán cọc</p>
                            <p class="text-xs text-slate-600 mt-0.5 break-words">Trả phòng ngày {{ $room->lastEndedContract->ended_at?->format('d/m/Y') }}.</p>
                        </div>
                        <a href="{{ route('manage.contracts.settlement.show', $room->lastEndedContract) }}" class="btn btn-primary shrink-0">Tất toán cọc</a>
                    </div>
                @else
                    <div class="card">
                        <x-ui.empty-state :icon="$isMaintenance ? 'wrench' : 'door-open'" :title="$isMaintenance ? 'Phòng đang sửa' : 'Phòng đang trống'" text="Bấm Cho thuê phòng ở góc trên để lập hợp đồng mới cho phòng này." />
                    </div>
                @endif
            </div>

            {{-- Cột tóm tắt nhanh bên phải --}}
            <div class="space-y-4 min-w-0">
                @if($contract)
                    <x-ui.card title="Tóm tắt hợp đồng">
                        <x-slot:actions>
                            @if($documentStatus)<span class="badge {{ $documentStatus->color() }}">{{ $documentStatus->label() }}</span>@endif
                        </x-slot:actions>
                        <dl class="grid grid-cols-2 gap-x-4 gap-y-2.5 text-sm">
                            @if($document)
                                <div class="min-w-0"><dt class="text-xs text-slate-500">Số hợp đồng</dt><dd class="font-semibold text-slate-900 break-words">{{ $document->code }}</dd></div>
                                <div><dt class="text-xs text-slate-500">Hạn đóng</dt><dd class="font-semibold text-slate-900">Ngày {{ $document->payment_day }}</dd></div>
                            @endif
                            <div><dt class="text-xs text-slate-500">Bắt đầu</dt><dd class="font-semibold text-slate-900 tabular-nums">{{ $contract->start_date->format('d/m/Y') }}</dd></div>
                            <div><dt class="text-xs text-slate-500">Hết hạn</dt><dd class="font-semibold text-slate-900 tabular-nums">{{ $contract->end_date?->format('d/m/Y') ?? 'Không thời hạn' }}</dd></div>
                        </dl>
                        @if($document && $document->isApproved())
                            <div class="grid grid-cols-2 gap-2 pt-3 mt-3 border-t border-slate-100">
                                <a href="{{ route('manage.contracts.documents.pdf', $document) }}" class="btn btn-outline btn-sm"><i data-lucide="file-down" class="w-3.5 h-3.5"></i> PDF</a>
                                <a href="{{ route('manage.contracts.documents.word', $document) }}" class="btn btn-outline btn-sm"><i data-lucide="file-type" class="w-3.5 h-3.5"></i> Word</a>
                            </div>
                        @endif
                    </x-ui.card>
                @endif
                @include('partials.room-info', ['room' => $room, 'document' => $document, 'residentCount' => $residentCount, 'canEditFurniture' => true])
            </div>
        </div>

        {{-- TAB 2: Người ở & Hợp đồng --}}
        <div data-room-panel="residents" class="hidden grid grid-cols-1 lg:grid-cols-12 gap-4 items-start">
            @if($contract)
                <div class="lg:col-span-7">
                    <x-ui.card title="Người ở trong phòng ({{ $links->count() }})" :padded="false" :overflow="true">
                        <x-slot:actions>
                            <button type="button" onclick="window.openOverlay('member-modal')" class="btn btn-primary btn-sm"><i data-lucide="user-plus" class="w-3.5 h-3.5"></i> Thêm người</button>
                        </x-slot:actions>
                        <div class="divide-y divide-slate-100">
                            @foreach($links as $link)
                                @php
                                    $tenant = $link->tenant;
                                    $approval = \App\Enums\Contract\MemberApproval::tryFrom($link->approval_status);
                                    $isApproved = \App\Enums\Contract\MemberApproval::isApproved($link->approval_status);
                                    $infoStatus = \App\Enums\Tenant\TenantInfoStatus::tryFrom($tenant->info_status);
                                    $personal = array_filter([
                                        $tenant->phone ?: 'Chưa có SĐT',
                                        $tenant->date_of_birth?->format('d/m/Y'),
                                        $tenant->maskedIdNumber()
                                    ]);
                                @endphp
                                <div class="px-4 py-3.5 flex flex-col sm:flex-row sm:items-center gap-3">
                                    <div class="flex items-start gap-3 min-w-0 flex-1">
                                        @include('partials.avatar', ['name' => $tenant->full_name, 'size' => 'w-9 h-9 text-xs'])
                                        <div class="min-w-0 flex-1">
                                            <p class="text-sm font-semibold text-slate-900 break-words">
                                                {{ $tenant->full_name }}
                                                @if($link->is_primary)<span class="badge bg-teal-50 text-teal-800 ring-teal-600/20 ml-1">Chủ hộ</span>@endif
                                            </p>
                                            <p class="text-xs text-slate-500 break-words mt-0.5">{{ implode(' · ', $personal) }}{{ $tenant->user_id ? ' · Có TK' : '' }}</p>
                                            @if(($approval && !$isApproved) || ($infoStatus && $infoStatus !== \App\Enums\Tenant\TenantInfoStatus::Verified))
                                                <div class="flex flex-wrap gap-1.5 mt-1.5">
                                                    @if($approval && !$isApproved)<span class="badge {{ $approval->color() }}">{{ $approval->label() }}</span>@endif
                                                    @if($infoStatus && $infoStatus !== \App\Enums\Tenant\TenantInfoStatus::Verified)<span class="badge {{ $infoStatus->color() }}">{{ $infoStatus->label() }}</span>@endif
                                                </div>
                                            @endif
                                        </div>
                                    </div>
                                    <div class="flex flex-wrap items-center gap-1.5 pl-12 sm:pl-0 shrink-0">
                                        @if($tenant->phone)
                                            <a href="tel:{{ $tenant->phone }}" class="btn-icon btn-outline" aria-label="Gọi {{ $tenant->full_name }}"><i data-lucide="phone" class="w-4 h-4"></i></a>
                                        @endif
                                        @if($isApproved && !$tenant->user_id && $tenant->phone)
                                            <button type="button" onclick="window.issueAccount({{ $tenant->id }}, @js($tenant->full_name))" class="btn btn-outline btn-sm">Cấp TK</button>
                                        @endif
                                        @if(!$link->is_primary)
                                            <button type="button" onclick="window.leaveRoom({{ $link->id }})" class="btn btn-danger-soft btn-sm">Rời đi</button>
                                        @endif
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    </x-ui.card>
                </div>

                <div class="lg:col-span-5">
                    <x-ui.card title="Chi tiết hợp đồng">
                        <x-slot:actions>
                            @if($documentStatus)<span class="badge {{ $documentStatus->color() }}">{{ $documentStatus->label() }}</span>@endif
                        </x-slot:actions>
                        <dl class="divide-y divide-slate-100 text-sm">
                            @if($document)
                                <div class="flex justify-between gap-3 py-2 first:pt-0"><dt class="text-slate-500">Số hợp đồng</dt><dd class="font-semibold text-slate-900">{{ $document->code }}</dd></div>
                                <div class="flex justify-between gap-3 py-2"><dt class="text-slate-500">Tiền thuê</dt><dd class="font-semibold text-slate-900 tabular-nums">{{ $rentAmount }}/tháng</dd></div>
                                <div class="flex justify-between gap-3 py-2"><dt class="text-slate-500">Tiền cọc</dt><dd class="font-semibold text-slate-900 tabular-nums">{{ number_format((int) $document->deposit, 0, ',', '.') }} đ</dd></div>
                                <div class="flex justify-between gap-3 py-2"><dt class="text-slate-500">Hạn đóng tiền</dt><dd class="font-semibold text-slate-900">Ngày {{ $document->payment_day }}</dd></div>
                            @endif
                            <div class="flex justify-between gap-3 py-2"><dt class="text-slate-500">Ngày bắt đầu</dt><dd class="font-semibold text-slate-900 tabular-nums">{{ $contract->start_date->format('d/m/Y') }}</dd></div>
                            <div class="flex justify-between gap-3 py-2 last:pb-0"><dt class="text-slate-500">Ngày hết hạn</dt><dd class="font-semibold text-slate-900 tabular-nums">{{ $contract->end_date?->format('d/m/Y') ?? 'Không thời hạn' }}</dd></div>
                            @if($contract->previousContract)
                                <div class="flex justify-between gap-3 py-2 last:pb-0"><dt class="text-slate-500">Chuyển từ phòng</dt><dd class="font-semibold text-slate-900">{{ $contract->previousContract->room->name }}</dd></div>
                            @endif
                        </dl>

                        @if($documentStatus === \App\Enums\Contract\ContractDocumentStatus::Rejected && $document->reject_reason)
                            <div class="mt-3 rounded-xl bg-rose-50 border border-rose-200 p-3">
                                <p class="text-xs font-semibold text-rose-700">Yêu cầu sửa từ chủ hộ</p>
                                <p class="text-xs text-rose-800 mt-0.5 break-words whitespace-pre-line">{{ $document->reject_reason }}</p>
                            </div>
                        @endif

                        <div class="flex flex-wrap gap-2 mt-4 pt-3 border-t border-slate-100">
                            @if($document)
                                <a href="{{ route('manage.contracts.documents.show', $document) }}" class="btn btn-primary btn-sm flex-1">Xem văn bản</a>
                                @if($document->isApproved())
                                    <a href="{{ route('manage.contracts.documents.pdf', $document) }}" class="btn btn-outline btn-sm">PDF</a>
                                    <a href="{{ route('manage.contracts.documents.word', $document) }}" class="btn btn-outline btn-sm">Word</a>
                                @endif
                            @else
                                <button type="button" onclick="window.generateDocument()" class="btn btn-primary btn-sm w-full">Lập văn bản hợp đồng</button>
                            @endif
                        </div>
                    </x-ui.card>
                </div>
            @else
                <div class="lg:col-span-12 card">
                    <x-ui.empty-state icon="users" title="Chưa có hộ thuê hiện tại" text="Phòng đang trống hoặc đang sửa." />
                </div>
            @endif
        </div>

        {{-- TAB 3: Điện nước & Đồng hồ --}}
        <div data-room-panel="meters" class="hidden space-y-4">
            @include('manage.rooms.partials.meter-card', ['room' => $room, 'trend' => $trend])
        </div>

        {{-- TAB 4: Nội thất & Lịch sử hợp đồng --}}
        <div data-room-panel="furniture" class="hidden grid grid-cols-1 lg:grid-cols-12 gap-4 items-start">
            <div class="lg:col-span-6">
                @include('partials.room-info', ['room' => $room, 'document' => $document, 'residentCount' => $residentCount, 'canEditFurniture' => true])
            </div>

            <div class="lg:col-span-6">
                <x-ui.card title="Lịch sử hợp đồng cũ ({{ $pastContracts->count() }})" :padded="false" :overflow="true">
                    @if($pastContracts->isEmpty())
                        <x-ui.empty-state icon="history" title="Chưa có hợp đồng cũ" text="Các hợp đồng sau khi trả phòng hoặc đổi phòng sẽ lưu lại ở đây." />
                    @else
                        <div class="divide-y divide-slate-100">
                            @foreach($pastContracts as $past)
                                @php $pastOwner = $past->contractTenants->first()?->tenant?->full_name; @endphp
                                <div class="px-4 py-3.5 flex items-center justify-between gap-3">
                                    <div class="min-w-0 flex-1">
                                        <p class="text-sm font-semibold text-slate-900 break-words">{{ $pastOwner ?? 'Chưa rõ chủ hộ' }}</p>
                                        <p class="text-xs text-slate-500 tabular-nums mt-0.5">
                                            {{ $past->start_date->format('d/m/Y') }} - {{ $past->ended_at?->format('d/m/Y') ?? '-' }}
                                            @if($past->document) · {{ $past->document->code }}@endif
                                        </p>
                                    </div>
                                    <div class="flex items-center gap-2 shrink-0">
                                        @if($past->settlement)
                                            <span class="badge bg-emerald-50 text-emerald-700 ring-emerald-600/20">Đã tất toán</span>
                                        @else
                                            <span class="badge bg-amber-50 text-amber-800 ring-amber-600/20">Chưa tất toán</span>
                                        @endif
                                        <a href="{{ route('manage.contracts.settlement.show', $past) }}" class="btn btn-outline btn-sm">Xem</a>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    @endif
                </x-ui.card>
            </div>
        </div>
    </div>

    {{-- Forms ẩn --}}
    <form id="room-status-form" method="POST" action="{{ route('manage.rooms.status', $room) }}" class="hidden">@csrf @method('PATCH')<input type="hidden" name="status"></form>
    <form id="room-delete-form" method="POST" action="{{ route('manage.rooms.destroy', $room) }}" class="hidden">@csrf @method('DELETE')</form>
    <form id="link-leave-form" method="POST" class="hidden">@csrf @method('DELETE')</form>
    <form id="account-form" method="POST" class="hidden">@csrf</form>
    @if($contract)
        <form id="checkout-form" method="POST" action="{{ route('manage.contracts.checkout', $contract) }}" class="hidden">@csrf<input type="hidden" name="ended_at"></form>
        <form id="document-generate-form" method="POST" action="{{ route('manage.contracts.documents.store', $contract) }}" class="hidden">@csrf</form>
    @endif

    @include('manage.rooms.partials.modals')
@endsection

@push('scripts')
<script>
    document.addEventListener('click', function (event) {
        const menu = document.getElementById('room-actions');
        if (menu && menu.open && (!menu.contains(event.target) || event.target.closest('button'))) menu.open = false;
    });

    window.switchRoomTab = function (name) {
        document.querySelectorAll('[data-room-tab]').forEach(btn => {
            const active = btn.dataset.roomTab === name;
            btn.classList.toggle('tab-active', active);
            btn.classList.toggle('tab-idle', !active);
            btn.setAttribute('aria-selected', active ? 'true' : 'false');
        });
        document.querySelectorAll('[data-room-panel]').forEach(panel => {
            panel.classList.toggle('hidden', panel.dataset.roomPanel !== name);
        });
    };

    const initialTab = new URLSearchParams(location.search).get('tab');
    if (initialTab && document.querySelector(`[data-room-panel="${initialTab}"]`)) {
        window.switchRoomTab(initialTab);
    }

    const roomName = window.escapeHtml(@js($room->name));
    const linkUrls = {
        leave: @js(route('manage.members.leave', ['link' => '__ID__'])),
        account: @js(route('manage.tenants.account', ['tenant' => '__ID__']))
    };

    let nextFurnitureIndex = {{ count(old('furniture', $room->furniture ?? [])) }};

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
        window.confirmSubmit('room-delete-form', { title: 'Xóa phòng ' + roomName + '?', html: '<p class="text-sm text-slate-600 break-words">Chỉ xóa được khi phòng chưa có hợp đồng.</p>', confirmText: 'Xóa', danger: true });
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
        window.confirmSubmit('link-leave-form', { title: 'Xác nhận rời phòng?', html: '<p class="text-sm text-slate-600 break-words">Tài khoản (nếu có) sẽ bị khóa.</p>', confirmText: 'Rời đi', danger: true });
    };

    window.issueAccount = function (tenantId, name) {
        document.getElementById('account-form').action = linkUrls.account.replace('__ID__', tenantId);
        window.confirmSubmit('account-form', { title: 'Cấp tài khoản?', html: '<p class="text-sm text-slate-600 break-words">Cấp tài khoản cho <b>' + window.escapeHtml(name) + '</b>, mật khẩu tạm hiện một lần.</p>' });
    };

    window.generateDocument = function () {
        window.confirmSubmit('document-generate-form', { title: 'Lập hợp đồng phòng ' + roomName + '?', html: '<p class="text-sm text-slate-600 break-words">Hệ thống tự điền sẵn thông tin, bạn có thể sửa trước khi gửi duyệt.</p>', confirmText: 'Lập hợp đồng' });
    };

    window.checkoutRoom = function () {
        document.getElementById('checkout-form').querySelector('[name="ended_at"]').value = new Date().toISOString().slice(0, 10);
        window.confirmSubmit('checkout-form', { title: 'Trả phòng ' + roomName + '?', html: '<p class="text-sm text-slate-600 break-words">Hợp đồng kết thúc hôm nay, cọc và nợ xử lý ở bước tất toán.</p>', confirmText: 'Trả phòng', danger: true });
    };
</script>
@endpush
