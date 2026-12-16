@extends('layouts.app')

@section('title', 'Đổi mật khẩu')
@if($forced)
    @section('subtitle', 'Bạn đang dùng mật khẩu tạm, hãy đặt mật khẩu mới để tiếp tục.')
@endif

@section('content')
    <form method="POST" action="{{ route('password.update') }}" onsubmit="window.showGlobalLoading()" class="card w-full max-w-md p-5 sm:p-6 space-y-4">
        @csrf
        @method('PUT')

        @foreach([['current_password', 'Mật khẩu hiện tại', 'current-password'], ['password', 'Mật khẩu mới', 'new-password'], ['password_confirmation', 'Nhập lại mật khẩu mới', 'new-password']] as [$name, $label, $autocomplete])
            <div>
                <label for="{{ $name }}" class="form-label">{{ $label }}</label>
                <div class="relative">
                    <input type="password" id="{{ $name }}" name="{{ $name }}" required autocomplete="{{ $autocomplete }}" class="form-input pr-12">
                    <button type="button" onclick="window.togglePassword('{{ $name }}', this)" aria-label="Hiện mật khẩu"
                            class="absolute inset-y-0 right-0 w-12 flex items-center justify-center text-slate-400 hover:text-slate-600">
                        <i data-lucide="eye" class="w-5 h-5"></i>
                    </button>
                </div>
            </div>
        @endforeach
        <p class="text-xs text-slate-500">Tối thiểu 8 ký tự, khác mật khẩu hiện tại.</p>

        <button type="submit" class="btn btn-primary w-full">Đổi mật khẩu</button>
    </form>
@endsection
