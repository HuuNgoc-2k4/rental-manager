<?php

namespace App\Validators\Manage;

use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class PaymentAccountValidator
{
    /**
     * @param array $input property_id (trống = tài khoản dùng chung), provider_code, account_number, account_name
     * @return \Illuminate\Validation\Validator
     */
    public function saveValidator(array $input)
    {
        return Validator::make($input, [
            'property_id' => ['nullable', 'integer', 'exists:properties,id'],
            'provider_code' => ['required', 'string', Rule::in(array_keys(config('vietqr.providers')))],
            'account_number' => ['required', 'string', 'regex:/^[0-9 ]{6,30}$/'],
            'account_name' => ['required', 'string', 'max:100']
        ], [
            'property_id.exists' => 'Khu trọ không tồn tại.',
            'provider_code.required' => 'Vui lòng chọn ngân hàng hoặc ví.',
            'provider_code.in' => 'Ngân hàng / ví không hỗ trợ.',
            'account_number.required' => 'Vui lòng nhập số tài khoản (hoặc số điện thoại của ví).',
            'account_number.regex' => 'Số tài khoản chỉ gồm chữ số, từ 6 đến 30 ký tự.',
            'account_name.required' => 'Vui lòng nhập tên chủ tài khoản.',
            'account_name.max' => 'Tên chủ tài khoản tối đa 100 ký tự.'
        ]);
    }
}
