@extends('layouts.app')

@php
    $vnd = fn ($amount) => number_format((int) $amount, 0, ',', '.').' đ';
    $rows = $overview['rows'];
    $totals = $overview['totals'];
    $buckets = $overview['buckets'];
    $unsettled = $overview['unsettled'];
    $bucketLabels = [
        'not_due' => ['Chưa đến hạn', 'text-slate-800'],
        'up_to_30' => ['Quá hạn 1-30 ngày', 'text-amber-700'],
        'up_to_60' => ['Quá hạn 31-60 ngày', 'text-rose-600'],
        'over_60' => ['Quá hạn trên 60 ngày', 'text-rose-700']
    ];
@endphp

@section('title', 'Thu tiền')

@section('page_actions')
    <form method="GET" action="{{ route('manage.debts.index') }}">
        <label for="property_id" class="sr-only">Khu trọ</label>
        <select id="property_id" name="property_id" onchange="this.form.submit()" class="form-input sm:w-48">
            <option value="">Tất cả khu</option>
            @foreach($properties as $property)
                <option value="{{ $property->id }}" @selected($propertyId === $property->id)>{{ $property->name }}</option>
            @endforeach
        </select>
    </form>
@endsection

@section('content')
    @include('partials.billing-tabs')

    <div class="space-y-4">
        {{-- Tóm tắt và tuổi nợ --}}
        <div class="grid grid-cols-1 lg:grid-cols-12 gap-3">
            <div class="lg:col-span-5 grid grid-cols-2 sm:grid-cols-3 gap-2.5 sm:gap-3">
                <div class="card p-3.5 min-w-0 col-span-2 sm:col-span-1">
                    <p class="section-label">Còn nợ</p>
                    <p class="stat-value mt-0.5 text-slate-900">{{ $vnd($totals['remaining']) }}</p>
                </div>
                <div class="card p-3.5 min-w-0">
                    <p class="section-label">Quá hạn</p>
                    <p class="stat-value mt-0.5 {{ $totals['overdue'] > 0 ? 'text-rose-600' : 'text-slate-900' }}">{{ $vnd($totals['overdue']) }}</p>
                </div>
                <div class="card p-3.5 min-w-0">
                    <p class="section-label">Hộ quá hạn</p>
                    <p class="stat-value mt-0.5 text-slate-900">{{ $totals['overdue_contracts'] }}</p>
                </div>
            </div>
            <div class="lg:col-span-7 card p-3.5 grid grid-cols-2 sm:grid-cols-4 gap-3 items-center">
                @foreach($bucketLabels as $key => [$label, $tone])
                    <div class="min-w-0">
                        <p class="text-xs text-slate-500 break-words">{{ $label }}</p>
                        <p class="text-sm sm:text-base font-bold mt-0.5 tabular-nums break-words {{ $buckets[$key] > 0 ? $tone : 'text-slate-300' }}">{{ $vnd($buckets[$key]) }}</p>
                    </div>
                @endforeach
            </div>
        </div>

        {{-- Danh sách hộ còn nợ --}}
        <div class="card overflow-hidden">
            <div class="card-header">
                <h2 class="text-sm font-bold text-slate-900">Hộ còn nợ <span class="font-normal text-slate-400">({{ $rows->count() }})</span></h2>
            </div>

            @if($rows->isEmpty())
                @include('partials.empty-state', ['icon' => 'circle-check', 'title' => 'Không có công nợ'])
            @else
                <div class="divide-y divide-slate-100 lg:hidden">
                    @foreach($rows as $row)
                        @php $ended = $row['contract']->status === \App\Enums\Contract\ContractStatus::Ended->value; @endphp
                        <a href="{{ $ended ? route('manage.contracts.settlement.show', $row['contract']) : route('manage.invoices.show', $row['oldest']) }}"
                           class="flex items-center gap-3 px-4 py-3 hover:bg-slate-50 transition-colors">
                            <div class="flex-1 min-w-0">
                                <div class="flex items-center gap-1.5 flex-wrap">
                                    <p class="text-sm font-semibold text-slate-900 break-words">Phòng {{ $row['room']->name }}</p>
                                    @if($row['max_days'] > 0)
                                        <span class="badge bg-rose-50 text-rose-700 ring-rose-600/20">Quá hạn {{ $row['max_days'] }} ngày</span>
                                    @else
                                        <span class="badge bg-slate-50 text-slate-600 ring-slate-500/20">Chưa đến hạn</span>
                                    @endif
                                    @if($ended)<span class="badge bg-slate-100 text-slate-600 ring-slate-500/20">Đã trả phòng</span>@endif
                                </div>
                                <p class="text-xs text-slate-500 mt-0.5 break-words">{{ $row['room']->property->name }}@if($row['owner']) · {{ $row['owner'] }}@endif · {{ $row['invoice_count'] }} phiếu</p>
                            </div>
                            <p class="text-sm font-bold text-rose-600 tabular-nums shrink-0">{{ $vnd($row['remaining']) }}</p>
                        </a>
                    @endforeach
                </div>

                <div class="hidden lg:block overflow-x-auto">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th class="data-th">Phòng</th>
                                <th class="data-th">Chủ hộ</th>
                                <th class="data-th">Tình trạng</th>
                                <th class="data-th text-right">Số phiếu</th>
                                <th class="data-th text-right">Còn nợ</th>
                                <th class="data-th w-8"><span class="sr-only">Mở</span></th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @foreach($rows as $row)
                                @php
                                    $ended = $row['contract']->status === \App\Enums\Contract\ContractStatus::Ended->value;
                                    $url = $ended ? route('manage.contracts.settlement.show', $row['contract']) : route('manage.invoices.show', $row['oldest']);
                                @endphp
                                <tr onclick="window.location = '{{ $url }}'" class="group cursor-pointer hover:bg-slate-50/90 transition-colors">
                                    <td class="data-td">
                                        <p class="font-semibold text-slate-900 group-hover:text-orange-600 break-words">Phòng {{ $row['room']->name }}</p>
                                        <p class="text-xs text-slate-500 break-words">{{ $row['room']->property->name }}</p>
                                    </td>
                                    <td class="data-td text-slate-700 break-words">{{ $row['owner'] ?? '-' }}</td>
                                    <td class="data-td">
                                        <div class="flex items-center gap-1.5 flex-wrap">
                                            @if($row['max_days'] > 0)
                                                <span class="badge bg-rose-50 text-rose-700 ring-rose-600/20">Quá hạn {{ $row['max_days'] }} ngày</span>
                                            @else
                                                <span class="badge bg-slate-50 text-slate-600 ring-slate-500/20">Chưa đến hạn</span>
                                            @endif
                                            @if($ended)<span class="badge bg-slate-100 text-slate-600 ring-slate-500/20">Đã trả phòng</span>@endif
                                        </div>
                                    </td>
                                    <td class="data-td text-right text-slate-600 tabular-nums">{{ $row['invoice_count'] }}</td>
                                    <td class="data-td text-right font-bold text-rose-600 tabular-nums whitespace-nowrap">{{ $vnd($row['remaining']) }}</td>
                                    <td class="data-td text-slate-300 group-hover:text-orange-500"><i data-lucide="chevron-right" class="w-4 h-4"></i></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>

        @if($unsettled->isNotEmpty())
            <div class="card overflow-hidden">
                <div class="card-header">
                    <h2 class="text-sm font-bold text-slate-900">Đã trả phòng, chưa tất toán cọc <span class="font-normal text-slate-400">({{ $unsettled->count() }})</span></h2>
                </div>
                <div class="divide-y divide-slate-100">
                    @foreach($unsettled as $contract)
                        <a href="{{ route('manage.contracts.settlement.show', $contract) }}" class="flex items-center gap-3 px-4 py-3 hover:bg-slate-50 transition-colors">
                            <div class="flex-1 min-w-0">
                                <p class="text-sm font-semibold text-slate-900 break-words">Phòng {{ $contract->room->name }} · {{ $contract->contractTenants->first()?->tenant?->full_name }}</p>
                                <p class="text-xs text-slate-500">{{ $contract->room->property->name }} · trả phòng {{ $contract->ended_at?->format('d/m/Y') }}</p>
                            </div>
                            <p class="text-sm font-semibold text-slate-800 tabular-nums shrink-0">Cọc {{ $vnd($contract->document?->deposit ?? 0) }}</p>
                            <i data-lucide="chevron-right" class="w-4 h-4 text-slate-300 shrink-0"></i>
                        </a>
                    @endforeach
                </div>
            </div>
        @endif
    </div>
@endsection
