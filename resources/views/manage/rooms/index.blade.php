@extends('layouts.app')

@section('title', 'Nhà & Phòng')

@php
    $statusDot = ['vacant' => 'bg-emerald-500', 'occupied' => 'bg-blue-500', 'maintenance' => 'bg-amber-400'];
    $statusStripe = ['vacant' => 'border-l-emerald-500', 'occupied' => 'border-l-blue-500', 'maintenance' => 'border-l-amber-400'];
    $statusBadge = collect(\App\Enums\Property\RoomStatus::cases())->mapWithKeys(fn ($s) => [$s->value => $s->color()])->all();
    $allRooms = $roomsByProperty->flatten();
    $statusCounts = $allRooms->countBy('status');

    $rows = $properties->flatMap(function ($property) use ($roomsByProperty, $overdueRooms) {
        return $roomsByProperty->get($property->id, collect())->map(function ($room) use ($property, $overdueRooms) {
            $contract = $room->activeContract;
            $residents = $contract?->residents ?? collect();
            $ownerName = $residents->firstWhere('is_primary', true)?->tenant?->full_name;
            $furniture = collect($room->furniture ?? []);
            $areaText = $room->area ? str_replace('.', ',', (string) (float) $room->area).' m²' : null;
            $residentText = $contract ? $residents->count().' người' : null;
            $furnitureText = $furniture->isNotEmpty() ? $furniture->count().' món' : null;
            $overdue = $overdueRooms[$room->id] ?? null;
            $noDocument = $contract && !$contract->document;
            $brokenCount = $furniture->where('condition', 'broken')->count();
            $daysLeft = ($contract && $contract->end_date) ? (int) now()->startOfDay()->diffInDays($contract->end_date, false) : null;
            $expiringSoon = $daysLeft !== null && $daysLeft <= 30;
            $needsAttention = (bool) $overdue || $noDocument || $brokenCount > 0 || $expiringSoon;

            return [
                'room' => $room,
                'property' => $property,
                'statusLabel' => \App\Enums\Property\RoomStatus::tryFrom($room->status)?->label(),
                'ownerName' => $ownerName,
                'overdue' => $overdue,
                'noDocument' => $noDocument,
                'daysLeft' => $daysLeft,
                'expiringSoon' => $expiringSoon,
                'needsAttention' => $needsAttention,
                'areaText' => $areaText,
                'residentText' => $residentText,
                'furnitureText' => $furnitureText,
                'brokenCount' => $brokenCount,
                'rent' => (int) ($contract?->document?->rent ?? $room->base_rent),
                'meta' => array_filter([$room->room_type, $areaText, $residentText]),
                'search' => \Illuminate\Support\Str::lower(\Illuminate\Support\Str::ascii($room->name.' '.$ownerName.' '.$property->name.' '.$room->room_type))
            ];
        });
    });

    $attentionCount = $rows->where('needsAttention', true)->count();
    $rowsByProperty = $rows->groupBy(fn ($r) => $r['property']->id);
@endphp

@section('page_actions')
    <div class="flex gap-2 w-full sm:w-auto">
        <button type="button" onclick="window.openOverlay('properties-drawer')" class="btn btn-outline flex-1 sm:flex-none">
            <i data-lucide="building-2" class="w-4 h-4"></i> Khu trọ ({{ $properties->count() }})
        </button>
        @if($properties->isNotEmpty())
            <button type="button" onclick="window.openRoomCreateModal()" class="btn btn-primary flex-1 sm:flex-none">
                <i data-lucide="plus" class="w-4 h-4"></i> Thêm phòng
            </button>
        @endif
    </div>
@endsection

