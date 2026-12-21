@props([
    'id',
    'title' => '',
    'titleId' => null,
    'subtitleId' => null,
    'avatarId' => null,
    'width' => 'w-full sm:w-[460px] lg:w-[540px]'
])
<div id="{{ $id }}" data-drawer-overlay data-close-fn="closeActiveDrawer" onclick="if (event.target === this) window.closeOverlay('{{ $id }}')"
     class="hidden fixed inset-0 z-[100] bg-slate-900/45 backdrop-blur-[1px] opacity-0 transition-opacity duration-200">
    <div data-panel class="absolute right-0 top-0 h-full {{ $width }} max-w-full bg-white shadow-2xl z-[101] translate-x-full transition-transform duration-300 ease-in-out flex flex-col">
        <div class="px-5 py-3.5 border-b border-slate-200/80 flex items-center gap-3 bg-white shrink-0">
            @if($avatarId)
                <span id="{{ $avatarId }}" class="shrink-0"></span>
            @endif
            <div class="min-w-0 flex-1">
                <h3 @if($titleId) id="{{ $titleId }}" @endif class="text-base font-bold text-slate-900 break-words min-w-0">{{ $title }}</h3>
                @if($subtitleId)
                    <p id="{{ $subtitleId }}" class="text-xs text-slate-500 break-words mt-0.5"></p>
                @endif
            </div>
            <button type="button" onclick="window.closeOverlay('{{ $id }}')" aria-label="Đóng"
                    class="btn-icon -mr-1 text-slate-400 hover:text-slate-700 hover:bg-slate-100">
                <i data-lucide="x" class="w-5 h-5"></i>
            </button>
        </div>

        <div class="flex-1 overflow-y-auto thin-scroll">
            {{ $slot }}
        </div>

        @if(isset($footer))
            <div class="px-5 py-3.5 border-t border-slate-200/80 bg-white shrink-0 flex items-center gap-2 pb-safe">
                {{ $footer }}
            </div>
        @endif
    </div>
</div>
