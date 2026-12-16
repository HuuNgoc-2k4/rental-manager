<?php

namespace App\Validators\Manage;

use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class PaymentAccountValidator
{
    /**
     * @param array $input provider_code, account_number, account_name
     * @return \Illuminate\Validation\Validator
     */
    public function saveValidator(array $input)
    {
        return Validator::make($input, [
            'provider_code' => ['required', 'string', Rule::in(array_keys(config('vietqr.providers')))],
            'account_number' => ['required', 'string', 'regex:/^[0-9 ]{6,30}$/'],
            'account_name' => ['required', 'string', 'max:100']
        ], [
            'provider_code.required' => 'Vui lòng chọn ngân hàng hoặc ví.',
            'provider_code.in' => 'Ngân hàng / ví không hỗ trợ.',
            'account_number.required' => 'Vui lòng nhập số tài khoản (hoặc số điện thoại của ví).',
            'account_number.regex' => 'Số tài khoản chỉ gồm chữ số, từ 6 đến 30 ký tự.',
            'account_name.required' => 'Vui lòng nhập tên chủ tài khoản.',
            'account_name.max' => 'Tên chủ tài khoản tối đa 100 ký tự.'
        ]);
    }
}
