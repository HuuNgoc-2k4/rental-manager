@extends('layouts.app')

@section('title', 'Hợp đồng')

@php
    $vnd = fn ($amount) => number_format((int) $amount, 0, ',', '.').' đ';
    $lifecycles = [
        '' => ['Tất cả', $counts['all'] ?? 0, null],
        'active' => ['Đang hiệu lực', $counts['active'] ?? 0, 'bg-blue-500'],
        'expiring_soon' => ['Sắp hết hạn', $counts['expiring_soon'] ?? 0, 'bg-amber-500'],
        'doc_missing' => ['Chưa lập văn bản', $counts['doc_missing'] ?? 0, 'bg-slate-400'],
        'doc_pending' => ['Chờ duyệt', $counts['doc_pending'] ?? 0, 'bg-amber-400'],
        'doc_rejected' => ['Yêu cầu sửa', $counts['doc_rejected'] ?? 0, 'bg-rose-500'],
        'unsettled' => ['Chờ tất toán', $counts['unsettled'] ?? 0, 'bg-rose-400'],
        'ended' => ['Đã kết thúc', $counts['ended'] ?? 0, 'bg-slate-300']
    ];
    $hasFilter = $filters['lifecycle'] !== '' || $filters['property_id'] !== null || $filters['keyword'] !== '';
@endphp

