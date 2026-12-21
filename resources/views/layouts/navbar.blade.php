@php
    $currentUser = Auth::user();
    $roleEnum = $currentUser->roleEnum();
    $isAdminNav = $currentUser->isAdmin();
    $actionItems = $actionCenter['items'] ?? [];
    $actionTotal = $actionCenter['total'] ?? ($pendingApprovalCount ?? 0);
    $memberLinks = [
        ['dashboard', 'dashboard', 'door-open', 'Phòng của tôi'],
        ['member.invoices.index', 'member.invoices.*', 'receipt-text', 'Phiếu thu'],
        ['member.contract.show', 'member.contract.*', 'file-signature', 'Hợp đồng'],
        ['member.profile.edit', 'member.profile.*', 'id-card', 'Hồ sơ']
    ];
@endphp
<header class="h-14 bg-white border-b border-slate-200/85 flex items-center justify-between gap-2.5 px-3.5 sm:px-6 z-30 relative shrink-0">
    @if($isAdminNav)
        {{-- Mobile brand + Desktop Command Search --}}
        <div class="flex items-center gap-2.5 flex-1 min-w-0">
            <a href="{{ route('dashboard') }}" class="md:hidden flex items-center gap-2 min-w-0">
                <x-ui.brand-logo size="w-8 h-8" />
                <span class="font-bold text-slate-900 tracking-tight break-words min-w-0">Nhà cho thuê</span>
            </a>

            <button type="button" onclick="window.openCommandSearch()"
                    class="hidden md:flex items-center gap-2.5 w-full max-w-sm h-9 px-3 rounded-lg bg-slate-50 border border-slate-200/90 text-sm text-slate-400 hover:border-slate-300 hover:bg-slate-100/70 transition-colors">
                <i data-lucide="search" class="w-4 h-4 text-slate-400 shrink-0"></i>
                <span class="flex-1 text-left truncate">Tìm phòng, cư dân, phiếu thu...</span>
                <kbd class="px-1.5 py-0.5 text-[10px] font-semibold text-slate-400 bg-white rounded border border-slate-200">Ctrl K</kbd>
            </button>
        </div>
    @else
        {{-- Resident Companion Topbar (Desktop: brand + 4 links) --}}
        <div class="flex items-center gap-6 flex-1 min-w-0 max-w-5xl mx-auto">
            <a href="{{ route('dashboard') }}" class="flex items-center gap-2 shrink-0">
                <x-ui.brand-logo size="w-8 h-8" />
                <span class="font-bold text-slate-900 tracking-tight">Nhà cho thuê</span>
            </a>

            <nav class="hidden md:flex items-center gap-1" aria-label="Điều hướng khách thuê">
                @foreach($memberLinks as [$routeName, $pattern, $icon, $label])
                    @php $isActive = request()->routeIs($pattern); @endphp
                    <a href="{{ route($routeName) }}" @if($isActive) aria-current="page" @endif
                       class="inline-flex items-center gap-1.5 h-9 px-3 rounded-lg text-sm transition-colors {{ $isActive ? 'bg-teal-50 text-teal-800 font-semibold' : 'text-slate-600 font-medium hover:bg-slate-100/80 hover:text-slate-900' }}">
                        <i data-lucide="{{ $icon }}" class="w-4 h-4 {{ $isActive ? 'text-teal-700' : 'text-slate-400' }}"></i>
                        <span>{{ $label }}</span>
                    </a>
                @endforeach
            </nav>
        </div>
    @endif

    <div class="flex items-center gap-1 sm:gap-2 shrink-0">
        @if($isAdminNav)
            <button type="button" onclick="window.openCommandSearch()" aria-label="Tìm nhanh"
                    class="md:hidden btn-icon text-slate-500 hover:text-slate-900 hover:bg-slate-100">
                <i data-lucide="search" class="w-4 h-4"></i>
            </button>

            {{-- Trung tâm việc cần xử lý (Action Center) --}}
            <div class="relative" id="action-center-wrap">
                <button type="button" onclick="window.toggleActionCenter()" aria-label="Việc cần xử lý" aria-haspopup="true"
                        class="relative btn-icon text-slate-500 hover:text-slate-900 hover:bg-slate-100">
                    <i data-lucide="bell" class="w-[18px] h-[18px]"></i>
                    @if($actionTotal > 0)
                        <span class="absolute top-1.5 right-1.5 min-w-[16px] h-4 px-1 rounded-full bg-rose-500 text-white text-[10px] font-bold flex items-center justify-center ring-2 ring-white tabular-nums">
                            {{ $actionTotal > 99 ? '99+' : $actionTotal }}
                        </span>
                    @endif
                </button>

                <div id="action-center-panel"
                     class="hidden fixed inset-x-3 top-[60px] sm:absolute sm:inset-x-auto sm:right-0 sm:top-full sm:mt-1.5 sm:w-96 bg-white rounded-2xl shadow-xl border border-slate-200 overflow-hidden z-50">
                    <div class="px-4 py-3 bg-slate-50/80 border-b border-slate-100 flex items-center justify-between gap-2">
                        <p class="text-sm font-bold text-slate-900">Việc cần xử lý</p>
                        @if($actionTotal > 0)
                            <span class="badge bg-rose-50 text-rose-700 ring-rose-600/20 tabular-nums">{{ $actionTotal }} mục</span>
                        @endif
                    </div>
                    <div class="max-h-80 overflow-y-auto thin-scroll divide-y divide-slate-100">
                        @forelse($actionItems as $item)
                            <a href="{{ $item['url'] }}" class="flex items-start gap-3 px-4 py-3 hover:bg-slate-50 transition-colors">
                                <span class="w-2 h-2 rounded-full mt-1.5 shrink-0 {{ $item['dot'] }}"></span>
                                <span class="min-w-0 flex-1">
                                    <span class="block text-sm font-semibold text-slate-800 break-words">{{ $item['title'] }}</span>
                                    <span class="block text-xs text-slate-500 break-words mt-0.5">{{ $item['sub'] }}</span>
                                </span>
                                <i data-lucide="chevron-right" class="w-4 h-4 text-slate-300 mt-0.5 shrink-0"></i>
                            </a>
                        @empty
                            <div class="py-8 px-4 text-center">
                                <i data-lucide="check-check" class="w-6 h-6 text-emerald-500 mx-auto mb-1.5"></i>
                                <p class="text-sm font-medium text-slate-600">Mọi việc đều ổn</p>
                                <p class="text-xs text-slate-400 mt-0.5">Không có mục chờ duyệt hay quá hạn.</p>
                            </div>
                        @endforelse
                    </div>
                </div>
            </div>
        @endif

        <div class="relative" id="user-menu">
            <button type="button" onclick="window.toggleUserMenu()" aria-label="Tài khoản" aria-haspopup="true"
                    class="flex items-center gap-2 min-h-[44px] pl-1 pr-1 sm:pr-2.5 rounded-lg hover:bg-slate-100/80 transition-colors">
                @include('partials.avatar', ['name' => $currentUser->name, 'size' => 'w-8 h-8 text-xs'])
                <span class="hidden sm:block text-left min-w-0 max-w-[13rem]">
                    <span class="block text-sm font-semibold text-slate-800 break-words leading-tight">{{ $currentUser->name }}</span>
                    <span class="block text-[11px] text-slate-500 leading-tight">{{ $roleEnum?->label() }}</span>
                </span>
                <i data-lucide="chevron-down" class="hidden sm:block w-4 h-4 text-slate-400"></i>
            </button>

            <div id="user-menu-panel"
                 class="hidden fixed inset-x-3 top-[60px] sm:absolute sm:inset-x-auto sm:right-0 sm:top-full sm:mt-1.5 sm:w-72 bg-white rounded-2xl shadow-xl border border-slate-200 overflow-hidden z-50">
                <div class="p-3.5 bg-slate-50/70 border-b border-slate-100 flex items-center gap-3">
                    @include('partials.avatar', ['name' => $currentUser->name, 'size' => 'w-10 h-10 text-xs'])
                    <div class="min-w-0">
                        <p class="text-sm font-semibold text-slate-900 break-words">{{ $currentUser->name }}</p>
                        <p class="text-xs text-slate-500 break-words">{{ $currentUser->email ?? $currentUser->phone }}</p>
                        @if($roleEnum)
                            <span class="badge mt-1.5 {{ $roleEnum->color() }}">{{ $roleEnum->label() }}</span>
                        @endif
                    </div>
                </div>
                <div class="p-1.5">
                    @can('access-member-portal')
                        <a href="{{ route('member.profile.edit') }}" class="flex items-center gap-2.5 min-h-[42px] px-3 rounded-lg text-sm font-medium text-slate-700 hover:bg-slate-50">
                            <i data-lucide="id-card" class="w-4 h-4 text-slate-400"></i> Hồ sơ của tôi
                        </a>
                    @endcan
                    <a href="{{ route('password.edit') }}" class="flex items-center gap-2.5 min-h-[42px] px-3 rounded-lg text-sm font-medium text-slate-700 hover:bg-slate-50">
                        <i data-lucide="key-round" class="w-4 h-4 text-slate-400"></i> Đổi mật khẩu
                    </a>
                    <div class="my-1 border-t border-slate-100"></div>
                    <button type="button" onclick="window.confirmLogout()" class="w-full flex items-center gap-2.5 min-h-[42px] px-3 rounded-lg text-sm font-medium text-rose-600 hover:bg-rose-50">
                        <i data-lucide="log-out" class="w-4 h-4"></i> Đăng xuất
                    </button>
                </div>
            </div>
        </div>
        <form action="{{ route('logout') }}" method="POST" id="logout-form" class="hidden">@csrf</form>
    </div>
</header>
