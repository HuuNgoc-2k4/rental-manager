{{-- Thanh điều hướng đáy chỉ có trên mobile. Là phần tử cuối của cột flex (không fixed) nên vùng cuộn main
     tự dừng phía trên nó. Hiển thị trực tiếp toàn bộ mục menu để vào thẳng trong 1 chạm. --}}
@php
    // [route, mẫu routeIs, icon, nhãn, badge]
    $bottomItems = Auth::user()->isAdmin()
        ? [
            ['dashboard', 'dashboard', 'layout-dashboard', 'Tổng quan', 0],
            ['manage.rooms.index', ['manage.rooms.*', 'manage.contracts.documents.*'], 'door-open', 'Phòng trọ', 0],
            ['manage.tenants.index', 'manage.tenants.*', 'contact', 'Thành viên', $pendingApprovalCount ?? 0],
            ['manage.meter-readings.index', ['manage.meter-readings.*', 'manage.invoices.*', 'manage.debts.*', 'manage.contracts.settlement.*'], 'wallet', 'Thu tiền', 0],
            ['manage.payment-accounts.index', ['manage.payment-accounts.*', 'manage.reminders.*', 'admin.users.*'], 'settings', 'Cài đặt', 0]
        ]
        : [
            ['dashboard', 'dashboard', 'door-open', 'Phòng', 0],
            ['member.contract.show', 'member.contract.*', 'file-signature', 'Hợp đồng', 0],
            ['member.invoices.index', 'member.invoices.*', 'receipt-text', 'Phiếu thu', 0],
            ['member.profile.edit', 'member.profile.*', 'id-card', 'Hồ sơ', 0]
        ];
@endphp
<nav class="md:hidden shrink-0 bg-white border-t border-slate-200 pb-safe z-30" aria-label="Điều hướng nhanh">
    <div class="flex">
        @foreach($bottomItems as [$routeName, $pattern, $icon, $label, $badge])
            @php $isActive = request()->routeIs($pattern); @endphp
            <a href="{{ route($routeName) }}" @if($isActive) aria-current="page" @endif
               class="flex-1 min-w-0 flex flex-col items-center justify-center gap-1 h-16 px-0.5 text-[11px] transition-colors {{ $isActive ? 'text-orange-600 font-semibold' : 'text-slate-400 font-medium' }}">
                <span class="relative flex items-center justify-center w-11 h-7 rounded-full {{ $isActive ? 'bg-orange-50' : '' }}">
                    <i data-lucide="{{ $icon }}" class="w-5 h-5"></i>
                    @if($badge > 0)
                        <span class="absolute -top-1 right-0 min-w-[18px] h-[18px] px-1 bg-rose-500 text-white text-[10px] font-bold rounded-full flex items-center justify-center ring-2 ring-white tabular-nums">{{ $badge > 99 ? '99+' : $badge }}</span>
                    @endif
                </span>
                <span class="break-words text-center leading-none">{{ $label }}</span>
            </a>
        @endforeach
    </div>
</nav>
