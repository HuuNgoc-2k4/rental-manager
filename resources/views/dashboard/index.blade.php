@extends('layouts.app')

@section('title', 'Tổng quan')

@php
    $pendingTotal = $pendingMembers->count() + $declarations->count();
    $vnd = fn ($amount) => number_format((int) $amount, 0, ',', '.').' đ';
    $kwh = fn ($value) => rtrim(rtrim(number_format((float) $value, 1, ',', '.'), '0'), ',');
    $pct = fn ($value, $max) => $max > 0 ? max(4, (int) round($value * 100 / $max)) : 0;
    $exportQuery = ['year' => $filters['year'], 'property_id' => $filters['property_id']];
    $overdueDebt = $debtTotals['overdue'] > 0;
    $currentYear = (int) now()->year;
    $yearOptions = range(max($currentYear, (int) $filters['year']), min($currentYear - 4, (int) $filters['year']));

    // [liên kết, nhãn, giá trị, ghi chú, màu giá trị, màu ghi chú]
    $statCards = [
        [route('manage.debts.index'), 'Còn phải thu', $vnd($debtTotals['remaining']), $overdueDebt ? 'Quá hạn '.$vnd($debtTotals['overdue']) : 'Không quá hạn', $overdueDebt ? 'text-rose-600' : 'text-slate-900', $overdueDebt ? 'text-rose-600 font-medium' : 'text-slate-500'],
        [route('manage.meter-readings.index'), 'Thực thu tháng này', $vnd($collectedThisMonth), 'Đã ghi nhận', 'text-emerald-700', 'text-slate-500'],
        [route('manage.rooms.index'), 'Lấp đầy', $occupancy['rate'].'%', $occupancy['occupied'].'/'.$occupancy['total'].' phòng · '.$occupancy['vacant'].' trống'.($occupancy['maintenance'] > 0 ? ' · '.$occupancy['maintenance'].' sửa' : ''), 'text-slate-900', 'text-slate-500'],
        [route('manage.tenants.index').'#approvals', 'Chờ duyệt', (string) $pendingTotal, $pendingTotal > 0 ? 'Thành viên và khai báo' : 'Đã xử lý hết', $pendingTotal > 0 ? 'text-amber-700' : 'text-slate-900', $pendingTotal > 0 ? 'text-amber-700 font-medium' : 'text-slate-500']
    ];
@endphp

@section('page_actions')
    <form id="dash-filter" method="GET" action="{{ route('dashboard') }}" class="flex items-center gap-2 w-full sm:w-auto">
        <select name="property_id" onchange="this.form.submit()" class="form-input flex-1 sm:w-44" aria-label="Khu trọ">
            <option value="">Tất cả khu</option>
            @foreach($properties as $property)<option value="{{ $property->id }}" @selected($filters['property_id'] === $property->id)>{{ $property->name }}</option>@endforeach
        </select>
        <select name="year" onchange="this.form.submit()" class="form-input w-28 shrink-0 tabular-nums" aria-label="Năm">
            @foreach($yearOptions as $yearOption)
                <option value="{{ $yearOption }}" @selected((int) $filters['year'] === $yearOption)>Năm {{ $yearOption }}</option>
            @endforeach
        </select>
    </form>
@endsection

