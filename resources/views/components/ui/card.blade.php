@props([
    'title' => null,
    'subtitle' => null,
    'padded' => true,
    'overflow' => false
])
<div {{ $attributes->class(['card', 'overflow-hidden' => $overflow]) }}>
    @if($title || isset($header) || isset($actions))
        <div class="card-header">
            <div class="min-w-0 flex-1">
                @if(isset($header))
                    {{ $header }}
                @else
                    <h2 class="section-title break-words">{{ $title }}</h2>
                    @if($subtitle)
                        <p class="text-xs text-slate-500 mt-0.5 break-words">{{ $subtitle }}</p>
                    @endif
                @endif
            </div>
            @if(isset($actions))
                <div class="flex items-center gap-2 shrink-0">{{ $actions }}</div>
            @endif
        </div>
    @endif

    <div @class(['p-3.5 sm:p-5' => $padded])>
        {{ $slot }}
    </div>

    @if(isset($footer))
        <div class="px-4 py-3 border-t border-slate-100 bg-slate-50/50">
            {{ $footer }}
        </div>
    @endif
</div>
