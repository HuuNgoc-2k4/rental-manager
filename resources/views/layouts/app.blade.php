<!DOCTYPE html>
<html lang="vi" class="scroll-smooth">
<head>
    <meta charset="UTF-8">
    {{-- viewport-fit=cover: cần để env(safe-area-inset-bottom) có giá trị, thanh điều hướng đáy không bị thanh Home của iPhone đè --}}
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="theme-color" content="#4f46e5">

    <title>@yield('title', 'Quản lý nhà cho thuê')</title>

    <script src="{{ asset('vendor/tailwind/tailwind-3.4.17.js') }}"></script>
    @include('layouts.partials.fonts')
    <script src="{{ asset('vendor/lucide/lucide-1.94.0.min.js') }}"></script>
    <link rel="stylesheet" href="{{ asset('vendor/flatpickr/flatpickr-4.6.13.min.css') }}">

    @include('layouts.partials.mobile-viewport')
    @include('layouts.partials.ui-styles')
    <style>
        body { -webkit-tap-highlight-color: transparent; }
        .pb-safe { padding-bottom: env(safe-area-inset-bottom); }
    </style>
    @stack('styles')
</head>
<body class="bg-slate-50 text-slate-800 overflow-hidden">

<div class="flex app-shell overflow-hidden">
    @include('layouts.sidebar')

    <div class="flex-1 flex flex-col overflow-hidden min-w-0">
        @include('layouts.navbar')

        <main class="flex-1 overflow-x-hidden overflow-y-auto bg-slate-50 px-4 py-4 sm:p-6">
            <div>
                @include('layouts.breadcrumb')

                <div class="flex flex-col sm:flex-row sm:items-center justify-between mb-4 sm:mb-5 gap-3 min-w-0">
                    <div class="min-w-0">
                        <div class="flex items-center gap-3 flex-wrap">
                            <h1 class="text-xl font-bold text-slate-900 break-words min-w-0">@yield('title')</h1>
                            @yield('title_action')
                        </div>
                        {{-- Chỉ dùng cho ngữ cảnh ngắn (khu, kỳ), không viết câu hướng dẫn --}}
                        @hasSection('subtitle')
                            <p class="text-sm text-slate-500 mt-0.5 break-words">@yield('subtitle')</p>
                        @endif
                    </div>
                    {{-- Chỉ render khi có nội dung: div rỗng vẫn ăn gap của cha, tạo khoảng trắng thừa trên mobile --}}
                    @hasSection('page_actions')
                        <div class="flex flex-wrap gap-2 items-center shrink-0">
                            @yield('page_actions')
                        </div>
                    @endif
                </div>

                @yield('content')
            </div>
            @include('partials.loading')
        </main>

        @include('layouts.bottom-nav')
    </div>
</div>

<script src="{{ asset('vendor/flatpickr/flatpickr-4.6.13.min.js') }}"></script>
<script src="{{ asset('vendor/flatpickr/vn.js') }}"></script>
<script src="{{ asset('vendor/sweetalert2/sweetalert2-11.min.js') }}"></script>

@include('layouts.partials.ajax-helper')
@include('layouts.partials.scripts')
@include('layouts.partials.select-enhance')
@include('partials.flash_messages_swal')
@stack('scripts')
@include('layouts.partials.global-esc')
</body>
</html>
