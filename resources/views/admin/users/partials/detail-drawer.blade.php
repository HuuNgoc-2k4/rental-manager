{{-- Form đổi trạng thái đặt ngoài drawer để không lồng form trong form --}}
<form id="user-status-form" method="POST" class="hidden">
    @csrf
    @method('PATCH')
    <input type="hidden" name="status">
</form>

<form id="user-reset-form" method="POST" class="hidden">@csrf</form>

<x-ui.drawer id="user-drawer" title="Sửa tài khoản" titleId="user-drawer-title" avatarId="user-drawer-avatar" width="w-full lg:w-[44vw] xl:w-[36vw]">
    <form id="user-edit-form" method="POST" class="p-5 sm:p-6 space-y-4">
        @csrf
        @method('PUT')

        <div>
            <label for="edit-name" class="form-label">Họ và tên</label>
            <input type="text" id="edit-name" name="name" required class="form-input">
        </div>
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <div>
                <label for="edit-email" class="form-label">Email</label>
                <input type="email" id="edit-email" name="email" class="form-input">
            </div>
            <div>
                <label for="edit-phone" class="form-label">Số điện thoại</label>
                <input type="text" id="edit-phone" name="phone" inputmode="numeric" class="form-input">
            </div>
            <div>
                <label for="edit-role" class="form-label">Vai trò</label>
                <select id="edit-role" name="role" required class="form-input">
                    @foreach($roles as $role)
                        <option value="{{ $role->value }}">{{ $role->label() }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="edit-status" class="form-label">Trạng thái</label>
                <select id="edit-status" name="status" required class="form-input">
                    @foreach($statuses as $status)
                        <option value="{{ $status->value }}">{{ $status->label() }}</option>
                    @endforeach
                </select>
            </div>
        </div>

        <div class="border-t border-slate-100 pt-4 space-y-3">
            <div>
                <label for="edit-password" class="form-label">Mật khẩu mới</label>
                <input type="password" id="edit-password" name="password" placeholder="Để trống nếu không đổi" autocomplete="new-password" class="form-input">
            </div>
            <button type="button" onclick="window.resetUserPassword()" class="btn btn-outline w-full">Đặt lại bằng mật khẩu tạm</button>
        </div>
    </form>

    <x-slot:footer>
        <button type="button" onclick="window.closeOverlay('user-drawer')" class="btn btn-secondary flex-1 sm:flex-none">Đóng</button>
        <button type="submit" form="user-edit-form" class="btn btn-primary flex-1 sm:flex-none sm:ml-auto">Lưu thay đổi</button>
    </x-slot:footer>
</x-ui.drawer>
