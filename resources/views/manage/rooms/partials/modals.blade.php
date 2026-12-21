{{-- Các modal thao tác trên trang Chi tiết phòng (tách riêng khỏi rooms/show để dễ bảo trì). --}}

{{-- Modal sửa phòng --}}
<x-ui.modal id="room-edit-modal" :title="'Sửa phòng '.$room->name" :formAction="route('manage.rooms.update', $room)" formMethod="PUT">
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
            <input type="text" id="room-type" name="room_type" maxlength="50" list="room-type-options" value="{{ old('room_type', $room->room_type) }}" placeholder="VD: Phòng đơn, Studio" class="form-input">
        </div>
    </div>
    <div>
        <label for="room-rent" class="form-label">Giá thuê mặc định (đ/tháng)</label>
        <input type="number" id="room-rent" name="base_rent" required min="0" value="{{ old('base_rent', $room->base_rent) }}" class="form-input">
    </div>
    @include('manage.rooms.partials.meter-fields', ['prefix' => 'room', 'meters' => $room->currentMeters->keyBy('type')])
    <div>
        <label for="room-note" class="form-label">Ghi chú nội bộ</label>
        <textarea id="room-note" name="note" rows="2" maxlength="2000" placeholder="Chỉ chủ nhà thấy" class="form-input">{{ old('note', $room->note) }}</textarea>
    </div>
    <x-slot:footer>
        <button type="button" onclick="window.closeOverlay('room-edit-modal')" class="btn btn-secondary">Đóng</button>
        <button type="submit" class="btn btn-primary">Lưu</button>
    </x-slot:footer>
</x-ui.modal>

<datalist id="room-type-options">
    @foreach(\App\Models\Room::ROOM_TYPE_SUGGESTIONS as $suggestion)<option value="{{ $suggestion }}">@endforeach
</datalist>
<datalist id="furniture-name-options">
    @foreach(\App\Models\Room::FURNITURE_SUGGESTIONS as $suggestion)<option value="{{ $suggestion }}">@endforeach
</datalist>

{{-- Modal sửa nội thất --}}
@php $furnitureRows = old('furniture', $room->furniture ?? []); @endphp
<x-ui.modal id="furniture-modal" :title="'Nội thất phòng '.$room->name" size="max-w-3xl" :formAction="route('manage.rooms.furniture', $room)" formMethod="PUT">
    <div id="furniture-rows" class="space-y-2.5">
        @foreach($furnitureRows as $index => $item)
            @include('manage.rooms.partials.furniture-row', ['index' => $index, 'item' => $item])
        @endforeach
    </div>
    <p id="furniture-empty" class="{{ empty($furnitureRows) ? '' : 'hidden' }} text-sm text-slate-400 text-center py-4">Chưa có món nào.</p>
    <button type="button" onclick="window.addFurnitureRow()" class="btn btn-outline w-full"><i data-lucide="plus" class="w-4 h-4"></i> Thêm món</button>
    <x-slot:footer>
        <button type="button" onclick="window.closeOverlay('furniture-modal')" class="btn btn-secondary">Đóng</button>
        <button type="submit" class="btn btn-primary">Lưu nội thất</button>
    </x-slot:footer>
</x-ui.modal>
<template id="furniture-row-template">@include('manage.rooms.partials.furniture-row', ['index' => '__INDEX__', 'item' => []])</template>

@if(!$contract && $isVacant)
    <x-ui.modal id="rent-modal" :title="'Cho thuê phòng '.$room->name" :formAction="route('manage.rooms.rent', $room)">
        <div>
            <label for="rent-tenant" class="form-label">Chủ hộ</label>
            <select id="rent-tenant" name="tenant_id" onchange="document.getElementById('rent-new-tenant').classList.toggle('hidden', !!this.value)" class="form-input">
                <option value="">Tạo người mới</option>
                @foreach($availableTenants as $t)
                    <option value="{{ $t->id }}">{{ $t->full_name }}{{ $t->phone ? ' · '.$t->phone : '' }}</option>
                @endforeach
            </select>
        </div>
        <div id="rent-new-tenant" class="grid grid-cols-1 sm:grid-cols-2 gap-3 rounded-xl bg-slate-50 border border-slate-100 p-3.5">
            <div>
                <label for="rent-name" class="form-label">Họ và tên</label>
                <input type="text" id="rent-name" name="full_name" maxlength="255" class="form-input bg-white">
            </div>
            <div>
                <label for="rent-phone" class="form-label">Số điện thoại</label>
                <input type="text" id="rent-phone" name="phone" inputmode="numeric" class="form-input bg-white">
            </div>
        </div>
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
            <div>
                <label for="rent-start" class="form-label">Ngày vào ở</label>
                <input type="date" id="rent-start" name="start_date" required value="{{ now()->toDateString() }}" class="form-input">
            </div>
            <div>
                <label for="rent-end" class="form-label">Hết hạn dự kiến</label>
                <input type="date" id="rent-end" name="end_date" class="form-input">
            </div>
        </div>
        <label class="flex items-start gap-2.5 rounded-xl border border-slate-200 p-3 text-sm text-slate-600 cursor-pointer">
            <input type="checkbox" name="issue_account" value="1" checked class="form-check mt-0.5">
            <span class="break-words min-w-0">
                <span class="block font-medium text-slate-900">Cấp tài khoản chủ hộ</span>
                <span class="text-xs text-slate-500">Cần số điện thoại, mật khẩu tạm hiện một lần.</span>
            </span>
        </label>
        <x-slot:footer>
            <button type="button" onclick="window.closeOverlay('rent-modal')" class="btn btn-secondary">Đóng</button>
            <button type="submit" class="btn btn-primary">Cho thuê</button>
        </x-slot:footer>
    </x-ui.modal>
