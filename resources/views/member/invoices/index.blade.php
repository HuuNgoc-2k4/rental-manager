@extends('layouts.app')

@php $vnd = fn ($amount) => number_format((int) $amount, 0, ',', '.').' đ'; @endphp

@section('title', 'Phiếu thu của tôi')
@section('subtitle', 'Phiếu thu hằng tháng và số còn nợ của phòng bạn thuê.')

@section('content')
    <div class="space-y-5">
        <div class="grid grid-cols-2 gap-2 sm:gap-4">
            <div class="card p-4"><p class="section-label">Còn nợ</p><p class="text-xl font-bold mt-1 tabular-nums {{ $summary['remaining'] > 0 ? 'text-rose-600' : 'text-emerald-600' }}">{{ $vnd($summary['remaining']) }}</p></div>
            <div class="card p-4"><p class="section-label">Số phiếu thu</p><p class="text-xl font-bold mt-1 tabular-nums text-slate-900">{{ $summary['count'] }}</p></div>
        </div>

        <div class="space-y-2">
            @forelse($invoices as $invoice)
                @php
                    $status = \App\Enums\Invoice\InvoiceStatus::from($invoice->status);
                    $overdue = $invoice->overdueDays();
                @endphp
                <a href="{{ route('member.invoices.show', $invoice) }}" class="card p-4 flex items-center gap-3 hover:border-indigo-200 transition-colors">
                    <div class="min-w-0 flex-1">
                        <p class="text-sm font-bold text-slate-900">Kỳ {{ $invoice->periodLabel() }} · Phòng {{ $invoice->room->name }}</p>
                        <div class="flex items-center gap-2 flex-wrap mt-1">
                            <span class="badge {{ $status->color() }}">{{ $status->label() }}</span>
                            @if($overdue > 0)<span class="badge bg-rose-50 text-rose-700 ring-rose-600/20">Quá hạn {{ $overdue }} ngày</span>@endif
                        </div>
                    </div>
                    <div class="text-right shrink-0">
                        <p class="text-sm font-bold text-slate-900 tabular-nums">{{ $vnd($invoice->total) }}</p>
                        @if($invoice->remaining() > 0)<p class="text-xs font-semibold text-rose-600 tabular-nums">Còn {{ $vnd($invoice->remaining()) }}</p>@endif
                    </div>
                </a>
            @empty
                <div class="card">@include('partials.empty-state', ['icon' => 'receipt-text', 'title' => 'Chưa có phiếu thu nào', 'text' => 'Phiếu thu hiện ở đây sau khi chủ nhà chốt.'])</div>
            @endforelse
        </div>
    </div>
@endsection
