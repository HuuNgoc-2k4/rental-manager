{{--
    Biểu đồ cột chồng chi phí các kỳ gần nhất của hợp đồng đang thuê (thuần Tailwind, không thư viện).

    @param array $trend  từ InvoiceService::getTrend, kỳ cũ nhất trước
--}}
@php
    $shortVnd = function (int $amount): string {
        if ($amount >= 1000000) {
            return rtrim(rtrim(number_format($amount / 1000000, 1, ',', ''), '0'), ',').'tr';
        }

        return $amount >= 1000 ? round($amount / 1000).'k' : (string) $amount;
    };
    $vnd = fn ($amount) => number_format((int) $amount, 0, ',', '.').' đ';
    $segments = [
        'rent' => ['Tiền phòng', 'bg-indigo-600'],
        'electric' => ['Điện', 'bg-amber-400'],
        'water' => ['Nước', 'bg-sky-400'],
        'other' => ['Dịch vụ và khác', 'bg-slate-300']
    ];
    $periods = collect($trend);
    $maxTotal = max(1, (int) $periods->max('total'));
    $average = (int) round($periods->avg('total'));
    $last = $periods->last();
    $previous = $periods->count() > 1 ? $periods->slice(-2, 1)->first() : null;
    $delta = ($previous && $previous['total'] > 0) ? (int) round(($last['total'] - $previous['total']) / $previous['total'] * 100) : null;
@endphp
<div class="card p-4 sm:p-5">
    <div class="flex items-start justify-between gap-3">
        <div class="min-w-0">
            <h2 class="font-bold text-slate-900">Chi phí theo kỳ</h2>
            @if($periods->isNotEmpty())
                <p class="text-xs text-slate-500 break-words">
                    Kỳ {{ $last['label'] }}: <b class="text-slate-700">{{ $vnd($last['total']) }}</b>
                    @if($delta !== null && $delta !== 0)
                        <span class="font-semibold {{ $delta > 0 ? 'text-rose-600' : 'text-emerald-600' }}">{{ $delta > 0 ? 'tăng' : 'giảm' }} {{ abs($delta) }}%</span> so với kỳ trước
                    @endif
                </p>
            @endif
        </div>
        @if($periods->isNotEmpty())
            <div class="text-right shrink-0">
                <p class="text-xs text-slate-500">Trung bình</p>
                <p class="text-sm font-bold text-slate-900 tabular-nums">{{ $shortVnd($average) }}/kỳ</p>
            </div>
        @endif
    </div>

    @if($periods->isEmpty())
        <p class="text-sm text-slate-500 text-center py-8">Chưa có phiếu thu nào, biểu đồ hiện sau khi lập phiếu thu đầu tiên.</p>
    @else
        <div class="relative h-36 mt-8 flex items-end gap-2 sm:gap-4 border-b border-slate-200">
            @foreach($periods as $point)
                @php
                    $height = $point['total'] > 0 ? max(4, (int) round($point['total'] / $maxTotal * 100)) : 0;
                    $tip = 'Kỳ '.$point['label'].': '.$vnd($point['total']).($point['remaining'] > 0 ? ', còn '.$vnd($point['remaining']) : ', đã thu đủ');
                @endphp
                <div class="relative flex-1 min-w-0 h-full flex items-end justify-center" title="{{ $tip }}">
                    <span class="absolute inset-x-0 text-center text-[11px] font-semibold text-slate-600 tabular-nums pb-1" style="bottom: {{ $height }}%">{{ $shortVnd($point['total']) }}</span>
                    <div class="w-full max-w-[44px] flex flex-col-reverse overflow-hidden rounded-t-md" style="height: {{ $height }}%">
                        @foreach($segments as $key => [$name, $color])
                            @if($point[$key] > 0)
                                <div class="{{ $color }}" style="height: {{ round($point[$key] / max(1, $point['total']) * 100, 2) }}%"></div>
                            @endif
                        @endforeach
                    </div>
                </div>
            @endforeach
        </div>
        <div class="flex gap-2 sm:gap-4 mt-2">
            @foreach($periods as $point)
                <div class="flex-1 min-w-0 text-center">
                    <p class="text-[11px] sm:text-xs text-slate-500">{{ $point['label'] }}</p>
                    <span class="inline-block w-1.5 h-1.5 rounded-full mt-1 {{ $point['remaining'] > 0 ? 'bg-rose-500' : 'bg-emerald-500' }}" aria-hidden="true"></span>
                </div>
            @endforeach
        </div>

        <div class="flex flex-wrap gap-x-4 gap-y-1 mt-3 pt-3 border-t border-slate-100 text-xs text-slate-500">
            @foreach($segments as $key => [$name, $color])
                @if($periods->sum($key) > 0)
                    <span class="inline-flex items-center gap-1.5"><span class="w-2.5 h-2.5 rounded-sm {{ $color }}"></span>{{ $name }}</span>
                @endif
            @endforeach
            <span class="inline-flex items-center gap-1.5 sm:ml-auto"><span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span>Đã thu đủ <span class="w-1.5 h-1.5 rounded-full bg-rose-500 ml-2"></span>Còn nợ</span>
        </div>
    @endif
</div>
