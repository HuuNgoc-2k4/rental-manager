@extends('layouts.app')

@php
    $period = $filters['period'];
    $periodLabel = \App\Models\MeterReading::periodStart($period)->format('m/Y');
    $query = fn (array $extra = []) => array_filter(array_merge(['period' => $period, 'property_id' => $filters['property_id'], 'status' => $filters['status']], $extra), fn ($v) => $v !== null && $v !== '');
    $vnd = fn ($amount) => number_format((int) $amount, 0, ',', '.').' đ';
    $skipped = session('skipped', []);
@endphp

@section('title', 'Phiếu thu')
@section('subtitle', 'Phiếu thu kỳ của từng hợp đồng: sinh từ hợp đồng đã duyệt và chỉ số đã chốt.')

@section('page_actions')
    <a href="{{ route('manage.invoices.export', $query()) }}" class="btn btn-outline border-2 flex-1 sm:flex-none"><i data-lucide="file-spreadsheet" class="w-4 h-4"></i> Xuất Excel</a>
    <form method="POST" action="{{ route('manage.invoices.generate') }}" onsubmit="window.showGlobalLoading()" class="flex-1 sm:flex-none">
        @csrf
        <input type="hidden" name="period" value="{{ $period }}">
        <input type="hidden" name="property_id" value="{{ $filters['property_id'] }}">
        <button type="submit" class="btn btn-primary w-full"><i data-lucide="wand-sparkles" class="w-4 h-4"></i> Lập phiếu thu kỳ {{ $periodLabel }}</button>
    </form>
@endsection

@section('content')
    <div class="space-y-5">
        {{-- Chọn kỳ + lọc --}}
        <div class="card p-4 sm:p-5 space-y-3">
            <div class="flex items-center gap-2">
                <a href="{{ route('manage.invoices.index', $query(['period' => $previousPeriod])) }}" class="btn-icon btn-outline border-2" aria-label="Kỳ trước"><i data-lucide="chevron-left" class="w-5 h-5"></i></a>
                <form method="GET" action="{{ route('manage.invoices.index') }}" class="flex-1 min-w-0 grid grid-cols-2 gap-2 sm:flex">
                    <label for="period" class="sr-only">Kỳ</label>
                    <input type="month" id="period" name="period" value="{{ $period }}" max="{{ $currentPeriod }}" onchange="this.form.submit()" class="form-input text-center col-span-2 sm:col-span-1 sm:w-48">
                    <select name="property_id" onchange="this.form.submit()" class="form-input col-span-2 sm:col-span-1 sm:w-44" aria-label="Khu trọ">
                        <option value="">Mọi khu</option>
                        @foreach($properties as $property)
                            <option value="{{ $property->id }}" @selected($filters['property_id'] === $property->id)>{{ $property->name }}</option>
                        @endforeach
                    </select>
                    <select name="status" onchange="this.form.submit()" class="form-input col-span-2 sm:col-span-1 sm:w-44" aria-label="Trạng thái">
                        <option value="">Mọi trạng thái</option>
                        @foreach($statuses as $status)
                            <option value="{{ $status->value }}" @selected($filters['status'] === $status->value)>{{ $status->label() }}</option>
                        @endforeach
                    </select>
                </form>
                @if($period < $currentPeriod)
                    <a href="{{ route('manage.invoices.index', $query(['period' => $nextPeriod])) }}" class="btn-icon btn-outline border-2" aria-label="Kỳ sau"><i data-lucide="chevron-right" class="w-5 h-5"></i></a>
                @else
                    <span class="btn-icon border-2 border-slate-100 text-slate-200" aria-hidden="true"><i data-lucide="chevron-right" class="w-5 h-5"></i></span>
                @endif
            </div>
        </div>

        {{-- Phòng bị bỏ qua khi lập hàng loạt --}}
        @if($skipped)
            <div class="rounded-2xl bg-amber-50 border border-amber-100 p-4 space-y-2">
                <p class="text-sm font-bold text-amber-800 flex items-center gap-2"><i data-lucide="triangle-alert" class="w-4 h-4"></i> Chưa lập được phiếu thu cho các phòng sau</p>
                <ul class="space-y-1 text-sm font-medium text-amber-900">
                    @foreach($skipped as $item)
                        <li class="break-words"><b>Phòng {{ $item['room'] }}:</b> {{ $item['reason'] }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <div class="grid grid-cols-3 gap-2 sm:gap-4">
            @foreach([['Đã chốt', $totals['total'], 'text-slate-900'], ['Đã thu', $totals['paid'], 'text-emerald-600'], ['Còn phải thu', $totals['remaining'], 'text-rose-600']] as [$label, $amount, $tone])
                <div class="card p-3 sm:p-4 min-w-0">
                    <p class="section-label break-words">{{ $label }}</p>
                    <p class="text-sm sm:text-xl font-bold mt-1 tabular-nums {{ $tone }} break-words">{{ $vnd($amount) }}</p>
                </div>
            @endforeach
        </div>

        @if($invoices->isEmpty())
            <div class="card">
                @include('partials.empty-state', ['icon' => 'receipt-text', 'title' => 'Chưa có phiếu thu kỳ '.$periodLabel, 'text' => 'Chốt chỉ số các phòng rồi bấm "Lập phiếu thu kỳ '.$periodLabel.'" để sinh phiếu thu nháp.'])
            </div>
        @else
            <div class="space-y-2">
                @foreach($invoices as $invoice)
                    @php
                        $status = \App\Enums\Invoice\InvoiceStatus::from($invoice->status);
                        $owner = $invoice->contract->contractTenants->first()?->tenant?->full_name;
                        $overdue = $invoice->overdueDays();
                    @endphp
                    <a href="{{ route('manage.invoices.show', $invoice) }}" class="card p-4 flex flex-col sm:flex-row sm:items-center gap-3 hover:border-indigo-200 transition-colors">
                        <div class="flex-1 min-w-0">
                            <div class="flex items-center gap-2 flex-wrap">
                                <p class="text-sm font-bold text-slate-900 break-words">Phòng {{ $invoice->room->name }}</p>
                                <span class="badge {{ $status->color() }}">{{ $status->label() }}</span>
                                @if($overdue > 0)<span class="badge bg-rose-50 text-rose-700 ring-rose-600/20">Quá hạn {{ $overdue }} ngày</span>@endif
                                @if($invoice->paid_amount > 0 && $invoice->remaining() > 0)<span class="badge bg-sky-50 text-sky-700 ring-sky-600/20">Đã thu một phần</span>@endif
                            </div>
                            <p class="text-xs text-slate-500 font-semibold mt-1 break-words">{{ $invoice->room->property->name }}@if($owner) · {{ $owner }}@endif · {{ $invoice->code }}</p>
                        </div>
                        <div class="flex sm:block items-center justify-between gap-4 sm:text-right shrink-0">
                            <p class="text-base font-bold text-slate-900 tabular-nums">{{ $vnd($invoice->total) }}</p>
                            <p class="text-xs font-semibold {{ $invoice->remaining() > 0 ? 'text-rose-600' : 'text-slate-400' }}">
                                @if($invoice->status === \App\Enums\Invoice\InvoiceStatus::Draft->value) Chưa chốt
                                @elseif($invoice->remaining() > 0) Còn {{ $vnd($invoice->remaining()) }} · hạn {{ $invoice->due_date->format('d/m') }}
                                @else Đã thu đủ @endif
                            </p>
                        </div>
                    </a>
                @endforeach
            </div>
        @endif
    </div>
@endsection
