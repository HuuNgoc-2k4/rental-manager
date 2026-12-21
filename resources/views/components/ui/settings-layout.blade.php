{{-- Bố cục chia 2 cột cho khu Cài đặt: sidebar phụ trái trên desktop, thanh pill trượt trên mobile. --}}
@php
    $settingsNav = [
        ['manage.payment-accounts.index', 'manage.payment-accounts.*', 'landmark', 'Nhận tiền & SePay', 'Ngân hàng, VietQR, đối soát'],
        ['manage.reminders.index', 'manage.reminders.*', 'bell-ring', 'Nhắc tự động', 'Lịch gửi Email và Telegram'],
        ['admin.users.index', 'admin.users.*', 'shield-check', 'Người dùng', 'Tài khoản và phân quyền']
    ];
@endphp
<div class="grid grid-cols-1 lg:grid-cols-12 gap-5 items-start">
    <aside class="lg:col-span-3 lg:sticky lg:top-0">
        {{-- Mobile pill tabs --}}
        <nav class="lg:hidden flex items-center gap-1.5 overflow-x-auto -mx-3.5 px-3.5 sm:mx-0 sm:px-0 pb-1" aria-label="Mục cài đặt">
            @foreach($settingsNav as [$routeName, $pattern, $icon, $label])
                @php $isActive = request()->routeIs($pattern); @endphp
                <a href="{{ route($routeName) }}" @if($isActive) aria-current="page" @endif
                   class="chip {{ $isActive ? 'chip-active' : 'chip-idle' }}">
                    <i data-lucide="{{ $icon }}" class="w-3.5 h-3.5 shrink-0"></i>
                    <span>{{ $label }}</span>
                </a>
            @endforeach
        </nav>

        {{-- Desktop vertical settings menu --}}
        <nav class="hidden lg:block card p-2 space-y-1" aria-label="Mục cài đặt">
            @foreach($settingsNav as [$routeName, $pattern, $icon, $label, $desc])
                @php $isActive = request()->routeIs($pattern); @endphp
                <a href="{{ route($routeName) }}" @if($isActive) aria-current="page" @endif
                   class="flex items-start gap-3 px-3 py-2.5 rounded-lg transition-colors {{ $isActive ? 'bg-teal-50 text-teal-900' : 'text-slate-600 hover:bg-slate-50 hover:text-slate-900' }}">
                    <i data-lucide="{{ $icon }}" class="w-4 h-4 mt-0.5 shrink-0 {{ $isActive ? 'text-teal-700' : 'text-slate-400' }}"></i>
                    <span class="min-w-0">
                        <span class="block text-sm {{ $isActive ? 'font-semibold' : 'font-medium' }}">{{ $label }}</span>
                        <span class="block text-[11px] {{ $isActive ? 'text-teal-700/80' : 'text-slate-400' }} mt-0.5">{{ $desc }}</span>
                    </span>
                </a>
            @endforeach
        </nav>
    </aside>

    <div class="lg:col-span-9 min-w-0">
        {{ $slot }}
    </div>
</div>
