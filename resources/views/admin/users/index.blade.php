@extends('layouts.app')

@section('title', 'Cài đặt')

@section('content')
    @include('partials.settings-tabs')

    <div class="space-y-4">
        @if($pendingUsers->isNotEmpty())
            <div class="card border-amber-200 overflow-hidden">
                <p class="px-4 py-2.5 bg-amber-50/90 border-b border-amber-200/80 text-sm font-bold text-amber-900">{{ $pendingUsers->count() }} tài khoản chờ duyệt</p>
                <div class="divide-y divide-slate-100">
                    @foreach($pendingUsers as $pending)
                        <div class="px-4 py-3 flex flex-col sm:flex-row sm:items-center gap-3">
                            <div class="flex items-center gap-3 min-w-0 flex-1">
                                @include('partials.avatar', ['name' => $pending->name, 'size' => 'w-9 h-9 text-xs'])
                                <div class="min-w-0">
                                    <p class="text-sm font-semibold text-slate-900 break-words">{{ $pending->name }}</p>
                                    <p class="text-xs text-slate-500 break-words">{{ $pending->email ?? $pending->phone }} · {{ $pending->roleEnum()?->label() }}</p>
                                </div>
                            </div>
                            <div class="grid grid-cols-2 sm:flex gap-2 shrink-0">
                                <button type="button" onclick="window.changeUserStatus({{ $pending->id }}, 'blocked', @js($pending->name))" class="btn btn-outline btn-sm">Từ chối</button>
                                <button type="button" onclick="window.changeUserStatus({{ $pending->id }}, 'active', @js($pending->name))" class="btn btn-success btn-sm">Duyệt</button>
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
        @endif

        @php $hasFilter = request()->filled('keyword') || request()->filled('role') || request()->filled('status'); @endphp
        <form method="GET" action="{{ route('admin.users.index') }}" class="grid grid-cols-2 md:flex gap-2">
            <div class="col-span-2 md:flex-1 flex gap-2 min-w-0">
                <div class="relative flex-1 min-w-0">
                    <span class="absolute inset-y-0 left-0 pl-3 flex items-center text-slate-400 pointer-events-none"><i data-lucide="search" class="w-4 h-4"></i></span>
                    <input type="search" name="keyword" value="{{ request('keyword') }}" placeholder="Tìm tên, email, SĐT" aria-label="Tìm người dùng" class="form-input pl-9">
                </div>
                <button type="submit" class="btn btn-outline shrink-0">Tìm</button>
            </div>
            <select name="role" onchange="this.form.submit()" aria-label="Vai trò" class="form-input md:w-44">
                <option value="">Tất cả vai trò</option>
                @foreach($roles as $role)
                    <option value="{{ $role->value }}" @selected(request('role') === $role->value)>{{ $role->label() }}</option>
                @endforeach
            </select>
            <select name="status" onchange="this.form.submit()" aria-label="Trạng thái" class="form-input md:w-44">
                <option value="">Tất cả trạng thái</option>
                @foreach($statuses as $status)
                    <option value="{{ $status->value }}" @selected(request('status') === $status->value)>{{ $status->label() }}</option>
                @endforeach
            </select>
            @if($hasFilter)
                <a href="{{ route('admin.users.index') }}" class="btn btn-secondary col-span-2 md:col-span-1 shrink-0">Xóa lọc</a>
            @endif
        </form>

        <div class="card overflow-hidden">
            @if($users->isEmpty())
                @include('partials.empty-state', ['icon' => 'users', 'title' => 'Không có tài khoản nào', 'text' => null])
            @else
                <div class="divide-y divide-slate-100 lg:hidden">
                    @foreach($users as $item)
                        <button type="button" onclick="window.openUserDrawer(this)" class="w-full text-left px-4 py-3 min-h-[60px] flex items-center gap-3 hover:bg-slate-50 transition-colors"
                                data-id="{{ $item->id }}" data-name="{{ $item->name }}" data-email="{{ $item->email }}" data-phone="{{ $item->phone }}" data-role="{{ $item->role }}" data-status="{{ $item->status }}">
                            @include('partials.avatar', ['name' => $item->name, 'size' => 'w-9 h-9 text-xs'])
                            <span class="min-w-0 flex-1">
                                <span class="block text-sm font-semibold text-slate-900 break-words">{{ $item->name }}</span>
                                <span class="block text-xs text-slate-500 break-all">{{ $item->email ?? $item->phone }}</span>
                                <span class="mt-1.5 flex flex-wrap gap-1.5">
                                    @if($roleEnum = $item->roleEnum())<span class="badge {{ $roleEnum->color() }}">{{ $roleEnum->label() }}</span>@endif
                                    @if($statusEnum = $item->statusEnum())<span class="badge {{ $statusEnum->color() }}">{{ $statusEnum->label() }}</span>@endif
                                </span>
                            </span>
                            <i data-lucide="chevron-right" class="w-4 h-4 text-slate-300 shrink-0"></i>
                        </button>
                    @endforeach
                </div>

                <div class="hidden lg:block overflow-x-auto">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th class="data-th">Người dùng</th>
                                <th class="data-th">Email</th>
                                <th class="data-th">Điện thoại</th>
                                <th class="data-th">Vai trò</th>
                                <th class="data-th">Trạng thái</th>
                                <th class="data-th w-8"><span class="sr-only">Sửa</span></th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @foreach($users as $item)
                                <tr onclick="window.openUserDrawer(this)"
                                    data-id="{{ $item->id }}" data-name="{{ $item->name }}" data-email="{{ $item->email }}" data-phone="{{ $item->phone }}" data-role="{{ $item->role }}" data-status="{{ $item->status }}"
                                    class="group cursor-pointer hover:bg-slate-50/90 transition-colors">
                                    <td class="data-td">
                                        <div class="flex items-center gap-2.5 min-w-0">
                                            @include('partials.avatar', ['name' => $item->name, 'size' => 'w-8 h-8 text-xs'])
                                            <span class="font-semibold text-slate-900 group-hover:text-orange-600 break-words">{{ $item->name }}</span>
                                        </div>
                                    </td>
                                    <td class="data-td text-slate-600 break-all">{{ $item->email ?? '-' }}</td>
                                    <td class="data-td text-slate-600 tabular-nums">{{ $item->phone ?? '-' }}</td>
                                    <td class="data-td">@if($roleEnum = $item->roleEnum())<span class="badge {{ $roleEnum->color() }}">{{ $roleEnum->label() }}</span>@endif</td>
                                    <td class="data-td">@if($statusEnum = $item->statusEnum())<span class="badge {{ $statusEnum->color() }}">{{ $statusEnum->label() }}</span>@endif</td>
                                    <td class="data-td text-slate-300 group-hover:text-orange-500"><i data-lucide="chevron-right" class="w-4 h-4"></i></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>

        @if($users->hasPages())
            <div>{{ $users->links() }}</div>
        @endif
    </div>

    @include('admin.users.partials.detail-drawer')
