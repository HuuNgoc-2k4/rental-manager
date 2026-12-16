@extends('layouts.app')

@section('title', 'Thành viên')

@section('page_actions')
    <button type="button" onclick="window.openTenantDrawer()" class="btn btn-primary w-full sm:w-auto">
        <i data-lucide="plus" class="w-4 h-4"></i> Thêm thành viên
    </button>
@endsection

@php
    $tenantData = $tenants->mapWithKeys(fn ($t) => [$t->id => [
        'id' => $t->id,
        'full_name' => $t->full_name,
        'phone' => $t->phone,
        'email' => $t->email,
        'telegram_chat_id' => $t->telegram_chat_id,
        'date_of_birth' => $t->date_of_birth?->toDateString(),
        'gender' => $t->gender,
        'id_number' => $t->id_number,
        'id_issued_date' => $t->id_issued_date?->toDateString(),
        'id_issued_place' => $t->id_issued_place,
        'permanent_address' => $t->permanent_address,
        'occupation' => $t->occupation,
        'note' => $t->note,
        'has_account' => (bool) $t->user_id,
        'front_url' => $t->id_front_path ? route('tenants.id-image', [$t, 'front']) : null,
        'back_url' => $t->id_back_path ? route('tenants.id-image', [$t, 'back']) : null,
        'status_label' => \App\Enums\Tenant\TenantInfoStatus::tryFrom($t->info_status)?->label(),
        'status_color' => \App\Enums\Tenant\TenantInfoStatus::tryFrom($t->info_status)?->color(),
        'reject_reason' => $t->info_reject_reason
    ]]);
    // Vai trò suy từ chỗ ở hiện tại, không phải users.role: người chưa có tài khoản vẫn có vai trò
    $roleOf = function ($tenant) {
        $link = $tenant->liveLink;

        return match (true) {
            !$link => ['Chưa ở phòng nào', 'bg-slate-50 text-slate-500 ring-slate-500/20'],
            \App\Enums\Contract\MemberApproval::isPending($link->approval_status) => ['Chờ duyệt vào phòng', 'bg-amber-50 text-amber-700 ring-amber-600/20'],
            $link->is_primary => ['Chủ hộ', 'bg-indigo-50 text-indigo-700 ring-indigo-600/20'],
            default => ['Thành viên', 'bg-sky-50 text-sky-700 ring-sky-600/20']
        };
    };
@endphp

