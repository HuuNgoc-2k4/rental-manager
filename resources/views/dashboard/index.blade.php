@extends('layouts.app')

@section('title', 'Tổng quan')

@php
    $vnd = fn ($amount) => number_format((int) $amount, 0, ',', '.').' đ';
    $pendingTotal = $pendingMembers->count() + $declarations->count();
    $contractIssueTotal = $contractIssues['rejected']->count() + $contractIssues['expiring']->count();
    $unsettledCount = $unsettledContracts->count();
    $overdueDebt = $debtTotals['overdue'] > 0;
    $urgentTotal = $pendingTotal + $contractIssueTotal + $unsettledCount + (int) $debtTotals['overdue_contracts'];
    $billable = max(1, (int) $cycle['billable_rooms']);
    $funnelSteps = [
        [
            'step' => '1',
            'label' => 'Chốt số',
            'done' => $cycle['recorded_rooms'],
            'total' => $cycle['billable_rooms'],
            'pct' => $cycle['billable_rooms'] > 0 ? (int) round($cycle['recorded_rooms'] * 100 / $billable) : 0,
            'bar' => 'bg-teal-600',
            'url' => route('manage.meter-readings.index', ['period' => $cycle['period']])
        ],
        [
            'step' => '2',
            'label' => 'Phiếu thu',
            'done' => $cycle['issued_rooms'],
            'total' => $cycle['billable_rooms'],
            'pct' => $cycle['billable_rooms'] > 0 ? (int) round($cycle['issued_rooms'] * 100 / $billable) : 0,
            'bar' => 'bg-blue-600',
            'url' => route('manage.invoices.index', ['period' => $cycle['period'], 'property_id' => $filters['property_id']])
        ],
        [
            'step' => '3',
            'label' => 'Thu đủ',
            'done' => $cycle['paid_rooms'],
            'total' => $cycle['billable_rooms'],
            'pct' => $cycle['paid_rate'],
            'bar' => 'bg-emerald-600',
            'url' => route('manage.debts.index', ['property_id' => $filters['property_id']])
        ]
    ];
@endphp

@section('page_actions')
    <div class="flex items-center gap-2 w-full sm:w-auto">
        @if($properties->count() > 1)
            <form method="GET" action="{{ route('dashboard') }}" class="flex-1 sm:flex-none">
                <select name="property_id" onchange="this.form.submit()" class="form-input sm:w-44" aria-label="Khu trọ">
                    <option value="">Tất cả khu</option>
                    @foreach($properties as $property)
                        <option value="{{ $property->id }}" @selected($filters['property_id'] === $property->id)>{{ $property->name }}</option>
                    @endforeach
                </select>
            </form>
        @endif
        <a href="{{ route('manage.reports.index', array_filter(['property_id' => $filters['property_id']])) }}" class="btn btn-outline shrink-0">
            <i data-lucide="bar-chart-3" class="w-4 h-4"></i> Báo cáo năm
        </a>
    </div>
@endsection

