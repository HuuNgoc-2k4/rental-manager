@extends('layouts.app')

@section('title', 'Phòng trọ')

@php
    // Chấm màu theo trạng thái phòng
    $statusDot = ['vacant' => 'bg-emerald-400', 'occupied' => 'bg-indigo-500', 'maintenance' => 'bg-amber-400'];
    $allRooms = $roomsByProperty->flatten();
    $statusCounts = $allRooms->countBy('status');
    $chipBase = 'inline-flex items-center gap-1.5 min-h-[40px] px-3.5 rounded-full text-sm font-semibold whitespace-nowrap transition-colors';
@endphp

@section('page_actions')
    <button type="button" onclick="window.openPropertyModal()" class="btn btn-primary w-full sm:w-auto">
        <i data-lucide="plus" class="w-4 h-4"></i> Thêm khu
    </button>
@endsection

@section('content')
    @if($properties->isEmpty())
        <div class="card">
            @include('partials.empty-state', ['icon' => 'building-2', 'title' => 'Chưa có khu trọ nào', 'text' => 'Thêm khu trước, rồi thêm phòng vào khu.'])
            <div class="px-5 pb-8 text-center"><button type="button" onclick="window.openPropertyModal()" class="btn btn-primary"><i data-lucide="plus" class="w-4 h-4"></i> Thêm khu đầu tiên</button></div>
        </div>
    @else
        {{-- Lọc: trạng thái và khu, cuộn ngang trên mobile --}}
        <div class="-mx-4 sm:mx-0 px-4 sm:px-0 overflow-x-auto mb-4">
            <div class="flex items-center gap-2 w-max">
                <button type="button" data-room-filter="" onclick="window.filterRooms({ status: '' })" class="room-filter {{ $chipBase }}">Tất cả <span class="tabular-nums opacity-70">{{ $allRooms->count() }}</span></button>
                @foreach($statuses as $st)
                    <button type="button" data-room-filter="{{ $st->value }}" onclick="window.filterRooms({ status: '{{ $st->value }}' })" class="room-filter {{ $chipBase }}">
                        <span class="w-2 h-2 rounded-full {{ $statusDot[$st->value] ?? 'bg-slate-300' }}"></span>{{ $st->label() }} <span class="tabular-nums opacity-70">{{ $statusCounts[$st->value] ?? 0 }}</span>
                    </button>
                @endforeach
                @if($properties->count() > 1)
                    <span class="w-px h-6 bg-slate-200 mx-1"></span>
                    <button type="button" data-property-filter="" onclick="window.filterRooms({ property: '' })" class="property-filter {{ $chipBase }}">Mọi khu</button>
                    @foreach($properties as $property)
                        <button type="button" data-property-filter="{{ $property->id }}" onclick="window.filterRooms({ property: '{{ $property->id }}' })" class="property-filter {{ $chipBase }}">{{ $property->name }}</button>
                    @endforeach
                @endif
            </div>
        </div>

        @foreach($properties as $property)
            @php
                $propertyRooms = $roomsByProperty->get($property->id, collect());
                $editData = ['id' => $property->id, 'name' => $property->name, 'address' => $property->address, 'note' => $property->note];
            @endphp
            <section id="property-{{ $property->id }}" class="card overflow-hidden mb-4 scroll-mt-4" data-property="{{ $property->id }}">
                <div class="p-4 flex items-center gap-3 border-b border-slate-100">
                    <div class="min-w-0 flex-1">
                        <p class="font-bold text-slate-900 break-words">{{ $property->name }} <span class="text-sm font-semibold text-slate-500 whitespace-nowrap">{{ $property->occupied_rooms_count }}/{{ $property->rooms_count }} đang thuê</span></p>
                        <p class="text-xs text-slate-500 break-words">{{ $property->address }}</p>
                    </div>
                    <div class="flex gap-1 shrink-0">
                        <button type="button" onclick="window.openRoomCreateModal({{ $property->id }}, @js($property->name))" class="btn btn-soft px-3"><i data-lucide="plus" class="w-4 h-4"></i><span class="hidden sm:inline">Thêm phòng</span><span class="sm:hidden sr-only">Thêm phòng</span></button>
                        <button type="button" aria-label="Sửa khu" onclick="window.openPropertyModal(@js($editData))" class="btn-icon text-slate-400 hover:text-indigo-600 hover:bg-slate-50"><i data-lucide="pencil" class="w-4 h-4"></i></button>
                        <button type="button" aria-label="Xóa khu" onclick="window.deleteProperty({{ $property->id }}, @js($property->name))" class="btn-icon text-slate-400 hover:text-rose-600 hover:bg-rose-50"><i data-lucide="trash-2" class="w-4 h-4"></i></button>
                    </div>
                </div>

                @if($propertyRooms->isNotEmpty())
                    <div class="divide-y divide-slate-100">
                        @foreach($propertyRooms as $room)
                            @php
                                $statusLabel = \App\Enums\Property\RoomStatus::tryFrom($room->status)?->label();
                                $contract = $room->activeContract;
                                $residents = $contract?->residents ?? collect();
                                $ownerName = $residents->firstWhere('is_primary', true)?->tenant?->full_name;
                                $documentStatus = $contract?->document ? \App\Enums\Contract\ContractDocumentStatus::tryFrom($contract->document->status) : null;
                                $furniture = collect($room->furniture ?? []);
                                $brokenCount = $furniture->where('condition', 'broken')->count();
                                $areaText = $room->area ? str_replace('.', ',', (string) (float) $room->area).' m²' : null;
                                // Dòng phụ: chỉ những mục có dữ liệu
                                $meta = array_filter([
                                    $room->room_type,
                                    $areaText,
                                    $contract ? $residents->count().' người' : null,
                                    $furniture->isNotEmpty() ? $furniture->count().' món' : null
                                ]);
                            @endphp
                            <a href="{{ route('manage.rooms.show', $room) }}" data-room-status="{{ $room->status }}"
                               class="flex items-center gap-3 px-4 py-3 min-h-[56px] hover:bg-slate-50 transition-colors">
                                <span class="w-2 h-2 rounded-full shrink-0 {{ $statusDot[$room->status] ?? 'bg-slate-300' }}" title="{{ $statusLabel }}"></span>
                                <span class="min-w-0 flex-1">
                                    <span class="flex items-center gap-2 flex-wrap">
                                        <span class="text-sm font-bold text-slate-900 break-words">{{ $room->name }}</span>
                                        <span class="text-sm break-words {{ $ownerName ? 'font-semibold text-slate-700' : 'text-slate-500' }}">{{ $ownerName ?? $statusLabel }}</span>
                                        @if($overdue = $overdueRooms[$room->id] ?? null)
                                            <span class="badge bg-rose-50 text-rose-700 ring-rose-600/20" title="Nợ quá hạn {{ number_format($overdue['remaining'], 0, ',', '.') }} đ">Nợ {{ $overdue['days'] }} ngày</span>
                                        @endif
                                        @if($contract && !$documentStatus)<span class="badge bg-amber-50 text-amber-700 ring-amber-600/20">Chưa lập HĐ</span>@endif
                                    </span>
                                    @if($meta || $brokenCount)
                                        <span class="block text-xs text-slate-500 break-words mt-0.5">{{ implode(' · ', $meta) }}@if($brokenCount) <span class="text-rose-600 font-semibold">{{ $meta ? '· ' : '' }}{{ $brokenCount }} hỏng</span>@endif</span>
                                    @endif
                                </span>
                                <span class="text-sm font-bold text-slate-800 whitespace-nowrap tabular-nums">{{ number_format($room->base_rent, 0, ',', '.') }}đ</span>
                            </a>
                        @endforeach
                    </div>
                @else
                    <p class="p-6 text-center text-sm text-slate-500">Khu chưa có phòng.</p>
                @endif
            </section>
        @endforeach

        <div id="room-filter-empty" class="hidden card p-8 text-center text-sm text-slate-500">Không có phòng nào khớp bộ lọc.</div>
    @endif

    <datalist id="room-type-options">
        @foreach(\App\Models\Room::ROOM_TYPE_SUGGESTIONS as $suggestion)<option value="{{ $suggestion }}">@endforeach
    </datalist>

    <form id="property-delete-form" method="POST" class="hidden">@csrf @method('DELETE')</form>

    {{-- Modal thêm / sửa khu --}}
    <div id="property-modal" data-close-fn="closeActiveModal" onclick="if (event.target === this) window.closeOverlay('property-modal')"
         class="hidden fixed inset-0 z-50 bg-slate-900/40 opacity-0 transition-opacity duration-300 flex items-end sm:items-center justify-center sm:p-4">
        <form id="property-form" method="POST" action="{{ route('manage.properties.store') }}" data-panel onsubmit="window.showGlobalLoading()"
              class="bg-white rounded-t-2xl sm:rounded-2xl w-full max-w-lg max-h-[92dvh] overflow-y-auto scale-95 transition-transform duration-300 pb-safe">
            @csrf
            <input type="hidden" name="_method" value="POST" id="property-method">
            @include('partials.modal-header', ['modalId' => 'property-modal', 'icon' => 'building-2', 'title' => 'Thêm khu', 'titleId' => 'property-modal-title'])
            <div class="p-5 sm:p-6 space-y-4">
                <div>
                    <label for="property-name" class="form-label">Tên khu</label>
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
    const roomFilter = { status: '', property: '' };

    const chipOn = ['bg-slate-900', 'text-white'];
    const chipOff = ['bg-white', 'border', 'border-slate-300', 'text-slate-600', 'hover:bg-slate-50'];
    const setChip = (btn, active) => {
        chipOn.forEach(c => btn.classList.toggle(c, active));
        chipOff.forEach(c => btn.classList.toggle(c, !active));
    };

    /** Lọc theo trạng thái và/hoặc khu, ẩn khu không còn phòng nào khớp. */
    window.filterRooms = function (change) {
        Object.assign(roomFilter, change);
        document.querySelectorAll('.room-filter').forEach(btn => setChip(btn, btn.dataset.roomFilter === roomFilter.status));
        document.querySelectorAll('.property-filter').forEach(btn => setChip(btn, btn.dataset.propertyFilter === roomFilter.property));
        let visibleTotal = 0;
        document.querySelectorAll('[data-property]').forEach(section => {
            const propertyMatch = !roomFilter.property || section.dataset.property === roomFilter.property;
            let visibleInProperty = 0;
            section.querySelectorAll('[data-room-status]').forEach(row => {
                const show = propertyMatch && (!roomFilter.status || row.dataset.roomStatus === roomFilter.status);
                row.classList.toggle('hidden', !show);
                if (show) visibleInProperty++;
            });
            // Chưa lọc trạng thái thì vẫn hiện khu trống để còn bấm Thêm phòng
            section.classList.toggle('hidden', !propertyMatch || (roomFilter.status !== '' && visibleInProperty === 0));
            visibleTotal += visibleInProperty;
        });
        document.getElementById('room-filter-empty')?.classList.toggle('hidden', visibleTotal > 0 || roomFilter.status === '');
    };
    window.filterRooms({});

    /** Không truyền data = thêm mới; truyền data = sửa khu. */
    window.openPropertyModal = function (data = null) {
        const form = document.getElementById('property-form');
        form.action = data ? propertyUrls.update.replace('__ID__', data.id) : propertyUrls.store;
        document.getElementById('property-method').value = data ? 'PUT' : 'POST';
        document.getElementById('property-modal-title').textContent = data ? 'Sửa khu' : 'Thêm khu';
        document.getElementById('property-name').value = data ? data.name : '';
        document.getElementById('property-address').value = data ? data.address : '';
        document.getElementById('property-note').value = data && data.note ? data.note : '';
        window.openOverlay('property-modal');
    };

    window.deleteProperty = function (id, name) {
        document.getElementById('property-delete-form').action = propertyUrls.destroy.replace('__ID__', id);
        window.confirmSubmit('property-delete-form', { title: 'Xóa khu ' + window.escapeHtml(name) + '?', html: '<p class="text-sm text-slate-600 break-words">Chỉ xóa được khi khu chưa có phòng nào.</p>', confirmText: 'Xóa khu', danger: true });
    };

    window.openRoomCreateModal = function (propertyId, propertyName) {
        document.getElementById('room-create-form').action = propertyUrls.storeRoom.replace('__ID__', propertyId);
        document.getElementById('room-create-title').textContent = 'Thêm phòng · ' + propertyName;
        window.openOverlay('room-create-modal');
    };
</script>
@endpush
