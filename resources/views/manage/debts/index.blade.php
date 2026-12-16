@extends('layouts.app')

@php
    $vnd = fn ($amount) => number_format((int) $amount, 0, ',', '.').' đ';
    $rows = $overview['rows'];
    $totals = $overview['totals'];
    $buckets = $overview['buckets'];
    $unsettled = $overview['unsettled'];
    $bucketLabels = ['not_due' => ['Chưa đến hạn', 'text-slate-700'], 'up_to_30' => ['Quá hạn 1-30 ngày', 'text-amber-600'], 'up_to_60' => ['Quá hạn 31-60 ngày', 'text-orange-600'], 'over_60' => ['Quá hạn trên 60 ngày', 'text-rose-600']];
@endphp

@section('title', 'Thu tiền')

@section('content')
    @include('partials.billing-tabs')

    <div class="space-y-4">
        <form method="GET" action="{{ route('manage.debts.index') }}">
            <label for="property_id" class="sr-only">Khu trọ</label>
            <select id="property_id" name="property_id" onchange="this.form.submit()" class="form-input sm:w-64">
                <option value="">Mọi khu</option>
                @foreach($properties as $property)
                    <option value="{{ $property->id }}" @selected($propertyId === $property->id)>{{ $property->name }}</option>
                @endforeach
            </select>
        </form>

        <div class="card grid grid-cols-3 divide-x divide-slate-100">
            <div class="p-3 sm:p-4 min-w-0"><p class="section-label">Còn nợ</p><p class="text-sm sm:text-lg font-bold mt-0.5 tabular-nums text-slate-900 break-words">{{ $vnd($totals['remaining']) }}</p></div>
            <div class="p-3 sm:p-4 min-w-0"><p class="section-label">Quá hạn</p><p class="text-sm sm:text-lg font-bold mt-0.5 tabular-nums text-rose-600 break-words">{{ $vnd($totals['overdue']) }}</p></div>
            <div class="p-3 sm:p-4 min-w-0"><p class="section-label">Hộ quá hạn</p><p class="text-sm sm:text-lg font-bold mt-0.5 tabular-nums text-slate-900">{{ $totals['overdue_contracts'] }}</p></div>
        </div>

        <div class="card p-4">
            <p class="section-label mb-3">Tuổi nợ</p>
            <div class="grid grid-cols-2 lg:grid-cols-4 gap-3">
                @foreach($bucketLabels as $key => [$label, $tone])
                    <div class="min-w-0">
                        <p class="text-xs text-slate-500 break-words">{{ $label }}</p>
                        <p class="text-sm sm:text-base font-bold mt-0.5 tabular-nums break-words {{ $tone }}">{{ $vnd($buckets[$key]) }}</p>
                    </div>
                @endforeach
            </div>
        </div>

        <div>
            <p class="section-label mb-2">Hộ còn nợ</p>
            <div class="card divide-y divide-slate-100 overflow-hidden">
                @forelse($rows as $row)
                    @php $ended = $row['contract']->status === \App\Enums\Contract\ContractStatus::Ended->value; @endphp
                    <a href="{{ $ended ? route('manage.contracts.settlement.show', $row['contract']) : route('manage.invoices.show', $row['oldest']) }}"
                       class="flex flex-col sm:flex-row sm:items-center gap-2 sm:gap-4 px-4 py-3 hover:bg-slate-50 transition-colors">
                        <div class="flex-1 min-w-0">
                            <div class="flex items-center gap-2 flex-wrap">
                                <p class="text-sm font-bold text-slate-900 break-words">Phòng {{ $row['room']->name }}</p>
                                @if($row['max_days'] > 0)
                                    <span class="badge bg-rose-50 text-rose-700 ring-rose-600/20">Quá hạn {{ $row['max_days'] }} ngày</span>
                                @else
                                    <span class="badge bg-slate-50 text-slate-600 ring-slate-500/20">Chưa đến hạn</span>
                                @endif
                                @if($ended)<span class="badge bg-slate-100 text-slate-600 ring-slate-500/20">Đã trả phòng</span>@endif
                            </div>
                            <p class="text-xs text-slate-500 mt-0.5 break-words">{{ $row['room']->property->name }}@if($row['owner']) · {{ $row['owner'] }}@endif · {{ $row['invoice_count'] }} phiếu chưa thu đủ</p>
                        </div>
                        <p class="text-sm font-bold text-rose-600 tabular-nums sm:text-right shrink-0">{{ $vnd($row['remaining']) }}</p>
                    </a>
                @empty
                    @include('partials.empty-state', ['icon' => 'circle-check', 'title' => 'Không có công nợ'])
                @endforelse
            </div>
        </div>

        @if($unsettled->isNotEmpty())
            <div>
                <p class="section-label mb-2">Đã trả phòng, chưa tất toán cọc</p>
                <div class="card divide-y divide-slate-100 overflow-hidden">
                    @foreach($unsettled as $contract)
                        <a href="{{ route('manage.contracts.settlement.show', $contract) }}" class="flex items-center gap-3 px-4 py-3 hover:bg-slate-50 transition-colors">
                            <div class="flex-1 min-w-0">
                                <p class="text-sm font-bold text-slate-900 break-words">Phòng {{ $contract->room->name }} · {{ $contract->contractTenants->first()?->tenant?->full_name }}</p>
                                <p class="text-xs text-slate-500">{{ $contract->room->property->name }} · trả phòng {{ $contract->ended_at?->format('d/m/Y') }}</p>
                            </div>
                            <p class="text-sm font-semibold text-slate-700 tabular-nums shrink-0">Cọc {{ $vnd($contract->document?->deposit ?? 0) }}</p>
                        </a>
                    @endforeach
                </div>
            </div>
        @endif
    </div>
@endsection
