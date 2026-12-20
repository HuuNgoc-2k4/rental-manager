@extends('layouts.app')

@php $vnd = fn ($amount) => number_format((int) $amount, 0, ',', '.').' đ'; @endphp

@section('title', 'Phiếu thu')

@section('content')
    <div class="space-y-4">
        <div class="grid grid-cols-2 gap-3 sm:max-w-md">
            <div class="card p-4">
                <p class="section-label">Còn nợ</p>
                <p class="stat-value mt-0.5 {{ $summary['remaining'] > 0 ? 'text-rose-600' : 'text-emerald-700' }}">{{ $vnd($summary['remaining']) }}</p>
            </div>
            <div class="card p-4">
                <p class="section-label">Số phiếu thu</p>
                <p class="stat-value mt-0.5">{{ $summary['count'] }}</p>
            </div>
        </div>

        <div class="card overflow-hidden">
            @if($invoices->isEmpty())
                @include('partials.empty-state', ['icon' => 'receipt-text', 'title' => 'Chưa có phiếu thu nào', 'text' => 'Phiếu thu hiện ở đây khi chủ nhà chốt.'])
            @else
                <div class="divide-y divide-slate-100 lg:hidden">
                    @foreach($invoices as $invoice)
                        @php
                            $status = \App\Enums\Invoice\InvoiceStatus::from($invoice->status);
                            $overdue = $invoice->overdueDays();
                        @endphp
                        <a href="{{ route('member.invoices.show', $invoice) }}" class="flex items-center gap-3 px-4 py-3 hover:bg-slate-50 transition-colors">
                            <div class="min-w-0 flex-1">
                                <p class="text-sm font-semibold text-slate-900">Kỳ {{ $invoice->periodLabel() }} · phòng {{ $invoice->room->name }}</p>
                                <div class="flex items-center gap-1.5 flex-wrap mt-1">
                                    <span class="badge {{ $status->color() }}">{{ $status->label() }}</span>
                                    @if($invoice->remaining() > 0)<span class="badge bg-indigo-50 text-indigo-700 ring-indigo-600/20">Thanh toán QR</span>@endif
                                    @if($overdue > 0)<span class="badge bg-rose-50 text-rose-700 ring-rose-600/20">Quá hạn {{ $overdue }} ngày</span>@endif
                                </div>
                            </div>
                            <div class="text-right shrink-0">
                                <p class="text-sm font-semibold text-slate-900 tabular-nums">{{ $vnd($invoice->total) }}</p>
                                @if($invoice->remaining() > 0)<p class="text-xs font-medium text-rose-600 tabular-nums">Còn {{ $vnd($invoice->remaining()) }}</p>@endif
                            </div>
                        </a>
                    @endforeach
                </div>

                <div class="hidden lg:block overflow-x-auto">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th class="data-th">Kỳ</th>
                                <th class="data-th">Phòng</th>
                                <th class="data-th">Trạng thái</th>
                                <th class="data-th">Hạn thanh toán</th>
                                <th class="data-th text-right">Tổng tiền</th>
                                <th class="data-th text-right">Còn nợ</th>
                                <th class="data-th w-8"><span class="sr-only">Mở</span></th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @foreach($invoices as $invoice)
                                @php
                                    $status = \App\Enums\Invoice\InvoiceStatus::from($invoice->status);
                                    $overdue = $invoice->overdueDays();
                                @endphp
                                <tr onclick="window.location = '{{ route('member.invoices.show', $invoice) }}'" class="group cursor-pointer hover:bg-slate-50/90 transition-colors">
                                    <td class="data-td font-semibold text-slate-900 group-hover:text-indigo-600">Kỳ {{ $invoice->periodLabel() }}</td>
                                    <td class="data-td text-slate-700">Phòng {{ $invoice->room->name }}</td>
                                    <td class="data-td">
                                        <div class="flex items-center gap-1.5 flex-wrap">
                                            <span class="badge {{ $status->color() }}">{{ $status->label() }}</span>
                                            @if($overdue > 0)<span class="badge bg-rose-50 text-rose-700 ring-rose-600/20">Quá hạn {{ $overdue }} ngày</span>@endif
                                        </div>
                                    </td>
                                    <td class="data-td text-slate-600 tabular-nums">{{ $invoice->due_date->format('d/m/Y') }}</td>
                                    <td class="data-td text-right font-semibold text-slate-900 tabular-nums">{{ $vnd($invoice->total) }}</td>
                                    <td class="data-td text-right font-semibold tabular-nums {{ $invoice->remaining() > 0 ? 'text-rose-600' : 'text-slate-400' }}">
                                        @if($invoice->remaining() > 0)
                                            <span>{{ $vnd($invoice->remaining()) }}</span>
                                            <span class="ml-1.5 badge bg-indigo-50 text-indigo-700 ring-indigo-600/20">QR</span>
                                        @else
                                            0 đ
                                        @endif
                                    </td>
                                    <td class="data-td text-slate-300 group-hover:text-indigo-500"><i data-lucide="chevron-right" class="w-4 h-4"></i></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
    </div>
@endsection
