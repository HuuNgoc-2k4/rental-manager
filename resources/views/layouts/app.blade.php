<!DOCTYPE html>
<html lang="vi" class="scroll-smooth">
<head>
    <meta charset="UTF-8">
    {{-- viewport-fit=cover: cần để env(safe-area-inset-bottom) có giá trị, thanh điều hướng đáy không bị thanh Home của iPhone đè --}}
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="theme-color" content="#0f766e">
    @include('layouts.partials.favicon')

    <title>@yield('title', 'Quản lý nhà cho thuê')</title>

    <script src="{{ asset('vendor/tailwind/tailwind-3.4.17.js') }}"></script>
    <script>tailwind.config = { darkMode: 'class' };</script>
    @include('layouts.partials.fonts')
    <script src="{{ asset('vendor/lucide/lucide-1.94.0.min.js') }}"></script>
    <script src="{{ asset('vendor/chartjs/chart-4.4.7.umd.min.js') }}"></script>
    <link rel="stylesheet" href="{{ asset('vendor/flatpickr/flatpickr-4.6.13.min.css') }}">

    @include('layouts.partials.mobile-viewport')
    @include('layouts.partials.ui-styles')
    <style>
        body { -webkit-tap-highlight-color: transparent; }
        .pb-safe { padding-bottom: env(safe-area-inset-bottom); }
    </style>
    @stack('styles')
</head>
@php
    $isAdminLayout = Auth::check() && Auth::user()->isAdmin();
@endphp
<body class="bg-[#f6f7f9] text-slate-800 overflow-hidden">

<div class="flex app-shell overflow-hidden">
    @if($isAdminLayout)
        @include('layouts.sidebar')
    @endif

    <div class="flex-1 flex flex-col overflow-hidden min-w-0">
        @include('layouts.navbar')

        {{-- relative: giữ phần tử absolute (vd. sr-only) trong khung cuộn, không thì iPhone cuộn được cả app lên, hở khoảng trắng dưới menu --}}
        <main class="relative flex-1 overflow-x-hidden overflow-y-auto thin-scroll px-3.5 py-3 sm:px-6 sm:py-5">
            <div @class(['max-w-5xl mx-auto' => !$isAdminLayout])>
                @include('layouts.breadcrumb')

                <div class="flex flex-col sm:flex-row sm:items-center justify-between mb-3 sm:mb-5 gap-2.5 sm:gap-3 min-w-0">
                    <div class="min-w-0">
                        <div class="flex items-center gap-2 flex-wrap">
                            <h1 class="text-lg sm:text-2xl font-bold text-slate-900 tracking-tight break-words min-w-0">@yield('title')</h1>
                            @yield('title_action')
                        </div>
                        @hasSection('subtitle')
                            <p class="text-xs sm:text-sm text-slate-500 mt-0.5 break-words">@yield('subtitle')</p>
                        @endif
                    </div>
                    @hasSection('page_actions')
                        <div class="flex flex-wrap gap-2 items-center shrink-0 w-full sm:w-auto">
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

