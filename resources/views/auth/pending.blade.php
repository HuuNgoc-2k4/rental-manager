<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <meta name="theme-color" content="#0f766e">
    @include('layouts.partials.favicon')
    <title>Chờ duyệt tài khoản</title>
    <script src="{{ asset('vendor/tailwind/tailwind-3.4.17.js') }}"></script>
    @include('layouts.partials.fonts')
    <script src="{{ asset('vendor/lucide/lucide-1.94.0.min.js') }}"></script>
    @include('layouts.partials.mobile-viewport')
    @include('layouts.partials.ui-styles')
</head>
<body class="bg-slate-50/80 text-slate-900">

<div class="min-h-dvh flex items-center justify-center p-4">
    <div class="max-w-sm w-full">
        <div class="flex items-center justify-center gap-2.5 mb-5">
            <x-ui.brand-logo size="w-9 h-9" />
            <span class="text-lg font-bold text-slate-900 tracking-tight">Nhà cho thuê</span>
        </div>
        <div class="card p-6 text-center">
            <i data-lucide="hourglass" class="w-8 h-8 text-amber-500 mx-auto mb-3"></i>
            <h1 class="text-lg font-bold text-slate-900">Tài khoản đang chờ duyệt</h1>
            <p class="text-slate-500 text-sm mt-2 break-words">
                Xin chào <span class="font-semibold text-slate-700">{{ Auth::user()->name }}</span>, quản trị viên sẽ kích hoạt sớm.
            </p>

            <form action="{{ route('logout') }}" method="POST" class="mt-5">
                @csrf
                <button type="submit" class="btn btn-secondary w-full">Đăng xuất</button>
            </form>
        </div>
    </div>
</div>

<script>if (typeof lucide !== 'undefined') lucide.createIcons();</script>
</body>
</html>
