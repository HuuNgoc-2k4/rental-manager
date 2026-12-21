@extends('layouts.app')

@section('title', 'Cư dân & Duyệt')

@section('page_actions')
    <button type="button" onclick="window.openTenantDrawer()" class="btn btn-primary w-full sm:w-auto">
        <i data-lucide="plus" class="w-4 h-4"></i> Thêm cư dân
    </button>
@endsection

@php
    $pendingTotal = $pendingMembers->count() + $declarations->count();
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
    $roleOf = function ($tenant) {
        $link = $tenant->liveLink;

        return match (true) {
            !$link => ['Chưa ở phòng nào', 'bg-slate-50 text-slate-500 ring-slate-500/15'],
            \App\Enums\Contract\MemberApproval::isPending($link->approval_status) => ['Chờ duyệt vào phòng', 'bg-amber-50 text-amber-800 ring-amber-600/20'],
            $link->is_primary => ['Chủ hộ', 'bg-teal-50 text-teal-800 ring-teal-600/20'],
            default => ['Thành viên', 'bg-blue-50 text-blue-700 ring-blue-600/20']
        };
    };
    $hasFilter = request()->filled('keyword') || request()->filled('info_status');
@endphp

@section('content')
    <div class="space-y-4">
        @if($pendingTotal > 0)
            <nav class="border-b border-slate-200/90 -mx-3.5 px-3.5 sm:mx-0 sm:px-0 overflow-x-auto" aria-label="Phân mục cư dân">
                <div class="flex" role="tablist">
                    <button type="button" data-tenant-tab="all" onclick="window.switchTenantTab('all')" class="tab tab-active">
                        Tất cả &amp; Duyệt
                        <span class="min-w-[20px] h-5 px-1.5 rounded-full bg-rose-500 text-white text-[11px] font-bold inline-flex items-center justify-center tabular-nums">{{ $pendingTotal }}</span>
                    </button>
                    <button type="button" data-tenant-tab="approvals" onclick="window.switchTenantTab('approvals')" class="tab tab-idle">
                        Chỉ mục chờ duyệt ({{ $pendingTotal }})
                    </button>
                    <button type="button" data-tenant-tab="directory" onclick="window.switchTenantTab('directory')" class="tab tab-idle">
                        Chỉ danh bạ ({{ $tenants->total() }})
                    </button>
                </div>
            </nav>

            <div data-tenant-section="approvals">
                @include('manage.tenants.partials.approvals')
            </div>
        @endif

        <div data-tenant-section="directory" class="space-y-4">
            <form method="GET" action="{{ route('manage.tenants.index') }}" class="flex flex-col sm:flex-row gap-2">
                <div class="flex gap-2 flex-1 min-w-0">
                    <div class="relative flex-1 min-w-0">
                        <span class="absolute inset-y-0 left-0 pl-3 flex items-center text-slate-400 pointer-events-none"><i data-lucide="search" class="w-4 h-4"></i></span>
                        <input type="search" name="keyword" value="{{ request('keyword') }}" placeholder="Tìm tên, SĐT, CCCD" aria-label="Tìm thành viên" class="form-input pl-9">
                    </div>
                    <button type="submit" class="btn btn-outline shrink-0">Tìm</button>
                </div>
                <div class="flex gap-2 shrink-0">
                    <select name="info_status" onchange="this.form.submit()" aria-label="Trạng thái khai báo" class="form-input flex-1 sm:w-48">
                        <option value="">Tất cả trạng thái</option>
                        @foreach($infoStatuses as $st)
                            <option value="{{ $st->value }}" @selected(request('info_status') === $st->value)>{{ $st->label() }}</option>
                        @endforeach
                    </select>
                    @if($hasFilter)
                        <a href="{{ route('manage.tenants.index') }}" class="btn btn-secondary shrink-0">Xóa lọc</a>
                    @endif
                </div>
            </form>

            <div class="card overflow-hidden">
                @if($tenants->isEmpty())
                    <x-ui.empty-state icon="users" title="Chưa có cư dân nào" text="Bấm Thêm cư dân hoặc cho thuê phòng để tạo hồ sơ mới." />
                @else
                    {{-- Mobile --}}
                    <div class="divide-y divide-slate-100 lg:hidden">
                        @foreach($tenants as $tenant)
                            @php
                                $st = \App\Enums\Tenant\TenantInfoStatus::tryFrom($tenant->info_status);
                                [$roleLabel, $roleColor] = $roleOf($tenant);
                                $room = $tenant->liveLink?->contract?->room;
                            @endphp
                            <div class="px-4 py-3.5 hover:bg-slate-50 transition-colors">
                                <button type="button" onclick="window.openTenantDrawer({{ $tenant->id }})" class="w-full text-left flex items-center gap-3 min-h-[48px]">
                                    @include('partials.avatar', ['name' => $tenant->full_name, 'size' => 'w-9 h-9 text-xs'])
                                    <span class="min-w-0 flex-1">
                                        <span class="block text-sm font-semibold text-slate-900 break-words">{{ $tenant->full_name }}</span>
                                        <span class="block text-xs text-slate-500 break-words mt-0.5">
                                            {{ $tenant->phone ?? 'Chưa có SĐT' }}@if($room) · Phòng {{ $room->name }}, {{ $room->property?->name }}@endif{{ $tenant->user_id ? ' · Có TK' : '' }}
                                        </span>
                                    </span>
                                    <i data-lucide="chevron-right" class="w-4 h-4 text-slate-300 shrink-0"></i>
                                </button>
                                <div class="mt-2 pl-12 flex flex-wrap gap-1.5">
                                    <span class="badge {{ $roleColor }}">{{ $roleLabel }}</span>
                                    @if($st && $st !== \App\Enums\Tenant\TenantInfoStatus::Verified)<span class="badge {{ $st->color() }}">{{ $st->label() }}</span>@endif
                                </div>
                            </div>
                        @endforeach
                    </div>

                    {{-- Desktop --}}
                    <div class="hidden lg:block overflow-x-auto">
                        <table class="data-table">
                            <thead>
                                <tr>
                                    <th class="data-th">Cư dân</th>
                                    <th class="data-th">Liên hệ</th>
                                    <th class="data-th">Phòng</th>
                                    <th class="data-th">Vai trò</th>
                                    <th class="data-th">Khai báo</th>
                                    <th class="data-th">Tài khoản</th>
                                    <th class="data-th w-8"><span class="sr-only">Mở</span></th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                @foreach($tenants as $tenant)
                                    @php
                                        $st = \App\Enums\Tenant\TenantInfoStatus::tryFrom($tenant->info_status);
                                        [$roleLabel, $roleColor] = $roleOf($tenant);
                                        $room = $tenant->liveLink?->contract?->room;
                                    @endphp
                                    <tr onclick="window.openTenantDrawer({{ $tenant->id }})" class="group cursor-pointer hover:bg-slate-50/90 transition-colors">
                                        <td class="data-td">
                                            <div class="flex items-center gap-2.5 min-w-0">
                                                @include('partials.avatar', ['name' => $tenant->full_name, 'size' => 'w-8 h-8 text-xs'])
                                                <div class="min-w-0">
                                                    <p class="font-semibold text-slate-900 break-words group-hover:text-teal-700">{{ $tenant->full_name }}</p>
                                                    @if($tenant->id_number)<p class="text-xs text-slate-400 tabular-nums">{{ $tenant->maskedIdNumber() }}</p>@endif
                                                </div>
                                            </div>
                                        </td>
                                        <td class="data-td">
                                            <p class="text-slate-800 tabular-nums">{{ $tenant->phone ?? '-' }}</p>
                                            @if($tenant->email)<p class="text-xs text-slate-500 break-all">{{ $tenant->email }}</p>@endif
                                        </td>
                                        <td class="data-td">
                                            @if($room)
                                                <a href="{{ route('manage.rooms.show', $room) }}" onclick="event.stopPropagation()" class="font-medium text-teal-700 hover:underline break-words">Phòng {{ $room->name }}</a>
                                                <p class="text-xs text-slate-500 break-words">{{ $room->property?->name }}</p>
                                            @else
                                                <span class="text-slate-400">-</span>
                                            @endif
                                        </td>
                                        <td class="data-td"><span class="badge {{ $roleColor }}">{{ $roleLabel }}</span></td>
                                        <td class="data-td">@if($st)<span class="badge {{ $st->color() }}">{{ $st->label() }}</span>@endif</td>
                                        <td class="data-td">
                                            @if($tenant->user_id)
                                                <span class="text-xs font-medium text-emerald-700">Có tài khoản</span>
                                            @else
                                                <span class="text-xs text-slate-400">Chưa cấp</span>
                                            @endif
                                        </td>
                                        <td class="data-td text-slate-300 group-hover:text-teal-700"><i data-lucide="chevron-right" class="w-4 h-4"></i></td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>

            @if($tenants->hasPages())
                <div>{{ $tenants->links() }}</div>
            @endif
        </div>
    </div>

    <form id="tenant-delete-form" method="POST" class="hidden">@csrf @method('DELETE')</form>

    <x-ui.drawer id="tenant-drawer" title="Hồ sơ cư dân" titleId="tenant-drawer-title" subtitleId="tenant-drawer-sub" avatarId="tenant-drawer-avatar" width="w-full lg:w-[50vw] xl:w-[44vw]">
        <form id="tenant-form" method="POST" enctype="multipart/form-data" onsubmit="window.showGlobalLoading()" class="p-5 space-y-5">
            @csrf
            <input type="hidden" name="_method" id="tenant-method" value="POST">

            <div id="tenant-reject" class="hidden rounded-xl bg-rose-50 border border-rose-200 text-rose-700 text-sm p-3 break-words"></div>

            <div class="space-y-3.5">
                <p class="text-xs font-semibold text-slate-500">Thông tin cơ bản</p>
                <div>
                    <label for="t-full_name" class="form-label">Họ và tên</label>
                    <input type="text" id="t-full_name" name="full_name" required maxlength="255" class="form-input">
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div><label for="t-phone" class="form-label">Số điện thoại</label><input type="text" id="t-phone" name="phone" inputmode="numeric" class="form-input"></div>
                    <div><label for="t-email" class="form-label">Email</label><input type="email" id="t-email" name="email" class="form-input"></div>
                    <div><label for="t-date_of_birth" class="form-label">Ngày sinh</label><input type="date" id="t-date_of_birth" name="date_of_birth" class="form-input"></div>
                    <div>
                        <label for="t-gender" class="form-label">Giới tính</label>
                        <select id="t-gender" name="gender" class="form-input">
                            <option value="">Chưa chọn</option>
                            @foreach($genders as $g)<option value="{{ $g->value }}">{{ $g->label() }}</option>@endforeach
                        </select>
                    </div>
                    <div><label for="t-occupation" class="form-label">Nghề nghiệp</label><input type="text" id="t-occupation" name="occupation" class="form-input"></div>
                    <div><label for="t-telegram_chat_id" class="form-label">Telegram Chat ID</label><input type="text" id="t-telegram_chat_id" name="telegram_chat_id" inputmode="numeric" maxlength="21" class="form-input" placeholder="Nhận nhắc nợ"></div>
                </div>
            </div>

            <div class="space-y-3.5 pt-4 border-t border-slate-100">
                <p class="text-xs font-semibold text-slate-500">Giấy tờ tùy thân</p>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div><label for="t-id_number" class="form-label">Số CCCD / CMND</label><input type="text" id="t-id_number" name="id_number" inputmode="numeric" class="form-input"></div>
                    <div><label for="t-id_issued_date" class="form-label">Ngày cấp</label><input type="date" id="t-id_issued_date" name="id_issued_date" class="form-input"></div>
                </div>
                <div><label for="t-id_issued_place" class="form-label">Nơi cấp</label><input type="text" id="t-id_issued_place" name="id_issued_place" class="form-input"></div>
                <div><label for="t-permanent_address" class="form-label">Địa chỉ thường trú</label><input type="text" id="t-permanent_address" name="permanent_address" class="form-input"></div>

                <div class="grid grid-cols-2 gap-3">
                    @foreach(['front' => 'CCCD mặt trước', 'back' => 'CCCD mặt sau'] as $side => $label)
                        <div id="t-{{ $side }}-field">
                            @include('partials.image-input', ['inputId' => 't-id_'.$side, 'name' => 'id_'.$side, 'label' => $label, 'url' => null])
                        </div>
                    @endforeach
                </div>
            </div>

            <div class="space-y-2 pt-4 border-t border-slate-100">
                <label for="t-note" class="form-label">Ghi chú nội bộ</label>
                <textarea id="t-note" name="note" rows="2" maxlength="2000" placeholder="Chỉ chủ nhà thấy" class="form-input"></textarea>
            </div>
        </form>

        <x-slot:footer>
            <button type="button" id="tenant-delete-btn" onclick="window.deleteTenant()" class="hidden btn-icon btn-danger-soft" aria-label="Xóa hồ sơ" title="Xóa hồ sơ">
                <i data-lucide="trash-2" class="w-4 h-4"></i>
            </button>
            <button type="button" onclick="window.closeOverlay('tenant-drawer')" class="btn btn-secondary flex-1 sm:flex-none">Đóng</button>
            <button type="submit" form="tenant-form" class="btn btn-primary flex-1 sm:flex-none sm:ml-auto">Lưu hồ sơ</button>
        </x-slot:footer>
    </x-ui.drawer>
