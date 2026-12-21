@props([
    'steps' => []
])
<nav class="mb-3.5 sm:mb-5 -mx-3.5 px-3.5 sm:mx-0 sm:px-0 overflow-x-auto overflow-y-hidden" aria-label="Quy trình thu tiền">
    <div class="inline-flex sm:flex items-center gap-1.5 border-b border-slate-200/90 min-w-full">
        @foreach($steps as $index => $step)
            @php
                $isActive = request()->routeIs($step['pattern']);
                $count = (int) ($step['badge'] ?? 0);
                $badgeTone = $step['badgeTone'] ?? 'bg-slate-200 text-slate-700';
            @endphp
            <a href="{{ $step['url'] }}" @if($isActive) aria-current="page" @endif
               class="tab {{ $isActive ? 'tab-active' : 'tab-idle' }} gap-2">
                <span class="w-5 h-5 rounded-full text-[11px] font-bold inline-flex items-center justify-center shrink-0 tabular-nums {{ $isActive ? 'bg-teal-700 text-white' : 'bg-slate-100 text-slate-500' }}">
                    {{ $index + 1 }}
                </span>
                <span>{{ $step['label'] }}</span>
                @if($count > 0)
                    <span class="min-w-[20px] h-5 px-1.5 rounded-full text-[11px] font-bold inline-flex items-center justify-center tabular-nums {{ $isActive ? 'bg-teal-50 text-teal-800' : $badgeTone }}">
                        {{ $count > 99 ? '99+' : $count }}
                    </span>
                @endif
            </a>
        @endforeach
    </div>
</nav>
