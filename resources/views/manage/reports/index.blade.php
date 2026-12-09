@extends('layouts.app')

@php
    $vnd = fn ($amount) => number_format((int) $amount, 0, ',', '.').' đ';
    $kwh = fn ($value) => rtrim(rtrim(number_format((float) $value, 1, ',', '.'), '0'), ',');
    $pct = fn ($value, $max) => $max > 0 ? max(1, (int) round($value * 100 / $max)) : 0;
    $query = ['year' => $filters['year'], 'period' => $filters['period'], 'property_id' => $filters['property_id']];
@endphp

@section('title', 'Báo cáo')
@section('subtitle', 'Doanh thu, tỉ lệ lấp đầy và tiêu thụ điện nước.')

@section('page_actions')
    <a href="{{ route('manage.reports.revenue.export', $query) }}" class="btn btn-soft flex-1 sm:flex-none"><i data-lucide="file-spreadsheet" class="w-4 h-4"></i> Xuất doanh thu (CSV)</a>
@endsection

@section('content')
    <div class="space-y-5">
        <form method="GET" action="{{ route('manage.reports.index') }}" class="card p-4 sm:p-5 grid grid-cols-2 gap-2 sm:flex sm:gap-3">
            <select name="property_id" onchange="this.form.submit()" class="form-input col-span-2 sm:col-span-1 sm:w-56" aria-label="Khu trọ">
                <option value="">Mọi khu</option>
                @foreach($properties as $property)<option value="{{ $property->id }}" @selected($filters['property_id'] === $property->id)>{{ $property->name }}</option>@endforeach
            </select>
            <input type="number" name="year" value="{{ $filters['year'] }}" min="2020" max="2100" onchange="this.form.submit()" class="form-input sm:w-28" aria-label="Năm">
            <input type="month" name="period" value="{{ $filters['period'] }}" onchange="this.form.submit()" class="form-input sm:w-44" aria-label="Kỳ điện nước">
        </form>

        {{-- Lấp đầy --}}
        <div class="card p-4 sm:p-5 space-y-3">
            <div class="flex items-center gap-2"><i data-lucide="door-closed" class="w-4 h-4 text-indigo-500"></i><p class="section-label">Tỉ lệ lấp đầy hiện tại</p></div>
            <div class="flex items-end justify-between gap-3">
                <p class="text-3xl font-bold text-slate-900 tabular-nums">{{ $occupancy['rate'] }}%</p>
                <p class="text-xs font-semibold text-slate-500 text-right">{{ $occupancy['occupied'] }}/{{ $occupancy['total'] }} phòng có người · {{ $occupancy['vacant'] }} trống · {{ $occupancy['maintenance'] }} đang sửa</p>
            </div>
            <div class="h-2.5 rounded-full bg-slate-100 overflow-hidden"><div class="h-full rounded-full bg-indigo-500" style="width: {{ $occupancy['rate'] }}%"></div></div>
            @if($occupancy['properties']->count() > 1)
                <div class="space-y-2 pt-1">
                    @foreach($occupancy['properties'] as $property)
                        @php $rate = $property->rooms_count > 0 ? (int) round($property->occupied_rooms_count * 100 / $property->rooms_count) : 0; @endphp
                        <div>
                            <div class="flex justify-between gap-3 text-xs font-semibold text-slate-600"><span class="min-w-0 break-words">{{ $property->name }}</span><span class="tabular-nums whitespace-nowrap">{{ $property->occupied_rooms_count }}/{{ $property->rooms_count }} · {{ $rate }}%</span></div>
                            <div class="h-1.5 rounded-full bg-slate-100 overflow-hidden mt-1"><div class="h-full rounded-full bg-violet-400" style="width: {{ $rate }}%"></div></div>
                        </div>
                    @endforeach
                </div>
            @endif
        </div>

        {{-- Doanh thu --}}
        <div class="card p-4 sm:p-5 space-y-4">
            <div class="flex items-center gap-2"><i data-lucide="banknote" class="w-4 h-4 text-indigo-500"></i><p class="section-label">Doanh thu năm {{ $filters['year'] }}</p></div>
            <div class="grid grid-cols-2 gap-2 sm:gap-4">
                <div class="rounded-xl bg-slate-50 p-3"><p class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Phát hành theo kỳ</p><p class="text-lg font-bold text-slate-900 tabular-nums mt-1 break-words">{{ $vnd($revenue['totals']['billed']) }}</p></div>
                <div class="rounded-xl bg-emerald-50 p-3"><p class="text-[11px] font-bold uppercase tracking-wider text-emerald-600">Thực thu</p><p class="text-lg font-bold text-emerald-700 tabular-nums mt-1 break-words">{{ $vnd($revenue['totals']['collected']) }}</p></div>
            </div>
            <div class="space-y-3">
                @foreach($revenue['rows'] as $row)
                    <div>
                        <div class="flex justify-between gap-3 text-xs font-semibold text-slate-500"><span>Tháng {{ substr($row['month'], 5) }}</span><span class="tabular-nums text-right">{{ $vnd($row['billed']) }} · <span class="text-emerald-600">{{ $vnd($row['collected']) }}</span></span></div>
                        <div class="mt-1 space-y-1">
                            <div class="h-2 rounded-full bg-slate-100 overflow-hidden"><div class="h-full rounded-full bg-indigo-400" style="width: {{ $row['billed'] > 0 ? $pct($row['billed'], $revenue['max']) : 0 }}%"></div></div>
                            <div class="h-2 rounded-full bg-slate-100 overflow-hidden"><div class="h-full rounded-full bg-emerald-400" style="width: {{ $row['collected'] > 0 ? $pct($row['collected'], $revenue['max']) : 0 }}%"></div></div>
                        </div>
                    </div>
                @endforeach
            </div>
            <p class="text-[11px] font-semibold text-slate-400 flex flex-wrap gap-x-4 gap-y-1"><span><i class="inline-block w-2 h-2 rounded-full bg-indigo-400 mr-1"></i>Phát hành theo kỳ hóa đơn</span><span><i class="inline-block w-2 h-2 rounded-full bg-emerald-400 mr-1"></i>Thực thu theo ngày thu (không tính trừ cọc)</span></p>
        </div>

        {{-- Tiêu thụ --}}
        <div class="card p-4 sm:p-5 space-y-3">
            <div class="flex items-center gap-2"><i data-lucide="zap" class="w-4 h-4 text-indigo-500"></i><p class="section-label">Tiêu thụ điện nước kỳ {{ substr($filters['period'], 5) }}/{{ substr($filters['period'], 0, 4) }}</p></div>
            @if($consumption['rows']->isEmpty())
                @include('partials.empty-state', ['icon' => 'gauge', 'title' => 'Chưa chốt số kỳ này', 'text' => 'Chọn kỳ khác hoặc chốt chỉ số ở menu Chốt chỉ số.'])
            @else
                <p class="text-xs font-semibold text-slate-500">Tổng: <b class="text-amber-600">{{ $kwh($consumption['totals']['electric']) }} kWh</b> · <b class="text-sky-600">{{ $kwh($consumption['totals']['water']) }} m³</b></p>
                <div class="space-y-3">
                    @foreach($consumption['rows'] as $row)
                        <div>
                            <div class="flex justify-between gap-3 text-xs font-semibold text-slate-600"><span class="min-w-0 break-words">Phòng {{ $row['room_name'] }}</span><span class="tabular-nums whitespace-nowrap"><span class="text-amber-600">{{ $kwh($row['electric']) }} kWh</span> · <span class="text-sky-600">{{ $kwh($row['water']) }} m³</span></span></div>
                            <div class="mt-1 space-y-1">
                                <div class="h-1.5 rounded-full bg-slate-100 overflow-hidden"><div class="h-full rounded-full bg-amber-400" style="width: {{ $row['electric'] > 0 ? $pct($row['electric'], $consumption['max_electric']) : 0 }}%"></div></div>
                                <div class="h-1.5 rounded-full bg-slate-100 overflow-hidden"><div class="h-full rounded-full bg-sky-400" style="width: {{ $row['water'] > 0 ? $pct($row['water'], $consumption['max_water']) : 0 }}%"></div></div>
                            </div>
                        </div>
                    @endforeach
                </div>
            @endif
        </div>

        <a href="{{ route('manage.debts.index', ['property_id' => $filters['property_id']]) }}" class="card p-4 flex items-center gap-3 hover:border-indigo-200 transition-colors">
            <span class="w-10 h-10 rounded-xl bg-rose-50 text-rose-600 flex items-center justify-center shrink-0"><i data-lucide="wallet" class="w-5 h-5"></i></span>
            <div class="min-w-0 flex-1"><p class="text-sm font-bold text-slate-800">Công nợ theo tuổi nợ</p><p class="text-xs font-semibold text-slate-500">Xem bảng công nợ quá hạn 1–30 / 31–60 / trên 60 ngày</p></div>
            <i data-lucide="chevron-right" class="w-5 h-5 text-slate-300 shrink-0"></i>
        </a>
    </div>
@endsection
