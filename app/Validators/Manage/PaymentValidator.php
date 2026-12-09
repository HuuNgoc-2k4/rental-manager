<?php

namespace App\Validators\Manage;

use App\Enums\Payment\PaymentMethod;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class PaymentValidator
{
    const MAX_AMOUNT = 100000000000;

    /**
     * @param array $input
     * @return \Illuminate\Validation\Validator
     */
    public function storeValidator(array $input)
    {
        return Validator::make($input, [
            'amount' => ['required', 'integer', 'min:1', 'max:'.self::MAX_AMOUNT],
            'method' => ['required', Rule::in(PaymentMethod::selectableValues())],
            'paid_at' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'note' => ['nullable', 'string', 'max:500']
        ], [
            'amount.required' => 'Vui lòng nhập số tiền thu.',
            'amount.integer' => 'Số tiền phải là số nguyên (đồng).',
            'amount.min' => 'Số tiền thu phải lớn hơn 0.',
            'amount.max' => 'Số tiền quá lớn.',
            'method.required' => 'Vui lòng chọn hình thức thu.',
            'method.in' => 'Hình thức thu không hợp lệ.',
            'paid_at.required' => 'Vui lòng chọn ngày thu.',
            'paid_at.date_format' => 'Ngày thu không hợp lệ.',
            'paid_at.before_or_equal' => 'Ngày thu không được ở tương lai.',
            'note.max' => 'Ghi chú tối đa 500 ký tự.'
        ]);
    }

    /**
     * @param array $input
     * @return \Illuminate\Validation\Validator
     */
    public function voidValidator(array $input)
    {
        return Validator::make($input, [
            'void_reason' => ['required', 'string', 'max:500']
        ], [
            'void_reason.required' => 'Vui lòng nhập lý do hủy phiếu thu.',
            'void_reason.max' => 'Lý do tối đa 500 ký tự.'
        ]);
    }
}
