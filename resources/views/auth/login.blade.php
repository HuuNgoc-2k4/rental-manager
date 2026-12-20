<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <meta name="theme-color" content="#4f46e5">
    <title>Đăng nhập | Quản lý nhà cho thuê</title>
    <script src="{{ asset('vendor/tailwind/tailwind-3.4.17.js') }}"></script>
    @include('layouts.partials.fonts')
    <script src="{{ asset('vendor/lucide/lucide-1.94.0.min.js') }}"></script>
    @include('layouts.partials.mobile-viewport')
    @include('layouts.partials.ui-styles')
</head>
<body class="bg-slate-50 text-slate-900">

<div class="min-h-dvh flex items-center justify-center p-4">
    <div class="w-full max-w-sm">
        <div class="flex items-center justify-center gap-2.5 mb-6">
            <span class="w-9 h-9 rounded-lg bg-indigo-600 flex items-center justify-center shrink-0">
                <i data-lucide="home" class="w-5 h-5 text-white"></i>
            </span>
            <span class="text-lg font-bold text-slate-900">Nhà cho thuê</span>
        </div>

        <div class="card p-5 sm:p-6">
            <h1 class="text-xl font-bold text-slate-900 mb-5">Đăng nhập</h1>

            @if(session('success'))
                <p class="mb-4 px-3 py-2.5 rounded-lg bg-emerald-50 text-emerald-700 text-sm border border-emerald-100 break-words">{{ session('success') }}</p>
            @endif

            <form action="{{ route('login') }}" method="POST" class="space-y-4">
                @csrf
                <div>
                    <label for="login" class="form-label">Email hoặc số điện thoại</label>
                    <input type="text" id="login" name="login" value="{{ old('login') }}" required autofocus autocomplete="username"
                           class="form-input" placeholder="Email hoặc 09xxxxxxxx">
                    @error('login') <p class="mt-1.5 text-xs text-rose-600 font-semibold break-words">{{ $message }}</p> @enderror
                </div>

                <div>
                    <label for="password" class="form-label">Mật khẩu</label>
                    <div class="relative">
                        <input type="password" id="password" name="password" required autocomplete="current-password"
                               class="form-input pr-12" placeholder="Mật khẩu">
                        <button type="button" onclick="window.togglePassword('password', this)" aria-label="Hiện mật khẩu"
                                class="absolute inset-y-0 right-0 w-12 flex items-center justify-center text-slate-400 hover:text-slate-600">
                            <i data-lucide="eye" class="w-5 h-5"></i>
                        </button>
                    </div>
                    @error('password') <p class="mt-1.5 text-xs text-rose-600 font-semibold break-words">{{ $message }}</p> @enderror
                </div>

                <label for="remember" class="flex items-center gap-3 min-h-[44px] cursor-pointer select-none">
                    <input type="checkbox" id="remember" name="remember" class="form-check">
                    <span class="text-sm text-slate-600">Ghi nhớ đăng nhập</span>
                </label>

                <button type="submit" class="btn btn-primary w-full">Đăng nhập</button>
            </form>
        </div>
    </div>
</div>

{{-- Helper dùng chung (togglePassword, lucide) và các hàm khác tự guard khi thiếu Swal hoặc phần tử --}}
@include('layouts.partials.scripts')
</body>
</html>
