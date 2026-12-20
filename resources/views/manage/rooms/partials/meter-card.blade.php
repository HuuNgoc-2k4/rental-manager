{{--
    Đồng hồ điện nước của phòng: chỉ số mới nhất, tiêu thụ các kỳ gần nhất (lấy từ phiếu thu) và nút thay đồng hồ.

    @param \App\Models\Room $room  đã nạp currentMeters.latestReading
    @param array $trend            từ InvoiceService::getTrend
--}}
@php
    $periods = collect($trend);
    $series = [
        'electric' => ['electricQty', 'kWh', 'bg-amber-400', 'bg-amber-50 text-amber-600', 'zap'],
        'water' => ['waterQty', 'm³', 'bg-sky-400', 'bg-sky-50 text-sky-600', 'droplets']
    ];
    $formatQty = fn ($quantity) => str_replace('.', ',', (string) round($quantity, 1));
@endphp
<div class="card p-4 sm:p-5 space-y-4">
    <div class="flex items-center justify-between gap-3">
        <h2 class="font-bold text-slate-900">Điện nước</h2>
        <a href="{{ route('manage.meter-readings.index') }}#room-{{ $room->id }}" class="text-sm font-semibold text-indigo-600 hover:underline">Chốt chỉ số</a>
    </div>

    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
        @foreach($room->currentMeters as $meter)
            @php
                $meterLabel = \App\Enums\Meter\MeterType::tryFrom($meter->type)?->label();
                [$qtyKey, $unit, $barColor, $tileColor, $icon] = $series[$meter->type] ?? ['', '', 'bg-slate-300', 'bg-slate-100 text-slate-500', 'gauge'];
                $values = $qtyKey ? $periods->pluck($qtyKey) : collect();
                $maxQty = max(0.0001, (float) $values->max());
                $lastQty = $values->last();
            @endphp
            <div class="rounded-xl border border-slate-200 p-3 min-w-0">
                <div class="flex items-center gap-3">
                    <span class="w-9 h-9 shrink-0 rounded-lg flex items-center justify-center {{ $tileColor }}"><i data-lucide="{{ $icon }}" class="w-4 h-4"></i></span>
                    <div class="min-w-0 flex-1">
                        <p class="text-sm font-bold text-slate-900">{{ $meterLabel }}</p>
                        <p class="text-xs text-slate-500 break-words">
                            @if($meter->latestReading)
                                Kỳ {{ \App\Models\MeterReading::periodStart($meter->latestReading->period)->format('m/Y') }}: <b class="text-slate-700">{{ $meter->latestReading->reading }}</b>
                            @else
                                Chỉ số đầu <b class="text-slate-700">{{ (float) $meter->initial_reading }}</b>, chưa chốt kỳ nào
                            @endif
                        </p>
                    </div>
                    <button type="button" onclick="window.openMeterModal(@js($meter->type), @js($meterLabel), {{ $meter->integer_digits }}, {{ $meter->decimal_digits }}, {{ (float) ($meter->latestReading?->reading ?? $meter->initial_reading) }})"
                            class="btn btn-secondary px-3 shrink-0" aria-label="Thay đồng hồ {{ $meterLabel }}"><i data-lucide="refresh-cw" class="w-4 h-4"></i> Thay</button>
                </div>

                @if($values->isEmpty())
                    <p class="text-xs text-slate-500 mt-3">Chưa có dữ liệu tiêu thụ.</p>
                @else
                    <p class="text-xs text-slate-500 mt-3">Dùng kỳ gần nhất: <b class="text-slate-700">{{ $formatQty($lastQty) }} {{ $unit }}</b></p>
                    <div class="h-14 mt-2 flex items-end gap-1.5 border-b border-slate-200">
                        @foreach($periods as $point)
                            @php $quantity = (float) $point[$qtyKey]; @endphp
                            <div class="flex-1 min-w-0 h-full flex items-end" title="Kỳ {{ $point['label'] }}: {{ $formatQty($quantity) }} {{ $unit }}">
                                <div class="w-full rounded-t {{ $barColor }}" style="height: {{ $quantity > 0 ? max(6, (int) round($quantity / $maxQty * 100)) : 0 }}%"></div>
                            </div>
                        @endforeach
                    </div>
                    <div class="flex justify-between mt-1 text-[10px] text-slate-400">
                        <span>{{ $periods->first()['label'] }}</span>
                        @if($periods->count() > 1)<span>{{ $periods->last()['label'] }}</span>@endif
                    </div>
                @endif
            </div>
        @endforeach
    </div>
</div>
