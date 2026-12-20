{{--
    Thông tin phòng dùng chung: trang chi tiết phòng (admin) và Phòng của tôi (hộ thuê).
    Giá thuê, cọc, điện nước, dịch vụ chỉ có trên văn bản hợp đồng (phòng chỉ có giá niêm yết base_rent),
    nên có văn bản thì lấy theo văn bản, chưa có thì hiện giá niêm yết.

    @param \App\Models\Room $room             đã nạp property
    @param \App\Models\ContractDocument|null $document  văn bản người xem được phép thấy
    @param int $residentCount                 số người đang ở (đã duyệt)
    @param bool $canEditFurniture             admin: hiện nút sửa checklist nội thất (mặc định chỉ xem)
    @param bool $bare                         true: không bọc thẻ và không tiêu đề (đã nằm trong khối thu gọn)
--}}
@php
    $vnd = fn ($amount) => number_format((int) $amount, 0, ',', '.').'đ';
    $facts = array_filter([
        [$document ? 'Giá thuê (theo hợp đồng)' : 'Giá thuê niêm yết', $vnd($document->rent ?? $room->base_rent).'/tháng'],
        $document ? ['Tiền cọc', $vnd($document->deposit)] : null,
        ['Diện tích', $room->area ? str_replace('.', ',', (string) (float) $room->area).' m²' : 'Chưa có'],
        ['Loại phòng', $room->room_type ?: 'Chưa có'],
        // Phòng chưa có người ở thì không hiện số người
        $residentCount > 0 ? ['Số người ở', $residentCount.' người'] : null,
        $document ? ['Hạn đóng tiền', 'Ngày '.$document->payment_day.' hằng tháng'] : null
    ]);
    $furniture = collect($room->furniture ?? []);
    $brokenCount = $furniture->where('condition', 'broken')->count();
    $charges = $document ? array_merge(
        [['Điện', $vnd($document->electric_price), 'kWh'], ['Nước', $vnd($document->water_price), 'm³']],
        array_map(fn ($service) => [$service['name'] ?? '', $vnd($service['amount'] ?? 0), $service['unit'] ?? ''], $document->services ?? [])
    ) : [];
@endphp
<div class="{{ empty($bare) ? 'card p-4 sm:p-5' : '' }} space-y-4">
    @if(empty($bare))
        <h2 class="font-bold text-slate-900">Thông tin phòng</h2>
    @endif

    <dl class="grid grid-cols-2 gap-x-4 gap-y-3 text-sm">
        @foreach($facts as [$label, $value])
            <div class="min-w-0">
                <dt class="text-xs text-slate-500 break-words">{{ $label }}</dt>
                <dd class="font-semibold text-slate-900 break-words">{{ $value }}</dd>
            </div>
        @endforeach
    </dl>

    <div>
        <div class="flex items-center justify-between gap-2 mb-1.5">
            <p class="text-xs font-semibold text-slate-500 min-w-0">
                Nội thất
                @if($furniture->isNotEmpty())<span class="font-normal text-slate-400">({{ $furniture->count() }} món)</span>@endif
                @if($brokenCount)<span class="badge bg-rose-50 text-rose-700 ring-rose-600/20 ml-1">{{ $brokenCount }} hỏng</span>@endif
            </p>
            @if(!empty($canEditFurniture))
                <button type="button" onclick="window.openOverlay('furniture-modal')" class="btn btn-outline btn-sm shrink-0"><i data-lucide="pencil" class="w-3.5 h-3.5"></i> Sửa</button>
            @endif
        </div>
        @if($furniture->isNotEmpty())
            <ul class="divide-y divide-slate-100">
                @foreach($furniture as $item)
                    @php $condition = \App\Enums\Property\FurnitureCondition::tryFrom($item['condition'] ?? ''); @endphp
                    <li class="flex items-start gap-3 py-2">
                        <span class="flex-1 min-w-0">
                            <span class="block text-sm text-slate-800 break-words">{{ $item['name'] ?? '' }}@if(($item['quantity'] ?? 1) > 1) <span class="text-slate-500">x{{ $item['quantity'] }}</span>@endif</span>
                            @if(filled($item['note'] ?? null))<span class="block text-xs text-slate-500 break-words">{{ $item['note'] }}</span>@endif
                        </span>
                        @if($condition)<span class="badge shrink-0 {{ $condition->color() }}">{{ $condition->label() }}</span>@endif
                    </li>
                @endforeach
            </ul>
        @else
            <p class="text-sm text-slate-400">Chưa khai báo nội thất.</p>
        @endif
    </div>

    <div>
        <p class="text-xs font-semibold text-slate-500 mb-1.5">Điện nước và dịch vụ</p>
        @if($charges)
            <ul class="divide-y divide-slate-100">
                @foreach($charges as [$name, $amount, $unit])
                    <li class="flex items-center gap-3 py-2">
                        <span class="flex-1 min-w-0 text-sm text-slate-800 break-words">{{ $name }}</span>
                        <span class="text-sm font-semibold text-slate-900 whitespace-nowrap tabular-nums">{{ $amount }}<span class="text-xs font-normal text-slate-500">/{{ $unit }}</span></span>
                    </li>
                @endforeach
            </ul>
        @else
            <p class="text-sm text-slate-400">Hiện khi có hợp đồng.</p>
        @endif
    </div>
</div>
