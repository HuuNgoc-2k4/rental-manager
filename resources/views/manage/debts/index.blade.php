@extends('layouts.app')

@php
    $vnd = fn ($amount) => number_format((int) $amount, 0, ',', '.').' đ';
    $rows = $overview['rows'];
    $totals = $overview['totals'];
    $buckets = $overview['buckets'];
    $unsettled = $overview['unsettled'];
    $bucketTotal = max(1, (int) array_sum($buckets));
    $bucketMeta = [
        'not_due' => ['Chưa đến hạn', 'text-slate-800', 'bg-slate-400'],
        'up_to_30' => ['Quá hạn 1-30 ngày', 'text-amber-700', 'bg-amber-400'],
        'up_to_60' => ['Quá hạn 31-60 ngày', 'text-orange-600', 'bg-orange-500'],
        'over_60' => ['Quá hạn trên 60 ngày', 'text-rose-700', 'bg-rose-600']
    ];
@endphp

@section('title', 'Thu tiền tháng')

@section('page_actions')
    <form method="GET" action="{{ route('manage.debts.index') }}" class="w-full sm:w-auto">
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
        {{-- Tóm tắt công nợ & Thanh phân bổ tuổi nợ 4 đoạn --}}
        <div class="grid grid-cols-1 lg:grid-cols-12 gap-3">
            <div class="lg:col-span-5 grid grid-cols-2 sm:grid-cols-3 gap-2.5 sm:gap-3">
                <x-ui.stat-card label="Tổng còn nợ" :value="$vnd($totals['remaining'])" tone="slate" class="col-span-2 sm:col-span-1" />
                <x-ui.stat-card label="Nợ quá hạn" :value="$vnd($totals['overdue'])" :tone="$totals['overdue'] > 0 ? 'rose' : 'slate'" />
                <x-ui.stat-card label="Hộ quá hạn" :value="(string) $totals['overdue_contracts']" :tone="$totals['overdue_contracts'] > 0 ? 'rose' : 'slate'" />
            </div>

            <div class="lg:col-span-7 card p-3.5 sm:p-4 flex flex-col justify-between gap-3">
                <div class="flex items-center justify-between gap-2">
                    <p class="text-xs font-semibold text-slate-700">Phân bổ tuổi nợ</p>
                    <span class="text-xs text-slate-400 tabular-nums">{{ $rows->count() }} hộ còn nợ</span>
                </div>
                <div class="flex h-2.5 rounded-full overflow-hidden bg-slate-100">
                    @if($totals['remaining'] > 0)
                        @foreach($bucketMeta as $key => [$label, $tone, $bar])
                            @if($buckets[$key] > 0)
                                <div class="{{ $bar }}" style="width: {{ round($buckets[$key] * 100 / $bucketTotal, 2) }}%" title="{{ $label }}: {{ $vnd($buckets[$key]) }}"></div>
                            @endif
                        @endforeach
                    @endif
                </div>
                <div class="grid grid-cols-2 sm:grid-cols-4 gap-3">
                    @foreach($bucketMeta as $key => [$label, $tone, $bar])
                        <div class="min-w-0">
                            <p class="text-[11px] text-slate-500 flex items-center gap-1.5">
                                <span class="w-2 h-2 rounded-full shrink-0 {{ $bar }}"></span>
                                <span class="break-words">{{ $label }}</span>
                            </p>
                            <p class="text-sm font-bold mt-0.5 tabular-nums break-words {{ $buckets[$key] > 0 ? $tone : 'text-slate-300' }}">{{ $vnd($buckets[$key]) }}</p>
                        </div>
                    @endforeach
                </div>
            </div>
        </div>

        {{-- Danh sách hộ còn nợ --}}
        <x-ui.card :title="'Hộ còn nợ ('.$rows->count().')'" :padded="false" :overflow="true">
            @if($rows->isEmpty())
                <x-ui.empty-state icon="circle-check" title="Không có công nợ" text="Tất cả các hộ đang thuê đã thanh toán đầy đủ." />
            @else
                <div class="divide-y divide-slate-100 lg:hidden">
                    @foreach($rows as $row)
                        @php $ended = $row['contract']->status === \App\Enums\Contract\ContractStatus::Ended->value; @endphp
                        <a href="{{ $ended ? route('manage.contracts.settlement.show', $row['contract']) : route('manage.invoices.show', $row['oldest']) }}"
                           class="flex items-center gap-3 px-4 py-3.5 hover:bg-slate-50 transition-colors">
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
                                        <p class="font-semibold text-slate-900 group-hover:text-teal-700 break-words">Phòng {{ $row['room']->name }}</p>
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
                                    <td class="data-td text-slate-300 group-hover:text-teal-700"><i data-lucide="chevron-right" class="w-4 h-4"></i></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </x-ui.card>

        @if($unsettled->isNotEmpty())
            <x-ui.card :title="'Đã trả phòng, chưa tất toán cọc ('.$unsettled->count().')'" :padded="false" :overflow="true">
                <div class="divide-y divide-slate-100">
                    @foreach($unsettled as $contract)
                        <a href="{{ route('manage.contracts.settlement.show', $contract) }}" class="flex items-center gap-3 px-4 py-3.5 hover:bg-slate-50 transition-colors">
                            <div class="flex-1 min-w-0">
                                <p class="text-sm font-semibold text-slate-900 break-words">Phòng {{ $contract->room->name }} · {{ $contract->contractTenants->first()?->tenant?->full_name }}</p>
                                <p class="text-xs text-slate-500">{{ $contract->room->property->name }} · trả phòng {{ $contract->ended_at?->format('d/m/Y') }}</p>
                            </div>
                            <p class="text-sm font-semibold text-slate-800 tabular-nums shrink-0">Cọc {{ $vnd($contract->document?->deposit ?? 0) }}</p>
                            <span class="btn btn-soft btn-sm shrink-0">Tất toán</span>
                        </a>
                    @endforeach
                </div>
            </x-ui.card>
        @endif
    </div>
@endsection
