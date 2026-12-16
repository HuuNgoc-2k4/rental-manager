@extends('layouts.app')

@section('title', 'Tổng quan')

@php
    $pendingTotal = $pendingMembers->count() + $declarations->count();
    $vnd = fn ($amount) => number_format((int) $amount, 0, ',', '.').' đ';
    $kwh = fn ($value) => rtrim(rtrim(number_format((float) $value, 1, ',', '.'), '0'), ',');
    $pct = fn ($value, $max) => $max > 0 ? max(1, (int) round($value * 100 / $max)) : 0;
    $exportQuery = ['year' => $filters['year'], 'property_id' => $filters['property_id']];
    $overdueDebt = $debtTotals['overdue'] > 0;
    // [liên kết, nhãn, giá trị, ghi chú, màu ghi chú]
    $statCards = [
        [route('manage.debts.index'), 'Còn phải thu', $vnd($debtTotals['remaining']), $overdueDebt ? 'Quá hạn '.$vnd($debtTotals['overdue']) : 'Không có nợ quá hạn', $overdueDebt ? 'text-rose-600' : 'text-slate-500'],
        [route('manage.invoices.index'), 'Thực thu tháng này', $vnd($collectedThisMonth), '', 'text-slate-500'],
        [route('manage.rooms.index'), 'Lấp đầy', $occupancy['rate'].'%', $occupancy['occupied'].'/'.$occupancy['total'].' phòng có người, '.$occupancy['vacant'].' trống'.($occupancy['maintenance'] > 0 ? ', '.$occupancy['maintenance'].' đang sửa' : ''), 'text-slate-500'],
        [route('manage.tenants.index').'#approvals', 'Chờ duyệt', (string) $pendingTotal, $pendingTotal > 0 ? 'Thành viên và khai báo' : 'Không có yêu cầu', $pendingTotal > 0 ? 'text-amber-600' : 'text-slate-500']
    ];
@endphp

@section('page_actions')
    <form id="dash-filter" method="GET" action="{{ route('dashboard') }}" class="flex gap-2">
        <select name="property_id" onchange="this.form.submit()" class="form-input sm:w-48" aria-label="Khu trọ">
            <option value="">Mọi khu</option>
            @foreach($properties as $property)<option value="{{ $property->id }}" @selected($filters['property_id'] === $property->id)>{{ $property->name }}</option>@endforeach
        </select>
        <input type="number" name="year" value="{{ $filters['year'] }}" min="2020" max="2100" onchange="this.form.submit()" class="form-input w-24" aria-label="Năm">
    </form>
@endsection

