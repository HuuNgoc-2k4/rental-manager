@extends('layouts.app')

@php
    $periodLabel = \App\Models\MeterReading::periodStart($period)->format('m/Y');
    $roomCount = count($sheet);
    $meterTotal = collect($sheet)->sum(fn ($row) => count($row['meters']));
    $doneTotal = collect($sheet)->sum(fn ($row) => collect($row['meters'])->whereNotNull('reading')->count());
    $meterTheme = ['electric' => ['zap', 'bg-amber-50 text-amber-600', 'kWh'], 'water' => ['droplet', 'bg-sky-50 text-sky-600', 'm³']];
@endphp

@section('title', 'Chốt chỉ số')
@section('subtitle', 'Ghi số điện, nước cuối kỳ của từng phòng. Tiêu thụ tự tính từ chỉ số kỳ trước.')

@section('content')
    <div class="space-y-5">
        {{-- Chọn kỳ --}}
        <div class="card p-4 sm:p-5 flex flex-col sm:flex-row sm:items-center gap-3">
            <div class="flex items-center gap-2 flex-1 min-w-0">
                <a href="{{ route('manage.meter-readings.index', ['period' => $previousPeriod]) }}" class="btn-icon btn-outline border-2" aria-label="Kỳ trước"><i data-lucide="chevron-left" class="w-5 h-5"></i></a>
                <form method="GET" action="{{ route('manage.meter-readings.index') }}" class="flex-1 min-w-0">
                    <label for="period" class="sr-only">Kỳ chốt số</label>
                    <input type="month" id="period" name="period" value="{{ $period }}" max="{{ $currentPeriod }}" onchange="this.form.submit()" class="form-input text-center">
                </form>
                @if($period < $currentPeriod)
                    <a href="{{ route('manage.meter-readings.index', ['period' => $nextPeriod]) }}" class="btn-icon btn-outline border-2" aria-label="Kỳ sau"><i data-lucide="chevron-right" class="w-5 h-5"></i></a>
                @else
                    <span class="btn-icon border-2 border-slate-100 text-slate-200" aria-hidden="true"><i data-lucide="chevron-right" class="w-5 h-5"></i></span>
                @endif
            </div>
            <p class="text-sm font-bold text-slate-600 sm:text-right">
                Kỳ {{ $periodLabel }}: <span class="{{ $meterTotal > 0 && $doneTotal === $meterTotal ? 'text-emerald-600' : 'text-indigo-600' }}">{{ $doneTotal }}/{{ $meterTotal }}</span> đồng hồ đã chốt
            </p>
        </div>

        @if($roomCount === 0)
            <div class="card">
                @include('partials.empty-state', ['icon' => 'gauge', 'title' => 'Không có phòng nào cần chốt số', 'text' => 'Chỉ hiện phòng có hợp đồng đang thuê hoặc vừa trả phòng trong kỳ '.$periodLabel.'.'])
            </div>
        @endif

        <div class="grid grid-cols-1 xl:grid-cols-2 gap-4">
            @foreach($sheet as $row)
                @php
                    $room = $row['room'];
                    $allDone = collect($row['meters'])->every(fn ($m) => $m['reading'] || $m['locked']);
                    $hasEditable = collect($row['meters'])->contains(fn ($m) => !$m['locked']);
                @endphp
                <form id="room-{{ $room->id }}" method="POST" action="{{ route('manage.meter-readings.store', $room) }}" enctype="multipart/form-data"
                      onsubmit="window.showGlobalLoading()" class="card p-4 sm:p-5 space-y-4 scroll-mt-4">
                    @csrf
                    <input type="hidden" name="period" value="{{ $period }}">

                    <div class="flex items-start justify-between gap-3">
                        <div class="min-w-0">
                            <a href="{{ route('manage.rooms.show', $room) }}" class="text-base font-bold text-slate-900 hover:text-indigo-600 break-words">Phòng {{ $room->name }}</a>
                            <p class="text-xs text-slate-500 font-semibold mt-0.5 break-words">{{ $room->property->name }}@if($row['owner']) · {{ $row['owner'] }}@endif</p>
                        </div>
                        @if($allDone)
                            <span class="badge bg-emerald-50 text-emerald-700 ring-emerald-600/20"><i data-lucide="check" class="w-3 h-3"></i>Đã chốt</span>
                        @else
                            <span class="badge bg-amber-50 text-amber-700 ring-amber-600/20">Chưa chốt</span>
                        @endif
                    </div>

                    <div class="space-y-3">
                        @foreach($row['meters'] as $item)
                            @php
                                $meter = $item['meter'];
                                $reading = $item['reading'];
                                [$icon, $tone, $unit] = $meterTheme[$meter->type];
                                $replaced = $meter->replaced_at !== null;
                                $field = "readings.{$meter->id}.value";
                            @endphp
                            <div class="rounded-xl border border-slate-200 bg-white p-3 space-y-3" data-meter data-previous="{{ $item['previous'] }}">
                                <div class="flex items-center gap-3">
                                    <span class="w-10 h-10 rounded-xl flex items-center justify-center shrink-0 {{ $tone }}"><i data-lucide="{{ $icon }}" class="w-5 h-5"></i></span>
                                    <div class="min-w-0 flex-1">
                                        <p class="text-sm font-bold text-slate-800">{{ $item['type']->label() }}@if($replaced) <span class="text-[11px] font-semibold text-slate-400">· đồng hồ cũ, thay {{ $meter->replaced_at->format('d/m/Y') }}</span>@endif</p>
                                        <p class="text-[11px] text-slate-500 font-semibold">Kỳ trước <b class="text-slate-700 tabular-nums">{{ $item['previous'] }}</b> · {{ $meter->integer_digits }}+{{ $meter->decimal_digits }} chữ số</p>
                                    </div>
                                    @if($reading)
                                        <div class="text-right shrink-0">
                                            <p class="text-[11px] font-bold text-slate-400 uppercase tracking-widest">Tiêu thụ</p>
                                            <p class="text-sm font-bold text-indigo-600 tabular-nums">{{ $reading->consumption }} {{ $unit }}</p>
                                        </div>
                                    @endif
                                </div>

                                @if($item['locked'])
                                    <p class="text-xs font-semibold text-slate-500 rounded-lg bg-slate-50 p-2.5 break-words">
                                        Chốt: <b class="text-slate-700 tabular-nums">{{ $reading?->reading ?? '—' }}</b> · đã có chỉ số kỳ sau nên không sửa được.
                                    </p>
                                @else
                                    <div class="flex items-end gap-2">
                                        <div class="flex-1 min-w-0">
                                            <label for="r-{{ $meter->id }}" class="form-label">Chỉ số cuối kỳ</label>
                                            <input type="number" inputmode="decimal" step="any" min="0" id="r-{{ $meter->id }}" name="readings[{{ $meter->id }}][value]"
                                                   value="{{ old("readings.{$meter->id}.value", $reading?->reading) }}" placeholder="{{ $item['previous'] }}" data-reading-input
                                                   class="form-input tabular-nums {{ $errors->has($field) ? 'border-rose-300' : '' }}">
                                        </div>
                                        <div class="w-24 shrink-0 pb-2.5 text-right">
                                            <p class="text-[11px] font-bold text-slate-400 uppercase tracking-widest">Tiêu thụ</p>
                                            <p class="text-sm font-bold text-slate-700 tabular-nums" data-consumption>—</p>
                                        </div>
                                    </div>
                                    <div class="flex flex-col sm:flex-row sm:items-center gap-2">
                                        <input type="file" name="readings[{{ $meter->id }}][image]" accept="image/*" capture="environment" class="form-file flex-1 min-w-0" aria-label="Ảnh đồng hồ {{ $item['type']->label() }}">
                                        @if($reading?->image_path)
                                            <a href="{{ route('manage.meter-readings.image', $reading) }}" target="_blank" rel="noopener" class="btn btn-secondary min-h-[40px] px-4"><i data-lucide="image" class="w-4 h-4"></i> Xem ảnh</a>
                                        @endif
                                    </div>
                                @endif
                            </div>
                        @endforeach
                    </div>

                    @if($hasEditable)
                        <button type="submit" class="btn btn-primary w-full"><i data-lucide="save" class="w-4 h-4"></i> Lưu chỉ số phòng {{ $room->name }}</button>
                    @endif
                </form>
            @endforeach
        </div>
    </div>
@endsection

@push('scripts')
    <script>
        // Hiện tiêu thụ ngay khi gõ để bắt lỗi nhập nhầm (nhỏ hơn kỳ trước, lệch bậc 10×) trước khi lưu
        document.querySelectorAll('[data-meter]').forEach(function (box) {
            const input = box.querySelector('[data-reading-input]');
            const output = box.querySelector('[data-consumption]');
            if (!input || !output) return;

            const previous = parseFloat(box.dataset.previous);
            const update = function () {
                if (input.value === '') { output.textContent = '—'; output.className = 'text-sm font-bold text-slate-700 tabular-nums'; return; }
                const diff = Math.round((parseFloat(input.value) - previous) * 1000) / 1000;
                output.textContent = diff;
                output.className = 'text-sm font-bold tabular-nums ' + (diff < 0 ? 'text-rose-600' : 'text-indigo-600');
            };

            input.addEventListener('input', update);
            update();
        });
    </script>
@endpush
