{{--
    Ô nhập hoặc hiển thị chỉ số của một đồng hồ (điện hoặc nước) dạng cụm nhập gọn:
    [ Chỉ số cũ -> | Ô nhập mới | Camera/Ảnh ] + Tiêu thụ & trung bình.

    @param array $item   meter, type, previous, average, reading, locked, lock_reason
    @param \App\Models\Room $room
    @param string $period
    @param bool $recognitionEnabled
    @param bool $onDeviceEnabled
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
         class="flex flex-wrap lg:flex-nowrap items-center gap-x-2.5 gap-y-1 min-w-0 py-0.5">
        <span class="lg:hidden inline-flex items-center gap-1.5 text-xs font-medium text-slate-600">
            <i data-lucide="{{ $icon }}" class="w-3.5 h-3.5 {{ $tone }}"></i>
            {{ $typeLabel }}
        </span>

        <div class="ml-auto lg:ml-0 lg:order-3 min-w-0 lg:flex-1 leading-tight text-right lg:text-left">
            <p class="text-xs font-semibold text-slate-700 tabular-nums">
                @if($reading)+{{ $reading->consumption }} {{ $unit }}@else Chưa chốt @endif
                @if($meter->replaced_at)<span class="font-normal text-slate-400"> · đồng hồ cũ</span>@endif
            </p>
            <p class="text-[11px] text-slate-400 break-words">
                @if($item['lock_reason'] === 'billed') Đã thu tiền @else Đã có kỳ sau<span class="lg:hidden"> nên không sửa được</span> @endif
            </p>
        </div>

        {{-- Desktop: rộng và chia ô như cụm nhập bên dưới để số cũ, số mới, tiêu thụ thẳng cột giữa các phòng --}}
        <div class="basis-full lg:basis-auto lg:order-2 lg:w-56 flex items-center justify-between rounded-lg bg-slate-50 border border-slate-200/70 px-3 lg:px-0 min-h-[44px] lg:min-h-0 text-sm tabular-nums shrink-0">
            <span class="inline-flex items-center gap-1.5 lg:gap-0 lg:h-9">
                <span class="inline-flex items-center lg:justify-between gap-1.5 lg:gap-1 lg:pl-2.5 lg:pr-2 lg:min-w-[4.75rem] text-xs text-slate-400 whitespace-nowrap">
                    {{ $item['previous'] }}
                    <i data-lucide="arrow-right" class="w-3 h-3 text-slate-300 shrink-0"></i>
                </span>
                <span class="lg:pl-2.5 font-semibold text-slate-800">{{ $reading ? $reading->reading : '-' }}</span>
            </span>
            @if($savedImageUrl)
                <button type="button" onclick="window.openPhotoLightbox(@js($savedImageUrl), @js($meterCaption))"
                        aria-label="Xem ảnh {{ $meterCaption }}" title="Xem ảnh đồng hồ"
                        class="inline-flex items-center justify-center w-11 h-11 lg:w-9 lg:h-9 -mr-3 lg:mr-0 shrink-0 lg:border-l border-slate-200/70 text-teal-700 hover:text-teal-800">
                    <i data-lucide="image" class="w-4 h-4"></i>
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
         @if($onDeviceEnabled) data-interpret-url="{{ route('manage.meter-readings.interpret', $meter) }}" @endif
         @if($meter->replaced_at) data-replaced="1" @endif
         class="space-y-1 min-w-0">

        @if($meter->replaced_at)
            <p class="text-[11px] text-slate-400">Thay {{ $meter->replaced_at->format('d/m') }} (đồng hồ cũ)</p>
        @endif

        <div class="flex flex-wrap lg:flex-nowrap items-center gap-x-2.5 gap-y-1.5 min-w-0">
            {{-- Trên mobile hiện nhãn + tiêu thụ ở dòng trên để cụm nhập số rộng 100% bề ngang --}}
            <span class="lg:hidden inline-flex items-center gap-1.5 text-xs font-medium text-slate-600">
                <i data-lucide="{{ $icon }}" class="w-3.5 h-3.5 {{ $tone }}"></i>
                {{ $typeLabel }}
            </span>

            {{-- Mức tiêu thụ & trung bình: phải dòng 1 ở mobile, sau cụm nhập ở desktop --}}
            <div class="ml-auto lg:ml-0 lg:order-3 lg:min-w-[4.75rem] flex items-baseline gap-1.5 lg:block leading-tight shrink-0" aria-live="polite">
                <p data-consumption class="text-xs font-semibold tabular-nums text-slate-400">-</p>
                @if($item['average'] !== null)
                    <p class="text-[11px] text-slate-400 tabular-nums whitespace-nowrap">trung bình {{ $item['average'] }}</p>
                @endif
            </div>

            {{-- Cụm nhập liền mạch: [ Số cũ -> | Ô nhập mới | Ảnh / Camera ] --}}
            <div data-input-group
                 class="basis-full lg:basis-auto lg:order-2 flex items-center lg:flex-none lg:w-56 rounded-lg border bg-white transition-colors focus-within:border-teal-600 focus-within:ring-2 focus-within:ring-teal-500/15 {{ $errors->has($field) ? 'border-rose-400' : 'border-slate-200 hover:border-slate-300' }}">
                <span class="inline-flex items-center justify-between gap-1 pl-2.5 pr-2 lg:min-w-[4.75rem] h-11 lg:h-9 text-xs text-slate-400 bg-slate-50/90 border-r border-slate-200/80 rounded-l-[7px] tabular-nums whitespace-nowrap shrink-0 select-none"
                      title="Chỉ số kỳ trước">
                    {{ $item['previous'] }}
                    <i data-lucide="arrow-right" class="w-3 h-3 text-slate-300 shrink-0"></i>
                </span>

                <label for="r-{{ $meter->id }}" class="sr-only">Chỉ số {{ $typeLabel }} phòng {{ $room->name }}</label>
                <input type="number" inputmode="decimal" enterkeyhint="next" step="any" min="0"
                       id="r-{{ $meter->id }}"
                       name="readings[{{ $meter->id }}][value]"
                       value="{{ old($field, $reading?->reading) }}"
                       placeholder="Số mới"
                       data-reading-input
                       class="w-full min-w-0 h-11 lg:h-9 px-2.5 bg-transparent text-sm font-semibold text-slate-900 placeholder:font-normal placeholder:text-slate-300 tabular-nums outline-none disabled:text-slate-500 disabled:cursor-not-allowed">

                <button type="button" data-thumb-btn onclick="window.openMeterPhoto(this)" aria-label="Xem ảnh {{ $meterCaption }}"
                        class="{{ $savedImageUrl ? '' : 'hidden' }} w-8 h-8 lg:w-7 lg:h-7 mr-1 shrink-0 rounded overflow-hidden border border-slate-200 bg-slate-100 hover:border-teal-500 transition-colors">
                    <img data-thumb-img @if($savedImageUrl) src="{{ $savedImageUrl }}" @endif alt="Ảnh đồng hồ" class="w-full h-full object-cover">
                </button>

                <label data-photo-button
                       title="{{ $recognitionEnabled ? 'Chụp ảnh để AI đọc số' : 'Chụp ảnh đồng hồ' }}"
                       class="inline-flex items-center justify-center w-11 h-11 lg:w-9 lg:h-9 shrink-0 border-l border-slate-200/70 rounded-r-[7px] text-teal-700 bg-teal-50/40 hover:bg-teal-100/70 cursor-pointer transition-colors has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-teal-400">
                    <i data-lucide="camera" class="w-4 h-4"></i>
                    <span class="sr-only">Ảnh đồng hồ {{ $typeLabel }} phòng {{ $room->name }}</span>
                    <input type="file" name="readings[{{ $meter->id }}][image]" accept="image/*" capture="environment" data-image-input class="sr-only">
                </label>
            </div>
        </div>

        <p data-hint class="hidden text-xs rounded-md px-2 py-1 break-words" role="status"></p>
        <p data-error class="{{ $errors->has($field) ? '' : 'hidden' }} text-xs rounded-md px-2 py-1 break-words bg-rose-50 text-rose-700">{{ $errors->first($field) }}</p>

        @if($recognitionEnabled || $onDeviceEnabled)
            <input type="hidden" name="readings[{{ $meter->id }}][suggested]" value="{{ old("readings.{$meter->id}.suggested", $reading?->suggested_reading) }}" data-suggested-input>
            <div data-recognize-status class="hidden text-xs rounded-md px-2 py-1 break-words space-y-0.5" role="status"></div>
        @endif
    </div>
@endif
