@extends('layouts.app')

@section('title', 'Phòng trọ')

@php
    // Màu theo trạng thái phòng: chấm (danh sách mobile) và badge (bảng desktop)
    $statusDot = ['vacant' => 'bg-emerald-400', 'occupied' => 'bg-indigo-500', 'maintenance' => 'bg-amber-400'];
    $statusBadge = [
        'vacant' => 'bg-emerald-50 text-emerald-700 ring-emerald-600/20',
        'occupied' => 'bg-indigo-50 text-indigo-700 ring-indigo-600/20',
        'maintenance' => 'bg-amber-50 text-amber-700 ring-amber-600/20'
    ];
    $allRooms = $roomsByProperty->flatten();
    $statusCounts = $allRooms->countBy('status');
    $statusIcon = ['vacant' => 'door-open', 'occupied' => 'users', 'maintenance' => 'wrench'];
    $cardBase = 'room-filter flex items-center gap-3 min-w-0 p-3 rounded-xl border text-left transition-colors';
    $menuItem = 'flex items-center gap-2 w-full min-h-[44px] px-4 text-sm text-left hover:bg-slate-50';

    // Một danh sách chung cho mọi toà, mỗi dòng mang thêm tên toà. Dựng một lần cho cả mobile và desktop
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
    @if($properties->isNotEmpty())
        <button type="button" onclick="window.openRoomCreateModal()" class="btn btn-primary"><i data-lucide="plus" class="w-4 h-4"></i> Thêm phòng</button>
    @endif
    {{-- Quản lý toà: danh sách toà kèm sửa, xóa và thêm mới --}}
    <details class="relative property-menu">
        <summary class="btn btn-outline cursor-pointer list-none [&::-webkit-details-marker]:hidden"><i data-lucide="building-2" class="w-4 h-4"></i> Quản lý toà</summary>
        <div class="absolute right-0 top-full mt-1 w-72 sm:w-80 max-w-[calc(100vw-2rem)] bg-white rounded-xl border border-slate-200 shadow-lg py-1 z-30">
            @foreach($properties as $property)
                @php $editData = ['id' => $property->id, 'name' => $property->name, 'address' => $property->address, 'note' => $property->note]; @endphp
                <div class="flex items-center gap-1 pl-4 pr-1">
                    <div class="min-w-0 flex-1 py-2">
                        <p class="text-sm font-semibold text-slate-900 break-words">{{ $property->name }}</p>
                        <p class="text-xs text-slate-500 break-words">{{ $property->address }}</p>
                    </div>
                    <button type="button" aria-label="Sửa {{ $property->name }}" onclick="window.openPropertyModal(@js($editData))" class="btn-icon text-slate-400 hover:text-indigo-600 hover:bg-slate-50"><i data-lucide="pencil" class="w-4 h-4"></i></button>
                    <button type="button" aria-label="Xóa {{ $property->name }}" onclick="window.deleteProperty({{ $property->id }}, @js($property->name))" class="btn-icon text-slate-400 hover:text-rose-600 hover:bg-rose-50"><i data-lucide="trash-2" class="w-4 h-4"></i></button>
                </div>
            @endforeach
            @if($properties->isNotEmpty())<div class="my-1 border-t border-slate-100"></div>@endif
            <button type="button" onclick="window.openPropertyModal()" class="{{ $menuItem }} text-indigo-700 font-semibold"><i data-lucide="plus" class="w-4 h-4"></i> Thêm toà</button>
        </div>
    </details>
@endsection