@section('content')
    <div class="space-y-4">
        {{-- Số liệu chính --}}
        <div class="grid grid-cols-2 lg:grid-cols-4 gap-3">
            @foreach($statCards as [$url, $label, $value, $note, $noteTone])
                <a href="{{ $url }}" class="card p-4 hover:border-indigo-300 transition-colors min-w-0">
                    <p class="section-label">{{ $label }}</p>
                    <p class="stat-value mt-1">{{ $value }}</p>
                    @if($note !== '')<p class="text-xs mt-0.5 break-words {{ $noteTone }}">{{ $note }}</p>@endif
                </a>
            @endforeach
        </div>

        <div class="grid grid-cols-1 lg:grid-cols-5 gap-4 items-start">
            <div class="lg:col-span-2 lg:order-2 space-y-4">
                {{-- Cần xử lý --}}
                <div class="card overflow-hidden">
                    <div class="px-4 py-3 border-b border-slate-100 flex items-center justify-between gap-3">
                        <h2 class="font-bold text-slate-900">Cần xử lý</h2>
                        @if($pendingTotal > 0)
                            <a href="{{ route('manage.tenants.index').'#approvals' }}" class="text-sm font-semibold text-indigo-600 hover:text-indigo-700">Duyệt ({{ $pendingTotal }})</a>
                        @endif
                    </div>
                    <div class="divide-y divide-slate-100">
                        @if($overdueDebt)
                            <a href="{{ route('manage.debts.index', ['property_id' => $filters['property_id']]) }}" class="flex items-center gap-3 px-4 py-3 min-h-[56px] hover:bg-slate-50 transition-colors">
                                <i data-lucide="alert-circle" class="w-5 h-5 text-rose-500 shrink-0"></i>
                                <p class="flex-1 min-w-0 text-sm font-semibold text-slate-800">{{ $debtTotals['overdue_contracts'] }} hộ nợ quá hạn</p>
                                <p class="text-sm font-bold text-rose-600 tabular-nums whitespace-nowrap">{{ $vnd($debtTotals['overdue']) }}</p>
                            </a>
                        @endif
                        @if($unsettledCount > 0)
                            <a href="{{ route('manage.debts.index', ['property_id' => $filters['property_id']]) }}" class="flex items-center gap-3 px-4 py-3 min-h-[56px] hover:bg-slate-50 transition-colors">
                                <i data-lucide="piggy-bank" class="w-5 h-5 text-amber-500 shrink-0"></i>
                                <p class="flex-1 min-w-0 text-sm font-semibold text-slate-800">{{ $unsettledCount }} hợp đồng đã trả phòng chưa tất toán cọc</p>
                            </a>
                        @endif
                        @foreach($pendingMembers->take(4) as $link)
                            <a href="{{ route('manage.tenants.index').'#approvals' }}" class="flex items-center gap-3 px-4 py-3 min-h-[56px] hover:bg-slate-50 transition-colors">
                                @include('partials.avatar', ['name' => $link->tenant->full_name, 'size' => 'w-9 h-9 text-xs'])
                                <div class="min-w-0 flex-1">
                                    <p class="text-sm font-semibold text-slate-800 break-words">{{ $link->tenant->full_name }}</p>
                                    <p class="text-xs text-slate-500 break-words">Xin vào phòng {{ $link->contract->room->name }}, {{ $link->contract->room->property->name }}</p>
                                </div>
                                <span class="badge bg-amber-50 text-amber-700 ring-amber-600/20">Thành viên</span>
                            </a>
                        @endforeach
                        @foreach($declarations->take(4) as $tenant)
                            <a href="{{ route('manage.tenants.index').'#approvals' }}" class="flex items-center gap-3 px-4 py-3 min-h-[56px] hover:bg-slate-50 transition-colors">
                                @include('partials.avatar', ['name' => $tenant->full_name, 'size' => 'w-9 h-9 text-xs'])
                                <div class="min-w-0 flex-1">
                                    <p class="text-sm font-semibold text-slate-800 break-words">{{ $tenant->full_name }}</p>
                                    <p class="text-xs text-slate-500 break-words">Gửi khai báo {{ $tenant->updated_at?->locale('vi')->diffForHumans() }}</p>
                                </div>
                                <span class="badge bg-sky-50 text-sky-700 ring-sky-600/20">Khai báo</span>
                            </a>
                        @endforeach

                        @if($pendingTotal === 0 && !$overdueDebt && $unsettledCount === 0)
                            @include('partials.empty-state', ['icon' => 'check-check', 'title' => 'Không có việc cần xử lý'])
                        @endif
                    </div>
                </div>

                {{-- Phòng theo khu --}}
                <div class="card overflow-hidden">
                    <div class="px-4 py-3 border-b border-slate-100 flex items-center justify-between gap-3">
                        <h2 class="font-bold text-slate-900">Phòng theo khu</h2>
                        <a href="{{ route('manage.rooms.index') }}" class="text-sm font-semibold text-indigo-600 hover:text-indigo-700">Xem phòng</a>
                    </div>
                    @forelse($occupancy['properties'] as $property)
                        @php
                            $roomTotal = max($property->rooms_count, 1);
                            $segments = [['bg-indigo-500', $property->occupied_rooms_count], ['bg-emerald-400', $property->vacant_rooms_count], ['bg-amber-400', $property->maintenance_rooms_count]];
                        @endphp
                        <a href="{{ route('manage.rooms.index').'#property-'.$property->id }}" class="block px-4 py-3 border-b border-slate-100 last:border-b-0 hover:bg-slate-50 transition-colors">
                            <div class="flex items-start justify-between gap-3">
                                <p class="font-semibold text-slate-800 break-words min-w-0">{{ $property->name }}</p>
                                <p class="text-sm font-bold text-slate-800 whitespace-nowrap tabular-nums">{{ $property->occupied_rooms_count }}<span class="text-slate-400">/{{ $property->rooms_count }}</span></p>
                            </div>
                            <div class="flex h-2 rounded-full overflow-hidden bg-slate-100 mt-2">
                                @foreach($segments as [$color, $count])
                                    @if($count > 0)<div class="{{ $color }}" style="width: {{ $count * 100 / $roomTotal }}%"></div>@endif
                                @endforeach
                            </div>
                            <div class="flex flex-wrap gap-x-4 gap-y-1 mt-2 text-xs text-slate-500">
                                <span class="flex items-center gap-1.5"><span class="w-2 h-2 rounded-full bg-indigo-500"></span>{{ $property->occupied_rooms_count }} đang thuê</span>
                                <span class="flex items-center gap-1.5"><span class="w-2 h-2 rounded-full bg-emerald-400"></span>{{ $property->vacant_rooms_count }} trống</span>
                                @if($property->maintenance_rooms_count > 0)
                                    <span class="flex items-center gap-1.5"><span class="w-2 h-2 rounded-full bg-amber-400"></span>{{ $property->maintenance_rooms_count }} đang sửa</span>
                                @endif
                            </div>
                        </a>
                    @empty
                        <div class="px-5 py-10 text-center">
                            <p class="text-sm font-semibold text-slate-700">Chưa có khu trọ nào</p>
                            <a href="{{ route('manage.rooms.index') }}" class="btn btn-primary mt-3"><i data-lucide="plus" class="w-4 h-4"></i> Thêm khu đầu tiên</a>
                        </div>
                    @endforelse
                </div>
            </div>

            <div class="lg:col-span-3 lg:order-1 space-y-4">
                {{-- Doanh thu --}}
                <div class="card p-4 space-y-4">
                    <div class="flex items-center justify-between gap-3">
                        <h2 class="font-bold text-slate-900">Doanh thu năm {{ $filters['year'] }}</h2>
                        <a href="{{ route('manage.reports.revenue.export', $exportQuery) }}" class="btn btn-outline min-h-[40px] px-3"><i data-lucide="file-spreadsheet" class="w-4 h-4"></i> CSV</a>
                    </div>
                    <div class="grid grid-cols-2 gap-4">
                        <div><p class="text-xs text-slate-500">Phải thu theo kỳ</p><p class="stat-value">{{ $vnd($revenue['totals']['billed']) }}</p></div>
                        <div><p class="text-xs text-emerald-600">Thực thu</p><p class="stat-value text-emerald-700">{{ $vnd($revenue['totals']['collected']) }}</p></div>
                    </div>
                    <div class="space-y-3">
                        @foreach($revenue['rows'] as $row)
                            <div>
                                <div class="flex justify-between gap-3 text-xs text-slate-500"><span>Tháng {{ substr($row['month'], 5) }}</span><span class="tabular-nums text-right">{{ $vnd($row['billed']) }} · <span class="text-emerald-600">{{ $vnd($row['collected']) }}</span></span></div>
                                <div class="mt-1 space-y-1">
                                    <div class="h-1.5 rounded-full bg-slate-100 overflow-hidden"><div class="h-full rounded-full bg-indigo-400" style="width: {{ $row['billed'] > 0 ? $pct($row['billed'], $revenue['max']) : 0 }}%"></div></div>
                                    <div class="h-1.5 rounded-full bg-slate-100 overflow-hidden"><div class="h-full rounded-full bg-emerald-400" style="width: {{ $row['collected'] > 0 ? $pct($row['collected'], $revenue['max']) : 0 }}%"></div></div>
                                </div>
                            </div>
                        @endforeach
                    </div>
                    <p class="text-xs text-slate-500 flex flex-wrap gap-x-4 gap-y-1"><span><i class="inline-block w-2 h-2 rounded-full bg-indigo-400 mr-1"></i>Phải thu theo kỳ phiếu thu</span><span><i class="inline-block w-2 h-2 rounded-full bg-emerald-400 mr-1"></i>Thực thu theo ngày thu, không tính trừ cọc</span></p>
                </div>

                {{-- Điện nước --}}
                <div class="card p-4 space-y-3">
                    <div class="flex items-center justify-between gap-3">
                        <h2 class="font-bold text-slate-900">Điện nước</h2>
                        <input type="month" name="period" form="dash-filter" value="{{ $filters['period'] }}" onchange="this.form.submit()" class="form-input w-44" aria-label="Kỳ điện nước">
                    </div>
                    @if($consumption['rows']->isEmpty())
                        @include('partials.empty-state', ['icon' => 'gauge', 'title' => 'Chưa chốt số kỳ này'])
                    @else
                        <p class="text-sm text-slate-600">Tổng: <b class="text-amber-600">{{ $kwh($consumption['totals']['electric']) }} kWh</b> · <b class="text-sky-600">{{ $kwh($consumption['totals']['water']) }} m³</b></p>
                        <div class="space-y-3">
                            @foreach($consumption['rows'] as $row)
                                <div>
                                    <div class="flex justify-between gap-3 text-xs text-slate-600"><span class="min-w-0 break-words">Phòng {{ $row['room_name'] }}</span><span class="tabular-nums whitespace-nowrap"><span class="text-amber-600">{{ $kwh($row['electric']) }} kWh</span> · <span class="text-sky-600">{{ $kwh($row['water']) }} m³</span></span></div>
                                    <div class="mt-1 space-y-1">
                                        <div class="h-1.5 rounded-full bg-slate-100 overflow-hidden"><div class="h-full rounded-full bg-amber-400" style="width: {{ $row['electric'] > 0 ? $pct($row['electric'], $consumption['max_electric']) : 0 }}%"></div></div>
                                        <div class="h-1.5 rounded-full bg-slate-100 overflow-hidden"><div class="h-full rounded-full bg-sky-400" style="width: {{ $row['water'] > 0 ? $pct($row['water'], $consumption['max_water']) : 0 }}%"></div></div>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    @endif
                </div>
            </div>
        </div>
    </div>
@endsection