@section('content')
    @if($properties->isEmpty())
        <div class="card">
            <x-ui.empty-state icon="building-2" title="Chưa có khu trọ nào" text="Tạo khu trọ đầu tiên để bắt đầu lập sơ đồ phòng và cho thuê.">
                <button type="button" onclick="window.openPropertyModal()" class="btn btn-primary"><i data-lucide="plus" class="w-4 h-4"></i> Thêm khu đầu tiên</button>
            </x-ui.empty-state>
        </div>
    @else
        <div class="space-y-4">
            {{-- Thanh chuyển Khu trọ trực tiếp trên đầu trang --}}
            @if($properties->count() > 1)
                <div class="flex items-center gap-1.5 overflow-x-auto -mx-3.5 px-3.5 sm:mx-0 sm:px-0 pb-0.5" role="tablist" aria-label="Chọn khu trọ">
                    <button type="button" data-property-tab="" onclick="window.filterRooms({ property: '' })" class="chip chip-idle">
                        Tất cả khu <span class="text-xs opacity-75 tabular-nums">{{ $allRooms->count() }}</span>
                    </button>
                    @foreach($properties as $property)
                        @php $pCount = $roomsByProperty->get($property->id, collect())->count(); @endphp
                        <button type="button" data-property-tab="{{ $property->id }}" onclick="window.filterRooms({ property: '{{ $property->id }}' })" class="chip chip-idle">
                            {{ $property->name }} <span class="text-xs opacity-75 tabular-nums">{{ $pCount }}</span>
                        </button>
                    @endforeach
                </div>
            @endif

            {{-- Thanh lọc trạng thái + tìm kiếm + chuyển Sơ đồ / Bảng --}}
            <div class="flex flex-col lg:flex-row lg:items-center gap-2.5">
                <div class="flex items-center gap-1.5 overflow-x-auto -mx-3.5 px-3.5 sm:mx-0 sm:px-0 pb-0.5 lg:pb-0" role="group" aria-label="Lọc trạng thái phòng">
                    <button type="button" data-room-filter="" onclick="window.filterRooms({ status: '', attention: false })" class="room-filter chip chip-idle">
                        Tất cả <span class="text-xs opacity-75 tabular-nums">{{ $allRooms->count() }}</span>
                    </button>
                    @foreach($statuses as $st)
                        <button type="button" data-room-filter="{{ $st->value }}" onclick="window.filterRooms({ status: '{{ $st->value }}', attention: false })" class="room-filter chip chip-idle">
                            <span class="w-2 h-2 rounded-full shrink-0 {{ $statusDot[$st->value] ?? 'bg-slate-300' }}"></span>
                            {{ $st->label() }} <span class="text-xs opacity-75 tabular-nums">{{ $statusCounts[$st->value] ?? 0 }}</span>
                        </button>
                    @endforeach
                    @if($attentionCount > 0)
                        <button type="button" data-room-filter="__attention__" onclick="window.filterRooms({ status: '', attention: true })" class="room-filter chip chip-idle">
                            <span class="w-2 h-2 rounded-full shrink-0 bg-rose-500"></span>
                            Cần chú ý <span class="text-xs opacity-75 tabular-nums">{{ $attentionCount }}</span>
                        </button>
                    @endif
                </div>

                <div class="flex items-center gap-2 lg:ml-auto flex-1 lg:flex-none">
                    <div class="relative min-w-0 flex-1 lg:w-60">
                        <i data-lucide="search" class="w-4 h-4 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none"></i>
                        <input type="search" id="room-search" placeholder="Tìm phòng, chủ hộ, loại phòng" autocomplete="off" oninput="window.filterRooms({ keyword: this.value })" class="form-input pl-9">
                    </div>
                    <div class="segmented shrink-0" role="group" aria-label="Chế độ hiển thị">
                        <button type="button" data-view-mode="grid" onclick="window.setRoomViewMode('grid')" class="segmented-item" aria-label="Xem dạng sơ đồ">
                            <i data-lucide="layout-grid" class="w-3.5 h-3.5"></i>
                            <span class="hidden sm:inline">Sơ đồ</span>
                        </button>
                        <button type="button" data-view-mode="table" onclick="window.setRoomViewMode('table')" class="segmented-item" aria-label="Xem dạng bảng">
                            <i data-lucide="list" class="w-3.5 h-3.5"></i>
                            <span class="hidden sm:inline">Bảng</span>
                        </button>
                    </div>
                </div>
            </div>

            @if($rows->isEmpty())
                <div class="card">
                    <x-ui.empty-state icon="door-open" title="Chưa có phòng nào" text="Bấm Thêm phòng để tạo phòng đầu tiên." />
                </div>
            @else
                {{-- Chế độ 1: Sơ đồ phòng trực quan nhóm theo Khu trọ --}}
                <div id="rooms-grid-view" class="space-y-5">
                    @foreach($properties as $property)
                        @php $propRows = $rowsByProperty->get($property->id, collect()); @endphp
                        @continue($propRows->isEmpty())
                        <section data-property-section="{{ $property->id }}" class="space-y-2.5">
                            <div class="flex items-center justify-between gap-2">
                                <div class="min-w-0">
                                    <h2 class="text-sm font-bold text-slate-800 break-words">{{ $property->name }}</h2>
                                    <p class="text-xs text-slate-400 break-words">{{ $property->address }}</p>
                                </div>
                                <span class="text-xs font-medium text-slate-500 tabular-nums shrink-0">{{ $propRows->count() }} phòng</span>
                            </div>

                            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-3">
                                @foreach($propRows as $row)
                                    @php
                                        $room = $row['room'];
                                        $stripe = $row['overdue'] ? 'border-l-rose-500' : ($statusStripe[$room->status] ?? 'border-l-slate-300');
                                    @endphp
                                    <div data-room-item="card"
                                         data-room-status="{{ $room->status }}"
                                         data-property-id="{{ $property->id }}"
                                         data-attention="{{ $row['needsAttention'] ? '1' : '0' }}"
                                         data-search="{{ $row['search'] }}"
                                         class="card border-l-[3px] {{ $stripe }} p-3.5 flex flex-col justify-between gap-3 hover:border-teal-300 hover:shadow-[0_4px_12px_-4px_rgba(15,118,110,0.12)] transition-all">
                                        <a href="{{ route('manage.rooms.show', $room) }}" class="block space-y-2.5 min-w-0 group">
                                            <div class="flex items-start justify-between gap-2">
                                                <div class="min-w-0">
                                                    <p class="text-base font-bold text-slate-900 group-hover:text-teal-700 break-words leading-tight">Phòng {{ $room->name }}</p>
                                                    @if($row['meta'])
                                                        <p class="text-xs text-slate-500 break-words mt-0.5">{{ implode(' · ', $row['meta']) }}</p>
                                                    @endif
                                                </div>
                                                <span class="badge shrink-0 {{ $statusBadge[$room->status] ?? '' }}">{{ $row['statusLabel'] }}</span>
                                            </div>

                                            @if($row['ownerName'])
                                                <div class="flex items-center gap-2 min-w-0">
                                                    @include('partials.avatar', ['name' => $row['ownerName'], 'size' => 'w-7 h-7 text-[11px]'])
                                                    <span class="text-sm font-medium text-slate-700 break-words min-w-0">{{ $row['ownerName'] }}</span>
                                                </div>
                                            @else
                                                <p class="text-xs text-slate-400">Chưa có người thuê</p>
                                            @endif

                                            @if($row['needsAttention'])
                                                <div class="flex flex-wrap gap-1.5">
                                                    @if($row['overdue'])
                                                        <span class="badge bg-rose-50 text-rose-700 ring-rose-600/20" title="Nợ quá hạn {{ number_format($row['overdue']['remaining'], 0, ',', '.') }} đ">Nợ {{ $row['overdue']['days'] }} ngày</span>
                                                    @endif
                                                    @if($row['noDocument'])
                                                        <span class="badge bg-amber-50 text-amber-800 ring-amber-600/20">Chưa lập HĐ</span>
                                                    @endif
                                                    @if($row['expiringSoon'])
                                                        <span class="badge {{ $row['daysLeft'] < 0 ? 'bg-rose-50 text-rose-700 ring-rose-600/20' : 'bg-amber-50 text-amber-800 ring-amber-600/20' }}">
                                                            {{ $row['daysLeft'] < 0 ? 'HĐ quá hạn' : 'HĐ còn '.$row['daysLeft'].' ngày' }}
                                                        </span>
                                                    @endif
                                                    @if($row['brokenCount'])
                                                        <span class="badge bg-rose-50 text-rose-700 ring-rose-600/20">{{ $row['brokenCount'] }} hỏng</span>
                                                    @endif
                                                </div>
                                            @endif
                                        </a>

                                        <div class="flex items-center justify-between gap-2 pt-2.5 border-t border-slate-100">
                                            <p class="text-sm font-bold text-slate-900 tabular-nums whitespace-nowrap">{{ number_format($row['rent'], 0, ',', '.') }}đ<span class="text-xs font-normal text-slate-400">/th</span></p>
                                            <div class="flex items-center gap-1 shrink-0">
                                                <button type="button" onclick="window.openRoomQuickInspect(@js(route('manage.rooms.show', $room)), @js($room->name))"
                                                        class="btn btn-ghost btn-sm px-2 text-slate-600 hover:text-teal-700">Xem nhanh</button>
                                                <a href="{{ route('manage.rooms.show', $room) }}" class="btn-icon text-slate-400 hover:text-teal-700 hover:bg-teal-50" aria-label="Mở phòng {{ $room->name }}">
                                                    <i data-lucide="chevron-right" class="w-4 h-4"></i>
                                                </a>
                                            </div>
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                        </section>
                    @endforeach
                </div>

                {{-- Chế độ 2: Bảng dữ liệu gọn --}}
                <div id="rooms-table-view" class="hidden card overflow-hidden">
                    <div class="overflow-x-auto">
                        <table class="data-table">
                            <thead>
                                <tr>
                                    <th class="data-th">Phòng</th>
                                    <th class="data-th">Khu</th>
                                    <th class="data-th">Trạng thái</th>
                                    <th class="data-th">Chủ hộ</th>
                                    <th class="data-th">Diện tích</th>
                                    <th class="data-th text-right">Giá thuê</th>
                                    <th class="data-th text-right">Thao tác</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                @foreach($rows as $row)
                                    @php $room = $row['room']; @endphp
                                    <tr data-room-item="row"
                                        data-room-status="{{ $room->status }}"
                                        data-property-id="{{ $row['property']->id }}"
                                        data-attention="{{ $row['needsAttention'] ? '1' : '0' }}"
                                        data-search="{{ $row['search'] }}"
                                        onclick="window.location = '{{ route('manage.rooms.show', $room) }}'"
                                        class="group cursor-pointer hover:bg-slate-50/90 transition-colors">
                                        <td class="data-td">
                                            <div class="flex items-center gap-2.5 min-w-0">
                                                <span class="w-2 h-2 rounded-full shrink-0 {{ $statusDot[$room->status] ?? 'bg-slate-300' }}"></span>
                                                <div class="min-w-0">
                                                    <a href="{{ route('manage.rooms.show', $room) }}" onclick="event.stopPropagation()" class="font-semibold text-slate-900 break-words group-hover:text-teal-700">Phòng {{ $room->name }}</a>
                                                    @if($room->room_type || $row['furnitureText'])
                                                        <p class="text-xs text-slate-500 break-words">{{ implode(' · ', array_filter([$room->room_type, $row['furnitureText']])) }}</p>
                                                    @endif
                                                </div>
                                            </div>
                                        </td>
                                        <td class="data-td text-slate-600 break-words">{{ $row['property']->name }}</td>
                                        <td class="data-td">
                                            <div class="flex items-center gap-1.5 flex-wrap">
                                                <span class="badge {{ $statusBadge[$room->status] ?? '' }}">{{ $row['statusLabel'] }}</span>
                                                @if($row['overdue'])<span class="badge bg-rose-50 text-rose-700 ring-rose-600/20">Nợ {{ $row['overdue']['days'] }} ngày</span>@endif
                                                @if($row['noDocument'])<span class="badge bg-amber-50 text-amber-800 ring-amber-600/20">Chưa lập HĐ</span>@endif
                                                @if($row['brokenCount'])<span class="badge bg-rose-50 text-rose-700 ring-rose-600/20">{{ $row['brokenCount'] }} hỏng</span>@endif
                                            </div>
                                        </td>
                                        <td class="data-td min-w-0">
                                            @if($row['ownerName'])
                                                <div class="flex items-center gap-2 min-w-0">
                                                    @include('partials.avatar', ['name' => $row['ownerName'], 'size' => 'w-7 h-7 text-[11px]'])
                                                    <div class="min-w-0">
                                                        <p class="font-medium text-slate-800 break-words">{{ $row['ownerName'] }}</p>
                                                        <p class="text-xs text-slate-500">{{ $row['residentText'] }}</p>
                                                    </div>
                                                </div>
                                            @else
                                                <span class="text-slate-400">Trống</span>
                                            @endif
                                        </td>
                                        <td class="data-td whitespace-nowrap text-slate-600 tabular-nums">{{ $row['areaText'] ?? '-' }}</td>
                                        <td class="data-td text-right font-semibold text-slate-900 tabular-nums whitespace-nowrap">{{ number_format($row['rent'], 0, ',', '.') }}đ</td>
                                        <td class="data-td text-right whitespace-nowrap" onclick="event.stopPropagation()">
                                            <button type="button" onclick="window.openRoomQuickInspect(@js(route('manage.rooms.show', $room)), @js($room->name))" class="btn btn-outline btn-sm">Xem nhanh</button>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>

                <div id="room-filter-empty" class="hidden card">
                    <x-ui.empty-state icon="search-x" title="Không có phòng phù hợp" text="Thử xóa từ khóa hoặc đổi bộ lọc trạng thái." />
                </div>
            @endif
        </div>
    @endif

    <datalist id="room-type-options">
        @foreach(\App\Models\Room::ROOM_TYPE_SUGGESTIONS as $suggestion)<option value="{{ $suggestion }}">@endforeach
    </datalist>

    <form id="property-delete-form" method="POST" class="hidden">@csrf @method('DELETE')</form>

    {{-- Drawer xem nhanh phòng (Quick-Inspect) --}}
    <x-ui.drawer id="room-quick-drawer" title="Xem nhanh phòng" titleId="quick-room-title" subtitleId="quick-room-sub">
        <div id="quick-room-body"></div>
        <x-slot:footer>
            <button type="button" onclick="window.closeOverlay('room-quick-drawer')" class="btn btn-secondary flex-1 sm:flex-none">Đóng</button>
            <a id="quick-room-detail-btn" href="#" class="btn btn-primary flex-1 sm:flex-none sm:ml-auto">Mở trang chi tiết</a>
        </x-slot:footer>
    </x-ui.drawer>

    {{-- Drawer quản lý Khu trọ --}}
    <x-ui.drawer id="properties-drawer" title="Khu trọ">
        <div class="divide-y divide-slate-100">
            @forelse($properties as $property)
                @php
                    $editData = ['id' => $property->id, 'name' => $property->name, 'address' => $property->address, 'note' => $property->note];
                    $count = $roomsByProperty->get($property->id, collect())->count();
                @endphp
                <div class="px-5 py-3.5 flex items-center gap-3">
                    <div class="min-w-0 flex-1">
                        <p class="text-sm font-semibold text-slate-900 break-words">{{ $property->name }} <span class="font-normal text-slate-500">({{ $count }} phòng)</span></p>
                        <p class="text-xs text-slate-500 break-words mt-0.5">{{ $property->address }}</p>
                    </div>
                    <div class="flex items-center gap-1 shrink-0">
                        <button type="button" aria-label="Sửa {{ $property->name }}" onclick="window.closeOverlay('properties-drawer'); window.openPropertyModal(@js($editData))" class="btn-icon text-slate-500 hover:text-teal-700 hover:bg-teal-50"><i data-lucide="pencil" class="w-4 h-4"></i></button>
                        <button type="button" aria-label="Xóa {{ $property->name }}" onclick="window.deleteProperty({{ $property->id }}, @js($property->name))" class="btn-icon text-slate-400 hover:text-rose-600 hover:bg-rose-50"><i data-lucide="trash-2" class="w-4 h-4"></i></button>
                    </div>
                </div>
            @empty
                <x-ui.empty-state icon="building-2" title="Chưa có khu trọ nào" />
            @endforelse
        </div>
        <x-slot:footer>
            <button type="button" onclick="window.closeOverlay('properties-drawer')" class="btn btn-secondary flex-1 sm:flex-none">Đóng</button>
            <button type="button" onclick="window.closeOverlay('properties-drawer'); window.openPropertyModal()" class="btn btn-primary flex-1 sm:flex-none sm:ml-auto"><i data-lucide="plus" class="w-4 h-4"></i> Thêm khu</button>
        </x-slot:footer>
    </x-ui.drawer>

    {{-- Modal thêm / sửa khu trọ --}}
    <x-ui.modal id="property-modal" title="Thêm khu trọ" titleId="property-modal-title" formId="property-form" :formAction="route('manage.properties.store')">
        <input type="hidden" name="_method" value="POST" id="property-method">
        <div>
            <label for="property-name" class="form-label">Tên khu trọ</label>
            <input type="text" id="property-name" name="name" required maxlength="255" value="{{ old('name') }}" placeholder="VD: Khu A" class="form-input">
        </div>
        <div>
            <label for="property-address" class="form-label">Địa chỉ</label>
            <input type="text" id="property-address" name="address" required maxlength="500" value="{{ old('address') }}" placeholder="Số nhà, đường, quận" class="form-input">
        </div>
        <div>
            <label for="property-note" class="form-label">Ghi chú</label>
            <textarea id="property-note" name="note" rows="2" maxlength="2000" class="form-input">{{ old('note') }}</textarea>
        </div>
        <x-slot:footer>
            <button type="button" onclick="window.closeOverlay('property-modal')" class="btn btn-secondary">Đóng</button>
            <button type="submit" class="btn btn-primary">Lưu</button>
        </x-slot:footer>
    </x-ui.modal>

    {{-- Modal thêm phòng --}}
    <x-ui.modal id="room-create-modal" title="Thêm phòng" titleId="room-create-title" size="max-w-xl" formId="room-create-form" formAction="#">
        <div>
            <label for="new-property" class="form-label">Khu trọ</label>
            <select id="new-property" required onchange="window.setRoomCreateProperty(this.value)" class="form-input">
                @foreach($properties as $property)
                    <option value="{{ $property->id }}">{{ $property->name }}</option>
                @endforeach
            </select>
        </div>
        <div class="grid grid-cols-2 gap-3 sm:gap-4">
            <div>
                <label for="new-name" class="form-label">Tên / số phòng</label>
                <input type="text" id="new-name" name="name" required maxlength="50" value="{{ old('name') }}" placeholder="VD: 101" class="form-input">
            </div>
            <div>
                <label for="new-area" class="form-label">Diện tích (m²)</label>
                <input type="number" step="0.01" id="new-area" name="area" value="{{ old('area') }}" class="form-input">
            </div>
            <div class="col-span-2">
                <label for="new-type" class="form-label">Loại phòng</label>
                <input type="text" id="new-type" name="room_type" maxlength="50" list="room-type-options" value="{{ old('room_type') }}" placeholder="VD: Phòng đơn, Studio" class="form-input">
            </div>
        </div>
        <div>
            <label for="new-rent" class="form-label">Giá thuê mặc định (đ/tháng)</label>
            <input type="number" id="new-rent" name="base_rent" required min="0" value="{{ old('base_rent') }}" class="form-input">
        </div>
        @include('manage.rooms.partials.meter-fields', ['prefix' => 'new', 'meters' => null])
        <x-slot:footer>
            <button type="button" onclick="window.closeOverlay('room-create-modal')" class="btn btn-secondary">Đóng</button>
            <button type="submit" class="btn btn-primary">Thêm phòng</button>
        </x-slot:footer>
    </x-ui.modal>