@section('content')
    <div class="space-y-4">
        {{-- Thanh lọc vòng đời hợp đồng --}}
        <div class="flex items-center gap-1.5 overflow-x-auto -mx-3.5 px-3.5 sm:mx-0 sm:px-0 pb-1" role="group" aria-label="Lọc vòng đời hợp đồng">
            @foreach($lifecycles as $key => [$label, $count, $dot])
                @php
                    $isActive = $filters['lifecycle'] === $key;
                    $url = route('manage.contracts.index', array_filter([
                        'lifecycle' => $key,
                        'property_id' => $filters['property_id'],
                        'keyword' => $filters['keyword']
                    ], fn ($v) => $v !== null && $v !== ''));
                @endphp
                <a href="{{ $url }}" class="chip {{ $isActive ? 'chip-active' : 'chip-idle' }}">
                    @if($dot && !$isActive)<span class="w-2 h-2 rounded-full shrink-0 {{ $dot }}"></span>@endif
                    <span>{{ $label }}</span>
                    <span class="text-xs opacity-75 tabular-nums">{{ $count }}</span>
                </a>
            @endforeach
        </div>

        {{-- Thanh tìm kiếm & chọn khu --}}
        <form method="GET" action="{{ route('manage.contracts.index') }}" class="flex flex-col sm:flex-row gap-2">
            @if($filters['lifecycle'] !== '')
                <input type="hidden" name="lifecycle" value="{{ $filters['lifecycle'] }}">
            @endif
            <div class="flex gap-2 flex-1 min-w-0">
                <div class="relative flex-1 min-w-0">
                    <i data-lucide="search" class="w-4 h-4 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none"></i>
                    <input type="search" name="keyword" value="{{ $filters['keyword'] }}" placeholder="Tìm phòng, chủ hộ, số hợp đồng, SĐT" aria-label="Tìm hợp đồng" class="form-input pl-9">
                </div>
                <button type="submit" class="btn btn-outline shrink-0">Tìm</button>
            </div>
            <div class="flex gap-2 shrink-0">
                @if($properties->count() > 1)
                    <select name="property_id" onchange="this.form.submit()" aria-label="Khu trọ" class="form-input flex-1 sm:w-44">
                        <option value="">Tất cả khu</option>
                        @foreach($properties as $property)
                            <option value="{{ $property->id }}" @selected($filters['property_id'] === $property->id)>{{ $property->name }}</option>
                        @endforeach
                    </select>
                @endif
                @if($hasFilter)
                    <a href="{{ route('manage.contracts.index') }}" class="btn btn-secondary shrink-0">Xóa lọc</a>
                @endif
            </div>
        </form>

        <div class="card overflow-hidden">
            @if($contracts->isEmpty())
                <x-ui.empty-state icon="file-signature" title="Không có hợp đồng phù hợp" text="Thử đổi bộ lọc hoặc cho thuê một phòng trống để tạo hợp đồng mới." />
            @else
                {{-- Mobile list --}}
                <div class="divide-y divide-slate-100 lg:hidden">
                    @foreach($contracts as $contract)
                        @php
                            $owner = $contract->contractTenants->first()?->tenant;
                            $doc = $contract->document;
                            $docStatus = $doc ? \App\Enums\Contract\ContractDocumentStatus::tryFrom($doc->status) : null;
                            $statusEnum = \App\Enums\Contract\ContractStatus::tryFrom($contract->status);
                            $isActive = $contract->status === \App\Enums\Contract\ContractStatus::Active->value;
                            $daysLeft = ($isActive && $contract->end_date) ? (int) now()->startOfDay()->diffInDays($contract->end_date, false) : null;
                            $needsSettlement = !$isActive && !$contract->settlement;
                            $primaryUrl = $needsSettlement
                                ? route('manage.contracts.settlement.show', $contract)
                                : ($doc ? route('manage.contracts.documents.show', $doc) : route('manage.rooms.show', $contract->room));
                        @endphp
                        <a href="{{ $primaryUrl }}" class="block px-4 py-3.5 hover:bg-slate-50 transition-colors space-y-2">
                            <div class="flex items-start justify-between gap-2">
                                <div class="min-w-0">
                                    <p class="text-sm font-semibold text-slate-900 break-words">Phòng {{ $contract->room->name }} · {{ $owner?->full_name ?? 'Chưa có chủ hộ' }}</p>
                                    <p class="text-xs text-slate-500 break-words mt-0.5">{{ $contract->room->property->name }}@if($doc) · {{ $doc->code }}@endif</p>
                                </div>
                                <span class="text-sm font-semibold text-slate-900 tabular-nums whitespace-nowrap">{{ $vnd($doc->rent ?? $contract->room->base_rent) }}</span>
                            </div>
                            <div class="flex flex-wrap items-center gap-1.5">
                                @if($statusEnum)<span class="badge {{ $statusEnum->color() }}">{{ $statusEnum->label() }}</span>@endif
                                @if($docStatus)
                                    <span class="badge {{ $docStatus->color() }}">{{ $docStatus->label() }}</span>
                                @elseif($isActive)
                                    <span class="badge bg-amber-50 text-amber-800 ring-amber-600/20">Chưa lập văn bản</span>
                                @endif
                                @if($daysLeft !== null && $daysLeft <= 30)
                                    <span class="badge {{ $daysLeft < 0 ? 'bg-rose-50 text-rose-700 ring-rose-600/20' : 'bg-amber-50 text-amber-800 ring-amber-600/20' }}">
                                        {{ $daysLeft < 0 ? 'Hết hạn '.abs($daysLeft).' ngày' : 'Còn '.$daysLeft.' ngày' }}
                                    </span>
                                @endif
                                @if($needsSettlement)
                                    <span class="badge bg-rose-50 text-rose-700 ring-rose-600/20">Chờ tất toán cọc</span>
                                @endif
                            </div>
                            <p class="text-xs text-slate-400 tabular-nums">
                                {{ $contract->start_date->format('d/m/Y') }} - {{ $contract->ended_at ? $contract->ended_at->format('d/m/Y') : ($contract->end_date?->format('d/m/Y') ?? 'Không thời hạn') }}
                            </p>
                        </a>
                    @endforeach
                </div>

                {{-- Desktop table --}}
                <div class="hidden lg:block overflow-x-auto">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th class="data-th">Phòng &amp; Mã HĐ</th>
                                <th class="data-th">Chủ hộ</th>
                                <th class="data-th">Thời hạn</th>
                                <th class="data-th">Văn bản &amp; Trạng thái</th>
                                <th class="data-th text-right">Giá thuê / Cọc</th>
                                <th class="data-th text-right">Thao tác</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @foreach($contracts as $contract)
                                @php
                                    $owner = $contract->contractTenants->first()?->tenant;
                                    $doc = $contract->document;
                                    $docStatus = $doc ? \App\Enums\Contract\ContractDocumentStatus::tryFrom($doc->status) : null;
                                    $statusEnum = \App\Enums\Contract\ContractStatus::tryFrom($contract->status);
                                    $isActive = $contract->status === \App\Enums\Contract\ContractStatus::Active->value;
                                    $daysLeft = ($isActive && $contract->end_date) ? (int) now()->startOfDay()->diffInDays($contract->end_date, false) : null;
                                    $needsSettlement = !$isActive && !$contract->settlement;
                                @endphp
                                <tr class="hover:bg-slate-50/90 transition-colors">
                                    <td class="data-td">
                                        <a href="{{ route('manage.rooms.show', $contract->room) }}" class="font-semibold text-slate-900 hover:text-teal-700 break-words">
                                            Phòng {{ $contract->room->name }}
                                        </a>
                                        <p class="text-xs text-slate-500 break-words">{{ $contract->room->property->name }}@if($doc) · {{ $doc->code }}@endif</p>
                                    </td>
                                    <td class="data-td">
                                        @if($owner)
                                            <div class="flex items-center gap-2.5 min-w-0">
                                                @include('partials.avatar', ['name' => $owner->full_name, 'size' => 'w-7 h-7 text-[11px]'])
                                                <div class="min-w-0">
                                                    <p class="font-medium text-slate-800 break-words">{{ $owner->full_name }}</p>
                                                    @if($owner->phone)<p class="text-xs text-slate-400 tabular-nums">{{ $owner->phone }}</p>@endif
                                                </div>
                                            </div>
                                        @else
                                            <span class="text-slate-400">-</span>
                                        @endif
                                    </td>
                                    <td class="data-td whitespace-nowrap">
                                        <p class="text-slate-800 tabular-nums">{{ $contract->start_date->format('d/m/Y') }} - {{ $contract->ended_at ? $contract->ended_at->format('d/m/Y') : ($contract->end_date?->format('d/m/Y') ?? 'Không thời hạn') }}</p>
                                        @if($daysLeft !== null && $daysLeft <= 30)
                                            <p class="text-xs font-medium mt-0.5 {{ $daysLeft < 0 ? 'text-rose-600' : 'text-amber-700' }}">
                                                {{ $daysLeft < 0 ? 'Đã quá hạn '.abs($daysLeft).' ngày' : 'Còn '.$daysLeft.' ngày' }}
                                            </p>
                                        @endif
                                    </td>
                                    <td class="data-td">
                                        <div class="flex items-center gap-1.5 flex-wrap">
                                            @if($statusEnum)<span class="badge {{ $statusEnum->color() }}">{{ $statusEnum->label() }}</span>@endif
                                            @if($docStatus)
                                                <span class="badge {{ $docStatus->color() }}">{{ $docStatus->label() }}</span>
                                            @elseif($isActive)
                                                <span class="badge bg-amber-50 text-amber-800 ring-amber-600/20">Chưa lập văn bản</span>
                                            @endif
                                            @if($needsSettlement)
                                                <span class="badge bg-rose-50 text-rose-700 ring-rose-600/20">Chờ tất toán</span>
                                            @elseif($contract->settlement)
                                                <span class="badge bg-emerald-50 text-emerald-700 ring-emerald-600/20">Đã tất toán</span>
                                            @endif
                                        </div>
                                    </td>
                                    <td class="data-td text-right whitespace-nowrap">
                                        <p class="font-semibold text-slate-900 tabular-nums">{{ $vnd($doc->rent ?? $contract->room->base_rent) }}</p>
                                        @if($doc)
                                            <p class="text-xs text-slate-500 tabular-nums">Cọc {{ $vnd($doc->deposit) }}</p>
                                        @endif
                                    </td>
                                    <td class="data-td text-right whitespace-nowrap">
                                        <div class="inline-flex items-center justify-end gap-1.5">
                                            @if($needsSettlement)
                                                <a href="{{ route('manage.contracts.settlement.show', $contract) }}" class="btn btn-primary btn-sm">Tất toán</a>
                                            @elseif($doc)
                                                <a href="{{ route('manage.contracts.documents.show', $doc) }}" class="btn btn-outline btn-sm">Văn bản</a>
                                                @if($doc->isApproved())
                                                    <a href="{{ route('manage.contracts.documents.pdf', $doc) }}" class="btn-icon btn-outline" title="Tải PDF" aria-label="Tải PDF">
                                                        <i data-lucide="file-down" class="w-4 h-4"></i>
                                                    </a>
                                                @endif
                                            @else
                                                <a href="{{ route('manage.rooms.show', $contract->room) }}" class="btn btn-soft btn-sm">Mở phòng</a>
                                            @endif
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>

        @if($contracts->hasPages())
            <div>{{ $contracts->links() }}</div>
        @endif
    </div>
@endsection
