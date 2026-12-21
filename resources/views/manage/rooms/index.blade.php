@extends('layouts.app')

@section('title', 'Phòng trọ')

@php
    $statusDot = ['vacant' => 'bg-emerald-500', 'occupied' => 'bg-orange-500', 'maintenance' => 'bg-amber-400'];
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

            return [
                'room' => $room,
                'property' => $property,
                'statusLabel' => \App\Enums\Property\RoomStatus::tryFrom($room->status)?->label(),
                'ownerName' => $ownerName,
                'overdue' => $overdueRooms[$room->id] ?? null,
                'noDocument' => $contract && !$contract->document,
                'areaText' => $areaText,
                'residentText' => $residentText,
                'furnitureText' => $furnitureText,
                'brokenCount' => $furniture->where('condition', 'broken')->count(),
                'meta' => array_filter([$property->name, $room->room_type, $areaText, $residentText, $furnitureText]),
                'search' => \Illuminate\Support\Str::lower(\Illuminate\Support\Str::ascii($room->name.' '.$ownerName.' '.$property->name))
            ];
        });
    });
@endphp

@section('page_actions')
    <div class="flex gap-2 w-full sm:w-auto">
        <button type="button" onclick="window.openOverlay('properties-modal')" class="btn btn-outline flex-1 sm:flex-none">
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
            @include('partials.empty-state', ['icon' => 'building-2', 'title' => 'Chưa có khu trọ nào', 'text' => 'Tạo khu trọ trước, sau đó thêm phòng.'])
            <div class="px-5 pb-8 text-center">
                <button type="button" onclick="window.openPropertyModal()" class="btn btn-primary"><i data-lucide="plus" class="w-4 h-4"></i> Thêm khu đầu tiên</button>
            </div>
        </div>
    @else
        @php $hasPropertyFilter = $properties->count() > 1; @endphp

        {{-- Thanh lọc gọn: chip trạng thái + tìm kiếm + chọn khu --}}
        <div class="flex flex-col lg:flex-row lg:items-center gap-2.5 mb-4">
            <div class="flex items-center gap-1.5 overflow-x-auto -mx-4 px-4 sm:mx-0 sm:px-0 pb-0.5 lg:pb-0" role="group" aria-label="Lọc trạng thái">
                <button type="button" data-room-filter="" onclick="window.filterRooms({ status: '' })" class="room-filter chip chip-idle">
                    Tất cả <span class="text-xs opacity-70 tabular-nums">{{ $allRooms->count() }}</span>
                </button>
                @foreach($statuses as $st)
                    <button type="button" data-room-filter="{{ $st->value }}" onclick="window.filterRooms({ status: '{{ $st->value }}' })" class="room-filter chip chip-idle">
                        <span class="w-2 h-2 rounded-full shrink-0 {{ $statusDot[$st->value] ?? 'bg-slate-300' }}"></span>
                        {{ $st->label() }} <span class="text-xs opacity-70 tabular-nums">{{ $statusCounts[$st->value] ?? 0 }}</span>
                    </button>
                @endforeach
            </div>

            <div class="flex gap-2 lg:ml-auto lg:w-auto flex-1 lg:flex-none">
                <div class="relative min-w-0 flex-1 lg:w-64">
                    <i data-lucide="search" class="w-4 h-4 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none"></i>
                    <input type="search" id="room-search" placeholder="Tìm phòng, khu, người thuê" autocomplete="off" oninput="window.filterRooms({ keyword: this.value })" class="form-input pl-9">
                </div>
                @if($hasPropertyFilter)
                    <select id="room-property" aria-label="Lọc theo khu" onchange="window.filterRooms({ property: this.value })" class="form-input w-36 sm:w-44">
                        <option value="">Tất cả khu</option>
                        @foreach($properties as $property)
                            <option value="{{ $property->id }}">{{ $property->name }}</option>
                        @endforeach
                    </select>
                @endif
            </div>
        </div>

        @if($rows->isEmpty())
            <div class="card">@include('partials.empty-state', ['icon' => 'door-open', 'title' => 'Chưa có phòng nào', 'text' => 'Bấm Thêm phòng để bắt đầu.'])</div>
        @else
            <div class="card overflow-hidden">
                {{-- Mobile --}}
                <div class="divide-y divide-slate-100 lg:hidden">
                    @foreach($rows as $row)
                        @php $room = $row['room']; @endphp
                        <a href="{{ route('manage.rooms.show', $room) }}" data-room-status="{{ $room->status }}" data-property-id="{{ $row['property']->id }}" data-search="{{ $row['search'] }}" data-mobile
                           class="flex items-center gap-3 px-4 py-3 min-h-[58px] hover:bg-slate-50 transition-colors">
                            <span class="w-2 h-2 rounded-full shrink-0 {{ $statusDot[$room->status] ?? 'bg-slate-300' }}" title="{{ $row['statusLabel'] }}"></span>
                            <span class="min-w-0 flex-1">
                                <span class="flex items-center gap-1.5 flex-wrap">
                                    <span class="text-sm font-semibold text-slate-900 break-words">{{ $room->name }}</span>
                                    <span class="text-sm break-words {{ $row['ownerName'] ? 'text-slate-600' : 'text-slate-400' }}">{{ $row['ownerName'] ?? $row['statusLabel'] }}</span>
                                    @if($row['overdue'])
                                        <span class="badge bg-rose-50 text-rose-700 ring-rose-600/20" title="Nợ quá hạn {{ number_format($row['overdue']['remaining'], 0, ',', '.') }} đ">Nợ {{ $row['overdue']['days'] }} ngày</span>
                                    @endif
                                    @if($row['noDocument'])<span class="badge bg-amber-50 text-amber-800 ring-amber-600/20">Chưa lập HĐ</span>@endif
                                </span>
                                <span class="block text-xs text-slate-500 break-words mt-0.5">{{ implode(' · ', $row['meta']) }}@if($row['brokenCount']) <span class="text-rose-600 font-medium">· {{ $row['brokenCount'] }} hỏng</span>@endif</span>
                            </span>
                            <span class="text-sm font-semibold text-slate-900 whitespace-nowrap tabular-nums">{{ number_format($room->base_rent, 0, ',', '.') }}đ</span>
                        </a>
                    @endforeach
                </div>

                {{-- Desktop --}}
                <div class="hidden lg:block overflow-x-auto">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th class="data-th">Phòng</th>
                                <th class="data-th">Khu</th>
                                <th class="data-th">Trạng thái</th>
                                <th class="data-th">Người thuê</th>
                                <th class="data-th">Diện tích</th>
                                <th class="data-th text-right">Giá thuê</th>
                                <th class="data-th w-8"><span class="sr-only">Mở</span></th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @foreach($rows as $row)
                                @php $room = $row['room']; @endphp
                                <tr data-room-status="{{ $room->status }}" data-property-id="{{ $row['property']->id }}" data-search="{{ $row['search'] }}"
                                    onclick="window.location = '{{ route('manage.rooms.show', $room) }}'"
                                    class="group cursor-pointer hover:bg-slate-50/90 transition-colors">
                                    <td class="data-td">
                                        <div class="flex items-center gap-2.5 min-w-0">
                                            <span class="w-2 h-2 rounded-full shrink-0 {{ $statusDot[$room->status] ?? 'bg-slate-300' }}" title="{{ $row['statusLabel'] }}"></span>
                                            <div class="min-w-0">
                                                <a href="{{ route('manage.rooms.show', $room) }}" onclick="event.stopPropagation()" class="font-semibold text-slate-900 break-words group-hover:text-orange-600">{{ $room->name }}</a>
                                                @if($room->room_type || $row['furnitureText'])<p class="text-xs text-slate-500 break-words">{{ implode(' · ', array_filter([$room->room_type, $row['furnitureText']])) }}</p>@endif
                                            </div>
                                        </div>
                                    </td>
                                    <td class="data-td text-slate-600 break-words">{{ $row['property']->name }}</td>
                                    <td class="data-td">
                                        <div class="flex items-center gap-1.5 flex-wrap">
                                            <span class="badge {{ $statusBadge[$room->status] ?? 'bg-slate-50 text-slate-600 ring-slate-500/20' }}">{{ $row['statusLabel'] }}</span>
                                            @if($row['overdue'])
                                                <span class="badge bg-rose-50 text-rose-700 ring-rose-600/20" title="Nợ quá hạn {{ number_format($row['overdue']['remaining'], 0, ',', '.') }} đ">Nợ {{ $row['overdue']['days'] }} ngày</span>
                                            @endif
                                            @if($row['noDocument'])<span class="badge bg-amber-50 text-amber-800 ring-amber-600/20">Chưa lập HĐ</span>@endif
                                            @if($row['brokenCount'])<span class="badge bg-rose-50 text-rose-700 ring-rose-600/20">{{ $row['brokenCount'] }} hỏng</span>@endif
                                        </div>
                                    </td>
                                    <td class="data-td min-w-0">
                                        @if($row['ownerName'])
                                            <div class="flex items-center gap-2.5 min-w-0">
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
                                    <td class="data-td text-right font-semibold text-slate-900 tabular-nums whitespace-nowrap">{{ number_format($room->base_rent, 0, ',', '.') }}đ</td>
                                    <td class="data-td text-slate-300 group-hover:text-orange-500"><i data-lucide="chevron-right" class="w-4 h-4"></i></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
            <div id="room-filter-empty" class="hidden card">@include('partials.empty-state', ['icon' => 'search-x', 'title' => 'Không có phòng phù hợp'])</div>
        @endif
    @endif

    <datalist id="room-type-options">
        @foreach(\App\Models\Room::ROOM_TYPE_SUGGESTIONS as $suggestion)<option value="{{ $suggestion }}">@endforeach
    </datalist>

    <form id="property-delete-form" method="POST" class="hidden">@csrf @method('DELETE')</form>

    {{-- Modal danh sách khu trọ --}}
    <div id="properties-modal" data-close-fn="closeActiveModal" onclick="if (event.target === this) window.closeOverlay('properties-modal')"
         class="hidden fixed inset-0 z-50 bg-slate-900/40 opacity-0 transition-opacity duration-300 flex items-end sm:items-center justify-center sm:p-4">
        <div data-panel class="bg-white rounded-t-2xl sm:rounded-2xl w-full max-w-lg max-h-[90dvh] flex flex-col scale-95 transition-transform duration-300 pb-safe">
            @include('partials.modal-header', ['modalId' => 'properties-modal', 'title' => 'Khu trọ'])
            <div class="flex-1 overflow-y-auto divide-y divide-slate-100">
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
                            <button type="button" aria-label="Sửa {{ $property->name }}" onclick="window.closeOverlay('properties-modal'); window.openPropertyModal(@js($editData))" class="btn-icon text-slate-500 hover:text-orange-600 hover:bg-orange-50"><i data-lucide="pencil" class="w-4 h-4"></i></button>
                            <button type="button" aria-label="Xóa {{ $property->name }}" onclick="window.deleteProperty({{ $property->id }}, @js($property->name))" class="btn-icon text-slate-400 hover:text-rose-600 hover:bg-rose-50"><i data-lucide="trash-2" class="w-4 h-4"></i></button>
                        </div>
                    </div>
                @empty
                    @include('partials.empty-state', ['icon' => 'building-2', 'title' => 'Chưa có khu trọ nào'])
                @endforelse
            </div>
            <div class="px-5 py-3.5 border-t border-slate-100 flex justify-end gap-2">
                <button type="button" onclick="window.closeOverlay('properties-modal')" class="btn btn-secondary">Đóng</button>
                <button type="button" onclick="window.closeOverlay('properties-modal'); window.openPropertyModal()" class="btn btn-primary"><i data-lucide="plus" class="w-4 h-4"></i> Thêm khu</button>
            </div>
        </div>
    </div>

    {{-- Modal thêm / sửa khu trọ --}}
    <div id="property-modal" data-close-fn="closeActiveModal" onclick="if (event.target === this) window.closeOverlay('property-modal')"
         class="hidden fixed inset-0 z-50 bg-slate-900/40 opacity-0 transition-opacity duration-300 flex items-end sm:items-center justify-center sm:p-4">
        <form id="property-form" method="POST" action="{{ route('manage.properties.store') }}" data-panel onsubmit="window.showGlobalLoading()"
              class="bg-white rounded-t-2xl sm:rounded-2xl w-full max-w-lg max-h-[92dvh] overflow-y-auto scale-95 transition-transform duration-300 pb-safe">
            @csrf
            <input type="hidden" name="_method" value="POST" id="property-method">
            @include('partials.modal-header', ['modalId' => 'property-modal', 'title' => 'Thêm khu trọ', 'titleId' => 'property-modal-title'])
            <div class="p-5 sm:p-6 space-y-4">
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
            </div>
            <div class="px-5 sm:px-6 py-4 border-t border-slate-100 grid grid-cols-2 sm:flex sm:justify-end gap-2">
                <button type="button" onclick="window.closeOverlay('property-modal')" class="btn btn-secondary">Đóng</button>
                <button type="submit" class="btn btn-primary">Lưu</button>
            </div>
        </form>
    </div>

    {{-- Modal thêm phòng --}}
    <div id="room-create-modal" data-close-fn="closeActiveModal" onclick="if (event.target === this) window.closeOverlay('room-create-modal')"
         class="hidden fixed inset-0 z-50 bg-slate-900/40 opacity-0 transition-opacity duration-300 flex items-end sm:items-center justify-center sm:p-4">
        <form id="room-create-form" method="POST" data-panel onsubmit="window.showGlobalLoading()"
              class="bg-white rounded-t-2xl sm:rounded-2xl w-full max-w-xl max-h-[92dvh] overflow-y-auto scale-95 transition-transform duration-300 pb-safe">
            @csrf
            @include('partials.modal-header', ['modalId' => 'room-create-modal', 'title' => 'Thêm phòng', 'titleId' => 'room-create-title'])
            <div class="p-5 sm:p-6 space-y-4">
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
            </div>
            <div class="px-5 sm:px-6 py-4 border-t border-slate-100 grid grid-cols-2 sm:flex sm:justify-end gap-2">
                <button type="button" onclick="window.closeOverlay('room-create-modal')" class="btn btn-secondary">Đóng</button>
                <button type="submit" class="btn btn-primary">Thêm phòng</button>
            </div>
        </form>
    </div>
