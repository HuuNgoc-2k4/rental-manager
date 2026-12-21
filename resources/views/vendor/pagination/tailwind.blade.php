@if ($paginator->hasPages())
    <nav role="navigation" aria-label="Phân trang" class="flex items-center justify-between gap-2">
        {{-- Mobile: Trang trước · Trang X/Y · Trang sau --}}
        <div class="flex items-center justify-between gap-2 flex-1 sm:hidden">
            @if ($paginator->onFirstPage())
                <span aria-disabled="true" class="inline-flex items-center justify-center gap-1 min-h-[44px] px-3.5 rounded-lg border border-slate-200/80 bg-slate-50 text-sm font-medium text-slate-300 cursor-not-allowed select-none">
                    <svg class="w-4 h-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m15 18-6-6 6-6"/></svg>
                    <span>Trước</span>
                </span>
            @else
                <a href="{{ $paginator->previousPageUrl() }}" rel="prev" class="inline-flex items-center justify-center gap-1 min-h-[44px] px-3.5 rounded-lg border border-slate-200 bg-white text-sm font-medium text-slate-700 hover:bg-slate-50 hover:border-slate-300 active:scale-[0.98] transition-all">
                    <svg class="w-4 h-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m15 18-6-6 6-6"/></svg>
                    <span>Trước</span>
                </a>
            @endif

            <span class="text-xs font-medium text-slate-500 tabular-nums">
                Trang <b class="text-slate-800">{{ $paginator->currentPage() }}</b>/{{ $paginator->lastPage() }}
            </span>

            @if ($paginator->hasMorePages())
                <a href="{{ $paginator->nextPageUrl() }}" rel="next" class="inline-flex items-center justify-center gap-1 min-h-[44px] px-3.5 rounded-lg border border-slate-200 bg-white text-sm font-medium text-slate-700 hover:bg-slate-50 hover:border-slate-300 active:scale-[0.98] transition-all">
                    <span>Sau</span>
                    <svg class="w-4 h-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m9 18 6-6-6-6"/></svg>
                </a>
            @else
                <span aria-disabled="true" class="inline-flex items-center justify-center gap-1 min-h-[44px] px-3.5 rounded-lg border border-slate-200/80 bg-slate-50 text-sm font-medium text-slate-300 cursor-not-allowed select-none">
                    <span>Sau</span>
                    <svg class="w-4 h-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m9 18 6-6-6-6"/></svg>
                </span>
            @endif
        </div>

        {{-- Desktop: Hiển thị X - Y / Z + các nút số trang --}}
        <div class="hidden sm:flex sm:flex-1 sm:items-center sm:justify-between gap-4">
            <p class="text-xs text-slate-500 tabular-nums">
                @if ($paginator->firstItem())
                    Hiển thị <span class="font-semibold text-slate-700">{{ $paginator->firstItem() }}</span> - <span class="font-semibold text-slate-700">{{ $paginator->lastItem() }}</span> trên <span class="font-semibold text-slate-700">{{ $paginator->total() }}</span> mục
                @else
                    Tổng <span class="font-semibold text-slate-700">{{ $paginator->total() }}</span> mục
                @endif
            </p>

            <div class="inline-flex items-center gap-1">
                {{-- Trang trước --}}
                @if ($paginator->onFirstPage())
                    <span aria-disabled="true" aria-label="Trang trước" class="inline-flex items-center justify-center w-9 h-9 rounded-lg border border-slate-200/80 bg-slate-50 text-slate-300 cursor-not-allowed">
                        <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m15 18-6-6 6-6"/></svg>
                    </span>
                @else
                    <a href="{{ $paginator->previousPageUrl() }}" rel="prev" aria-label="Trang trước" class="inline-flex items-center justify-center w-9 h-9 rounded-lg border border-slate-200 bg-white text-slate-600 hover:bg-slate-50 hover:border-slate-300 hover:text-slate-900 transition-colors">
                        <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m15 18-6-6 6-6"/></svg>
                    </a>
                @endif

                {{-- Danh sách số trang --}}
                @foreach ($elements as $element)
                    @if (is_string($element))
                        <span aria-disabled="true" class="inline-flex items-center justify-center min-w-[36px] h-9 px-2 text-xs font-medium text-slate-400 select-none">{{ $element }}</span>
                    @endif

                    @if (is_array($element))
                        @foreach ($element as $page => $url)
                            @if ($page == $paginator->currentPage())
                                <span aria-current="page" class="inline-flex items-center justify-center min-w-[36px] h-9 px-2.5 rounded-lg border border-teal-700 bg-teal-700 text-xs font-semibold text-white tabular-nums shadow-[0_1px_2px_rgba(15,118,110,0.22)]">
                                    {{ $page }}
                                </span>
                            @else
                                <a href="{{ $url }}" aria-label="Trang {{ $page }}" class="inline-flex items-center justify-center min-w-[36px] h-9 px-2.5 rounded-lg border border-slate-200 bg-white text-xs font-medium text-slate-700 hover:bg-teal-50/70 hover:border-teal-200 hover:text-teal-800 tabular-nums transition-colors">
                                    {{ $page }}
                                </a>
                            @endif
                        @endforeach
                    @endif
                @endforeach

                {{-- Trang sau --}}
                @if ($paginator->hasMorePages())
                    <a href="{{ $paginator->nextPageUrl() }}" rel="next" aria-label="Trang sau" class="inline-flex items-center justify-center w-9 h-9 rounded-lg border border-slate-200 bg-white text-slate-600 hover:bg-slate-50 hover:border-slate-300 hover:text-slate-900 transition-colors">
                        <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m9 18 6-6-6-6"/></svg>
                    </a>
                @else
                    <span aria-disabled="true" aria-label="Trang sau" class="inline-flex items-center justify-center w-9 h-9 rounded-lg border border-slate-200/80 bg-slate-50 text-slate-300 cursor-not-allowed">
                        <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m9 18 6-6-6-6"/></svg>
                    </span>
                @endif
            </div>
        </div>
    </nav>
@endif
