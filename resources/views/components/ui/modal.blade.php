@props([
    'id',
    'title',
    'titleId' => null,
    'size' => 'max-w-lg',
    'formAction' => null,
    'formMethod' => 'POST',
    'formId' => null,
    'enctype' => null
])
<div id="{{ $id }}" data-close-fn="closeActiveModal" onclick="if (event.target === this) window.closeOverlay('{{ $id }}')"
     class="hidden fixed inset-0 z-50 bg-slate-900/45 backdrop-blur-[1px] opacity-0 transition-opacity duration-200 flex items-end sm:items-center justify-center sm:p-4">
    @if($formAction)
        <form @if($formId) id="{{ $formId }}" @endif method="{{ strtoupper($formMethod) === 'GET' ? 'GET' : 'POST' }}" action="{{ $formAction }}"
              @if($enctype) enctype="{{ $enctype }}" @endif onsubmit="window.showGlobalLoading()" data-panel
              class="bg-white rounded-t-2xl sm:rounded-2xl w-full {{ $size }} max-h-[92dvh] flex flex-col shadow-2xl scale-95 transition-transform duration-200 pb-safe overflow-hidden">
            @csrf
            @if(!in_array(strtoupper($formMethod), ['GET', 'POST'], true))
                @method($formMethod)
            @endif
    @else
        <div data-panel class="bg-white rounded-t-2xl sm:rounded-2xl w-full {{ $size }} max-h-[92dvh] flex flex-col shadow-2xl scale-95 transition-transform duration-200 pb-safe overflow-hidden">
    @endif

            <div class="sm:hidden flex justify-center pt-2 pb-0.5 bg-white shrink-0">
                <span class="w-10 h-1 rounded-full bg-slate-200"></span>
            </div>
            @include('partials.modal-header', ['modalId' => $id, 'title' => $title, 'titleId' => $titleId])

            <div class="flex-1 overflow-y-auto thin-scroll p-5 sm:p-6 space-y-4">
                {{ $slot }}
            </div>

            @if(isset($footer))
                <div class="px-5 sm:px-6 py-3.5 border-t border-slate-100 bg-slate-50/60 grid grid-cols-2 sm:flex sm:justify-end gap-2 shrink-0">
                    {{ $footer }}
                </div>
            @endif

    @if($formAction)
        </form>
    @else
        </div>
    @endif
</div>
