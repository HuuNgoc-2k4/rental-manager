@extends('layouts.app')

@php
    $banks = collect($providers)->where('type', 'bank');
    $wallets = collect($providers)->where('type', 'wallet');
    $value = fn (string $field) => old($field, $account?->{$field});
@endphp

@section('title', 'Cài đặt')

@section('content')
    @include('partials.settings-tabs')

    <div class="card p-4 sm:p-5 space-y-4 max-w-2xl">
        <div class="flex items-center justify-between gap-3">
            <div class="min-w-0">
                <p class="font-bold text-slate-900">Tài khoản nhận tiền</p>
                <p class="text-xs text-slate-500 break-words">
                    @if($account)
                        {{ $account->provider()['name'] ?? $account->provider_code }} · {{ $account->account_number }}
                    @else
                        Chưa cài, phiếu thu sẽ không có mã QR
                    @endif
                </p>
            </div>
            @if($account)
                <span class="badge bg-emerald-50 text-emerald-700 ring-emerald-600/20">Đã cài</span>
            @endif
        </div>

        <form id="account-form" method="POST" action="{{ route('manage.payment-accounts.save') }}" onsubmit="window.showGlobalLoading()" class="space-y-3">
            @csrf
            <div>
                <label for="account-provider" class="form-label">Ngân hàng hoặc ví</label>
                <select id="account-provider" name="provider_code" required class="form-input">
                    <option value="">Chọn</option>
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
                    <label for="account-number" class="form-label">Số tài khoản hoặc SĐT ví</label>
                    <input type="text" id="account-number" name="account_number" required inputmode="numeric" maxlength="30" value="{{ $value('account_number') }}" class="form-input">
                </div>
                <div>
                    <label for="account-name" class="form-label">Tên chủ tài khoản</label>
                    <input type="text" id="account-name" name="account_name" required maxlength="100" value="{{ $value('account_name') }}" class="form-input" placeholder="NGUYEN VAN A">
                </div>
            </div>
            <p class="text-xs text-slate-500">Dùng chung cho mọi khu. Ví điện tử dùng số điện thoại làm số tài khoản.</p>
        </form>

        <div class="grid grid-cols-2 sm:flex sm:justify-end gap-2">
            @if($account)
                <button type="button" class="btn btn-danger-soft" onclick="window.confirmSubmit('account-delete-form', {title: 'Xóa tài khoản nhận tiền?', html: 'Phiếu thu chưa thu sẽ không còn mã QR cho đến khi cài lại.', confirmText: 'Xóa'})"><i data-lucide="trash-2" class="w-4 h-4"></i> Xóa</button>
            @endif
            <button type="submit" form="account-form" class="btn btn-primary {{ $account ? '' : 'col-span-2' }}"><i data-lucide="save" class="w-4 h-4"></i> Lưu</button>
        </div>
        @if($account)
            <form id="account-delete-form" method="POST" action="{{ route('manage.payment-accounts.destroy', $account) }}" class="hidden">@csrf @method('DELETE')</form>
        @endif
    </div>
@endsection
