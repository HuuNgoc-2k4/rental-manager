@php
    $actionTotal = $actionCenter['total'] ?? ($pendingApprovalCount ?? 0);
    $contractBadge = ($actionCenter['counts']['contract_issues'] ?? 0);
    $debtBadge = ($actionCenter['counts']['overdue_debts'] ?? 0) + ($actionCenter['counts']['unsettled'] ?? 0);

    // Nhóm menu theo mô hình tư duy vận hành nhà trọ
    $navGroups = [
        [
            'label' => 'Điều hành',
            'items' => [
                [null, 'dashboard', 'dashboard', 'layout-dashboard', 'Tổng quan', 0],
                ['manage-rental', 'manage.reports.index', 'manage.reports.*', 'bar-chart-3', 'Báo cáo', 0]
            ]
        ],
        [
            'label' => 'Tài sản & Cư dân',
            'items' => [
                ['manage-rental', 'manage.rooms.index', ['manage.rooms.*'], 'door-open', 'Nhà & Phòng', 0],
                ['manage-rental', Route::has('manage.contracts.index') ? 'manage.contracts.index' : 'manage.rooms.index', ['manage.contracts.index', 'manage.contracts.documents.*'], 'file-signature', 'Hợp đồng', $contractBadge],
                ['manage-rental', 'manage.tenants.index', 'manage.tenants.*', 'users', 'Cư dân', $pendingApprovalCount ?? 0]
            ]
        ],
        [
            'label' => 'Tài chính',
            'items' => [
                ['manage-rental', 'manage.meter-readings.index', ['manage.meter-readings.*', 'manage.invoices.*', 'manage.debts.*', 'manage.contracts.settlement.*'], 'wallet', 'Thu tiền tháng', $debtBadge]
            ]
        ],
        [
            'label' => 'Hệ thống',
            'items' => [
                ['manage-rental', 'manage.payment-accounts.index', ['manage.payment-accounts.*', 'manage.reminders.*', 'admin.users.*'], 'settings', 'Cài đặt', 0]
            ]
        ]
    ];
@endphp

<div id="sidebar-overlay" onclick="window.toggleMobileSidebar()"
     class="hidden md:hidden fixed inset-0 z-40 bg-slate-900/40 opacity-0 transition-opacity duration-300"></div>

<aside id="app-sidebar"
       class="fixed md:static inset-y-0 left-0 z-50 w-64 bg-white border-r border-slate-200/85 flex flex-col shrink-0
              -translate-x-full md:translate-x-0 transition-transform duration-300 ease-in-out">
    <div class="sidebar-brand-wrap h-14 flex items-center gap-2.5 px-4 border-b border-slate-200/80 shrink-0">
        <a href="{{ route('dashboard') }}" class="sidebar-brand-link flex items-center gap-2.5 min-w-0 flex-1" title="Nhà cho thuê">
            <x-ui.brand-logo size="w-8 h-8" class="shadow-[0_1px_2px_rgba(15,118,110,0.3)] rounded-lg" />
            <span class="sidebar-brand-text min-w-0">
                <span class="block text-sm font-bold text-slate-900 tracking-tight leading-tight">Nhà cho thuê</span>
                <span class="block text-[11px] text-slate-400 leading-tight">Quản lý vận hành</span>
            </span>
        </a>
        <button type="button" onclick="window.toggleMobileSidebar()" aria-label="Đóng menu"
                class="md:hidden btn-icon text-slate-400 hover:text-slate-700 hover:bg-slate-100">
            <i data-lucide="x" class="w-5 h-5"></i>
        </button>
    </div>

    <nav class="sidebar-nav flex-1 overflow-y-auto thin-scroll px-2.5 py-3 flex flex-col gap-4 pb-safe" aria-label="Điều hướng chính">
        @foreach($navGroups as $group)
            <div class="sidebar-group space-y-0.5">
                <p class="sidebar-group-label px-3 pb-1 text-[11px] font-semibold text-slate-400">{{ $group['label'] }}</p>
                @foreach($group['items'] as [$gate, $routeName, $pattern, $icon, $label, $badge])
                    @continue($gate !== null && !Gate::allows($gate))
                    @php $isActive = request()->routeIs($pattern); @endphp
                    <a href="{{ route($routeName) }}" title="{{ $label }}" @if($isActive) aria-current="page" @endif
                       class="sidebar-nav-link relative flex items-center gap-2.5 min-h-[40px] px-3 rounded-lg text-sm transition-colors {{ $isActive ? 'bg-teal-50 text-teal-800 font-semibold' : 'text-slate-600 font-medium hover:bg-slate-50 hover:text-slate-900' }}">
                        <i data-lucide="{{ $icon }}" class="w-[18px] h-[18px] shrink-0 {{ $isActive ? 'text-teal-700' : 'text-slate-400' }}"></i>
                        <span class="sidebar-label flex-1 min-w-0 break-words">{{ $label }}</span>
                        @if($badge > 0)
                            <span class="sidebar-badge-full min-w-[20px] h-5 px-1.5 rounded-full bg-rose-500 text-white text-[11px] font-bold flex items-center justify-center tabular-nums">{{ $badge > 99 ? '99+' : $badge }}</span>
                            <span class="sidebar-badge-dot hidden absolute top-2 right-3 w-2 h-2 rounded-full bg-rose-500 ring-2 ring-white"></span>
                        @endif
                    </a>
                @endforeach
            </div>
        @endforeach
    </nav>

    <div class="hidden md:flex items-center justify-end px-2.5 py-2 border-t border-slate-100 shrink-0">
        <button type="button" onclick="window.toggleSidebarCollapse()" aria-label="Thu gọn thanh bên" title="Thu gọn hoặc mở rộng thanh bên"
                class="btn-icon w-full justify-center text-slate-400 hover:text-slate-700 hover:bg-slate-100">
            <i data-lucide="panel-left-close" class="sidebar-collapse-icon w-4 h-4 transition-transform duration-200"></i>
        </button>
    </div>
</aside>
