{{-- Thanh điều hướng đáy chỉ có trên mobile. Là phần tử cuối cột flex (không fixed) nên vùng cuộn main dừng ngay trên nó. --}}
@php
    $isAdminBottom = Auth::user()->isAdmin();
    $moreActive = $isAdminBottom && request()->routeIs([
        'manage.contracts.index', 'manage.contracts.documents.*',
        'manage.reports.*', 'manage.payment-accounts.*', 'manage.reminders.*', 'admin.users.*'
    ]);
    $bottomItems = $isAdminBottom
        ? [
            ['route', 'dashboard', 'dashboard', 'layout-dashboard', 'Tổng quan', 0],
            ['route', 'manage.rooms.index', 'manage.rooms.*', 'door-open', 'Phòng', 0],
            ['route', 'manage.meter-readings.index', ['manage.meter-readings.*', 'manage.invoices.*', 'manage.debts.*', 'manage.contracts.settlement.*'], 'wallet', 'Thu tiền', 0],
            ['route', 'manage.tenants.index', 'manage.tenants.*', 'users', 'Cư dân', $pendingApprovalCount ?? 0],
            ['sheet', 'mobile-more-sheet', $moreActive, 'grid-2x2', 'Thêm', ($actionCenter['counts']['contract_issues'] ?? 0)]
        ]
        : [
            ['route', 'dashboard', 'dashboard', 'door-open', 'Phòng', 0],
            ['route', 'member.invoices.index', 'member.invoices.*', 'receipt-text', 'Phiếu thu', 0],
            ['route', 'member.contract.show', 'member.contract.*', 'file-signature', 'Hợp đồng', 0],
            ['route', 'member.profile.edit', 'member.profile.*', 'id-card', 'Hồ sơ', 0]
        ];
@endphp
<nav class="md:hidden shrink-0 bg-white border-t border-slate-200/90 pb-safe z-30" aria-label="Điều hướng nhanh">
    <div class="flex">
        @foreach($bottomItems as [$kind, $target, $pattern, $icon, $label, $badge])
            @php $isActive = $kind === 'sheet' ? (bool) $pattern : request()->routeIs($pattern); @endphp
            @if($kind === 'sheet')
                <button type="button" onclick="window.openOverlay('{{ $target }}')"
                        class="flex-1 min-w-0 flex flex-col items-center justify-center gap-1 h-16 px-0.5 text-[11px] transition-colors {{ $isActive ? 'text-teal-700 font-semibold' : 'text-slate-400 font-medium' }}">
                    <span class="relative flex items-center justify-center w-11 h-7 rounded-full {{ $isActive ? 'bg-teal-50' : '' }}">
                        <i data-lucide="{{ $icon }}" class="w-5 h-5"></i>
                        @if($badge > 0)
                            <span class="absolute -top-0.5 right-0.5 min-w-[17px] h-[17px] px-1 bg-rose-500 text-white text-[10px] font-bold rounded-full flex items-center justify-center ring-2 ring-white tabular-nums">{{ $badge > 99 ? '99+' : $badge }}</span>
                        @endif
                    </span>
                    <span class="break-words text-center leading-none">{{ $label }}</span>
                </button>
            @else
                <a href="{{ route($target) }}" @if($isActive) aria-current="page" @endif
                   class="flex-1 min-w-0 flex flex-col items-center justify-center gap-1 h-16 px-0.5 text-[11px] transition-colors {{ $isActive ? 'text-teal-700 font-semibold' : 'text-slate-400 font-medium' }}">
                    <span class="relative flex items-center justify-center w-11 h-7 rounded-full {{ $isActive ? 'bg-teal-50' : '' }}">
                        <i data-lucide="{{ $icon }}" class="w-5 h-5"></i>
                        @if($badge > 0)
                            <span class="absolute -top-0.5 right-0.5 min-w-[17px] h-[17px] px-1 bg-rose-500 text-white text-[10px] font-bold rounded-full flex items-center justify-center ring-2 ring-white tabular-nums">{{ $badge > 99 ? '99+' : $badge }}</span>
                        @endif
                    </span>
                    <span class="break-words text-center leading-none">{{ $label }}</span>
                </a>
            @endif
        @endforeach
    </div>
</nav>
