@extends('layouts.app')

@php
    $banks = collect($providers)->where('type', 'bank');
    $wallets = collect($providers)->where('type', 'wallet');
    $value = fn (string $field) => old($field, $account?->{$field});
@endphp

@section('title', 'Cài đặt')

@section('content')
    @include('partials.settings-tabs')

    <div class="grid grid-cols-1 lg:grid-cols-12 gap-4 items-start">
        <div class="lg:col-span-7 card p-4 sm:p-5 space-y-4">
            <div class="flex items-center justify-between gap-3">
                <h2 class="text-sm font-bold text-slate-900">Tài khoản nhận tiền (QR phiếu thu)</h2>
                @if($account)
                    <span class="badge bg-emerald-50 text-emerald-700 ring-emerald-600/20">Đang dùng</span>
                @else
                    <span class="badge bg-slate-100 text-slate-600 ring-slate-500/20">Chưa cài</span>
                @endif
            </div>

            <form id="account-form" method="POST" action="{{ route('manage.payment-accounts.save') }}" onsubmit="window.showGlobalLoading()" class="space-y-3.5">
                @csrf
                <div>
                    <label for="account-provider" class="form-label">Ngân hàng hoặc ví</label>
                    <select id="account-provider" name="provider_code" required class="form-input">
                        <option value="">Chọn ngân hàng hoặc ví</option>
                        <optgroup label="Ngân hàng">
                            @foreach($banks as $code => $bank)<option value="{{ $code }}" @selected($value('provider_code') === $code)>{{ $bank['name'] }}</option>@endforeach
                        </optgroup>
                        <optgroup label="Ví điện tử">
                            @foreach($wallets as $code => $wallet)<option value="{{ $code }}" @selected($value('provider_code') === $code)>{{ $wallet['name'] }}</option>@endforeach
                        </optgroup>
                    </select>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label for="account-number" class="form-label">Số tài khoản / SĐT ví</label>
                        <input type="text" id="account-number" name="account_number" required inputmode="numeric" maxlength="30" value="{{ $value('account_number') }}" class="form-input tabular-nums">
                    </div>
                    <div>
                        <label for="account-name" class="form-label">Tên chủ tài khoản</label>
                        <input type="text" id="account-name" name="account_name" required maxlength="100" value="{{ $value('account_name') }}" class="form-input" placeholder="NGUYEN VAN A">
                    </div>
                </div>
            </form>

            <div class="pt-2 border-t border-slate-100 flex flex-col-reverse sm:flex-row sm:justify-end gap-2">
                @if($account)
                    <button type="button" class="btn btn-danger-soft" onclick="window.confirmSubmit('account-delete-form', {title: 'Xóa tài khoản nhận tiền?', html: 'Phiếu thu chưa thu sẽ tạm ẩn mã QR.', confirmText: 'Xóa', danger: true})"><i data-lucide="trash-2" class="w-4 h-4"></i> Xóa</button>
                @endif
                <button type="submit" form="account-form" class="btn btn-primary"><i data-lucide="save" class="w-4 h-4"></i> Lưu</button>
            </div>
            @if($account)
                <form id="account-delete-form" method="POST" action="{{ route('manage.payment-accounts.destroy', $account) }}" class="hidden">@csrf @method('DELETE')</form>
            @endif
        </div>

        <div class="lg:col-span-5 space-y-4">
            <div class="card p-4 sm:p-5 space-y-3">
                <h2 class="text-sm font-bold text-slate-900">Thông tin áp dụng</h2>
                @if($account)
                    <dl class="divide-y divide-slate-100 text-sm">
                        <div class="flex justify-between gap-3 py-2 first:pt-0"><dt class="text-slate-500">Đơn vị</dt><dd class="font-semibold text-slate-900 text-right">{{ $account->provider()['name'] ?? $account->provider_code }}</dd></div>
                        <div class="flex justify-between gap-3 py-2"><dt class="text-slate-500">Số tài khoản</dt><dd class="font-semibold text-slate-900 tabular-nums">{{ $account->account_number }}</dd></div>
                        <div class="flex justify-between gap-3 py-2 last:pb-0"><dt class="text-slate-500">Chủ tài khoản</dt><dd class="font-semibold text-slate-900 text-right break-words">{{ $account->account_name }}</dd></div>
                    </dl>
                    <p class="text-xs text-slate-500 pt-2 border-t border-slate-100">Dùng chung cho tất cả khu trọ, mã QR tự sinh trên mọi phiếu thu còn nợ.</p>
                @else
                    <p class="text-sm text-slate-500">Chưa cài tài khoản nên phiếu thu chưa có mã QR chuyển khoản.</p>
                @endif
            </div>

            <div class="card p-4 sm:p-5 space-y-3">
                <div class="flex items-center justify-between gap-3">
                    <h2 class="text-sm font-bold text-slate-900">Đối soát tự động SePay</h2>
                    @if($sepayEnabled || $sepayWebhookEnabled)
                        <span class="badge bg-emerald-50 text-emerald-700 ring-emerald-600/20">Đang bật</span>
                    @else
                        <span class="badge bg-slate-100 text-slate-600 ring-slate-500/20">Chưa bật</span>
                    @endif
                </div>
                <dl class="divide-y divide-slate-100 text-sm">
                    <div class="flex justify-between gap-3 py-2 first:pt-0">
                        <dt class="text-slate-500">Đồng bộ API</dt>
                        <dd class="font-semibold {{ $sepayEnabled ? 'text-emerald-700' : 'text-slate-500' }}">{{ $sepayEnabled ? 'Đã kết nối' : 'Chưa cài token' }}</dd>
                    </div>
                    <div class="flex justify-between gap-3 py-2">
                        <dt class="text-slate-500">Webhook tức thì</dt>
                        <dd class="font-semibold {{ $sepayWebhookEnabled ? 'text-emerald-700' : 'text-slate-500' }}">{{ $sepayWebhookEnabled ? 'Sẵn sàng' : 'Chưa cài khóa' }}</dd>
                    </div>
                    <div class="py-2 last:pb-0 space-y-1">
                        <dt class="text-xs text-slate-500">URL nhận Webhook (dùng khi chạy tên miền công khai)</dt>
                        <dd class="flex items-center gap-2">
                            <code class="flex-1 min-w-0 truncate rounded-lg bg-slate-50 border border-slate-200 px-2.5 py-2 text-xs text-slate-700">{{ route('webhooks.sepay') }}</code>
                            <button type="button" id="copy-webhook-btn" data-url="{{ route('webhooks.sepay') }}" class="btn btn-outline btn-sm shrink-0">Chép</button>
                        </dd>
                    </div>
                </dl>
                @if($sepayEnabled)
                    <form method="POST" action="{{ route('manage.payments.sync-sepay') }}" onsubmit="window.showGlobalLoading()" class="pt-2 border-t border-slate-100">
                        @csrf
                        <button type="submit" class="btn btn-outline w-full">
                            <i data-lucide="refresh-cw" class="w-4 h-4"></i> Kiểm tra giao dịch SePay ngay
                        </button>
                    </form>
                @endif
            </div>
        </div>
    </div>
@endsection

@push('scripts')
<script>
    document.getElementById('copy-webhook-btn')?.addEventListener('click', function () {
        navigator.clipboard?.writeText(this.dataset.url || '');
        const original = this.textContent;
        this.textContent = 'Đã chép';
        setTimeout(() => { this.textContent = original; }, 1500);
    });
</script>
@endpush