{{-- Hộp tìm kiếm nhanh toàn hệ thống (Ctrl+K) cho Chủ nhà --}}
@if($isAdminLayout)
    <div id="command-search-modal" data-close-fn="closeActiveModal" onclick="if (event.target === this) window.closeOverlay('command-search-modal')"
         class="hidden fixed inset-0 z-50 bg-slate-900/45 backdrop-blur-[1px] opacity-0 transition-opacity duration-200 flex items-start justify-center p-3 sm:pt-16">
        <div data-panel class="bg-white rounded-2xl w-full max-w-xl shadow-2xl border border-slate-200/80 overflow-hidden scale-95 transition-transform duration-200">
            <div class="flex items-center gap-2.5 px-4 py-3 border-b border-slate-100">
                <i data-lucide="search" class="w-4 h-4 text-teal-700 shrink-0"></i>
                <input type="search" id="command-search-input"
                       data-url="{{ Route::has('manage.search') ? route('manage.search') : '' }}"
                       placeholder="Tìm nhanh phòng, cư dân, số điện thoại, mã phiếu thu..."
                       autocomplete="off"
                       class="w-full min-w-0 text-sm text-slate-900 placeholder:text-slate-400 outline-none bg-transparent">
                <kbd class="hidden sm:inline-flex items-center px-1.5 py-0.5 text-[10px] font-semibold text-slate-400 bg-slate-100 rounded border border-slate-200">ESC</kbd>
                <button type="button" onclick="window.closeOverlay('command-search-modal')" aria-label="Đóng" class="sm:hidden btn-icon text-slate-400">
                    <i data-lucide="x" class="w-4 h-4"></i>
                </button>
            </div>
            <div id="command-search-results" class="max-h-[65dvh] overflow-y-auto thin-scroll">
                <div class="p-3">
                    <p class="px-2 pb-1.5 text-[11px] font-semibold text-slate-400">Lối tắt nhanh</p>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-1">
                        <a href="{{ route('manage.rooms.index') }}" class="flex items-center gap-2.5 px-3 py-2.5 rounded-lg text-sm font-medium text-slate-700 hover:bg-teal-50/70 hover:text-teal-800">
                            <i data-lucide="door-open" class="w-4 h-4 text-slate-400"></i> Sơ đồ Nhà &amp; Phòng
                        </a>
                        <a href="{{ route('manage.meter-readings.index') }}" class="flex items-center gap-2.5 px-3 py-2.5 rounded-lg text-sm font-medium text-slate-700 hover:bg-teal-50/70 hover:text-teal-800">
                            <i data-lucide="gauge" class="w-4 h-4 text-slate-400"></i> Chốt số điện nước
                        </a>
                        <a href="{{ route('manage.invoices.index') }}" class="flex items-center gap-2.5 px-3 py-2.5 rounded-lg text-sm font-medium text-slate-700 hover:bg-teal-50/70 hover:text-teal-800">
                            <i data-lucide="receipt-text" class="w-4 h-4 text-slate-400"></i> Sổ phiếu thu
                        </a>
                        <a href="{{ route('manage.debts.index') }}" class="flex items-center gap-2.5 px-3 py-2.5 rounded-lg text-sm font-medium text-slate-700 hover:bg-teal-50/70 hover:text-teal-800">
                            <i data-lucide="wallet" class="w-4 h-4 text-slate-400"></i> Công nợ &amp; Tất toán
                        </a>
                        @if(Route::has('manage.contracts.index'))
                            <a href="{{ route('manage.contracts.index') }}" class="flex items-center gap-2.5 px-3 py-2.5 rounded-lg text-sm font-medium text-slate-700 hover:bg-teal-50/70 hover:text-teal-800">
                                <i data-lucide="file-signature" class="w-4 h-4 text-slate-400"></i> Trung tâm Hợp đồng
                            </a>
                        @endif
                        <a href="{{ route('manage.reports.index') }}" class="flex items-center gap-2.5 px-3 py-2.5 rounded-lg text-sm font-medium text-slate-700 hover:bg-teal-50/70 hover:text-teal-800">
                            <i data-lucide="bar-chart-3" class="w-4 h-4 text-slate-400"></i> Báo cáo &amp; Phân tích
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </div>

    {{-- Bottom Sheet "Thêm" trên Mobile cho Admin --}}
    <div id="mobile-more-sheet" data-close-fn="closeActiveModal" onclick="if (event.target === this) window.closeOverlay('mobile-more-sheet')"
         class="hidden md:hidden fixed inset-0 z-50 bg-slate-900/45 opacity-0 transition-opacity duration-200 flex items-end justify-center">
        <div data-panel class="bg-white rounded-t-2xl w-full max-h-[85dvh] overflow-y-auto scale-95 transition-transform duration-200 pb-safe">
            <div class="flex justify-center pt-2.5 pb-1"><span class="w-10 h-1 rounded-full bg-slate-200"></span></div>
            <div class="px-5 py-2.5 border-b border-slate-100 flex items-center justify-between">
                <h3 class="text-base font-bold text-slate-900">Mục khác</h3>
                <button type="button" onclick="window.closeOverlay('mobile-more-sheet')" aria-label="Đóng" class="btn-icon -mr-2 text-slate-400">
                    <i data-lucide="x" class="w-5 h-5"></i>
                </button>
            </div>
            <div class="p-3 grid grid-cols-2 gap-2">
                @if(Route::has('manage.contracts.index'))
                    <a href="{{ route('manage.contracts.index') }}" class="flex items-center gap-2.5 p-3.5 rounded-xl border border-slate-200/80 bg-slate-50/60 hover:bg-teal-50/60 text-sm font-semibold text-slate-800">
                        <i data-lucide="file-signature" class="w-5 h-5 text-teal-700 shrink-0"></i> Hợp đồng
                    </a>
                @endif
                <a href="{{ route('manage.reports.index') }}" class="flex items-center gap-2.5 p-3.5 rounded-xl border border-slate-200/80 bg-slate-50/60 hover:bg-teal-50/60 text-sm font-semibold text-slate-800">
                    <i data-lucide="bar-chart-3" class="w-5 h-5 text-teal-700 shrink-0"></i> Báo cáo
                </a>
                <a href="{{ route('manage.invoices.index') }}" class="flex items-center gap-2.5 p-3.5 rounded-xl border border-slate-200/80 bg-slate-50/60 hover:bg-teal-50/60 text-sm font-semibold text-slate-800">
                    <i data-lucide="receipt-text" class="w-5 h-5 text-teal-700 shrink-0"></i> Phiếu thu
                </a>
                <a href="{{ route('manage.debts.index') }}" class="flex items-center gap-2.5 p-3.5 rounded-xl border border-slate-200/80 bg-slate-50/60 hover:bg-teal-50/60 text-sm font-semibold text-slate-800">
                    <i data-lucide="circle-dollar-sign" class="w-5 h-5 text-teal-700 shrink-0"></i> Công nợ
                </a>
                <a href="{{ route('manage.payment-accounts.index') }}" class="flex items-center gap-2.5 p-3.5 rounded-xl border border-slate-200/80 bg-slate-50/60 hover:bg-teal-50/60 text-sm font-semibold text-slate-800">
                    <i data-lucide="settings" class="w-5 h-5 text-teal-700 shrink-0"></i> Cài đặt
                </a>
                <button type="button" onclick="window.closeOverlay('mobile-more-sheet'); window.openCommandSearch();" class="flex items-center gap-2.5 p-3.5 rounded-xl border border-slate-200/80 bg-slate-50/60 hover:bg-teal-50/60 text-sm font-semibold text-slate-800 text-left">
                    <i data-lucide="search" class="w-5 h-5 text-teal-700 shrink-0"></i> Tìm nhanh
                </button>
            </div>
        </div>
    </div>
