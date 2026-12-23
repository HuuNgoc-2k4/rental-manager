@extends('layouts.app')

@php
    $banks = collect($providers)->where('type', 'bank');
    $wallets = collect($providers)->where('type', 'wallet');
    $value = fn (string $field) => old($field, $account?->{$field});
    $providerNames = collect($providers)->mapWithKeys(fn ($p, $code) => [$code => $p['name']])->all();
@endphp

@section('title', 'Cài đặt')

@section('content')
    <x-ui.settings-layout>
        <div class="space-y-4">
            <div class="grid grid-cols-1 xl:grid-cols-12 gap-4 items-start">
                <div class="xl:col-span-7">
                    <x-ui.card title="Tài khoản nhận tiền (QR phiếu thu)" subtitle="Áp dụng chung cho mọi khu trọ, mã QR tự sinh trên phiếu thu còn nợ.">
                        <x-slot:actions>
                            @if($account)
                                <span class="badge bg-emerald-50 text-emerald-700 ring-emerald-600/20">Đang dùng</span>
                            @else
                                <span class="badge bg-slate-100 text-slate-600 ring-slate-500/15">Chưa cài</span>
                            @endif
                        </x-slot:actions>

                        <form id="account-form" method="POST" action="{{ route('manage.payment-accounts.save') }}" onsubmit="window.showGlobalLoading()" class="space-y-4">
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

                        <x-slot:footer>
                            <div class="flex flex-col-reverse sm:flex-row sm:justify-end gap-2">
                                @if($account)
                                    <button type="button" class="btn btn-danger-soft" onclick="window.confirmSubmit('account-delete-form', {title: 'Xóa tài khoản nhận tiền?', html: 'Phiếu thu chưa thu sẽ tạm ẩn mã QR.', confirmText: 'Xóa', danger: true})"><i data-lucide="trash-2" class="w-4 h-4"></i> Xóa</button>
                                @endif
                                <button type="submit" form="account-form" class="btn btn-primary"><i data-lucide="save" class="w-4 h-4"></i> Lưu tài khoản</button>
                            </div>
                        </x-slot:footer>
                    </x-ui.card>
                    @if($account)
                        <form id="account-delete-form" method="POST" action="{{ route('manage.payment-accounts.destroy', $account) }}" class="hidden">@csrf @method('DELETE')</form>
                    @endif
                </div>

                {{-- Thẻ xem trước trực tiếp (Live Preview Card) --}}
                <div class="xl:col-span-5 space-y-4">
                    <div class="rounded-2xl bg-gradient-to-br from-teal-800 to-teal-950 text-white p-5 shadow-md space-y-4">
                        <div class="flex items-center justify-between gap-2">
                            <span class="text-xs font-medium text-teal-200">Thẻ nhận tiền VietQR</span>
                            <i data-lucide="qr-code" class="w-5 h-5 text-teal-300"></i>
                        </div>
                        <div>
                            <p id="preview-bank" class="text-xs text-teal-200/90">{{ $providerNames[$value('provider_code')] ?? 'Chưa chọn ngân hàng' }}</p>
                            <p id="preview-number" class="text-xl font-bold tracking-wider tabular-nums mt-1 break-all">{{ $value('account_number') ?: '•••• •••• ••••' }}</p>
                        </div>
                        <div class="pt-3 border-t border-white/15 flex items-center justify-between gap-2 text-xs">
                            <span id="preview-holder" class="font-semibold uppercase tracking-wide break-words">{{ $value('account_name') ?: 'TÊN CHỦ TÀI KHOẢN' }}</span>
                            <span class="text-teal-200/80 shrink-0">Tự động sinh QR</span>
                        </div>
                    </div>

                    <x-ui.card title="Đối soát tự động SePay">
                        <x-slot:actions>
                            <span class="badge {{ $sepayMode === 'off' ? 'bg-slate-100 text-slate-600 ring-slate-500/15' : 'bg-emerald-50 text-emerald-700 ring-emerald-600/20' }}">{{ ['webhook' => 'Webhook', 'api' => 'API', 'off' => 'Chưa bật'][$sepayMode] }}</span>
                        </x-slot:actions>
                        <p class="text-xs text-slate-500 mb-3 break-words">{{ [
                            'webhook' => 'Đã cấu hình Webhook: tiền về là phiếu thu tự cập nhật, khách không cần bấm xác nhận.',
                            'api' => 'Chưa cấu hình Webhook: hệ thống kiểm tra giao dịch mỗi 2 phút, khách bấm "Tôi đã chuyển khoản" để kiểm tra ngay.',
                            'off' => 'Chưa cấu hình SePay: bạn ghi nhận thanh toán bằng tay.'
                        ][$sepayMode] }}</p>
                        <dl class="divide-y divide-slate-100 text-sm">
                            <div class="flex justify-between gap-3 py-2 first:pt-0">
                                <dt class="text-slate-500">Đồng bộ API</dt>
                                <dd class="font-semibold {{ $sepayEnabled ? 'text-emerald-700' : 'text-slate-400' }}">{{ $sepayEnabled ? ($sepayMode === 'webhook' ? 'Chỉ khi bấm tay' : 'Mỗi 2 phút') : 'Chưa cài token' }}</dd>
                            </div>
                            <div class="flex justify-between gap-3 py-2">
                                <dt class="text-slate-500">Webhook tức thì</dt>
                                <dd class="font-semibold {{ $sepayMode === 'webhook' ? 'text-emerald-700' : 'text-slate-400' }}">{{ $sepayMode === 'webhook' ? 'Đang dùng' : 'Chưa cài khóa' }}</dd>
                            </div>
                            <div class="py-2 last:pb-0 space-y-1.5">
                                <dt class="text-xs text-slate-500">URL nhận Webhook (chứng thực kiểu API Key, bật tự động gửi lại khi server trả lỗi)</dt>
                                <dd class="flex items-start gap-2">
                                    <code class="flex-1 min-w-0 break-all rounded-lg bg-slate-50 border border-slate-200 px-2.5 py-2 text-xs text-slate-700">{{ route('webhooks.sepay') }}</code>
                                    <button type="button" onclick="window.copyText(@js(route('webhooks.sepay')), 'Đã sao chép URL Webhook')" class="btn btn-outline btn-sm shrink-0">Chép</button>
                                </dd>
                            </div>
                        </dl>
                        @if($sepayEnabled)
                            <form method="POST" action="{{ route('manage.payments.sync-sepay') }}" onsubmit="window.showGlobalLoading()" class="pt-3 mt-3 border-t border-slate-100">
                                @csrf
                                <button type="submit" class="btn btn-outline w-full">
                                    <i data-lucide="refresh-cw" class="w-4 h-4"></i> Kiểm tra giao dịch SePay ngay
                                </button>
                            </form>
                        @endif
                    </x-ui.card>
                </div>
            </div>
        </div>
    </x-ui.settings-layout>
@endsection

@push('scripts')
<script>
(function () {
    const providers = @json($providerNames);
    const provEl = document.getElementById('account-provider');
    const numEl = document.getElementById('account-number');
    const nameEl = document.getElementById('account-name');

    function syncPreview() {
        document.getElementById('preview-bank').textContent = providers[provEl?.value] || 'Chưa chọn ngân hàng';
        document.getElementById('preview-number').textContent = numEl?.value?.trim() || '•••• •••• ••••';
        document.getElementById('preview-holder').textContent = nameEl?.value?.trim() || 'TÊN CHỦ TÀI KHOẢN';
    }
    provEl?.addEventListener('change', syncPreview);
    numEl?.addEventListener('input', syncPreview);
    nameEl?.addEventListener('input', syncPreview);
})();
</script>
@endpush