@endsection

@push('scripts')
<script>
    window.switchTenantTab = function (tab) {
        document.querySelectorAll('[data-tenant-tab]').forEach(btn => {
            const active = btn.dataset.tenantTab === tab;
            btn.classList.toggle('tab-active', active);
            btn.classList.toggle('tab-idle', !active);
        });
        document.querySelectorAll('[data-tenant-section]').forEach(sec => {
            const show = tab === 'all' || sec.dataset.tenantSection === tab;
            sec.classList.toggle('hidden', !show);
        });
    };

    const tenants = @json($tenantData);
    const tenantUrls = {
        store: @js(route('manage.tenants.store')),
        update: @js(route('manage.tenants.update', ['tenant' => '__ID__'])),
        destroy: @js(route('manage.tenants.destroy', ['tenant' => '__ID__']))
    };
    const tenantFields = ['full_name', 'phone', 'email', 'telegram_chat_id', 'date_of_birth', 'gender', 'id_number', 'id_issued_date', 'id_issued_place', 'permanent_address', 'occupation', 'note'];
    let currentTenantId = null;

    window.openTenantDrawer = function (id = null) {
        const t = id ? tenants[id] : null;
        currentTenantId = id;

        document.getElementById('tenant-drawer-avatar').innerHTML = window.avatarHtml(t ? t.full_name : '+', 'w-10 h-10 text-xs');
        document.getElementById('tenant-drawer-title').textContent = t ? t.full_name : 'Thêm cư dân';
        document.getElementById('tenant-drawer-sub').textContent = t ? (t.status_label + (t.has_account ? ' · Có tài khoản' : '')) : 'Hồ sơ mới';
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
        window.confirmSubmit('tenant-delete-form', { title: 'Xóa hồ sơ cư dân?', html: '<p class="text-sm text-slate-600 break-words">Chỉ xóa được hồ sơ chưa có hợp đồng.</p>', confirmText: 'Xóa', danger: true });
    };
</script>
@endpush
