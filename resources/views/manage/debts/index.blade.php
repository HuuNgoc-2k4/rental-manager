@extends('layouts.app')

@php
    $vnd = fn ($amount) => number_format((int) $amount, 0, ',', '.').' đ';
    $rows = $overview['rows'];
    $totals = $overview['totals'];
    $buckets = $overview['buckets'];
    $unsettled = $overview['unsettled'];
    $bucketLabels = ['not_due' => ['Chưa đến hạn', 'text-slate-700'], 'up_to_30' => ['Quá hạn 1–30 ngày', 'text-amber-600'], 'up_to_60' => ['Quá hạn 31–60 ngày', 'text-orange-600'], 'over_60' => ['Quá hạn trên 60 ngày', 'text-rose-600']];
@endphp

@section('title', 'Công nợ')
@section('subtitle', 'Hóa đơn đã phát hành còn nợ, theo hợp đồng và theo số ngày quá hạn.')

@section('content')
    <div class="space-y-5">
        <form method="GET" action="{{ route('manage.debts.index') }}" class="card p-4 sm:p-5">
            <label for="property_id" class="sr-only">Khu trọ</label>
            <select id="property_id" name="property_id" onchange="this.form.submit()" class="form-input sm:w-64">
                <option value="">Mọi khu</option>
                @foreach($properties as $property)
                    <option value="{{ $property->id }}" @selected($propertyId === $property->id)>{{ $property->name }}</option>
                @endforeach
            </select>
        </form>

        <div class="grid grid-cols-1 sm:grid-cols-3 gap-2 sm:gap-4">
            <div class="card p-4"><p class="section-label">Tổng còn nợ</p><p class="text-xl font-bold mt-1 tabular-nums text-slate-900">{{ $vnd($totals['remaining']) }}</p></div>
            <div class="card p-4"><p class="section-label">Nợ quá hạn</p><p class="text-xl font-bold mt-1 tabular-nums text-rose-600">{{ $vnd($totals['overdue']) }}</p></div>
            <div class="card p-4"><p class="section-label">Hộ quá hạn</p><p class="text-xl font-bold mt-1 tabular-nums text-slate-900">{{ $totals['overdue_contracts'] }}</p></div>
        </div>

        {{-- Tuổi nợ --}}
        <div class="card p-4 sm:p-5">
            <p class="section-label mb-3">Tuổi nợ</p>
            <div class="grid grid-cols-2 lg:grid-cols-4 gap-3">
                @foreach($bucketLabels as $key => [$label, $tone])
                    <div class="rounded-xl bg-slate-50 p-3 min-w-0">
                        <p class="text-[11px] font-bold text-slate-400 break-words">{{ $label }}</p>
                        <p class="text-sm sm:text-base font-bold mt-1 tabular-nums break-words {{ $tone }}">{{ $vnd($buckets[$key]) }}</p>
                    </div>
                @endforeach
            </div>
        </div>

        <div class="space-y-2">
            <p class="section-label px-1">Hộ còn nợ</p>
            @forelse($rows as $row)
                @php $ended = $row['contract']->status === \App\Enums\Contract\ContractStatus::Ended->value; @endphp
                <a href="{{ $ended ? route('manage.contracts.settlement.show', $row['contract']) : route('manage.invoices.show', $row['oldest']) }}"
                   class="card p-4 flex flex-col sm:flex-row sm:items-center gap-3 hover:border-indigo-200 transition-colors">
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
                        <p class="text-xs text-slate-500 font-semibold mt-1 break-words">{{ $row['room']->property->name }}@if($row['owner']) · {{ $row['owner'] }}@endif · {{ $row['invoice_count'] }} hóa đơn chưa thu đủ</p>
                    </div>
                    <p class="text-base font-bold text-rose-600 tabular-nums sm:text-right shrink-0">{{ $vnd($row['remaining']) }}</p>
                </a>
            @empty
                <div class="card">@include('partials.empty-state', ['icon' => 'circle-check', 'title' => 'Không có công nợ', 'text' => 'Mọi hóa đơn đã phát hành đều đã thu đủ.'])</div>
            @endforelse
        </div>

        @if($unsettled->isNotEmpty())
            <div class="space-y-2">
                <p class="section-label px-1">Đã trả phòng, chưa tất toán cọc</p>
                @foreach($unsettled as $contract)
                    <a href="{{ route('manage.contracts.settlement.show', $contract) }}" class="card p-4 flex items-center gap-3 hover:border-indigo-200 transition-colors">
                        <div class="flex-1 min-w-0">
                            <p class="text-sm font-bold text-slate-900 break-words">Phòng {{ $contract->room->name }} · {{ $contract->contractTenants->first()?->tenant?->full_name }}</p>
                            <p class="text-xs text-slate-500 font-semibold">{{ $contract->room->property->name }} · trả phòng {{ $contract->ended_at?->format('d/m/Y') }}</p>
                        </div>
                        <p class="text-sm font-bold text-slate-700 tabular-nums shrink-0">Cọc {{ $vnd($contract->document?->deposit ?? 0) }}</p>
                    </a>
                @endforeach
            </div>
        @endif
    </div>
@endsection