@section('content')
    <div class="space-y-4 sm:space-y-5">
        {{-- Hàng 1: 4 chỉ số vận hành thời gian thực --}}
        <div class="grid grid-cols-2 lg:grid-cols-4 gap-2.5 sm:gap-3">
            <x-ui.stat-card
                label="Lấp đầy"
                :value="$portfolio['occupancy_rate'].'%'"
                :sub="$portfolio['vacancy_loss'] > 0 ? $portfolio['occupied'].'/'.$portfolio['total'].' phòng · Trống -'.number_format($portfolio['vacancy_loss'] / 1000000, 1, ',', '').'tr' : $portfolio['occupied'].'/'.$portfolio['total'].' phòng · Kín phòng'"
                icon="door-open"
                :tone="$portfolio['vacant'] > 0 ? 'teal' : 'emerald'"
                :href="route('manage.rooms.index')"
                :hero="true"
            >
                <div class="flex h-1.5 rounded-full overflow-hidden bg-slate-100">
                    @if($portfolio['total'] > 0)
                        @if($portfolio['occupied'] > 0)<div class="bg-teal-600" style="width: {{ $portfolio['occupied'] * 100 / $portfolio['total'] }}%"></div>@endif
                        @if($portfolio['maintenance'] > 0)<div class="bg-amber-400" style="width: {{ $portfolio['maintenance'] * 100 / $portfolio['total'] }}%"></div>@endif
                    @endif
                </div>
            </x-ui.stat-card>

            <x-ui.stat-card
                label="Thực thu tháng này"
                :value="$vnd($collectedThisMonth)"
                :sub="'Kỳ '.$cycle['period_label'].': '.$cycle['paid_rooms'].'/'.$cycle['billable_rooms'].' thu đủ'"
                icon="wallet"
                tone="emerald"
                :href="route('manage.meter-readings.index', ['period' => $cycle['period']])"
                :hero="true"
            />

            <x-ui.stat-card
                label="Còn phải thu"
                :value="$vnd($debtTotals['remaining'])"
                :sub="$overdueDebt ? 'Quá hạn '.$debtTotals['overdue_contracts'].' hộ' : 'Không quá hạn'"
                icon="circle-dollar-sign"
                :tone="$overdueDebt ? 'rose' : 'slate'"
                :href="route('manage.debts.index', ['property_id' => $filters['property_id']])"
                :hero="true"
            />

            <x-ui.stat-card
                label="Việc cần xử lý"
                :value="(string) $urgentTotal"
                :sub="$urgentTotal > 0 ? ($debtTotals['overdue_contracts'] > 0 ? $debtTotals['overdue_contracts'].' nợ · ' : '').$contractIssueTotal.' HĐ · '.$pendingTotal.' duyệt' : 'Đã xử lý hết'"
                icon="bell-ring"
                :tone="$urgentTotal > 0 ? 'amber' : 'teal'"
                :href="route('manage.tenants.index').'#approvals'"
                :hero="true"
            />
        </div>

        {{-- Hàng 2: 7/5 — Trái: Phễu thu tiền tháng & Sơ đồ phòng trống theo khu | Phải: Hàng đợi xử lý ngay --}}
        <div class="grid grid-cols-1 lg:grid-cols-12 gap-4 items-start">
            {{-- Cột phải (ưu tiên lên đầu ở mobile): Hàng đợi việc cần xử lý ngay --}}
            <div class="lg:col-span-5 lg:order-2 space-y-4">
                <x-ui.card title="Cần xử lý ngay" subtitle="Ưu tiên theo mức độ gấp trong ngày" :padded="false" :overflow="true">
                    <div class="divide-y divide-slate-100">
                        {{-- 1. Hộ nợ quá hạn --}}
                        @foreach($overdueList as $row)
                            @php
                                $ended = $row['contract']->status === \App\Enums\Contract\ContractStatus::Ended->value;
                                $debtUrl = $ended ? route('manage.contracts.settlement.show', $row['contract']) : route('manage.invoices.show', $row['oldest']);
                            @endphp
                            <a href="{{ $debtUrl }}" class="flex items-center gap-3 px-4 py-3 min-h-[54px] hover:bg-rose-50/40 transition-colors">
                                <span class="w-8 h-8 rounded-lg bg-rose-50 text-rose-600 flex items-center justify-center shrink-0">
                                    <i data-lucide="alert-circle" class="w-4 h-4"></i>
                                </span>
                                <div class="min-w-0 flex-1">
                                    <p class="text-sm font-semibold text-slate-900 break-words">Phòng {{ $row['room']->name }} · Nợ quá hạn {{ $row['max_days'] }} ngày</p>
                                    <p class="text-xs text-slate-500 break-words">{{ $row['room']->property->name }}@if($row['owner']) · {{ $row['owner'] }}@endif</p>
                                </div>
                                <span class="text-sm font-bold text-rose-600 tabular-nums whitespace-nowrap">{{ $vnd($row['remaining']) }}</span>
                            </a>
                        @endforeach

                        {{-- 2. Hợp đồng bị yêu cầu sửa --}}
                        @foreach($contractIssues['rejected']->take(3) as $contract)
                            <a href="{{ route('manage.contracts.documents.show', [$contract->document, 'edit' => 1]) }}" class="flex items-center gap-3 px-4 py-3 min-h-[54px] hover:bg-rose-50/40 transition-colors">
                                <span class="w-8 h-8 rounded-lg bg-rose-50 text-rose-600 flex items-center justify-center shrink-0">
                                    <i data-lucide="file-warning" class="w-4 h-4"></i>
                                </span>
                                <div class="min-w-0 flex-1">
                                    <p class="text-sm font-semibold text-slate-900 break-words">Phòng {{ $contract->room->name }} yêu cầu sửa hợp đồng</p>
                                    <p class="text-xs text-slate-500 break-words">{{ $contract->room->property->name }} · {{ $contract->document->code }}</p>
                                </div>
                                <span class="badge bg-rose-50 text-rose-700 ring-rose-600/20">Sửa HĐ</span>
                            </a>
                        @endforeach

                        {{-- 3. Hợp đồng sắp/đã hết hạn trong 30 ngày --}}
                        @foreach($contractIssues['expiring']->take(4) as $contract)
                            @php $daysLeft = (int) now()->startOfDay()->diffInDays($contract->end_date, false); @endphp
                            <a href="{{ route('manage.rooms.show', $contract->room) }}" class="flex items-center gap-3 px-4 py-3 min-h-[54px] hover:bg-amber-50/40 transition-colors">
                                <span class="w-8 h-8 rounded-lg bg-amber-50 text-amber-700 flex items-center justify-center shrink-0">
                                    <i data-lucide="calendar-clock" class="w-4 h-4"></i>
                                </span>
                                <div class="min-w-0 flex-1">
                                    <p class="text-sm font-semibold text-slate-900 break-words">HĐ phòng {{ $contract->room->name }} {{ $daysLeft < 0 ? 'đã hết hạn '.abs($daysLeft).' ngày' : 'còn '.$daysLeft.' ngày' }}</p>
                                    <p class="text-xs text-slate-500 break-words">{{ $contract->room->property->name }} · Hạn {{ $contract->end_date->format('d/m/Y') }}</p>
                                </div>
                                <span class="badge {{ $daysLeft < 0 ? 'bg-rose-50 text-rose-700 ring-rose-600/20' : 'bg-amber-50 text-amber-800 ring-amber-600/20' }}">Gia hạn</span>
                            </a>
                        @endforeach

                        {{-- 4. Chờ tất toán cọc --}}
                        @foreach($unsettledContracts->take(3) as $contract)
                            <a href="{{ route('manage.contracts.settlement.show', $contract) }}" class="flex items-center gap-3 px-4 py-3 min-h-[54px] hover:bg-amber-50/40 transition-colors">
                                <span class="w-8 h-8 rounded-lg bg-amber-50 text-amber-700 flex items-center justify-center shrink-0">
                                    <i data-lucide="receipt" class="w-4 h-4"></i>
                                </span>
                                <div class="min-w-0 flex-1">
                                    <p class="text-sm font-semibold text-slate-900 break-words">Phòng {{ $contract->room->name }} chờ tất toán cọc</p>
                                    <p class="text-xs text-slate-500 break-words">{{ $contract->room->property->name }} · Trả phòng {{ $contract->ended_at?->format('d/m/Y') }}</p>
                                </div>
                                <span class="badge bg-amber-50 text-amber-800 ring-amber-600/20">Tất toán</span>
                            </a>
                        @endforeach

                        {{-- 5. Duyệt thành viên & khai báo CCCD --}}
                        @foreach($pendingMembers->take(3) as $link)
                            <a href="{{ route('manage.tenants.index').'#approvals' }}" class="flex items-center gap-3 px-4 py-3 min-h-[52px] hover:bg-slate-50 transition-colors">
                                @include('partials.avatar', ['name' => $link->tenant->full_name, 'size' => 'w-8 h-8 text-xs'])
                                <div class="min-w-0 flex-1">
                                    <p class="text-sm font-semibold text-slate-900 break-words">{{ $link->tenant->full_name }}</p>
                                    <p class="text-xs text-slate-500 break-words">Phòng {{ $link->contract->room->name }} · {{ $link->contract->room->property->name }}</p>
                                </div>
                                <span class="badge bg-amber-50 text-amber-800 ring-amber-600/20">Duyệt ở cùng</span>
                            </a>
                        @endforeach

                        @foreach($declarations->take(3) as $tenant)
                            <a href="{{ route('manage.tenants.index').'#approvals' }}" class="flex items-center gap-3 px-4 py-3 min-h-[52px] hover:bg-slate-50 transition-colors">
                                @include('partials.avatar', ['name' => $tenant->full_name, 'size' => 'w-8 h-8 text-xs'])
                                <div class="min-w-0 flex-1">
                                    <p class="text-sm font-semibold text-slate-900 break-words">{{ $tenant->full_name }}</p>
                                    <p class="text-xs text-slate-500 break-words">Khai báo CCCD {{ $tenant->updated_at?->locale('vi')->diffForHumans() }}</p>
                                </div>
                                <span class="badge bg-teal-50 text-teal-800 ring-teal-600/20">Duyệt CCCD</span>
                            </a>
                        @endforeach

                        @if($urgentTotal === 0)
                            <x-ui.empty-state icon="check-check" title="Hôm nay không có việc khẩn" text="Không có hộ quá hạn, hợp đồng sắp hết hạn hay hồ sơ chờ duyệt." />
                        @endif
                    </div>
                </x-ui.card>
            </div>

            {{-- Cột trái: Tiến độ thu kỳ hiện tại (gọn 3 bước ngang) + Lấp đầy theo tòa nhà --}}
            <div class="lg:col-span-7 lg:order-1 space-y-4">
                {{-- Card 1: Thu tiền kỳ hiện tại — 3 bước ngang bấm trực tiếp + 1 dòng tóm tắt --}}
                <x-ui.card :title="'Thu tiền kỳ '.$cycle['period_label']">
                    <x-slot:actions>
                        <a href="{{ route('manage.meter-readings.index', ['period' => $cycle['period']]) }}" class="btn btn-primary btn-sm">
                            <i data-lucide="scan-line" class="w-3.5 h-3.5"></i> Mở thu tiền
                        </a>
                    </x-slot:actions>

                    @if($cycle['billable_rooms'] === 0)
                        <x-ui.empty-state icon="wallet" :title="'Chưa có phòng cần thu kỳ '.$cycle['period_label']" />
                    @else
                        <div class="grid grid-cols-3 gap-2">
                            @foreach($funnelSteps as $step)
                                <a href="{{ $step['url'] }}" class="group rounded-xl border border-slate-200/80 bg-slate-50/50 hover:bg-white hover:border-teal-300 p-2.5 sm:p-3 transition-all min-w-0">
                                    <div class="flex items-center justify-between gap-1 text-[11px] sm:text-xs">
                                        <span class="font-medium text-slate-500 group-hover:text-teal-700 truncate">{{ $step['step'] }}. {{ $step['label'] }}</span>
                                        <span class="hidden sm:inline font-semibold text-slate-400 tabular-nums shrink-0">{{ $step['pct'] }}%</span>
                                    </div>
                                    <p class="text-base sm:text-lg font-bold text-slate-900 tabular-nums mt-1 whitespace-nowrap">
                                        {{ $step['done'] }}<span class="text-[11px] sm:text-xs font-medium text-slate-400">/{{ $step['total'] }}</span>
                                    </p>
                                    <div class="h-1.5 rounded-full bg-slate-200/70 overflow-hidden mt-1.5 sm:mt-2">
                                        <div class="h-full rounded-full {{ $step['bar'] }}" style="width: {{ $step['pct'] }}%"></div>
                                    </div>
                                </a>
                            @endforeach
                        </div>

                        <div class="flex flex-wrap items-center justify-between gap-2 mt-3.5 pt-3 border-t border-slate-100 text-xs tabular-nums">
                            <span class="text-slate-500">
                                Đã thu <b class="text-emerald-700">{{ $vnd($cycle['paid']) }}</b>
                                <span class="text-slate-400">/ {{ $vnd($cycle['billed']) }} đã phát hành</span>
                            </span>
                            <span class="{{ $cycle['remaining'] > 0 ? 'text-rose-600 font-semibold' : 'text-emerald-700 font-medium' }}">
                                {{ $cycle['remaining'] > 0 ? 'Còn '.$vnd($cycle['remaining']) : 'Đã thu đủ' }}
                            </span>
                        </div>
                    @endif
                </x-ui.card>

                {{-- Card 2: Lấp đầy theo tòa nhà — thanh trống màu xám để nhìn thấy ngay khoảng trống --}}
                <x-ui.card title="Lấp đầy theo tòa nhà" :padded="false" :overflow="true">
                    <x-slot:actions>
                        <a href="{{ route('manage.rooms.index') }}" class="card-link">Sơ đồ phòng</a>
                    </x-slot:actions>

                    @forelse($portfolio['properties'] as $item)
                        @php
                            $prop = $item['property'];
                            $roomTotal = max($item['total'], 1);
                        @endphp
                        <div class="px-4 py-3.5 border-b border-slate-100 last:border-b-0 space-y-2">
                            <div class="flex items-baseline justify-between gap-2">
                                <div class="flex items-baseline gap-x-2 gap-y-0.5 flex-wrap min-w-0">
                                    <a href="{{ route('manage.rooms.index').'#property-'.$prop->id }}" class="text-sm font-bold text-slate-900 hover:text-teal-700 break-words">
                                        {{ $prop->name }}
                                    </a>
                                    <span class="text-xs text-slate-500 tabular-nums whitespace-nowrap">{{ $item['occupied'] }}/{{ $item['total'] }} phòng</span>
                                    @if($item['maintenance'] > 0)
                                        <span class="text-xs font-medium text-amber-700 whitespace-nowrap">· {{ $item['maintenance'] }} sửa</span>
                                    @endif
                                </div>
                                <span class="text-sm font-bold tabular-nums shrink-0 {{ $item['occupancy_rate'] >= 80 ? 'text-teal-700' : 'text-slate-800' }}">{{ $item['occupancy_rate'] }}%</span>
                            </div>

                            {{-- Phần trống để nền xám tự nhiên giúp nhận diện ngay khoảng phòng còn trống --}}
                            <div class="flex h-2 rounded-full overflow-hidden bg-slate-100">
                                @if($item['occupied'] > 0)
                                    <div class="bg-teal-600" style="width: {{ $item['occupied'] * 100 / $roomTotal }}%" title="Đang thuê: {{ $item['occupied'] }}"></div>
                                @endif
                                @if($item['maintenance'] > 0)
                                    <div class="bg-amber-400" style="width: {{ $item['maintenance'] * 100 / $roomTotal }}%" title="Đang sửa: {{ $item['maintenance'] }}"></div>
                                @endif
                            </div>

                            @if($item['vacant_rooms']->isNotEmpty())
                                <div class="flex flex-wrap items-center gap-1.5 pt-0.5">
                                    <span class="text-xs text-slate-400">Trống:</span>
                                    @foreach($item['vacant_rooms']->take(8) as $vRoom)
                                        <a href="{{ route('manage.rooms.show', $vRoom) }}"
                                           title="Cho thuê phòng {{ $vRoom->name }} ({{ $vnd($vRoom->base_rent) }}/tháng)"
                                           class="inline-flex items-center min-h-[32px] sm:min-h-0 px-2.5 sm:px-2 py-1 sm:py-0.5 rounded-md bg-emerald-50 text-emerald-800 ring-1 ring-inset ring-emerald-600/20 text-xs font-semibold hover:bg-emerald-100 transition-colors">
                                            P.{{ $vRoom->name }}
                                        </a>
                                    @endforeach
                                    @if($item['vacant_rooms']->count() > 8)
                                        <a href="{{ route('manage.rooms.index').'#property-'.$prop->id }}" class="text-xs font-semibold text-teal-700 hover:underline">+{{ $item['vacant_rooms']->count() - 8 }}</a>
                                    @endif
                                </div>
                            @endif
                        </div>
                    @empty
                        <x-ui.empty-state icon="building-2" title="Chưa có khu trọ nào">
                            <a href="{{ route('manage.rooms.index') }}" class="btn btn-primary btn-sm"><i data-lucide="plus" class="w-4 h-4"></i> Thêm khu đầu tiên</a>
                        </x-ui.empty-state>
                    @endforelse
                </x-ui.card>
            </div>
        </div>
    </div>
@endsection