@endsection

@push('scripts')
<script src="{{ asset('js/pages/room-board.js') }}"></script>
<script>
    const propertyUrls = {
        store: @js(route('manage.properties.store')),
        update: @js(route('manage.properties.update', ['property' => '__ID__'])),
        destroy: @js(route('manage.properties.destroy', ['property' => '__ID__'])),
        storeRoom: @js(route('manage.properties.rooms.store', ['property' => '__ID__']))
    };

    window.openPropertyModal = function (data = null) {
        const form = document.getElementById('property-form');
        form.action = data ? propertyUrls.update.replace('__ID__', data.id) : propertyUrls.store;
        document.getElementById('property-method').value = data ? 'PUT' : 'POST';
        document.getElementById('property-modal-title').textContent = data ? 'Sửa khu trọ' : 'Thêm khu trọ';
        document.getElementById('property-name').value = data ? data.name : '';
        document.getElementById('property-address').value = data ? data.address : '';
        document.getElementById('property-note').value = data && data.note ? data.note : '';
        window.openOverlay('property-modal');
    };

    window.deleteProperty = function (id, name) {
        document.getElementById('property-delete-form').action = propertyUrls.destroy.replace('__ID__', id);
        window.confirmSubmit('property-delete-form', { title: 'Xóa khu ' + window.escapeHtml(name) + '?', html: '<p class="text-sm text-slate-600 break-words">Chỉ xóa được khi khu chưa có phòng.</p>', confirmText: 'Xóa', danger: true });
    };

    window.setRoomCreateProperty = function (propertyId) {
        document.getElementById('room-create-form').action = propertyUrls.storeRoom.replace('__ID__', propertyId);
    };

    window.openRoomCreateModal = function () {
        const select = document.getElementById('new-property');
        if (select) {
            window.setRoomCreateProperty(select.value);
        }
        window.openOverlay('room-create-modal');
    };
</script>
@endpush
