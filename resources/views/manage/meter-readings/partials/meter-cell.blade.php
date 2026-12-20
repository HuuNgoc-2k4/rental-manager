{{--
    Ô nhập hoặc hiển thị chỉ số của một đồng hồ (điện hoặc nước) trong bảng chốt số.

    @param array $item   meter, type, previous, average, reading, locked, lock_reason
    @param \App\Models\Room $room
    @param string $period
    @param bool $recognitionEnabled
    @param array $meterTheme
--}}
@php
    $meter = $item['meter'];
    $reading = $item['reading'];
    [$icon, $tone, $unit] = $meterTheme[$meter->type];
    $field = "readings.{$meter->id}.value";
    $typeLabel = $item['type']->label();
    $savedImageUrl = $reading?->image_path ? route('manage.meter-readings.image', $reading) : null;
    $meterCaption = 'Phòng '.$room->name.' · '.$typeLabel;
@endphp

@if($item['locked'])
    <div data-meter-locked data-meter-type="{{ $meter->type }}" data-locked-consumption="{{ $reading ? (float) $reading->consumption : 0 }}"
         class="rounded-lg bg-slate-50 border border-slate-200/70 px-3 py-2 space-y-1">
        <div class="flex items-center justify-between gap-2 text-xs">
            <span class="font-medium text-slate-600 flex items-center gap-1.5 min-w-0">
                <i data-lucide="{{ $icon }}" class="w-3.5 h-3.5 shrink-0 lg:hidden {{ $tone }}"></i>
                <span class="lg:hidden font-semibold text-slate-800">{{ $typeLabel }}</span>
                <span class="text-slate-500 tabular-nums">Cũ {{ $item['previous'] }}</span>
                @if($meter->replaced_at)<span class="text-slate-400">(đồng hồ cũ)</span>@endif
            </span>
            <span class="text-[11px] text-slate-400 text-right">{{ $item['lock_reason'] === 'billed' ? 'Đã thu tiền' : 'Đã có kỳ sau nên không sửa được' }}</span>
        </div>

        <div class="flex items-center justify-between gap-2">
            @if($reading)
                <div class="flex items-center gap-2 min-w-0 flex-wrap">
                    <span class="text-sm font-bold text-slate-900 tabular-nums">{{ $reading->reading }}</span>
                    <span class="badge bg-slate-100 text-slate-700 ring-slate-500/15 tabular-nums">+{{ $reading->consumption }} {{ $unit }}</span>
                </div>
            @else
                <span class="text-xs text-slate-400">Chưa có chỉ số</span>
            @endif

            @if($savedImageUrl)
                <button type="button" onclick="window.openPhotoLightbox(@js($savedImageUrl), @js($meterCaption))"
                        class="inline-flex items-center gap-1 text-xs font-medium text-indigo-600 hover:underline shrink-0">
                    <i data-lucide="image" class="w-3.5 h-3.5"></i> Xem ảnh
                </button>
            @endif
        </div>
    </div>
