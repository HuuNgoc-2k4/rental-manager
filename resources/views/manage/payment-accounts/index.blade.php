@extends('layouts.app')

@php
    $banks = collect($providers)->where('type', 'bank');
    $wallets = collect($providers)->where('type', 'wallet');
@endphp

@section('title', 'Tài khoản nhận tiền')
@section('subtitle', 'Ngân hàng hoặc ví điện tử để sinh mã QR trên phiếu thu — người thuê quét là có sẵn số tiền và nội dung.')

@section('content')
    <div class="space-y-4 sm:space-y-5">
        <div class="card p-4 sm:p-5 space-y-2">
            <div class="flex items-center gap-2"><i data-lucide="info" class="w-4 h-4 text-indigo-500"></i><p class="section-label">Cách dùng</p></div>
            <ul class="text-sm font-medium text-slate-600 space-y-1 list-disc pl-5">
                <li>Khu nào có tài khoản riêng thì phiếu thu của khu đó dùng tài khoản riêng; khu chưa cài sẽ dùng <b>tài khoản dùng chung</b>.</li>
                <li>QR theo chuẩn VietQR: số tiền là số còn phải thu, nội dung chuyển khoản là mã phiếu + tên phòng để bạn đối chiếu sao kê.</li>
                <li>Ví điện tử dùng <b>số điện thoại</b> làm số tài khoản. Hệ thống chưa tự biết tiền đã về — thu xong bạn vẫn ghi nhận thanh toán ở phiếu thu.</li>
            </ul>
        </div>

        @foreach($scopes as $scope)
            @php
                $property = $scope['property'];
                $account = $scope['account'];
                $scopeKey = (string) ($property?->id ?? '');
                $isOld = old('provider_code') !== null && (string) old('property_id', '') === $scopeKey;
                $value = fn (string $field) => $isOld ? old($field) : $account?->{$field};
                $formId = 'account-form-'.($scopeKey === '' ? 'default' : $scopeKey);
            @endphp
            <div class="card p-4 sm:p-5 space-y-4">
                <div class="flex items-center gap-3">
                    <span class="w-10 h-10 rounded-xl flex items-center justify-center shrink-0 {{ $account ? 'bg-emerald-50 text-emerald-600' : 'bg-slate-100 text-slate-400' }}"><i data-lucide="{{ $property ? 'building-2' : 'landmark' }}" class="w-5 h-5"></i></span>
                    <div class="min-w-0 flex-1">
                        <p class="text-sm font-bold text-slate-800 break-words">{{ $property?->name ?? 'Dùng chung cho mọi khu' }}</p>
                        <p class="text-xs font-semibold text-slate-500 break-words">
                            @if($account)
                                {{ $account->provider()['name'] ?? $account->provider_code }} · {{ $account->account_number }}
                            @else
                                {{ $property ? 'Chưa cài — đang dùng tài khoản dùng chung (nếu có)' : 'Chưa cài' }}
                            @endif
                        </p>
                    </div>
                </div>

                <form id="{{ $formId }}" method="POST" action="{{ route('manage.payment-accounts.save') }}" onsubmit="window.showGlobalLoading()" class="grid grid-cols-1 sm:grid-cols-3 gap-3 sm:gap-4">
                    @csrf
                    <input type="hidden" name="property_id" value="{{ $scopeKey }}">
                    <div>
                        <label for="{{ $formId }}-provider" class="form-label">Ngân hàng / ví</label>
                        <select id="{{ $formId }}-provider" name="provider_code" required class="form-input">
                            <option value="">— Chọn —</option>
                            <optgroup label="Ngân hàng">
                                @foreach($banks as $code => $bank)<option value="{{ $code }}" @selected($value('provider_code') === $code)>{{ $bank['name'] }}</option>@endforeach
                            </optgroup>
                            <optgroup label="Ví điện tử">
                                @foreach($wallets as $code => $wallet)<option value="{{ $code }}" @selected($value('provider_code') === $code)>{{ $wallet['name'] }}</option>@endforeach
                            </optgroup>
                        </select>
                    </div>
                    <div>
                        <label for="{{ $formId }}-number" class="form-label">Số tài khoản / SĐT ví</label>
                        <input type="text" id="{{ $formId }}-number" name="account_number" required inputmode="numeric" maxlength="30" value="{{ $value('account_number') }}" class="form-input">
                    </div>
                    <div>
                        <label for="{{ $formId }}-name" class="form-label">Tên chủ tài khoản</label>
                        <input type="text" id="{{ $formId }}-name" name="account_name" required maxlength="100" value="{{ $value('account_name') }}" class="form-input" placeholder="NGUYEN VAN A">
                    </div>
                </form>

                <div class="grid grid-cols-2 sm:flex sm:justify-end gap-2">
                    @if($account)
                        <button type="button" class="btn btn-danger-soft" onclick="window.confirmSubmit('account-delete-{{ $account->id }}', {title: 'Xóa tài khoản nhận tiền?', html: 'Phiếu thu chưa thu của {{ $property ? 'khu này' : 'các khu dùng chung' }} sẽ không còn mã QR cho đến khi cài lại.', confirmText: 'Xóa'})"><i data-lucide="trash-2" class="w-4 h-4"></i> Xóa</button>
                    @endif
                    <button type="submit" form="{{ $formId }}" class="btn btn-primary {{ $account ? '' : 'col-span-2' }}"><i data-lucide="save" class="w-4 h-4"></i> Lưu</button>
                </div>
                @if($account)
                    <form id="account-delete-{{ $account->id }}" method="POST" action="{{ route('manage.payment-accounts.destroy', $account) }}" class="hidden">@csrf @method('DELETE')</form>
                @endif
            </div>
        @endforeach
    </div>
@endsection
