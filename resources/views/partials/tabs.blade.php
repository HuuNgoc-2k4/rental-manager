{{--
    Thanh tab dạng link giữa các trang cùng một nhóm chức năng (Thu tiền, Cài đặt).

    @param array $tabs  [[routeName, mẫu routeIs, nhãn, badge?]]
--}}
<nav class="border-b border-slate-200 mb-4 sm:mb-5 -mx-3.5 px-3.5 sm:mx-0 sm:px-0 overflow-x-auto overflow-y-hidden" aria-label="Chuyển mục">
    <div class="flex">
        @foreach($tabs as $tab)
            @php $isActive = request()->routeIs($tab[1]); @endphp
            <a href="{{ route($tab[0]) }}" class="tab {{ $isActive ? 'tab-active' : 'tab-idle' }}" @if($isActive) aria-current="page" @endif>
                {{ $tab[2] }}
                @if(($tab[3] ?? 0) > 0)
                    <span class="min-w-[18px] h-[18px] px-1 rounded-full bg-rose-500 text-white text-[10px] font-bold flex items-center justify-center tabular-nums">{{ $tab[3] }}</span>
                @endif
            </a>
        @endforeach
    </div>
</nav>