@section('content')
    <div class="space-y-4">
        @if($pendingMembers->isNotEmpty() || $declarations->isNotEmpty())
            @include('manage.tenants.partials.approvals')
        @endif

        <form method="GET" action="{{ route('manage.tenants.index') }}" class="flex flex-col sm:flex-row gap-2">
            <div class="relative flex-1">
                <span class="absolute inset-y-0 left-0 pl-3.5 flex items-center text-slate-400 pointer-events-none"><i data-lucide="search" class="w-4 h-4"></i></span>
                <input type="text" name="keyword" value="{{ request('keyword') }}" placeholder="Tìm theo tên, SĐT, CCCD" aria-label="Tìm thành viên" class="form-input pl-10">
            </div>
            <select name="info_status" onchange="this.form.submit()" aria-label="Trạng thái khai báo" class="form-input sm:w-52">
                <option value="">Mọi trạng thái</option>
                @foreach($infoStatuses as $st)
                    <option value="{{ $st->value }}" @selected(request('info_status') === $st->value)>{{ $st->label() }}</option>
                @endforeach
            </select>
            <button type="submit" class="btn btn-dark sm:hidden">Tìm</button>
        </form>

        <div class="card divide-y divide-slate-100 overflow-hidden">
            @forelse($tenants as $tenant)
                @php
                    $st = \App\Enums\Tenant\TenantInfoStatus::tryFrom($tenant->info_status);
                    [$roleLabel, $roleColor] = $roleOf($tenant);
                    $room = $tenant->liveLink?->contract?->room;
                @endphp
                <div>
                <button type="button" onclick="window.openTenantDrawer({{ $tenant->id }})" class="w-full text-left px-4 py-3 min-h-[64px] flex items-center gap-3 hover:bg-slate-50 transition-colors">
                    @include('partials.avatar', ['name' => $tenant->full_name, 'size' => 'w-10 h-10 text-xs'])
                    <span class="min-w-0 flex-1">
                        <span class="block text-sm font-semibold text-slate-900 break-words">{{ $tenant->full_name }}</span>
                        <span class="block text-xs text-slate-500 break-words">
                            {{ $tenant->phone ?? 'Chưa có SĐT' }}@if($room) · Phòng {{ $room->name }}, {{ $room->property?->name }}@endif
                        </span>
                    </span>
                    <span class="hidden sm:flex flex-wrap justify-end gap-1.5 shrink-0">
                        <span class="badge {{ $roleColor }}">{{ $roleLabel }}</span>
                        @if($st)<span class="badge {{ $st->color() }}">{{ $st->label() }}</span>@endif
                        @if($tenant->user_id)<span class="badge bg-emerald-50 text-emerald-700 ring-emerald-600/20">Có tài khoản</span>@endif
                    </span>
                    <i data-lucide="chevron-right" class="w-4 h-4 text-slate-300 shrink-0"></i>
                </button>
                {{-- Mobile: badge xuống dòng riêng để dòng chính không chật --}}
                <div class="sm:hidden px-4 pb-3 -mt-1 flex flex-wrap gap-1.5 pl-[4.25rem]">
                    <span class="badge {{ $roleColor }}">{{ $roleLabel }}</span>
                    @if($st)<span class="badge {{ $st->color() }}">{{ $st->label() }}</span>@endif
                    @if($tenant->user_id)<span class="badge bg-emerald-50 text-emerald-700 ring-emerald-600/20">Có tài khoản</span>@endif
                </div>
                </div>
            @empty
                @include('partials.empty-state', ['icon' => 'contact', 'title' => 'Chưa có thành viên nào', 'text' => null])
            @endforelse
        </div>

        @if($tenants->hasPages())
            <div>{{ $tenants->links() }}</div>
        @endif
    </div>

    <form id="tenant-delete-form" method="POST" class="hidden">@csrf @method('DELETE')</form>

    <div id="tenant-drawer" data-drawer-overlay data-close-fn="closeActiveDrawer" onclick="if (event.target === this) window.closeOverlay('tenant-drawer')"
         class="hidden fixed inset-0 z-[100] bg-slate-900/40 opacity-0 transition-opacity duration-300">
        <div data-panel class="absolute right-0 top-0 h-full w-full lg:w-[52vw] xl:w-[44vw] bg-white shadow-2xl z-[101] translate-x-full transition-transform duration-300 ease-in-out flex flex-col">
            <div class="px-5 sm:px-6 py-3 border-b border-slate-200 flex items-center gap-3 bg-white shrink-0">
                <span id="tenant-drawer-avatar" class="shrink-0"></span>
                <div class="min-w-0 flex-1">
                    <p id="tenant-drawer-sub" class="text-xs text-slate-500"></p>
                    <h3 id="tenant-drawer-title" class="text-base font-bold text-slate-900 break-words min-w-0"></h3>
                </div>
                <button type="button" onclick="window.closeOverlay('tenant-drawer')" aria-label="Đóng" class="btn-icon -mr-2 text-slate-400 hover:text-slate-600 hover:bg-slate-100">
                    <i data-lucide="x" class="w-5 h-5"></i>
                </button>
            </div>

            <form id="tenant-form" method="POST" enctype="multipart/form-data" onsubmit="window.showGlobalLoading()" class="flex-1 overflow-y-auto p-4 sm:p-6 space-y-6">
                @csrf
                <input type="hidden" name="_method" id="tenant-method" value="POST">

                <div id="tenant-reject" class="hidden rounded-lg bg-rose-50 border border-rose-100 text-rose-700 text-sm p-3 break-words"></div>

                <div class="space-y-4">
                    <p class="text-sm font-bold text-slate-900">Thông tin cơ bản</p>
                    <div>
                        <label for="t-full_name" class="form-label">Họ và tên</label>
                        <input type="text" id="t-full_name" name="full_name" required maxlength="255" class="form-input">
                    </div>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div><label for="t-phone" class="form-label">Số điện thoại</label><input type="text" id="t-phone" name="phone" inputmode="numeric" class="form-input"></div>
                        <div><label for="t-email" class="form-label">Email</label><input type="email" id="t-email" name="email" class="form-input"></div>
                        <div class="sm:col-span-2">
                            <label for="t-telegram_chat_id" class="form-label">Chat ID Telegram (nhận nhắc nợ)</label>
                            <input type="text" id="t-telegram_chat_id" name="telegram_chat_id" inputmode="numeric" maxlength="21" class="form-input" placeholder="VD: 123456789">
                            <p class="text-xs text-slate-500 mt-1 break-words">Để trống thì chỉ nhắc qua email.</p>
                        </div>
                        <div><label for="t-date_of_birth" class="form-label">Ngày sinh</label><input type="date" id="t-date_of_birth" name="date_of_birth" class="form-input"></div>
                        <div>
                            <label for="t-gender" class="form-label">Giới tính</label>
                            <select id="t-gender" name="gender" class="form-input">
                                <option value="">Chưa chọn</option>
                                @foreach($genders as $g)<option value="{{ $g->value }}">{{ $g->label() }}</option>@endforeach
                            </select>
                        </div>
                    </div>
                    <div><label for="t-occupation" class="form-label">Nghề nghiệp</label><input type="text" id="t-occupation" name="occupation" class="form-input"></div>
                </div>

                <div class="space-y-4">
                    <p class="text-sm font-bold text-slate-900">Giấy tờ tùy thân</p>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div><label for="t-id_number" class="form-label">Số CCCD / CMND</label><input type="text" id="t-id_number" name="id_number" inputmode="numeric" class="form-input"></div>
                        <div><label for="t-id_issued_date" class="form-label">Ngày cấp</label><input type="date" id="t-id_issued_date" name="id_issued_date" class="form-input"></div>
                    </div>
                    <div><label for="t-id_issued_place" class="form-label">Nơi cấp</label><input type="text" id="t-id_issued_place" name="id_issued_place" class="form-input"></div>
                    <div><label for="t-permanent_address" class="form-label">Địa chỉ thường trú</label><input type="text" id="t-permanent_address" name="permanent_address" class="form-input"></div>

                    <div class="grid grid-cols-2 gap-3">
                        @foreach(['front' => 'CCCD mặt trước', 'back' => 'CCCD mặt sau'] as $side => $label)
                            {{-- Ảnh riêng tư: src chỉ gán khi mở drawer, không tải sẵn cho mọi dòng --}}
                            <div id="t-{{ $side }}-field">
                                @include('partials.image-input', ['inputId' => 't-id_'.$side, 'name' => 'id_'.$side, 'label' => $label, 'url' => null])
                            </div>
                        @endforeach
                    </div>
                </div>

                <div class="space-y-3">
                    <p class="text-sm font-bold text-slate-900">Ghi chú nội bộ</p>
                    <textarea id="t-note" name="note" rows="2" maxlength="2000" placeholder="Khách không thấy ghi chú này" class="form-input"></textarea>
                </div>

            </form>

            <div class="px-4 sm:px-6 py-3 border-t border-slate-200 bg-white shrink-0 flex gap-2 pb-safe">
                <button type="button" id="tenant-delete-btn" onclick="window.deleteTenant()" class="hidden btn-icon btn-danger-soft" aria-label="Xóa hồ sơ" title="Xóa hồ sơ">
                    <i data-lucide="trash-2" class="w-4 h-4"></i>
                </button>
                <button type="button" onclick="window.closeOverlay('tenant-drawer')" class="btn btn-secondary flex-1 sm:flex-none">Đóng</button>
                <button type="submit" form="tenant-form" class="btn btn-primary flex-1 sm:ml-auto">Lưu hồ sơ</button>
            </div>
        </div>
    </div>
