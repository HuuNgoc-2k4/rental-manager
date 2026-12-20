{{--
    Đồng hồ điện nước của phòng: chỉ số mới nhất, tiêu thụ các kỳ gần nhất và nút thay đồng hồ.

    @param \App\Models\Room $room  đã nạp currentMeters.latestReading
    @param array $trend            từ InvoiceService::getTrend
--}}
@php
    $periods = collect($trend);
    $series = [
        'electric' => ['electricQty', 'kWh', 'bg-amber-400', 'text-amber-600', 'zap'],
        'water' => ['waterQty', 'm³', 'bg-sky-400', 'text-sky-600', 'droplets']
    ];
    $formatQty = fn ($quantity) => str_replace('.', ',', (string) round($quantity, 1));
@endphp
<div class="card overflow-hidden">
    <div class="card-header">
        <h2 class="text-sm font-bold text-slate-900">Điện nước</h2>
        <a href="{{ route('manage.meter-readings.index') }}#room-{{ $room->id }}" class="text-xs font-semibold text-indigo-600 hover:text-indigo-700">Chốt chỉ số</a>
    </div>

    <div class="p-4 grid grid-cols-1 sm:grid-cols-2 gap-3">
        @foreach($room->currentMeters as $meter)
            @php
                $meterLabel = \App\Enums\Meter\MeterType::tryFrom($meter->type)?->label();
                [$qtyKey, $unit, $barColor, $iconTone, $icon] = $series[$meter->type] ?? ['', '', 'bg-slate-300', 'text-slate-500', 'gauge'];
                $values = $qtyKey ? $periods->pluck($qtyKey) : collect();
                $maxQty = max(0.0001, (float) $values->max());
                $lastQty = $values->last();
            @endphp
            <div class="rounded-lg border border-slate-200/80 p-3.5 min-w-0">
                <div class="flex items-start justify-between gap-2">
                    <div class="min-w-0">
                        <p class="text-sm font-semibold text-slate-900 flex items-center gap-1.5">
                            <i data-lucide="{{ $icon }}" class="w-4 h-4 shrink-0 {{ $iconTone }}"></i>
                            {{ $meterLabel }}
                        </p>
                        <p class="text-xs text-slate-500 mt-1 break-words">
                            @if($meter->latestReading)
                                Kỳ {{ \App\Models\MeterReading::periodStart($meter->latestReading->period)->format('m/Y') }}: <b class="text-slate-800 tabular-nums">{{ $meter->latestReading->reading }}</b>
                            @else
                                Chỉ số đầu <b class="text-slate-800 tabular-nums">{{ (float) $meter->initial_reading }}</b>
                            @endif
                        </p>
                    </div>
                    <button type="button" onclick="window.openMeterModal(@js($meter->type), @js($meterLabel), {{ $meter->integer_digits }}, {{ $meter->decimal_digits }}, {{ (float) ($meter->latestReading?->reading ?? $meter->initial_reading) }})"
                            class="btn btn-outline btn-sm shrink-0" aria-label="Thay đồng hồ {{ $meterLabel }}">Thay</button>
                </div>

                @if($values->isEmpty())
                    <p class="text-xs text-slate-400 mt-3">Chưa có dữ liệu tiêu thụ.</p>
                @else
                    <p class="text-xs text-slate-500 mt-3">Dùng kỳ gần nhất: <b class="text-slate-800 tabular-nums">{{ $formatQty($lastQty) }} {{ $unit }}</b></p>
                    <div class="h-12 mt-2 flex items-end gap-1.5 border-b border-slate-200">
                        @foreach($periods as $point)
                            @php $quantity = (float) $point[$qtyKey]; @endphp
                            <div class="flex-1 min-w-0 h-full flex items-end" title="Kỳ {{ $point['label'] }}: {{ $formatQty($quantity) }} {{ $unit }}">
                                <div class="w-full rounded-t {{ $barColor }}" style="height: {{ $quantity > 0 ? max(8, (int) round($quantity / $maxQty * 100)) : 0 }}%"></div>
                            </div>
                        @endforeach
                    </div>
                    <div class="flex justify-between mt-1 text-[10px] text-slate-400 tabular-nums">
                        <span>{{ $periods->first()['label'] }}</span>
                        @if($periods->count() > 1)<span>{{ $periods->last()['label'] }}</span>@endif
                    </div>
                @endif
            </div>
        @endforeach
    </div>
</div>
