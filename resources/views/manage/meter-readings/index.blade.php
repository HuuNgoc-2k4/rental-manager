@extends('layouts.app')

@php
    $periodLabel = \App\Models\MeterReading::periodStart($period)->format('m/Y');
    $roomCount = count($sheet);
    $meterTotal = collect($sheet)->sum(fn ($row) => count($row['meters']));
    $doneTotal = collect($sheet)->sum(fn ($row) => collect($row['meters'])->whereNotNull('reading')->count());
    $meterTheme = ['electric' => ['zap', 'text-amber-600', 'kWh'], 'water' => ['droplet', 'text-sky-600', 'm³']];
@endphp

@section('title', 'Thu tiền')

@section('content')
    @include('partials.billing-tabs')

    <div class="space-y-4">
        <div class="flex flex-col sm:flex-row sm:items-center gap-3">
            <div class="flex-1 min-w-0">
                @include('partials.period-bar', ['routeName' => 'manage.meter-readings.index'])
            </div>
            <p class="text-sm font-semibold text-slate-600">
                Đã chốt <span class="{{ $meterTotal > 0 && $doneTotal === $meterTotal ? 'text-emerald-600' : 'text-indigo-600' }}">{{ $doneTotal }}/{{ $meterTotal }}</span> đồng hồ
            </p>
            @if($meterTotal > 0 && $doneTotal === $meterTotal)
                <a href="{{ route('manage.invoices.index', ['period' => $period]) }}" class="btn btn-primary">Sang lập phiếu thu <i data-lucide="arrow-right" class="w-4 h-4"></i></a>
            @endif
        </div>

        @if($roomCount === 0)
            <div class="card">
                @include('partials.empty-state', ['icon' => 'gauge', 'title' => 'Không có phòng cần chốt số', 'text' => 'Chỉ hiện phòng đang thuê hoặc vừa trả phòng trong kỳ '.$periodLabel.'.'])
            </div>
        @endif

        <div class="grid grid-cols-1 xl:grid-cols-2 gap-3">
            @foreach($sheet as $row)
                @php
                    $room = $row['room'];
                    $allDone = collect($row['meters'])->every(fn ($m) => $m['reading'] || $m['locked']);
                    $hasEditable = collect($row['meters'])->contains(fn ($m) => !$m['locked']);
                @endphp
                <form id="room-{{ $room->id }}" method="POST" action="{{ route('manage.meter-readings.store', $room) }}" enctype="multipart/form-data"
                      onsubmit="window.showGlobalLoading()" class="card p-4 space-y-3 scroll-mt-4">
                    @csrf
                    <input type="hidden" name="period" value="{{ $period }}">

                    <div class="flex items-start justify-between gap-3">
                        <div class="min-w-0">
                            <a href="{{ route('manage.rooms.show', $room) }}" class="font-bold text-slate-900 hover:text-indigo-600 break-words">Phòng {{ $room->name }}</a>
                            <p class="text-xs text-slate-500 mt-0.5 break-words">{{ $room->property->name }}@if($row['owner']) · {{ $row['owner'] }}@endif</p>
                        </div>
                        @if($allDone)
                            <span class="badge bg-emerald-50 text-emerald-700 ring-emerald-600/20"><i data-lucide="check" class="w-3 h-3"></i>Đã chốt</span>
                        @else
                            <span class="badge bg-amber-50 text-amber-700 ring-amber-600/20">Chưa chốt</span>
                        @endif
                    </div>

                    <div class="divide-y divide-slate-100">
                        @foreach($row['meters'] as $item)
                            @php
                                $meter = $item['meter'];
                                $reading = $item['reading'];
                                [$icon, $tone, $unit] = $meterTheme[$meter->type];
                                $replaced = $meter->replaced_at !== null;
                                $field = "readings.{$meter->id}.value";
                            @endphp
                            <div class="py-3 first:pt-0 last:pb-0 space-y-2" data-meter data-previous="{{ $item['previous'] }}">
                                <div class="flex items-center justify-between gap-3">
                                    <p class="text-sm font-semibold text-slate-800 flex items-center gap-2 min-w-0">
                                        <i data-lucide="{{ $icon }}" class="w-4 h-4 shrink-0 {{ $tone }}"></i>
                                        <span class="break-words min-w-0">{{ $item['type']->label() }}@if($replaced) <span class="text-xs font-normal text-slate-400">đồng hồ cũ, thay {{ $meter->replaced_at->format('d/m/Y') }}</span>@endif</span>
                                    </p>
                                    <p class="text-xs text-slate-500 whitespace-nowrap">Kỳ trước <b class="text-slate-700 tabular-nums">{{ $item['previous'] }}</b></p>
                                </div>

                                @if($item['locked'])
                                    <p class="text-xs text-slate-500 rounded-lg bg-slate-50 p-2.5 break-words">
                                        Đã chốt <b class="text-slate-700 tabular-nums">{{ $reading?->reading ?? '-' }}</b>, tiêu thụ {{ $reading?->consumption }} {{ $unit }}. Đã có kỳ sau nên không sửa được.
                                    </p>
                                @else
                                    <div class="flex items-end gap-2">
                                        <div class="flex-1 min-w-0">
                                            <label for="r-{{ $meter->id }}" class="sr-only">Chỉ số cuối kỳ</label>
                                            <input type="number" inputmode="decimal" step="any" min="0" id="r-{{ $meter->id }}" name="readings[{{ $meter->id }}][value]"
                                                   value="{{ old("readings.{$meter->id}.value", $reading?->reading) }}" placeholder="Chỉ số cuối kỳ" data-reading-input
                                                   class="form-input tabular-nums {{ $errors->has($field) ? 'border-rose-400' : '' }}">
                                        </div>
                                        <p class="w-24 shrink-0 pb-3 text-right text-sm font-bold text-slate-700 tabular-nums">
                                            <span data-consumption>-</span> <span class="text-xs font-medium text-slate-400">{{ $unit }}</span>
                                        </p>
                                    </div>
                                    <div class="flex items-center gap-2">
                                        <input type="file" name="readings[{{ $meter->id }}][image]" accept="image/*" capture="environment" class="form-file flex-1 min-w-0" aria-label="Ảnh đồng hồ {{ $item['type']->label() }}">
                                        @if($reading?->image_path)
                                            <a href="{{ route('manage.meter-readings.image', $reading) }}" target="_blank" rel="noopener" class="btn btn-secondary min-h-[40px] px-3"><i data-lucide="image" class="w-4 h-4"></i> Ảnh</a>
                                        @endif
                                    </div>
                                @endif
                            </div>
                        @endforeach
                    </div>

                    @if($hasEditable)
                        <button type="submit" class="btn btn-primary w-full"><i data-lucide="save" class="w-4 h-4"></i> Lưu phòng {{ $room->name }}</button>
                    @endif
                </form>
            @endforeach
        </div>
    </div>
@endsection

@push('scripts')
    <script>
        // Hiện tiêu thụ ngay khi gõ để bắt lỗi nhập nhầm (nhỏ hơn kỳ trước, lệch bậc 10 lần) trước khi lưu
        document.querySelectorAll('[data-meter]').forEach(function (box) {
            const input = box.querySelector('[data-reading-input]');
            const output = box.querySelector('[data-consumption]');
            if (!input || !output) return;

            const previous = parseFloat(box.dataset.previous);
            const update = function () {
                if (input.value === '') { output.textContent = '-'; output.className = ''; return; }
                const diff = Math.round((parseFloat(input.value) - previous) * 1000) / 1000;
                output.textContent = diff;
                output.className = diff < 0 ? 'text-rose-600' : 'text-indigo-600';
            };

            input.addEventListener('input', update);
            update();
        });
    </script>
@endpush