@section('content')
    <div class="space-y-4">
        {{-- Số liệu chính --}}
        <div class="grid grid-cols-2 lg:grid-cols-4 gap-3">
            @foreach($statCards as [$url, $label, $value, $note, $valueTone, $noteTone])
                <a href="{{ $url }}" class="card p-4 hover:border-orange-300 transition-colors min-w-0 group">
                    <p class="section-label">{{ $label }}</p>
                    <p class="stat-value mt-1 {{ $valueTone }}">{{ $value }}</p>
                    <p class="text-xs mt-1 break-words {{ $noteTone }}">{{ $note }}</p>
                </a>
            @endforeach
        </div>

        <div class="grid grid-cols-1 lg:grid-cols-12 gap-4 items-start">
            {{-- Cột phải trên desktop, ưu tiên trên cùng ở mobile: Cần xử lý + Phòng theo khu --}}
            <div class="lg:col-span-5 lg:order-2 space-y-4">
                <div class="card overflow-hidden">
                    <div class="card-header">
                        <h2 class="text-sm font-bold text-slate-900">Cần xử lý</h2>
                        @if($pendingTotal > 0)
                            <a href="{{ route('manage.tenants.index').'#approvals' }}" class="card-link">Mở danh sách ({{ $pendingTotal }})</a>
                        @endif
                    </div>
                    <div class="divide-y divide-slate-100">
                        @if($overdueDebt)
                            <a href="{{ route('manage.debts.index', ['property_id' => $filters['property_id']]) }}" class="flex items-center gap-3 px-4 py-3 min-h-[52px] hover:bg-slate-50 transition-colors">
                                <span class="w-2 h-2 rounded-full bg-rose-500 shrink-0"></span>
                                <p class="flex-1 min-w-0 text-sm font-medium text-slate-800">{{ $debtTotals['overdue_contracts'] }} hộ nợ quá hạn</p>
                                <p class="text-sm font-bold text-rose-600 tabular-nums whitespace-nowrap">{{ $vnd($debtTotals['overdue']) }}</p>
                            </a>
                        @endif
                        @if($unsettledCount > 0)
                            <a href="{{ route('manage.debts.index', ['property_id' => $filters['property_id']]) }}" class="flex items-center gap-3 px-4 py-3 min-h-[52px] hover:bg-slate-50 transition-colors">
                                <span class="w-2 h-2 rounded-full bg-amber-500 shrink-0"></span>
                                <p class="flex-1 min-w-0 text-sm font-medium text-slate-800">{{ $unsettledCount }} hợp đồng chờ tất toán cọc</p>
                                <i data-lucide="chevron-right" class="w-4 h-4 text-slate-300 shrink-0"></i>
                            </a>
                        @endif
                        @foreach($pendingMembers->take(4) as $link)
                            <a href="{{ route('manage.tenants.index').'#approvals' }}" class="flex items-center gap-3 px-4 py-3 min-h-[52px] hover:bg-slate-50 transition-colors">
                                @include('partials.avatar', ['name' => $link->tenant->full_name, 'size' => 'w-8 h-8 text-xs'])
                                <div class="min-w-0 flex-1">
                                    <p class="text-sm font-medium text-slate-900 break-words">{{ $link->tenant->full_name }}</p>
                                    <p class="text-xs text-slate-500 break-words">Phòng {{ $link->contract->room->name }} · {{ $link->contract->room->property->name }}</p>
                                </div>
                                <span class="badge bg-slate-100 text-slate-700 ring-slate-500/15">Thành viên</span>
                            </a>
                        @endforeach
                        @foreach($declarations->take(4) as $tenant)
                            <a href="{{ route('manage.tenants.index').'#approvals' }}" class="flex items-center gap-3 px-4 py-3 min-h-[52px] hover:bg-slate-50 transition-colors">
                                @include('partials.avatar', ['name' => $tenant->full_name, 'size' => 'w-8 h-8 text-xs'])
                                <div class="min-w-0 flex-1">
                                    <p class="text-sm font-medium text-slate-900 break-words">{{ $tenant->full_name }}</p>
                                    <p class="text-xs text-slate-500 break-words">{{ $tenant->updated_at?->locale('vi')->diffForHumans() }}</p>
                                </div>
                                <span class="badge bg-slate-100 text-slate-700 ring-slate-500/15">Khai báo</span>
                            </a>
                        @endforeach

                        @if($pendingTotal === 0 && !$overdueDebt && $unsettledCount === 0)
                            @include('partials.empty-state', ['icon' => 'check-check', 'title' => 'Không có việc cần xử lý'])
                        @endif
                    </div>
                </div>

                <div class="card overflow-hidden">
                    <div class="card-header">
                        <h2 class="text-sm font-bold text-slate-900">Phòng theo khu</h2>
                        <a href="{{ route('manage.rooms.index') }}" class="card-link">Xem phòng</a>
                    </div>
                    @forelse($occupancy['properties'] as $property)
                        @php
                            $roomTotal = max($property->rooms_count, 1);
                            $segments = [['bg-orange-500', $property->occupied_rooms_count], ['bg-amber-400', $property->maintenance_rooms_count]];
                        @endphp
                        <a href="{{ route('manage.rooms.index').'#property-'.$property->id }}" class="block px-4 py-3 border-b border-slate-100 last:border-b-0 hover:bg-slate-50 transition-colors">
                            <div class="flex items-baseline justify-between gap-3">
                                <p class="text-sm font-semibold text-slate-800 break-words min-w-0">{{ $property->name }}</p>
                                <p class="text-xs font-semibold text-slate-700 whitespace-nowrap tabular-nums">{{ $property->occupied_rooms_count }}<span class="text-slate-400">/{{ $property->rooms_count }} đang thuê</span></p>
                            </div>
                            <div class="flex h-1.5 rounded-full overflow-hidden bg-slate-100 mt-2">
                                @foreach($segments as [$color, $count])
                                    @if($count > 0)<div class="{{ $color }}" style="width: {{ $count * 100 / $roomTotal }}%"></div>@endif
                                @endforeach
                            </div>
                            <div class="flex flex-wrap gap-x-3 gap-y-1 mt-2 text-xs text-slate-500">
                                <span>{{ $property->vacant_rooms_count }} trống</span>
                                @if($property->maintenance_rooms_count > 0)
                                    <span class="text-amber-700">{{ $property->maintenance_rooms_count }} đang sửa</span>
                                @endif
                            </div>
                        </a>
                    @empty
                        <div class="px-5 py-8 text-center">
                            <p class="text-sm text-slate-500">Chưa có khu trọ nào.</p>
                            <a href="{{ route('manage.rooms.index') }}" class="btn btn-primary btn-sm mt-3"><i data-lucide="plus" class="w-4 h-4"></i> Thêm khu</a>
                        </div>
                    @endforelse
                </div>
            </div>

            {{-- Cột trái trên desktop: Biểu đồ doanh thu 12 tháng đơn sắc + Điện nước --}}
            <div class="lg:col-span-7 lg:order-1 space-y-4">
                <div class="card p-4 sm:p-5 space-y-4">
                    <div class="flex items-center justify-between gap-3">
                        <div class="min-w-0">
                            <h2 class="text-sm font-bold text-slate-900">Doanh thu năm {{ $filters['year'] }}</h2>
                            <div class="flex flex-wrap items-baseline gap-x-4 gap-y-1 mt-1 text-xs text-slate-500">
                                <span>Phải thu: <b class="text-orange-600 tabular-nums">{{ $vnd($revenue['totals']['billed']) }}</b></span>
                                <span>Thực thu: <b class="text-emerald-700 tabular-nums">{{ $vnd($revenue['totals']['collected']) }}</b></span>
                            </div>
                        </div>
                        <a href="{{ route('manage.reports.revenue.export', $exportQuery) }}" class="btn btn-outline btn-sm shrink-0"><i data-lucide="download" class="w-3.5 h-3.5"></i> CSV</a>
                    </div>

                    {{-- Biểu đồ cột dọc 12 tháng --}}
                    <div class="pt-2">
                        <div class="h-36 flex items-end gap-1.5 sm:gap-2.5 border-b border-slate-200 pb-px">
                            @foreach($revenue['rows'] as $row)
                                @php
                                    $mLabel = 'T'.ltrim(substr($row['month'], 5), '0');
                                    $tip = $mLabel.': Phải thu '.$vnd($row['billed']).', Thực thu '.$vnd($row['collected']);
                                @endphp
                                <div class="flex-1 min-w-0 h-full flex items-end justify-center gap-0.5 sm:gap-1" title="{{ $tip }}">
                                    <div class="w-full max-w-[12px] rounded-t bg-orange-400 transition-all" style="height: {{ $row['billed'] > 0 ? $pct($row['billed'], $revenue['max']) : 0 }}%"></div>
                                    <div class="w-full max-w-[12px] rounded-t bg-emerald-500 transition-all" style="height: {{ $row['collected'] > 0 ? $pct($row['collected'], $revenue['max']) : 0 }}%"></div>
                                </div>
                            @endforeach
                        </div>
                        <div class="flex gap-1.5 sm:gap-2.5 mt-1.5">
                            @foreach($revenue['rows'] as $row)
                                <span class="flex-1 text-center text-[10px] sm:text-[11px] text-slate-400 tabular-nums">{{ ltrim(substr($row['month'], 5), '0') }}</span>
                            @endforeach
                        </div>
                    </div>

                    <div class="flex flex-wrap items-center gap-x-4 gap-y-1 text-xs text-slate-500 pt-1 border-t border-slate-100">
                        <span class="inline-flex items-center gap-1.5"><span class="w-2.5 h-2.5 rounded-sm bg-orange-400"></span>Phải thu</span>
                        <span class="inline-flex items-center gap-1.5"><span class="w-2.5 h-2.5 rounded-sm bg-emerald-500"></span>Thực thu (không tính trừ cọc)</span>
                    </div>
                </div>

                <div class="card p-4 sm:p-5 space-y-3">
                    <div class="flex flex-wrap items-center justify-between gap-3">
                        <div class="min-w-0">
                            <h2 class="text-sm font-bold text-slate-900">Điện nước</h2>
                            @if($consumption['rows']->isNotEmpty())
                                <p class="text-xs text-slate-500 mt-0.5 tabular-nums">
                                    Tổng: <b class="text-amber-600">{{ $kwh($consumption['totals']['electric']) }} kWh</b> · <b class="text-sky-600">{{ $kwh($consumption['totals']['water']) }} m³</b>
                                </p>
                            @endif
                        </div>
                        <input type="month" name="period" form="dash-filter" value="{{ $filters['period'] }}" onchange="this.form.submit()" class="form-input w-40 shrink-0" aria-label="Kỳ điện nước">
                    </div>

                    @if($consumption['rows']->isEmpty())
                        @include('partials.empty-state', ['icon' => 'gauge', 'title' => 'Chưa chốt số kỳ này'])
                    @else
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-x-5 gap-y-3 pt-1">
                            @foreach($consumption['rows'] as $row)
                                <div class="min-w-0">
                                    <div class="flex justify-between gap-2 text-xs">
                                        <span class="font-medium text-slate-700 min-w-0 break-words">Phòng {{ $row['room_name'] }}</span>
                                        <span class="tabular-nums whitespace-nowrap text-slate-500">
                                            <span class="text-amber-600 font-medium">{{ $kwh($row['electric']) }} kWh</span> · <span class="text-sky-600 font-medium">{{ $kwh($row['water']) }} m³</span>
                                        </span>
                                    </div>
                                    <div class="mt-1 space-y-1">
                                        <div class="h-1.5 rounded-full bg-slate-100 overflow-hidden"><div class="h-full rounded-full bg-amber-400" style="width: {{ $row['electric'] > 0 ? $pct($row['electric'], $consumption['max_electric']) : 0 }}%"></div></div>
                                        <div class="h-1.5 rounded-full bg-slate-100 overflow-hidden"><div class="h-full rounded-full bg-sky-400" style="width: {{ $row['water'] > 0 ? $pct($row['water'], $consumption['max_water']) : 0 }}%"></div></div>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                        <div class="flex flex-wrap items-center gap-x-4 gap-y-1 text-xs text-slate-500 pt-2 border-t border-slate-100">
                            <span class="inline-flex items-center gap-1.5"><span class="w-2.5 h-2.5 rounded-sm bg-amber-400"></span>Điện (kWh)</span>
                            <span class="inline-flex items-center gap-1.5"><span class="w-2.5 h-2.5 rounded-sm bg-sky-400"></span>Nước (m³)</span>
                        </div>
                    @endif
                </div>
            </div>
        </div>
    </div>
@endsection