@endif

{{-- Lightbox xem ảnh phóng to kèm xoay 90 độ dùng chung (CCCD, đồng hồ) --}}
<div id="global-image-lightbox" data-close-fn="closeActiveModal" onclick="if (event.target === this) window.closeOverlay('global-image-lightbox')"
     class="hidden fixed inset-0 z-50 bg-slate-950/80 backdrop-blur-[2px] opacity-0 transition-opacity duration-200 flex items-center justify-center p-3 sm:p-6">
    <div data-panel class="bg-white rounded-2xl w-full max-w-3xl overflow-hidden shadow-2xl scale-95 transition-transform duration-200 flex flex-col max-h-[92dvh]">
        <div class="px-4 py-3 border-b border-slate-100 flex items-center justify-between gap-2 shrink-0">
            <p id="global-lightbox-caption" class="text-sm font-semibold text-slate-900 break-words min-w-0 flex-1">Xem ảnh</p>
            <div class="flex items-center gap-1 shrink-0">
                <button type="button" onclick="window.rotateImageViewer(-90)" title="Xoay trái" aria-label="Xoay trái" class="btn-icon text-slate-500 hover:text-slate-900 hover:bg-slate-100">
                    <i data-lucide="rotate-ccw" class="w-4 h-4"></i>
                </button>
                <button type="button" onclick="window.rotateImageViewer(90)" title="Xoay phải" aria-label="Xoay phải" class="btn-icon text-slate-500 hover:text-slate-900 hover:bg-slate-100">
                    <i data-lucide="rotate-cw" class="w-4 h-4"></i>
                </button>
                <button type="button" onclick="window.toggleImageViewerZoom()" title="Phóng to hoặc thu nhỏ" aria-label="Phóng to" class="btn-icon text-slate-500 hover:text-slate-900 hover:bg-slate-100">
                    <i data-lucide="zoom-in" class="w-4 h-4"></i>
                </button>
                <a id="global-lightbox-open" href="#" target="_blank" rel="noopener" title="Mở tab mới" aria-label="Mở tab mới" class="btn-icon text-slate-500 hover:text-slate-900 hover:bg-slate-100">
                    <i data-lucide="external-link" class="w-4 h-4"></i>
                </a>
                <button type="button" onclick="window.closeOverlay('global-image-lightbox')" aria-label="Đóng" class="btn-icon text-slate-400 hover:text-slate-700 hover:bg-slate-100">
                    <i data-lucide="x" class="w-5 h-5"></i>
                </button>
            </div>
        </div>
        <div class="bg-slate-950 flex-1 flex items-center justify-center overflow-auto min-h-[260px] p-4">
            <img id="global-lightbox-img" alt="Ảnh phóng to" onclick="window.toggleImageViewerZoom()" class="max-w-full max-h-[72dvh] object-contain transition-transform duration-200 cursor-zoom-in">
        </div>
    </div>
</div>

<script src="{{ asset('vendor/flatpickr/flatpickr-4.6.13.min.js') }}"></script>
<script src="{{ asset('vendor/flatpickr/vn.js') }}"></script>
<script src="{{ asset('vendor/sweetalert2/sweetalert2-11.min.js') }}"></script>

@include('layouts.partials.ajax-helper')
@include('layouts.partials.scripts')
@include('layouts.partials.select-enhance')
@include('layouts.partials.date-enhance')
<script src="{{ asset('js/app-core.js') }}"></script>
@include('partials.flash_messages_swal')
@stack('scripts')
@include('layouts.partials.global-esc')
</body>
</html>