@section('content')
    @if($properties->isEmpty())
        <div class="card">
            @include('partials.empty-state', ['icon' => 'building-2', 'title' => 'Chưa có toà nào', 'text' => 'Thêm toà trước, rồi thêm phòng vào toà.'])
            <div class="px-5 pb-8 text-center"><button type="button" onclick="window.openPropertyModal()" class="btn btn-primary"><i data-lucide="plus" class="w-4 h-4"></i> Thêm toà đầu tiên</button></div>
        </div>
    @else
        {{-- Lọc theo trạng thái bằng thẻ số liệu, bấm thẻ để lọc. Thẻ đang chọn viền tím --}}
        @php $hasPropertyFilter = $properties->count() > 1; @endphp
        <div class="grid grid-cols-2 sm:grid-cols-4 gap-2 mb-3">
            <button type="button" data-room-filter="" onclick="window.filterRooms({ status: '' })" class="{{ $cardBase }}">
                <span data-card-tile class="w-10 h-10 shrink-0 rounded-lg flex items-center justify-center"><i data-lucide="layout-grid" class="w-5 h-5"></i></span>
                <span class="min-w-0"><span class="block text-xs font-semibold text-slate-500">Tất cả</span><span class="block stat-value leading-tight">{{ $allRooms->count() }}</span></span>
            </button>
            @foreach($statuses as $st)
                <button type="button" data-room-filter="{{ $st->value }}" onclick="window.filterRooms({ status: '{{ $st->value }}' })" class="{{ $cardBase }}">
                    <span data-card-tile class="w-10 h-10 shrink-0 rounded-lg flex items-center justify-center"><i data-lucide="{{ $statusIcon[$st->value] ?? 'circle' }}" class="w-5 h-5"></i></span>
                    <span class="min-w-0"><span class="block text-xs font-semibold text-slate-500">{{ $st->label() }}</span><span class="block stat-value leading-tight">{{ $statusCounts[$st->value] ?? 0 }}</span></span>
                </button>
            @endforeach
        </div>

        {{-- Tìm kiếm và lọc theo toà --}}
        <div class="flex gap-2 mb-4">
            <div class="relative min-w-0 flex-1">
                <i data-lucide="search" class="w-4 h-4 text-slate-400 absolute left-3.5 top-1/2 -translate-y-1/2 pointer-events-none"></i>
                <input type="search" id="room-search" placeholder="Tìm phòng, toà, người thuê" autocomplete="off" oninput="window.filterRooms({ keyword: this.value })" class="form-input pl-10">
            </div>
            @if($hasPropertyFilter)
                <select id="room-property" aria-label="Lọc theo toà" onchange="window.filterRooms({ property: this.value })" class="form-input w-32 sm:w-48">
                    <option value="">Tất cả toà</option>
                    @foreach($properties as $property)
                        <option value="{{ $property->id }}">{{ $property->name }}</option>
                    @endforeach
                </select>
            @endif
        </div>

        @if($rows->isEmpty())
            <div class="card p-8 text-center text-sm text-slate-500">Chưa có phòng nào. Bấm Thêm phòng để bắt đầu.</div>
        @else
            <div class="card">
                {{-- Mobile: danh sách gọn, tên toà nằm ở dòng phụ --}}
                <div class="divide-y divide-slate-100 lg:hidden">
                    @foreach($rows as $row)
                        @php $room = $row['room']; @endphp
                        <a href="{{ route('manage.rooms.show', $room) }}" data-room-status="{{ $room->status }}" data-property-id="{{ $row['property']->id }}" data-search="{{ $row['search'] }}" data-mobile
                           class="flex items-center gap-3 px-4 py-3 min-h-[56px] hover:bg-slate-50 transition-colors">
                            <span class="w-2 h-2 rounded-full shrink-0 {{ $statusDot[$room->status] ?? 'bg-slate-300' }}" title="{{ $row['statusLabel'] }}"></span>
                            <span class="min-w-0 flex-1">
                                <span class="flex items-center gap-2 flex-wrap">
                                    <span class="text-sm font-bold text-slate-900 break-words">{{ $room->name }}</span>
                                    <span class="text-sm break-words {{ $row['ownerName'] ? 'font-semibold text-slate-700' : 'text-slate-500' }}">{{ $row['ownerName'] ?? $row['statusLabel'] }}</span>
                                    @if($row['overdue'])
                                        <span class="badge bg-rose-50 text-rose-700 ring-rose-600/20" title="Nợ quá hạn {{ number_format($row['overdue']['remaining'], 0, ',', '.') }} đ">Nợ {{ $row['overdue']['days'] }} ngày</span>
                                    @endif
                                    @if($row['noDocument'])<span class="badge bg-amber-50 text-amber-700 ring-amber-600/20">Chưa lập HĐ</span>@endif
                                </span>
                                <span class="block text-xs text-slate-500 break-words mt-0.5">{{ implode(' · ', $row['meta']) }}@if($row['brokenCount']) <span class="text-rose-600 font-semibold">· {{ $row['brokenCount'] }} hỏng</span>@endif</span>
                            </span>
                            <span class="text-sm font-bold text-slate-800 whitespace-nowrap tabular-nums">{{ number_format($room->base_rent, 0, ',', '.') }}đ</span>
                        </a>
                    @endforeach
                </div>

                {{-- Desktop: một bảng chung, bấm cả dòng để mở phòng --}}
                <div class="hidden lg:block overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead>
                            <tr class="bg-slate-50/70 text-xs font-semibold uppercase tracking-wide text-slate-500 text-left border-b border-slate-100">
                                <th class="py-3 pl-5 pr-3">Phòng</th>
                                <th class="py-3 px-3">Toà</th>
                                <th class="py-3 px-3">Trạng thái</th>
                                <th class="py-3 px-3">Người thuê</th>
                                <th class="py-3 px-3 whitespace-nowrap">Diện tích</th>
                                <th class="py-3 px-3 text-right whitespace-nowrap">Giá thuê</th>
                                <th class="py-3 pr-4 w-8"><span class="sr-only">Mở</span></th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @foreach($rows as $row)
                                @php
                                    $room = $row['room'];
                                    $initial = $row['ownerName'] ? mb_strtoupper(mb_substr(trim(\Illuminate\Support\Str::afterLast($row['ownerName'], ' ')), 0, 1)) : null;
                                @endphp
                                <tr data-room-status="{{ $room->status }}" data-property-id="{{ $row['property']->id }}" data-search="{{ $row['search'] }}" onclick="window.location = '{{ route('manage.rooms.show', $room) }}'" class="group cursor-pointer hover:bg-indigo-50/40 transition-colors">
                                    <td class="py-3.5 pl-5 pr-3 align-middle">
                                        <div class="flex items-center gap-3 min-w-0">
                                            <span class="w-2 h-2 rounded-full shrink-0 {{ $statusDot[$room->status] ?? 'bg-slate-300' }}" title="{{ $row['statusLabel'] }}"></span>
                                            <div class="min-w-0">
                                                <a href="{{ route('manage.rooms.show', $room) }}" onclick="event.stopPropagation()" class="font-bold text-slate-900 break-words group-hover:text-indigo-700">{{ $room->name }}</a>
                                                @if($room->room_type || $row['furnitureText'])<p class="text-xs text-slate-500 break-words">{{ implode(' · ', array_filter([$room->room_type, $row['furnitureText']])) }}</p>@endif
                                            </div>
                                        </div>
                                    </td>
                                    <td class="py-3.5 px-3 align-middle"><span class="inline-flex items-center rounded-md bg-slate-100 px-2 py-0.5 text-xs font-medium text-slate-600 break-words">{{ $row['property']->name }}</span></td>
                                    <td class="py-3.5 px-3 align-middle">
                                        <div class="flex items-center gap-1.5 flex-wrap">
                                            <span class="badge {{ $statusBadge[$room->status] ?? 'bg-slate-50 text-slate-600 ring-slate-500/20' }}">{{ $row['statusLabel'] }}</span>
                                            @if($row['overdue'])
                                                <span class="badge bg-rose-50 text-rose-700 ring-rose-600/20" title="Nợ quá hạn {{ number_format($row['overdue']['remaining'], 0, ',', '.') }} đ">Nợ {{ $row['overdue']['days'] }} ngày</span>
                                            @endif
                                            @if($row['noDocument'])<span class="badge bg-amber-50 text-amber-700 ring-amber-600/20">Chưa lập HĐ</span>@endif
                                            @if($row['brokenCount'])<span class="badge bg-rose-50 text-rose-700 ring-rose-600/20">{{ $row['brokenCount'] }} hỏng</span>@endif
                                        </div>
                                    </td>
                                    <td class="py-3.5 px-3 align-middle min-w-0">
                                        @if($row['ownerName'])
                                            <div class="flex items-center gap-3 min-w-0">
                                                <span class="w-8 h-8 shrink-0 rounded-full bg-indigo-50 text-indigo-700 text-xs font-bold flex items-center justify-center">{{ $initial }}</span>
                                                <div class="min-w-0">
                                                    <p class="font-semibold text-slate-800 break-words">{{ $row['ownerName'] }}</p>
                                                    <p class="text-xs text-slate-500">{{ $row['residentText'] }}</p>
                                                </div>
                                            </div>
                                        @else
                                            <span class="text-slate-400">Chưa có người thuê</span>
                                        @endif
                                    </td>
                                    <td class="py-3.5 px-3 align-middle whitespace-nowrap text-slate-600">{{ $row['areaText'] ?? 'Chưa có' }}</td>
                                    <td class="py-3.5 px-3 align-middle text-right font-bold text-slate-800 tabular-nums whitespace-nowrap">{{ number_format($room->base_rent, 0, ',', '.') }}đ</td>
                                    <td class="py-3.5 pr-4 align-middle text-slate-300 group-hover:text-indigo-500"><i data-lucide="chevron-right" class="w-4 h-4"></i></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
            <div id="room-filter-empty" class="hidden card p-8 text-center text-sm text-slate-500">Không có phòng nào khớp bộ lọc.</div>
        @endif
    @endif

    <datalist id="room-type-options">
        @foreach(\App\Models\Room::ROOM_TYPE_SUGGESTIONS as $suggestion)<option value="{{ $suggestion }}">@endforeach
    </datalist>

    <form id="property-delete-form" method="POST" class="hidden">@csrf @method('DELETE')</form>

    {{-- Modal thêm / sửa toà --}}
    <div id="property-modal" data-close-fn="closeActiveModal" onclick="if (event.target === this) window.closeOverlay('property-modal')"
         class="hidden fixed inset-0 z-50 bg-slate-900/40 opacity-0 transition-opacity duration-300 flex items-end sm:items-center justify-center sm:p-4">
        <form id="property-form" method="POST" action="{{ route('manage.properties.store') }}" data-panel onsubmit="window.showGlobalLoading()"
              class="bg-white rounded-t-2xl sm:rounded-2xl w-full max-w-lg max-h-[92dvh] overflow-y-auto scale-95 transition-transform duration-300 pb-safe">
            @csrf
            <input type="hidden" name="_method" value="POST" id="property-method">
            @include('partials.modal-header', ['modalId' => 'property-modal', 'icon' => 'building-2', 'title' => 'Thêm toà', 'titleId' => 'property-modal-title'])
            <div class="p-5 sm:p-6 space-y-4">
                <div>
                    <label for="property-name" class="form-label">Tên toà</label>
                    <input type="text" id="property-name" name="name" required maxlength="255" value="{{ old('name') }}" placeholder="VD: Toà A" class="form-input">
                </div>
                <div>
                    <label for="property-address" class="form-label">Địa chỉ</label>
                    <input type="text" id="property-address" name="address" required maxlength="500" value="{{ old('address') }}" placeholder="Số nhà, đường, quận" class="form-input">
                </div>
                <div>
                    <label for="property-note" class="form-label">Ghi chú</label>
                    <textarea id="property-note" name="note" rows="3" maxlength="2000" class="form-input">{{ old('note') }}</textarea>
                </div>
            </div>
            <div class="px-5 sm:px-6 py-4 border-t border-slate-100 grid grid-cols-2 sm:flex sm:justify-end gap-3">
                <button type="button" onclick="window.closeOverlay('property-modal')" class="btn btn-secondary">Đóng</button>
                <button type="submit" class="btn btn-primary"><i data-lucide="save" class="w-4 h-4"></i> Lưu</button>
            </div>
        </form>
    </div>

    {{-- Modal thêm phòng --}}
    <div id="room-create-modal" data-close-fn="closeActiveModal" onclick="if (event.target === this) window.closeOverlay('room-create-modal')"
         class="hidden fixed inset-0 z-50 bg-slate-900/40 opacity-0 transition-opacity duration-300 flex items-end sm:items-center justify-center sm:p-4">
        <form id="room-create-form" method="POST" data-panel onsubmit="window.showGlobalLoading()"
              class="bg-white rounded-t-2xl sm:rounded-2xl w-full max-w-xl max-h-[92dvh] overflow-y-auto scale-95 transition-transform duration-300 pb-safe">
            @csrf
            @include('partials.modal-header', ['modalId' => 'room-create-modal', 'icon' => 'door-closed', 'title' => 'Thêm phòng', 'titleId' => 'room-create-title'])
            <div class="p-5 sm:p-6 space-y-4">
                <div>
                    <label for="new-property" class="form-label">Toà</label>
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
            <div class="px-5 sm:px-6 py-4 border-t border-slate-100 grid grid-cols-2 sm:flex sm:justify-end gap-3">
                <button type="button" onclick="window.closeOverlay('room-create-modal')" class="btn btn-secondary">Đóng</button>
                <button type="submit" class="btn btn-primary"><i data-lucide="plus" class="w-4 h-4"></i> Thêm phòng</button>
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

    const cardOn = ['border-indigo-500', 'bg-indigo-50'];
    const cardOff = ['border-slate-200', 'bg-white', 'hover:border-slate-300'];
    const tileOn = ['bg-indigo-600', 'text-white'];
    const tileOff = ['bg-slate-100', 'text-slate-500'];
    /** Bật / tắt kiểu "đang chọn" cho một thẻ lọc và ô icon bên trong. */
    const setCard = (card, active) => {
        const tile = card.querySelector('[data-card-tile]');
        cardOn.forEach(c => card.classList.toggle(c, active));
        cardOff.forEach(c => card.classList.toggle(c, !active));
        tileOn.forEach(c => tile.classList.toggle(c, active));
        tileOff.forEach(c => tile.classList.toggle(c, !active));
    };
    /** Bỏ dấu và hạ chữ thường để tìm không phân biệt dấu. */
    const normalizeText = (text) => text.normalize('NFD').replace(/[̀-ͯ]/g, '').replace(/đ/gi, 'd').toLowerCase().trim();

    /** Lọc danh sách theo từ khóa, trạng thái và toà. */
    window.filterRooms = function (change) {
        Object.assign(roomFilter, change);
        const keyword = normalizeText(roomFilter.keyword);
        document.querySelectorAll('.room-filter').forEach(card => setCard(card, card.dataset.roomFilter === roomFilter.status));
        const propertySelect = document.getElementById('room-property');
        if (propertySelect) propertySelect.value = roomFilter.property;
        let visible = 0;
        document.querySelectorAll('[data-room-status]').forEach(row => {
            const show = (!roomFilter.property || row.dataset.propertyId === roomFilter.property)
                && (!roomFilter.status || row.dataset.roomStatus === roomFilter.status)
                && (!keyword || row.dataset.search.includes(keyword));
            row.classList.toggle('hidden', !show);
            // Mỗi phòng có 2 bản (mobile, desktop), chỉ đếm một bản
            if (show && row.hasAttribute('data-mobile')) visible++;
        });
        document.getElementById('room-filter-empty')?.classList.toggle('hidden', visible > 0);
    };
    // Link từ trang Tổng quan (#property-ID) mở thẳng toà đó
    const hashProperty = location.hash.match(/^#property-(\d+)$/);
    window.filterRooms({ property: hashProperty && document.querySelector('#room-property option[value="' + hashProperty[1] + '"]') ? hashProperty[1] : '' });

    // Đóng menu quản lý toà khi bấm ra ngoài
    document.addEventListener('click', (event) => {
        document.querySelectorAll('.property-menu[open]').forEach(menu => { if (!menu.contains(event.target)) menu.removeAttribute('open'); });
    });

    /** Không truyền data = thêm mới; truyền data = sửa toà. */
    window.openPropertyModal = function (data = null) {
        const form = document.getElementById('property-form');
        form.action = data ? propertyUrls.update.replace('__ID__', data.id) : propertyUrls.store;
        document.getElementById('property-method').value = data ? 'PUT' : 'POST';
        document.getElementById('property-modal-title').textContent = data ? 'Sửa toà' : 'Thêm toà';
        document.getElementById('property-name').value = data ? data.name : '';
        document.getElementById('property-address').value = data ? data.address : '';
        document.getElementById('property-note').value = data && data.note ? data.note : '';
        window.openOverlay('property-modal');
    };

    window.deleteProperty = function (id, name) {
        document.getElementById('property-delete-form').action = propertyUrls.destroy.replace('__ID__', id);
        window.confirmSubmit('property-delete-form', { title: 'Xóa toà ' + window.escapeHtml(name) + '?', html: '<p class="text-sm text-slate-600 break-words">Chỉ xóa được khi toà chưa có phòng nào.</p>', confirmText: 'Xóa toà', danger: true });
    };

    /** Đổi toà trong form thêm phòng thì đổi luôn địa chỉ gửi form. */
    window.setRoomCreateProperty = function (propertyId) {
        document.getElementById('room-create-form').action = propertyUrls.storeRoom.replace('__ID__', propertyId);
    };

    /** Mặc định chọn sẵn toà đang lọc, không thì toà đầu tiên. */
    window.openRoomCreateModal = function () {
        const select = document.getElementById('new-property');
        if (roomFilter.property) select.value = roomFilter.property;
        window.setRoomCreateProperty(select.value);
        window.openOverlay('room-create-modal');
    };
</script>
@endpush
