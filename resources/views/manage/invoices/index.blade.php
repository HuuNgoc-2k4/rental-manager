@extends('layouts.app')

@php
    $period = $filters['period'];
    $periodLabel = \App\Models\MeterReading::periodStart($period)->format('m/Y');
    $filterQuery = array_filter(['property_id' => $filters['property_id'], 'status' => $filters['status']], fn ($v) => $v !== null && $v !== '');
    $exportQuery = array_merge(['period' => $period], $filterQuery);
    $vnd = fn ($amount) => number_format((int) $amount, 0, ',', '.').' đ';
    $skipped = session('skipped', []);
@endphp

@section('title', 'Thu tiền tháng')

@section('page_actions')
    <div class="flex items-center gap-2 w-full sm:w-auto">
        <a href="{{ route('manage.invoices.export', $exportQuery) }}" class="btn btn-outline flex-1 sm:flex-none"><i data-lucide="download" class="w-4 h-4"></i> Xuất Excel</a>
        <form method="POST" action="{{ route('manage.invoices.generate') }}" onsubmit="window.showGlobalLoading()" class="flex-1 sm:flex-none">
            @csrf
            <input type="hidden" name="period" value="{{ $period }}">
            <input type="hidden" name="property_id" value="{{ $filters['property_id'] }}">
            <button type="submit" class="btn btn-primary w-full sm:w-auto"><i data-lucide="plus" class="w-4 h-4"></i> Lập phiếu {{ $periodLabel }}</button>
        </form>
    </div>
@endsection

