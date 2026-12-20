@if(isset($breadcrumbs) && count($breadcrumbs) > 0)
    <nav class="mb-2 sm:mb-3" aria-label="Breadcrumb">
        @php $parentCrumb = count($breadcrumbs) > 1 ? $breadcrumbs[count($breadcrumbs) - 2] : null; @endphp
        @if($parentCrumb)
            <a href="{{ $parentCrumb['url'] }}"
               class="sm:hidden inline-flex items-center gap-1 min-h-[40px] -my-1.5 text-sm font-medium text-indigo-600">
                <i data-lucide="chevron-left" class="w-4 h-4 shrink-0"></i>
                <span class="break-words">{{ $parentCrumb['name'] }}</span>
            </a>
        @endif

        <ol class="hidden sm:flex flex-wrap items-center gap-y-1 text-xs">
            @foreach($breadcrumbs as $breadcrumb)
                <li class="inline-flex items-center min-w-0">
                    @if(!$loop->first)
                        <i data-lucide="chevron-right" class="w-3.5 h-3.5 text-slate-300 mx-1 shrink-0"></i>
                    @endif

                    @if($loop->last)
                        <span class="font-medium text-slate-500 break-words">{{ $breadcrumb['name'] }}</span>
                    @else
                        <a href="{{ $breadcrumb['url'] }}" class="font-medium text-slate-500 hover:text-indigo-600 transition-colors break-words">
                            {{ $breadcrumb['name'] }}
                        </a>
                    @endif
                </li>
            @endforeach
        </ol>
    </nav>
@endif