@else
    <div data-meter
         data-meter-id="{{ $meter->id }}"
         data-meter-type="{{ $meter->type }}"
         data-unit="{{ $unit }}"
         data-caption="{{ $meterCaption }}"
         data-previous="{{ $item['previous'] }}"
         data-average="{{ $item['average'] }}"
         data-original="{{ $reading?->reading }}"
         data-saved-image="{{ $savedImageUrl ?? '' }}"
         @if($recognitionEnabled) data-recognize-url="{{ route('manage.meter-readings.recognize', $meter) }}" data-period="{{ $period }}" @endif
         class="rounded-lg border border-transparent p-1.5 -m-1.5 space-y-1.5 transition-colors">

        {{-- Dòng ngữ cảnh gọn: loại (trên mobile), chỉ số cũ và mức trung bình --}}
        <div class="flex items-center justify-between gap-2 text-xs">
            <span class="flex items-center gap-1.5 min-w-0 text-slate-500">
                <i data-lucide="{{ $icon }}" class="w-3.5 h-3.5 shrink-0 lg:hidden {{ $tone }}"></i>
                <span class="lg:hidden font-semibold text-slate-800">{{ $typeLabel }}</span>
                <span class="tabular-nums">Cũ <b class="text-slate-700">{{ $item['previous'] }}</b></span>
                @if($meter->replaced_at)<span class="text-slate-400">(đồng hồ cũ, thay {{ $meter->replaced_at->format('d/m') }})</span>@endif
            </span>
            @if($item['average'] !== null)
                <span class="text-slate-400 tabular-nums whitespace-nowrap">trung bình {{ $item['average'] }} {{ $unit }}</span>
            @endif
        </div>

        {{-- Hàng nhập chính: ô số + huy hiệu tiêu thụ + ảnh thu nhỏ + nút chụp --}}
        <div class="flex items-center gap-1.5">
            <div class="relative flex-1 min-w-0">
                <label for="r-{{ $meter->id }}" class="sr-only">Chỉ số {{ $typeLabel }} phòng {{ $room->name }}</label>
                <input type="number" inputmode="decimal" enterkeyhint="next" step="any" min="0"
                       id="r-{{ $meter->id }}"
                       name="readings[{{ $meter->id }}][value]"
                       value="{{ old($field, $reading?->reading) }}"
                       placeholder="Nhập > {{ $item['previous'] }}"
                       data-reading-input
                       class="form-input tabular-nums font-semibold {{ $errors->has($field) ? 'border-rose-400' : '' }}">
            </div>

            <span data-consumption-pill class="inline-flex items-center justify-center min-w-[4.75rem] px-2 h-11 sm:h-10 rounded-lg bg-slate-100 text-slate-400 text-xs font-semibold tabular-nums whitespace-nowrap shrink-0" aria-live="polite">
                <span data-consumption>-</span>
            </span>

            <button type="button" data-thumb-btn onclick="window.openMeterPhoto(this)" aria-label="Xem ảnh {{ $meterCaption }}"
                    class="{{ $savedImageUrl ? '' : 'hidden' }} relative w-11 h-11 sm:w-10 sm:h-10 shrink-0 rounded-lg overflow-hidden border border-slate-200 bg-slate-100 hover:border-indigo-400 transition-colors">
                <img data-thumb-img @if($savedImageUrl) src="{{ $savedImageUrl }}" @endif alt="Ảnh đồng hồ" class="w-full h-full object-cover">
            </button>

            <label class="btn-icon border border-slate-200 bg-white text-slate-500 hover:bg-slate-50 hover:text-indigo-600 cursor-pointer has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-indigo-300"
                   data-photo-button title="{{ $recognitionEnabled ? 'Chụp ảnh để AI đọc số' : 'Chụp ảnh đồng hồ' }}">
                <i data-lucide="camera" class="w-4 h-4"></i>
                <span class="sr-only">Ảnh đồng hồ {{ $typeLabel }} phòng {{ $room->name }}</span>
                <input type="file" name="readings[{{ $meter->id }}][image]" accept="image/*" capture="environment" data-image-input class="sr-only">
            </label>
        </div>

        <p data-hint class="hidden text-xs rounded-md px-2 py-1 break-words" role="status"></p>
        <p data-error class="{{ $errors->has($field) ? '' : 'hidden' }} text-xs rounded-md px-2 py-1 break-words bg-rose-50 text-rose-700">{{ $errors->first($field) }}</p>

        @if($recognitionEnabled)
            <input type="hidden" name="readings[{{ $meter->id }}][suggested]" value="{{ old("readings.{$meter->id}.suggested", $reading?->suggested_reading) }}" data-suggested-input>
            <div data-recognize-status class="hidden text-xs rounded-md px-2 py-1.5 break-words space-y-0.5" role="status"></div>
        @endif
    </div>
@endif
