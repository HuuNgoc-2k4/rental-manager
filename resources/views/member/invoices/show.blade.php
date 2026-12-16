@extends('layouts.app')

@php
    $status = \App\Enums\Invoice\InvoiceStatus::from($invoice->status);
    $vnd = fn ($amount) => number_format((int) $amount, 0, ',', '.').' đ';
    $breadcrumbs = [['name' => 'Phiếu thu', 'url' => route('member.invoices.index')], ['name' => $invoice->code, 'url' => '#']];
@endphp

@section('title', 'Phiếu thu '.$invoice->code)
@section('subtitle', 'Phòng '.$invoice->room->name.', kỳ '.$invoice->periodLabel())

@section('title_action')
    <span class="badge {{ $status->color() }}">{{ $status->label() }}</span>
@endsection

@section('page_actions')
    <a href="{{ route('member.invoices.pdf', $invoice) }}" class="btn btn-soft flex-1 sm:flex-none"><i data-lucide="file-down" class="w-4 h-4"></i> Tải PDF</a>
@endsection

@section('content')
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-4 sm:gap-5 items-start">
        <div class="lg:col-span-2 card p-4 sm:p-5 space-y-4">
            <p class="text-sm font-bold text-slate-900">Chi tiết</p>
            @include('partials.invoice-lines', ['invoice' => $invoice])
        </div>

        <div class="space-y-4">
        @if($qr)
            @include('partials.payment-qr', ['qr' => $qr])
        @endif
        <div class="card p-4 sm:p-5 space-y-3">
            <p class="text-sm font-bold text-slate-900">Thanh toán</p>
            <dl class="space-y-2 text-sm text-slate-500">
                <div class="flex justify-between gap-3"><dt>Tính tiền</dt><dd class="font-semibold text-slate-800 text-right">{{ $invoice->period_start->format('d/m') }}-{{ $invoice->period_end->format('d/m/Y') }}</dd></div>
                <div class="flex justify-between gap-3"><dt>Hạn thanh toán</dt><dd class="font-semibold text-slate-800">{{ $invoice->due_date->format('d/m/Y') }}</dd></div>
                <div class="flex justify-between gap-3"><dt>Đã thanh toán</dt><dd class="font-semibold text-emerald-600 tabular-nums">{{ $vnd($invoice->paid_amount) }}</dd></div>
                <div class="flex justify-between gap-3"><dt>Còn nợ</dt><dd class="font-semibold tabular-nums {{ $invoice->remaining() > 0 ? 'text-rose-600' : 'text-slate-800' }}">{{ $vnd($invoice->remaining()) }}</dd></div>
            </dl>
            @if($invoice->overdueDays() > 0)
                <p class="text-xs font-semibold text-rose-700 rounded-lg bg-rose-50 p-3">Đã quá hạn {{ $invoice->overdueDays() }} ngày. Vui lòng thanh toán cho chủ nhà.</p>
            @endif

            @if($invoice->payments->isNotEmpty())
                <p class="section-label pt-2">Đã thanh toán</p>
                @foreach($invoice->payments as $payment)
                    <div class="flex items-center justify-between gap-3 rounded-lg bg-slate-50 p-3">
                        <p class="text-xs text-slate-500 min-w-0 break-words">{{ $payment->paid_at->format('d/m/Y') }}, {{ \App\Enums\Payment\PaymentMethod::tryFrom($payment->method)?->label() }}</p>
                        <p class="text-sm font-bold text-slate-900 tabular-nums whitespace-nowrap">{{ $vnd($payment->amount) }}</p>
                    </div>
                @endforeach
            @endif
        </div>
        </div>
    </div>
@endsection
