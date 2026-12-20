@php
    $isAdminUser = Auth::user()->isAdmin();

    // [gate, route, mẫu routeIs, icon, nhãn, badge]
    $navEntries = [
        [null, 'dashboard', 'dashboard', $isAdminUser ? 'layout-dashboard' : 'door-open', $isAdminUser ? 'Tổng quan' : 'Phòng của tôi', 0],
        ['access-member-portal', 'member.contract.show', 'member.contract.*', 'file-signature', 'Hợp đồng thuê', 0],
        ['access-member-portal', 'member.invoices.index', 'member.invoices.*', 'receipt-text', 'Phiếu thu', 0],
        ['access-member-portal', 'member.profile.edit', 'member.profile.*', 'id-card', 'Hồ sơ', 0],
        // Hợp đồng thao tác trong chi tiết phòng nên trang hợp đồng cũng sáng mục Phòng trọ
        ['manage-rental', 'manage.rooms.index', ['manage.rooms.*', 'manage.contracts.documents.*'], 'door-open', 'Phòng trọ', 0],
        ['manage-rental', 'manage.tenants.index', 'manage.tenants.*', 'contact', 'Thành viên', $pendingApprovalCount ?? 0],
        // Chốt chỉ số, phiếu thu, công nợ là một quy trình hàng tháng nên gộp một mục (tab ở đầu trang)
        ['manage-rental', 'manage.meter-readings.index', ['manage.meter-readings.*', 'manage.invoices.*', 'manage.debts.*', 'manage.contracts.settlement.*'], 'wallet', 'Thu tiền', 0],
        ['manage-rental', 'manage.payment-accounts.index', ['manage.payment-accounts.*', 'manage.reminders.*', 'admin.users.*'], 'settings', 'Cài đặt', 0]
    ];
@endphp

<div id="sidebar-overlay" onclick="window.toggleMobileSidebar()"
     class="hidden md:hidden fixed inset-0 z-40 bg-slate-900/40 opacity-0 transition-opacity duration-300"></div>

<aside id="app-sidebar"
       class="fixed md:static inset-y-0 left-0 z-50 w-64 md:w-56 bg-white border-r border-slate-200/80 flex flex-col shrink-0
              -translate-x-full md:translate-x-0 transition-transform duration-300 ease-in-out">
    <div class="h-14 flex items-center gap-2 px-4 border-b border-slate-200/80 shrink-0">
        <a href="{{ route('dashboard') }}" class="flex items-center gap-2.5 min-w-0 flex-1">
            <span class="w-8 h-8 rounded-lg bg-indigo-600 flex items-center justify-center shrink-0">
                <i data-lucide="home" class="w-4 h-4 text-white"></i>
            </span>
            <span class="font-bold text-slate-900 tracking-tight break-words min-w-0">Nhà cho thuê</span>
        </a>
        <button type="button" onclick="window.toggleMobileSidebar()" aria-label="Đóng menu"
                class="md:hidden btn-icon text-slate-400 hover:text-slate-700 hover:bg-slate-100">
            <i data-lucide="x" class="w-5 h-5"></i>
        </button>
    </div>

    <nav class="flex-1 overflow-y-auto px-2.5 py-3 space-y-0.5 pb-safe">
        @foreach($navEntries as [$gate, $routeName, $pattern, $icon, $label, $badge])
            @continue($gate !== null && !Gate::allows($gate))
            @php $isActive = request()->routeIs($pattern); @endphp
            <a href="{{ route($routeName) }}"
               class="flex items-center gap-2.5 min-h-[42px] px-3 rounded-lg text-sm transition-colors {{ $isActive ? 'bg-indigo-50/90 text-indigo-700 font-semibold' : 'text-slate-600 font-medium hover:bg-slate-50 hover:text-slate-900' }}">
                <i data-lucide="{{ $icon }}" class="w-[18px] h-[18px] shrink-0 {{ $isActive ? 'text-indigo-600' : 'text-slate-400' }}"></i>
                <span class="flex-1 min-w-0 break-words">{{ $label }}</span>
                @if($badge > 0)
                    <span class="min-w-[20px] h-5 px-1.5 rounded-full bg-rose-500 text-white text-[11px] font-bold flex items-center justify-center tabular-nums">{{ $badge > 99 ? '99+' : $badge }}</span>
                @endif
            </a>
        @endforeach
    </nav>
</aside>
