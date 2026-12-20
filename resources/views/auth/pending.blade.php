<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <meta name="theme-color" content="#4f46e5">
    <title>Chờ duyệt tài khoản</title>
    <script src="{{ asset('vendor/tailwind/tailwind-3.4.17.js') }}"></script>
    @include('layouts.partials.fonts')
    <script src="{{ asset('vendor/lucide/lucide-1.94.0.min.js') }}"></script>
    @include('layouts.partials.mobile-viewport')
    @include('layouts.partials.ui-styles')
</head>
<body class="bg-slate-50 text-slate-900">

<div class="min-h-dvh flex items-center justify-center p-4">
    <div class="max-w-sm w-full card p-6 text-center">
        <i data-lucide="hourglass" class="w-8 h-8 text-amber-500 mx-auto mb-3"></i>
        <h1 class="text-xl font-bold text-slate-900">Tài khoản đang chờ duyệt</h1>
        <p class="text-slate-500 text-sm mt-2 break-words">
            Xin chào <span class="font-semibold text-slate-700">{{ Auth::user()->name }}</span>, quản trị viên sẽ kích hoạt tài khoản sớm. Vui lòng đăng nhập lại sau.
        </p>

        <form action="{{ route('logout') }}" method="POST" class="mt-6">
            @csrf
            <button type="submit" class="btn btn-secondary w-full">Đăng xuất</button>
        </form>
    </div>
</div>

<script>if (typeof lucide !== 'undefined') lucide.createIcons();</script>
</body>
</html>