@section('content')
    @include('partials.billing-tabs')

    <div class="space-y-4">
        <div class="flex flex-col lg:flex-row lg:items-center gap-2.5">
            <div class="lg:w-72 shrink-0">
                @include('partials.period-bar', ['routeName' => 'manage.invoices.index', 'query' => $filterQuery, 'formId' => 'invoice-period-form'])
            </div>

            <div class="flex items-center gap-1.5 overflow-x-auto -mx-3.5 px-3.5 sm:mx-0 sm:px-0 pb-0.5 lg:pb-0">
                <a href="{{ route('manage.invoices.index', array_filter(['period' => $period, 'property_id' => $filters['property_id']])) }}"
                   class="chip {{ empty($filters['status']) ? 'chip-active' : 'chip-idle' }}">Tất cả</a>
                @foreach($statuses as $st)
                    <a href="{{ route('manage.invoices.index', array_filter(['period' => $period, 'property_id' => $filters['property_id'], 'status' => $st->value])) }}"
                       class="chip {{ $filters['status'] === $st->value ? 'chip-active' : 'chip-idle' }}">{{ $st->label() }}</a>
                @endforeach
            </div>

            @if($properties->count() > 1)
                <form method="GET" action="{{ route('manage.invoices.index') }}" class="lg:ml-auto shrink-0">
                    <input type="hidden" name="period" value="{{ $period }}">
                    @if($filters['status'])<input type="hidden" name="status" value="{{ $filters['status'] }}">@endif
                    <select name="property_id" onchange="this.form.submit()" class="form-input sm:w-44" aria-label="Khu trọ">
                        <option value="">Tất cả khu</option>
                        @foreach($properties as $property)
                            <option value="{{ $property->id }}" @selected($filters['property_id'] === $property->id)>{{ $property->name }}</option>
                        @endforeach
                    </select>
                </form>
            @endif
        </div>

        @if($skipped)
            <div class="rounded-xl bg-amber-50 border border-amber-200 p-4 space-y-1">
                <p class="text-sm font-semibold text-amber-900">Chưa lập được phiếu thu:</p>
                <ul class="space-y-0.5 text-xs text-amber-800">
                    @foreach($skipped as $item)
                        <li class="break-words"><b>Phòng {{ $item['room'] }}:</b> {{ $item['reason'] }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <div class="grid grid-cols-2 sm:grid-cols-3 gap-2.5 sm:gap-3">
            <x-ui.stat-card label="Đã chốt kỳ {{ $periodLabel }}" :value="$vnd($totals['total'])" icon="receipt-text" tone="slate" />
            <x-ui.stat-card label="Đã thu" :value="$vnd($totals['paid'])" icon="check-circle-2" tone="emerald" />
            <x-ui.stat-card label="Còn phải thu" :value="$vnd($totals['remaining'])" icon="clock" :tone="$totals['remaining'] > 0 ? 'rose' : 'slate'" class="col-span-2 sm:col-span-1" />
        </div>

        @if($invoices->isEmpty())
            <div class="card">
                <x-ui.empty-state icon="receipt-text" :title="'Chưa có phiếu thu kỳ '.$periodLabel" text="Chốt chỉ số điện nước ở Bước 1, sau đó bấm Lập phiếu thu." />
            </div>
        @else
            <div class="card overflow-hidden">
                {{-- Mobile --}}
                <div class="divide-y divide-slate-100 lg:hidden">
                    @foreach($invoices as $invoice)
                        @php
                            $status = \App\Enums\Invoice\InvoiceStatus::from($invoice->status);
                            $owner = $invoice->contract->contractTenants->first()?->tenant?->full_name;
                            $overdue = $invoice->overdueDays();
                        @endphp
                        <a href="{{ route('manage.invoices.show', $invoice) }}" class="flex items-center gap-3 px-4 py-3.5 hover:bg-slate-50 transition-colors">
                            <div class="flex-1 min-w-0">
                                <div class="flex items-center gap-1.5 flex-wrap">
                                    <p class="text-sm font-semibold text-slate-900 break-words">Phòng {{ $invoice->room->name }}</p>
                                    <span class="badge {{ $status->color() }}">{{ $status->label() }}</span>
                                    @if($overdue > 0)<span class="badge bg-rose-50 text-rose-700 ring-rose-600/20">Quá hạn {{ $overdue }} ngày</span>@endif
                                </div>
                                <p class="text-xs text-slate-500 mt-0.5 break-words">{{ $invoice->room->property->name }}@if($owner) · {{ $owner }}@endif · {{ $invoice->code }}</p>
                            </div>
                            <div class="text-right shrink-0">
                                <p class="text-sm font-semibold text-slate-900 tabular-nums">{{ $vnd($invoice->total) }}</p>
                                <p class="text-xs tabular-nums {{ $invoice->remaining() > 0 && $status->value !== \App\Enums\Invoice\InvoiceStatus::Draft->value ? 'text-rose-600 font-medium' : 'text-slate-400' }}">
                                    @if($invoice->status === \App\Enums\Invoice\InvoiceStatus::Draft->value) Nháp
                                    @elseif($invoice->remaining() > 0) Còn {{ $vnd($invoice->remaining()) }}
                                    @else Đã thu đủ @endif
                                </p>
                            </div>
                        </a>
                    @endforeach
                </div>

                {{-- Desktop --}}
                <div class="hidden lg:block overflow-x-auto">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th class="data-th">Phòng &amp; Mã phiếu</th>
                                <th class="data-th">Chủ hộ</th>
                                <th class="data-th">Trạng thái</th>
                                <th class="data-th">Hạn thu</th>
                                <th class="data-th text-right">Tổng tiền</th>
                                <th class="data-th text-right">Còn nợ</th>
                                <th class="data-th w-8"><span class="sr-only">Mở</span></th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @foreach($invoices as $invoice)
                                @php
                                    $status = \App\Enums\Invoice\InvoiceStatus::from($invoice->status);
                                    $owner = $invoice->contract->contractTenants->first()?->tenant?->full_name;
                                    $overdue = $invoice->overdueDays();
                                    $isDraft = $invoice->status === \App\Enums\Invoice\InvoiceStatus::Draft->value;
                                @endphp
                                <tr onclick="window.location = '{{ route('manage.invoices.show', $invoice) }}'" class="group cursor-pointer hover:bg-slate-50/90 transition-colors">
                                    <td class="data-td">
                                        <p class="font-semibold text-slate-900 group-hover:text-teal-700 break-words">Phòng {{ $invoice->room->name }}</p>
                                        <p class="text-xs text-slate-500 break-words">{{ $invoice->room->property->name }} · {{ $invoice->code }}</p>
                                    </td>
                                    <td class="data-td text-slate-700 break-words">{{ $owner ?? '-' }}</td>
                                    <td class="data-td">
                                        <div class="flex items-center gap-1.5 flex-wrap">
                                            <span class="badge {{ $status->color() }}">{{ $status->label() }}</span>
                                            @if($overdue > 0)<span class="badge bg-rose-50 text-rose-700 ring-rose-600/20">Quá hạn {{ $overdue }} ngày</span>@endif
                                            @if($invoice->paid_amount > 0 && $invoice->remaining() > 0)<span class="badge bg-slate-100 text-slate-700 ring-slate-500/15">Thu một phần</span>@endif
                                        </div>
                                    </td>
                                    <td class="data-td text-slate-600 tabular-nums whitespace-nowrap">{{ $invoice->due_date->format('d/m/Y') }}</td>
                                    <td class="data-td text-right font-semibold text-slate-900 tabular-nums whitespace-nowrap">{{ $vnd($invoice->total) }}</td>
                                    <td class="data-td text-right font-semibold tabular-nums whitespace-nowrap {{ !$isDraft && $invoice->remaining() > 0 ? 'text-rose-600' : 'text-slate-400' }}">
                                        {{ $isDraft ? '-' : ($invoice->remaining() > 0 ? $vnd($invoice->remaining()) : '0 đ') }}
                                    </td>
                                    <td class="data-td text-slate-300 group-hover:text-teal-700"><i data-lucide="chevron-right" class="w-4 h-4"></i></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        @endif
    </div>
@endsection
