@extends('layouts.app')

@php
    $period = $filters['period'];
    $periodLabel = \App\Models\MeterReading::periodStart($period)->format('m/Y');
    $filterQuery = array_filter(['property_id' => $filters['property_id'], 'status' => $filters['status']], fn ($v) => $v !== null && $v !== '');
    $exportQuery = array_merge(['period' => $period], $filterQuery);
    $vnd = fn ($amount) => number_format((int) $amount, 0, ',', '.').' đ';
    $skipped = session('skipped', []);
@endphp

@section('title', 'Thu tiền')

@section('page_actions')
    <a href="{{ route('manage.invoices.export', $exportQuery) }}" class="btn btn-outline"><i data-lucide="file-spreadsheet" class="w-4 h-4"></i> Xuất Excel</a>
    <form method="POST" action="{{ route('manage.invoices.generate') }}" onsubmit="window.showGlobalLoading()">
        @csrf
        <input type="hidden" name="period" value="{{ $period }}">
        <input type="hidden" name="property_id" value="{{ $filters['property_id'] }}">
        <button type="submit" class="btn btn-primary"><i data-lucide="wand-sparkles" class="w-4 h-4"></i> Lập phiếu thu {{ $periodLabel }}</button>
    </form>
@endsection

@section('content')
    @include('partials.billing-tabs')

    <div class="space-y-4">
        <div class="flex flex-col lg:flex-row gap-2">
            <div class="lg:w-80">
                @include('partials.period-bar', ['routeName' => 'manage.invoices.index', 'query' => $filterQuery, 'formId' => 'invoice-period-form'])
            </div>
            <form method="GET" action="{{ route('manage.invoices.index') }}" class="grid grid-cols-2 gap-2 lg:flex lg:flex-1">
                <input type="hidden" name="period" value="{{ $period }}">
                <select name="property_id" onchange="this.form.submit()" class="form-input lg:w-44" aria-label="Khu trọ">
                    <option value="">Mọi khu</option>
                    @foreach($properties as $property)
                        <option value="{{ $property->id }}" @selected($filters['property_id'] === $property->id)>{{ $property->name }}</option>
                    @endforeach
                </select>
                <select name="status" onchange="this.form.submit()" class="form-input lg:w-44" aria-label="Trạng thái">
                    <option value="">Mọi trạng thái</option>
                    @foreach($statuses as $status)
                        <option value="{{ $status->value }}" @selected($filters['status'] === $status->value)>{{ $status->label() }}</option>
                    @endforeach
                </select>
            </form>
        </div>

        @if($skipped)
            <div class="rounded-xl bg-amber-50 border border-amber-200 p-4 space-y-1.5">
                <p class="text-sm font-semibold text-amber-800">Chưa lập được phiếu thu cho:</p>
                <ul class="space-y-1 text-sm text-amber-900">
                    @foreach($skipped as $item)
                        <li class="break-words"><b>Phòng {{ $item['room'] }}:</b> {{ $item['reason'] }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <div class="card grid grid-cols-3 divide-x divide-slate-100">
            @foreach([['Đã chốt', $totals['total'], 'text-slate-900'], ['Đã thu', $totals['paid'], 'text-emerald-600'], ['Còn phải thu', $totals['remaining'], 'text-rose-600']] as [$label, $amount, $tone])
                <div class="p-3 sm:p-4 min-w-0">
                    <p class="section-label break-words">{{ $label }}</p>
                    <p class="text-sm sm:text-lg font-bold mt-0.5 tabular-nums {{ $tone }} break-words">{{ $vnd($amount) }}</p>
                </div>
            @endforeach
        </div>

        @if($invoices->isEmpty())
            <div class="card">
                @include('partials.empty-state', ['icon' => 'receipt-text', 'title' => 'Chưa có phiếu thu kỳ '.$periodLabel, 'text' => 'Chốt chỉ số các phòng rồi bấm Lập phiếu thu.'])
            </div>
        @else
            <div class="card divide-y divide-slate-100 overflow-hidden">
                @foreach($invoices as $invoice)
                    @php
                        $status = \App\Enums\Invoice\InvoiceStatus::from($invoice->status);
                        $owner = $invoice->contract->contractTenants->first()?->tenant?->full_name;
                        $overdue = $invoice->overdueDays();
                    @endphp
                    <a href="{{ route('manage.invoices.show', $invoice) }}" class="flex flex-col sm:flex-row sm:items-center gap-2 sm:gap-4 px-4 py-3 hover:bg-slate-50 transition-colors">
                        <div class="flex-1 min-w-0">
                            <div class="flex items-center gap-2 flex-wrap">
                                <p class="text-sm font-bold text-slate-900 break-words">Phòng {{ $invoice->room->name }}</p>
                                <span class="badge {{ $status->color() }}">{{ $status->label() }}</span>
                                @if($overdue > 0)<span class="badge bg-rose-50 text-rose-700 ring-rose-600/20">Quá hạn {{ $overdue }} ngày</span>@endif
                                @if($invoice->paid_amount > 0 && $invoice->remaining() > 0)<span class="badge bg-sky-50 text-sky-700 ring-sky-600/20">Thu một phần</span>@endif
                            </div>
                            <p class="text-xs text-slate-500 mt-0.5 break-words">{{ $invoice->room->property->name }}@if($owner) · {{ $owner }}@endif</p>
                        </div>
                        <div class="flex sm:block items-center justify-between gap-4 sm:text-right shrink-0">
                            <p class="text-sm font-bold text-slate-900 tabular-nums">{{ $vnd($invoice->total) }}</p>
                            <p class="text-xs {{ $invoice->remaining() > 0 && $status->value !== \App\Enums\Invoice\InvoiceStatus::Draft->value ? 'text-rose-600 font-semibold' : 'text-slate-400' }}">
                                @if($invoice->status === \App\Enums\Invoice\InvoiceStatus::Draft->value) Nháp
                                @elseif($invoice->remaining() > 0) Còn {{ $vnd($invoice->remaining()) }}, hạn {{ $invoice->due_date->format('d/m') }}
                                @else Đã thu đủ @endif
                            </p>
                        </div>
                    </a>
                @endforeach
            </div>
        @endif
    </div>
@endsection
