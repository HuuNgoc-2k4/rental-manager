@extends('layouts.app')

@section('title', 'Cài đặt')

@section('content')
    @include('partials.settings-tabs')

    <div class="space-y-4">
        @if($pendingUsers->isNotEmpty())
            <div class="card border-amber-200 overflow-hidden">
                <p class="px-4 py-3 bg-amber-50 border-b border-amber-200 text-sm font-bold text-amber-900">{{ $pendingUsers->count() }} tài khoản chờ duyệt</p>
                <div class="divide-y divide-slate-100">
                    @foreach($pendingUsers as $pending)
                        <div class="px-4 py-3 flex flex-col sm:flex-row sm:items-center gap-3">
                            <div class="flex items-center gap-3 min-w-0 flex-1">
                                @include('partials.avatar', ['name' => $pending->name, 'size' => 'w-10 h-10 text-xs'])
                                <div class="min-w-0">
                                    <p class="text-sm font-semibold text-slate-900 break-words">{{ $pending->name }}</p>
                                    <p class="text-xs text-slate-500 break-words">{{ $pending->email ?? $pending->phone }}, {{ $pending->roleEnum()?->label() }}</p>
                                </div>
                            </div>
                            <div class="grid grid-cols-2 sm:flex gap-2 shrink-0">
                                <button type="button" onclick="window.changeUserStatus({{ $pending->id }}, 'blocked', @js($pending->name))" class="btn btn-secondary">Từ chối</button>
                                <button type="button" onclick="window.changeUserStatus({{ $pending->id }}, 'active', @js($pending->name))" class="btn btn-success">Duyệt</button>
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
        @endif

        <form method="GET" action="{{ route('admin.users.index') }}" class="grid grid-cols-2 md:flex gap-2">
            <div class="relative col-span-2 md:flex-1">
                <span class="absolute inset-y-0 left-0 pl-3.5 flex items-center text-slate-400 pointer-events-none"><i data-lucide="search" class="w-4 h-4"></i></span>
                <input type="text" name="keyword" value="{{ request('keyword') }}" placeholder="Tìm theo tên, email, số điện thoại" aria-label="Tìm người dùng" class="form-input pl-10">
            </div>
            <select name="role" onchange="this.form.submit()" aria-label="Vai trò" class="form-input md:w-44">
                <option value="">Mọi vai trò</option>
                @foreach($roles as $role)
                    <option value="{{ $role->value }}" @selected(request('role') === $role->value)>{{ $role->label() }}</option>
                @endforeach
            </select>
            <select name="status" onchange="this.form.submit()" aria-label="Trạng thái" class="form-input md:w-44">
                <option value="">Mọi trạng thái</option>
                @foreach($statuses as $status)
                    <option value="{{ $status->value }}" @selected(request('status') === $status->value)>{{ $status->label() }}</option>
                @endforeach
            </select>
            <button type="submit" class="btn btn-dark col-span-2 md:col-span-1">Lọc</button>
        </form>

        <div class="card divide-y divide-slate-100 overflow-hidden">
            @forelse($users as $item)
                <button type="button" onclick="window.openUserDrawer(this)" class="w-full text-left px-4 py-3 min-h-[64px] flex items-center gap-3 hover:bg-slate-50 transition-colors"
                        data-id="{{ $item->id }}" data-name="{{ $item->name }}" data-email="{{ $item->email }}" data-phone="{{ $item->phone }}" data-role="{{ $item->role }}" data-status="{{ $item->status }}">
                    @include('partials.avatar', ['name' => $item->name, 'size' => 'w-10 h-10 text-xs'])
                    <span class="min-w-0 flex-1">
                        <span class="block text-sm font-semibold text-slate-900 break-words">{{ $item->name }}</span>
                        <span class="block text-xs text-slate-500 break-all">{{ $item->email ?? $item->phone }}</span>
                        <span class="mt-1 flex flex-wrap gap-1.5 sm:hidden">
                            @if($roleEnum = $item->roleEnum())<span class="badge {{ $roleEnum->color() }}">{{ $roleEnum->label() }}</span>@endif
                            @if($statusEnum = $item->statusEnum())<span class="badge {{ $statusEnum->color() }}">{{ $statusEnum->label() }}</span>@endif
                        </span>
                    </span>
                    <span class="hidden sm:flex gap-1.5 shrink-0">
                        @if($roleEnum = $item->roleEnum())<span class="badge {{ $roleEnum->color() }}">{{ $roleEnum->label() }}</span>@endif
                        @if($statusEnum = $item->statusEnum())<span class="badge {{ $statusEnum->color() }}">{{ $statusEnum->label() }}</span>@endif
                    </span>
                    <i data-lucide="chevron-right" class="w-4 h-4 text-slate-300 shrink-0"></i>
                </button>
            @empty
                @include('partials.empty-state', ['icon' => 'users', 'title' => 'Không có tài khoản nào', 'text' => null])
            @endforelse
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
        document.getElementById('user-drawer-avatar').innerHTML = window.avatarHtml(data.name, 'w-11 h-11 text-sm');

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

    /** Duyệt, khóa hoặc mở lại tài khoản: submit form ẩn sau khi người dùng xác nhận. */
    window.changeUserStatus = function (userId, status, userName) {
        const isDanger = status === 'blocked';
        const mixin = isDanger ? window.swalDanger : window.swalConfirm;
        const titles = { active: 'Kích hoạt tài khoản?', blocked: 'Khóa tài khoản?', pending: 'Chuyển về chờ duyệt?' };

        mixin.fire({
            icon: isDanger ? 'warning' : 'question',
            iconColor: isDanger ? '#e11d48' : '#4f46e5',
            title: titles[status],
            html: '<p class="text-sm text-slate-600 break-words">Tài khoản: <b>' + window.escapeHtml(userName) + '</b></p>',
            showCancelButton: true,
            confirmButtonText: isDanger ? 'Khóa tài khoản' : 'Xác nhận',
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
        window.confirmSubmit('user-reset-form', { title: 'Đặt lại mật khẩu?', html: '<p class="text-sm text-slate-600 break-words">Mật khẩu tạm hiện đúng một lần, người dùng phải đổi khi đăng nhập.</p>', confirmText: 'Đặt lại' });
    };

    editForm.addEventListener('submit', () => window.showGlobalLoading());
</script>
@endpush