@endif

@if($contract)
    <x-ui.modal id="member-modal" title="Thêm người ở cùng" :formAction="route('manage.contracts.members.store', $contract)">
        <div>
            <label for="member-tenant" class="form-label">Chọn người có sẵn</label>
            <select id="member-tenant" name="tenant_id" onchange="document.getElementById('member-new-tenant').classList.toggle('hidden', !!this.value)" class="form-input">
                <option value="">Tạo người mới</option>
                @foreach($availableTenants as $t)
                    <option value="{{ $t->id }}">{{ $t->full_name }}{{ $t->phone ? ' · '.$t->phone : '' }}</option>
                @endforeach
            </select>
        </div>
        <div id="member-new-tenant" class="grid grid-cols-1 sm:grid-cols-2 gap-3 rounded-xl bg-slate-50 border border-slate-100 p-3.5">
            <div>
                <label for="member-name" class="form-label">Họ và tên</label>
                <input type="text" id="member-name" name="full_name" maxlength="255" class="form-input bg-white">
            </div>
            <div>
                <label for="member-phone" class="form-label">Số điện thoại</label>
                <input type="text" id="member-phone" name="phone" inputmode="numeric" class="form-input bg-white">
            </div>
        </div>
        <x-slot:footer>
            <button type="button" onclick="window.closeOverlay('member-modal')" class="btn btn-secondary">Đóng</button>
            <button type="submit" class="btn btn-primary">Thêm</button>
        </x-slot:footer>
    </x-ui.modal>

    @if($contract->end_date)
        <x-ui.modal id="extend-modal" title="Gia hạn hợp đồng" size="max-w-md" :formAction="route('manage.contracts.extend', $contract)">
            <p class="text-sm text-slate-600">Hết hạn hiện tại: <b class="text-slate-900 tabular-nums">{{ $contract->end_date->format('d/m/Y') }}</b></p>
            <div>
                <label for="extend-end-date" class="form-label">Ngày hết hạn mới</label>
                <input type="date" id="extend-end-date" name="end_date" required min="{{ $contract->end_date->copy()->addDay()->toDateString() }}" class="form-input">
            </div>
            <x-slot:footer>
                <button type="button" onclick="window.closeOverlay('extend-modal')" class="btn btn-secondary">Đóng</button>
                <button type="submit" class="btn btn-primary">Gia hạn</button>
            </x-slot:footer>
        </x-ui.modal>
    @endif

    <x-ui.modal id="transfer-modal" title="Đổi phòng" size="max-w-md" :formAction="route('manage.contracts.transfer', $contract)">
        <p class="text-xs text-slate-500 break-words">Hợp đồng phòng {{ $room->name }} sẽ kết thúc vào ngày chuyển, cọc và nợ phòng cũ xử lý ở bước tất toán.</p>
        @if($transferTargets->isEmpty())
            <p class="text-sm font-medium text-amber-800 rounded-xl bg-amber-50 border border-amber-200 p-3">Không có phòng trống để chuyển.</p>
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
        <x-slot:footer>
            <button type="button" onclick="window.closeOverlay('transfer-modal')" class="btn btn-secondary">Đóng</button>
            @if($transferTargets->isNotEmpty())
                <button type="submit" class="btn btn-primary">Đổi phòng</button>
            @endif
        </x-slot:footer>
    </x-ui.modal>
@endif

{{-- Modal thay đồng hồ --}}
<x-ui.modal id="meter-modal" title="Thay đồng hồ" titleId="meter-modal-title" size="max-w-md" :formAction="route('manage.rooms.meters.replace', $room)">
    <input type="hidden" name="type" id="meter-type">
    <div class="grid grid-cols-2 gap-3">
        <div class="col-span-2">
            <label for="meter-final" class="form-label">Chỉ số cuối đồng hồ cũ</label>
            <input type="number" step="any" id="meter-final" name="final_reading" required min="0" class="form-input">
        </div>
        <div>
            <label for="meter-int" class="form-label">Số nguyên (đồng hồ mới)</label>
            <input type="number" id="meter-int" name="integer_digits" required min="1" max="10" class="form-input">
        </div>
        <div>
            <label for="meter-dec" class="form-label">Số lẻ</label>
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
    <x-slot:footer>
        <button type="button" onclick="window.closeOverlay('meter-modal')" class="btn btn-secondary">Đóng</button>
        <button type="submit" class="btn btn-primary">Thay đồng hồ</button>
    </x-slot:footer>
</x-ui.modal>