@endsection

@push('scripts')
<script>
    const propertyUrls = {
        store: @js(route('manage.properties.store')),
        update: @js(route('manage.properties.update', ['property' => '__ID__'])),
        destroy: @js(route('manage.properties.destroy', ['property' => '__ID__'])),
        storeRoom: @js(route('manage.properties.rooms.store', ['property' => '__ID__']))
    };
    const roomFilter = { status: '', property: '', keyword: '' };

    const normalizeText = (text) => text.normalize('NFD').replace(/[\u0300-\u036f]/g, '').replace(/đ/gi, 'd').toLowerCase().trim();

    window.filterRooms = function (change) {
        Object.assign(roomFilter, change);
        const keyword = normalizeText(roomFilter.keyword);
        document.querySelectorAll('.room-filter').forEach(chip => {
            const active = chip.dataset.roomFilter === roomFilter.status;
            chip.classList.toggle('chip-active', active);
            chip.classList.toggle('chip-idle', !active);
        });
        const propertySelect = document.getElementById('room-property');
        if (propertySelect) propertySelect.value = roomFilter.property;
        let visible = 0;
        document.querySelectorAll('[data-room-status]').forEach(row => {
            const show = (!roomFilter.property || row.dataset.propertyId === roomFilter.property)
                && (!roomFilter.status || row.dataset.roomStatus === roomFilter.status)
                && (!keyword || row.dataset.search.includes(keyword));
            row.classList.toggle('hidden', !show);
            if (show && row.hasAttribute('data-mobile')) visible++;
        });
        document.getElementById('room-filter-empty')?.classList.toggle('hidden', visible > 0);
    };
    const hashProperty = location.hash.match(/^#property-(\d+)$/);
    window.filterRooms({ property: hashProperty && document.querySelector('#room-property option[value="' + hashProperty[1] + '"]') ? hashProperty[1] : '' });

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
        if (roomFilter.property) select.value = roomFilter.property;
        window.setRoomCreateProperty(select.value);
        window.openOverlay('room-create-modal');
    };
</script>
@endpush