@endsection

@push('scripts')
<script>
    const drawerOverlay = document.getElementById('user-drawer-overlay');
    const drawerPanel = document.getElementById('user-drawer-panel');
    const editForm = document.getElementById('user-edit-form');
    const statusForm = document.getElementById('user-status-form');

    const updateUrlTemplate = @js(route('admin.users.update', ['user' => '__ID__']));
    const resetUrlTemplate = @js(route('admin.users.reset-password', ['user' => '__ID__']));
    let currentUserId = null;
    const statusUrlTemplate = @js(route('admin.users.status', ['user' => '__ID__']));

    window.openUserDrawer = function (row) {
        const data = row.dataset;
        currentUserId = data.id;
        editForm.action = updateUrlTemplate.replace('__ID__', data.id);
        editForm.querySelector('[name="name"]').value = data.name || '';
        editForm.querySelector('[name="email"]').value = data.email || '';
        editForm.querySelector('[name="phone"]').value = data.phone || '';
        editForm.querySelector('[name="role"]').value = data.role || '';
        editForm.querySelector('[name="status"]').value = data.status || '';
        editForm.querySelector('[name="password"]').value = '';
        document.getElementById('user-drawer-title').textContent = data.name || '';
        document.getElementById('user-drawer-avatar').innerHTML = window.avatarHtml(data.name, 'w-10 h-10 text-xs');

        drawerOverlay.classList.remove('hidden');
        requestAnimationFrame(() => {
            drawerOverlay.classList.remove('opacity-0');
            drawerPanel.classList.remove('translate-x-full');
        });
    };

    window.closeUserDrawer = function () {
        drawerOverlay.classList.add('opacity-0');
        drawerPanel.classList.add('translate-x-full');
        setTimeout(() => { if (drawerOverlay.classList.contains('opacity-0')) drawerOverlay.classList.add('hidden'); }, 300);
    };

    window.changeUserStatus = function (userId, status, userName) {
        const isDanger = status === 'blocked';
        const mixin = isDanger ? window.swalDanger : window.swalConfirm;
        const titles = { active: 'Kích hoạt tài khoản?', blocked: 'Khóa tài khoản?', pending: 'Chuyển về chờ duyệt?' };

        mixin.fire({
            icon: isDanger ? 'warning' : 'question',
            iconColor: isDanger ? '#e11d48' : '#ea580c',
            title: titles[status],
            html: '<p class="text-sm text-slate-600 break-words">Tài khoản: <b>' + window.escapeHtml(userName) + '</b></p>',
            showCancelButton: true,
            confirmButtonText: isDanger ? 'Khóa' : 'Xác nhận',
            cancelButtonText: 'Hủy'
        }).then(r => {
            if (!r.isConfirmed) return;
            statusForm.action = statusUrlTemplate.replace('__ID__', userId);
            statusForm.querySelector('[name="status"]').value = status;
            window.showGlobalLoading();
            statusForm.submit();
        });
    };

    window.resetUserPassword = function () {
        document.getElementById('user-reset-form').action = resetUrlTemplate.replace('__ID__', currentUserId);
        window.confirmSubmit('user-reset-form', { title: 'Đặt lại mật khẩu?', html: '<p class="text-sm text-slate-600 break-words">Mật khẩu tạm hiện một lần, người dùng phải đổi khi đăng nhập.</p>', confirmText: 'Đặt lại' });
    };

    editForm.addEventListener('submit', () => window.showGlobalLoading());
</script>
@endpush
