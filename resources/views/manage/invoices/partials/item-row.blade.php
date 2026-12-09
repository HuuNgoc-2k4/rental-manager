{{--
    Một dòng phiếu thu nháp. Dòng hệ thống (tiền phòng, điện, nước, phí) sửa được số lượng / đơn giá nhưng không xóa;
    chỉ dòng phát sinh (type = extra) mới có nút xóa.

    @param int|string $index
    @param array $row type, description, detail, quantity, unit, unit_price
--}}
@php
    $key = "items.{$index}";
    $isExtra = $row['type'] === \App\Enums\Invoice\InvoiceItemType::Extra->value;
@endphp
<div data-item-row class="rounded-xl border border-slate-200 bg-white p-3 space-y-3">
    <input type="hidden" name="items[{{ $index }}][type]" value="{{ $row['type'] }}">
    <div class="flex items-start gap-2">
        <div class="flex-1 min-w-0">
            <label class="form-label">{{ $isExtra ? 'Nội dung' : (\App\Enums\Invoice\InvoiceItemType::tryFrom($row['type'])?->label() ?? 'Dòng') }}</label>
            <input type="text" name="items[{{ $index }}][description]" required maxlength="255" value="{{ $row['description'] }}" placeholder="VD: Đền hỏng khóa cửa / Giảm trừ" class="form-input {{ $errors->has($key.'.description') ? 'border-rose-300' : '' }}">
            @if(!empty($row['detail']))
                <p class="text-[11px] text-slate-400 font-semibold mt-1 ml-1 break-words">{{ $row['detail'] }}</p>
            @endif
            <input type="hidden" name="items[{{ $index }}][detail]" value="{{ $row['detail'] ?? '' }}">
        </div>
        @if($isExtra)
            <button type="button" onclick="window.removeInvoiceRow(this)" class="btn-icon text-rose-500 hover:bg-rose-50 mt-6" aria-label="Xóa dòng"><i data-lucide="trash-2" class="w-4 h-4"></i></button>
        @endif
    </div>
    <div class="grid grid-cols-5 gap-2 items-end">
        <div class="col-span-2">
            <label class="form-label">Số lượng</label>
            <input type="number" inputmode="decimal" step="any" min="0" data-qty name="items[{{ $index }}][quantity]" required value="{{ $row['quantity'] }}" class="form-input tabular-nums">
        </div>
        <div class="col-span-3">
            <label class="form-label">Đơn giá (đ)</label>
            <input type="number" inputmode="numeric" step="1" data-price name="items[{{ $index }}][unit_price]" required value="{{ $row['unit_price'] }}" class="form-input tabular-nums">
        </div>
        <div class="col-span-2">
            <label class="form-label">Đơn vị</label>
            <input type="text" name="items[{{ $index }}][unit]" maxlength="30" value="{{ $row['unit'] ?? '' }}" class="form-input">
        </div>
        <div class="col-span-3 text-right pb-2.5">
            <p class="text-[11px] font-bold text-slate-400 uppercase tracking-widest">Thành tiền</p>
            <p data-amount class="text-sm font-bold text-slate-900 tabular-nums">—</p>
        </div>
    </div>
</div>
