<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <meta name="theme-color" content="#0f766e">
    @include('layouts.partials.favicon')
    <title>Đăng nhập | Quản lý nhà cho thuê</title>
    <script src="{{ asset('vendor/tailwind/tailwind-3.4.17.js') }}"></script>
    @include('layouts.partials.fonts')
    <script src="{{ asset('vendor/lucide/lucide-1.94.0.min.js') }}"></script>
    @include('layouts.partials.mobile-viewport')
    @include('layouts.partials.ui-styles')
</head>
<body class="bg-[#f6f7f9] text-slate-900">

<div class="min-h-dvh grid grid-cols-1 lg:grid-cols-12">
    {{-- Cột giới thiệu thương hiệu trên desktop --}}
    <div class="hidden lg:flex lg:col-span-6 xl:col-span-7 bg-teal-900 text-white relative overflow-hidden flex-col justify-between p-12">
        <div class="absolute inset-0 opacity-[0.07] pointer-events-none"
             style="background-image: radial-gradient(#ffffff 1px, transparent 1px); background-size: 24px 24px;"></div>

        <div class="relative z-10 flex items-center gap-3">
            <x-ui.brand-logo size="w-10 h-10" variant="light" />
            <div>
                <p class="text-base font-bold tracking-tight">Nhà cho thuê</p>
                <p class="text-xs text-teal-200/80">Nền tảng quản lý vận hành &amp; cư dân</p>
            </div>
        </div>

        <div class="relative z-10 max-w-lg space-y-6">
            <h2 class="text-3xl xl:text-4xl font-bold tracking-tight leading-[1.15]">
                Quản lý phòng trọ gọn gàng, thu tiền đúng hạn mỗi tháng.
            </h2>
            <p class="text-sm text-teal-100/85 leading-relaxed">
                Một không gian chung cho cả chủ nhà và người thuê: chốt số điện nước tự động từ ảnh đồng hồ, phát hành phiếu thu kèm mã VietQR và theo dõi hợp đồng minh bạch.
            </p>
            <div class="grid grid-cols-3 gap-3 pt-2">
                <div class="rounded-xl bg-white/10 border border-white/15 p-3.5">
                    <i data-lucide="scan-line" class="w-5 h-5 text-teal-200 mb-2"></i>
                    <p class="text-xs font-semibold">AI đọc đồng hồ</p>
                    <p class="text-[11px] text-teal-200/80 mt-0.5">Chụp ảnh, tự điền chỉ số</p>
                </div>
                <div class="rounded-xl bg-white/10 border border-white/15 p-3.5">
                    <i data-lucide="qr-code" class="w-5 h-5 text-teal-200 mb-2"></i>
                    <p class="text-xs font-semibold">VietQR &amp; SePay</p>
                    <p class="text-[11px] text-teal-200/80 mt-0.5">Đối soát chuyển khoản</p>
                </div>
                <div class="rounded-xl bg-white/10 border border-white/15 p-3.5">
                    <i data-lucide="file-signature" class="w-5 h-5 text-teal-200 mb-2"></i>
                    <p class="text-xs font-semibold">Hợp đồng số</p>
                    <p class="text-[11px] text-teal-200/80 mt-0.5">Duyệt trực tuyến, xuất PDF</p>
                </div>
            </div>
        </div>

        <p class="relative z-10 text-xs text-teal-200/70">Dành cho chủ nhà quản lý và cư dân đang lưu trú.</p>
    </div>

    {{-- Cột biểu mẫu đăng nhập --}}
    <div class="lg:col-span-6 xl:col-span-5 flex items-center justify-center p-4 sm:p-8">
        <div class="w-full max-w-sm">
            <div class="lg:hidden flex items-center justify-center gap-2.5 mb-6">
                <x-ui.brand-logo size="w-9 h-9" />
                <span class="text-lg font-bold text-slate-900 tracking-tight">Nhà cho thuê</span>
            </div>

            <div class="card p-6 sm:p-7">
                <div class="mb-5">
                    <h1 class="text-xl font-bold text-slate-900 tracking-tight">Đăng nhập</h1>
                    <p class="text-xs text-slate-500 mt-1">Sử dụng tài khoản chủ nhà hoặc số điện thoại cư dân được cấp.</p>
                </div>

                @if(session('success'))
                    <p class="mb-4 px-3.5 py-2.5 rounded-xl bg-emerald-50 text-emerald-800 text-sm border border-emerald-200 break-words">{{ session('success') }}</p>
                @endif

                <form action="{{ route('login') }}" method="POST" class="space-y-4">
                    @csrf
                    <div>
                        <label for="login" class="form-label">Email hoặc số điện thoại</label>
                        <input type="text" id="login" name="login" value="{{ old('login') }}" required autofocus autocomplete="username"
                               class="form-input" placeholder="Email hoặc 09xxxxxxxx">
                        @error('login') <p class="mt-1.5 text-xs text-rose-600 font-medium break-words">{{ $message }}</p> @enderror
                    </div>

                    <div>
                        <label for="password" class="form-label">Mật khẩu</label>
                        <div class="relative">
                            <input type="password" id="password" name="password" required autocomplete="current-password"
                                   class="form-input pr-11" placeholder="Nhập mật khẩu">
                            <button type="button" onclick="window.togglePassword('password', this)" aria-label="Hiện mật khẩu"
                                    class="absolute inset-y-0 right-0 w-11 flex items-center justify-center text-slate-400 hover:text-slate-600">
                                <i data-lucide="eye" class="w-4 h-4"></i>
                            </button>
                        </div>
                        @error('password') <p class="mt-1.5 text-xs text-rose-600 font-medium break-words">{{ $message }}</p> @enderror
                    </div>

                    <label for="remember" class="flex items-center gap-2.5 min-h-[44px] cursor-pointer select-none">
                        <input type="checkbox" id="remember" name="remember" class="form-check">
                        <span class="text-sm text-slate-600">Ghi nhớ đăng nhập</span>
                    </label>

                    <button type="submit" class="btn btn-primary w-full">Đăng nhập</button>
                </form>
            </div>
        </div>
    </div>
</div>

@include('layouts.partials.scripts')
</body>
</html>