@endsection

@push('scripts')
<script>
    const tenants = @json($tenantData);
    const tenantUrls = {
        store: @js(route('manage.tenants.store')),
        update: @js(route('manage.tenants.update', ['tenant' => '__ID__'])),
        destroy: @js(route('manage.tenants.destroy', ['tenant' => '__ID__']))
    };
    const tenantFields = ['full_name', 'phone', 'email', 'telegram_chat_id', 'date_of_birth', 'gender', 'id_number', 'id_issued_date', 'id_issued_place', 'permanent_address', 'occupation', 'note'];
    let currentTenantId = null;

    /** Không truyền id = thêm khách mới. */
    window.openTenantDrawer = function (id = null) {
        const t = id ? tenants[id] : null;
        currentTenantId = id;

        document.getElementById('tenant-drawer-avatar').innerHTML = window.avatarHtml(t ? t.full_name : '+', 'w-11 h-11 text-sm');
        document.getElementById('tenant-drawer-title').textContent = t ? t.full_name : 'Thêm thành viên';
        document.getElementById('tenant-drawer-sub').textContent = t ? (t.status_label + (t.has_account ? ', đã có tài khoản' : '')) : 'Hồ sơ mới';
        document.getElementById('tenant-form').action = t ? tenantUrls.update.replace('__ID__', id) : tenantUrls.store;
        document.getElementById('tenant-method').value = t ? 'PUT' : 'POST';
        tenantFields.forEach(f => { document.getElementById('t-' + f).value = t ? (t[f] ?? '') : ''; });

        ['front', 'back'].forEach(side => {
            document.getElementById('t-id_' + side).value = '';
            window.setImageField(document.getElementById('t-' + side + '-field'), t ? t[side + '_url'] : null);
        });

        const reject = document.getElementById('tenant-reject');
        reject.classList.toggle('hidden', !(t && t.reject_reason));
        reject.textContent = t && t.reject_reason ? 'Lý do trả lại: ' + t.reject_reason : '';
        document.getElementById('tenant-delete-btn').classList.toggle('hidden', !t);

        window.openOverlay('tenant-drawer');
    };

    window.deleteTenant = function () {
        document.getElementById('tenant-delete-form').action = tenantUrls.destroy.replace('__ID__', currentTenantId);
        window.confirmSubmit('tenant-delete-form', { title: 'Xóa hồ sơ thành viên?', html: '<p class="text-sm text-slate-600 break-words">Chỉ xóa được hồ sơ chưa từng có trong hợp đồng nào.</p>', confirmText: 'Xóa hồ sơ', danger: true });
    };
</script>
@endpush
