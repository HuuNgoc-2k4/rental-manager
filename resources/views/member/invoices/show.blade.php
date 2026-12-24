@extends('layouts.app')

@php
    $status = \App\Enums\Invoice\InvoiceStatus::from($invoice->status);
    $vnd = fn ($amount) => number_format((int) $amount, 0, ',', '.').' đ';
    $breadcrumbs = [['name' => 'Phiếu thu', 'url' => route('member.invoices.index')], ['name' => $invoice->code, 'url' => '#']];
@endphp

@section('title', 'Phiếu thu '.$invoice->code)
@section('subtitle', 'Phòng '.$invoice->room->name.' · kỳ '.$invoice->periodLabel())

@section('title_action')
    <span class="badge {{ $status->color() }}">{{ $status->label() }}</span>
@endsection

@section('page_actions')
    <a href="{{ route('member.invoices.pdf', $invoice) }}" class="btn btn-outline"><i data-lucide="file-down" class="w-4 h-4"></i> Tải PDF</a>
@endsection

@section('content')
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-4 items-start">
        <div class="lg:col-span-2 card overflow-hidden {{ $qr ? 'order-2 lg:order-1' : '' }}">
            <div class="card-header">
                <h2 class="text-sm font-bold text-slate-900">Chi tiết các khoản</h2>
            </div>
            <div class="p-4 sm:p-5 space-y-3">
                @include('partials.invoice-lines', ['invoice' => $invoice])
            </div>
        </div>

        <div class="space-y-4 {{ $qr ? 'order-1 lg:order-2' : '' }}">
            @if($qr)
                @include('partials.payment-qr', [
                    'qr' => $qr,
                    'verifyUrl' => route('member.invoices.verify-payment', $invoice),
                    'sepayMode' => $sepayMode,
                    'verifyCooldown' => $verifyCooldown,
                    'verifyLabel' => 'Tôi đã chuyển khoản',
                    'statusUrl' => route('member.invoices.status', $invoice),
                    'paidAmount' => $invoice->paid_amount
                ])
            @endif

            <div class="card p-4 sm:p-5 space-y-3">
                <h2 class="text-sm font-bold text-slate-900">Thanh toán</h2>
                <dl class="divide-y divide-slate-100 text-sm">
                    <div class="flex justify-between gap-3 py-2 first:pt-0"><dt class="text-slate-500">Kỳ tính</dt><dd class="font-medium text-slate-800 tabular-nums">{{ $invoice->period_start->format('d/m') }}-{{ $invoice->period_end->format('d/m/Y') }}</dd></div>
                    <div class="flex justify-between gap-3 py-2"><dt class="text-slate-500">Hạn thanh toán</dt><dd class="font-medium text-slate-800 tabular-nums">{{ $invoice->due_date->format('d/m/Y') }}</dd></div>
                    <div class="flex justify-between gap-3 py-2"><dt class="text-slate-500">Đã thanh toán</dt><dd class="font-semibold text-emerald-700 tabular-nums">{{ $vnd($invoice->paid_amount) }}</dd></div>
                    <div class="flex justify-between gap-3 py-2 last:pb-0"><dt class="text-slate-500">Còn nợ</dt><dd class="font-bold tabular-nums {{ $invoice->remaining() > 0 ? 'text-rose-600' : 'text-slate-900' }}">{{ $vnd($invoice->remaining()) }}</dd></div>
                </dl>
                @if($invoice->overdueDays() > 0)
                    <p class="text-xs font-medium text-rose-700 rounded-lg bg-rose-50 border border-rose-100 p-3">Quá hạn {{ $invoice->overdueDays() }} ngày, vui lòng thanh toán sớm.</p>
                @endif

                @if($invoice->payments->isNotEmpty())
                    <div class="pt-2 border-t border-slate-100 space-y-2">
                        <p class="section-label">Lịch sử thanh toán</p>
                        <div class="divide-y divide-slate-100">
                            @foreach($invoice->payments as $payment)
                                <div class="flex items-center justify-between gap-3 py-2 first:pt-0 last:pb-0">
                                    <p class="text-xs text-slate-500 min-w-0 break-words">{{ $payment->paid_at->format('d/m/Y') }} · {{ \App\Enums\Payment\PaymentMethod::tryFrom($payment->method)?->label() }}</p>
                                    <p class="text-sm font-semibold text-slate-900 tabular-nums whitespace-nowrap">{{ $vnd($payment->amount) }}</p>
                                </div>
                            @endforeach
                        </div>
                    </div>
                @endif
            </div>
        </div>
    </div>
@endsection
