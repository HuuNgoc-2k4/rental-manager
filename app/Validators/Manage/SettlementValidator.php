<?php

namespace App\Validators\Manage;

use Illuminate\Support\Facades\Validator;

class SettlementValidator
{
    /**
     * @param array $input
     * @return \Illuminate\Validation\Validator
     */
    public function storeValidator(array $input)
    {
        return Validator::make($input, [
            'ended_at' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            'damage_amount' => ['nullable', 'integer', 'min:0', 'max:'.PaymentValidator::MAX_AMOUNT],
            'damage_note' => ['nullable', 'string', 'max:500'],
            'lock_accounts' => ['nullable', 'boolean']
        ], [
            'ended_at.date_format' => 'Ngày trả phòng không hợp lệ.',
            'ended_at.before_or_equal' => 'Ngày trả phòng không được ở tương lai.',
            'damage_amount.integer' => 'Tiền hư hỏng phải là số nguyên (đồng).',
            'damage_amount.min' => 'Tiền hư hỏng không được âm.',
            'damage_note.max' => 'Ghi chú hư hỏng tối đa 500 ký tự.'
        ]);
    }

    /**
     * Ngày trả phòng khi lập phiếu thu kỳ cuối.
     *
     * @param array $input
     * @return \Illuminate\Validation\Validator
     */
    public function finalInvoiceValidator(array $input)
    {
        return Validator::make($input, [
            'ended_at' => ['required', 'date_format:Y-m-d', 'before_or_equal:today']
        ], [
            'ended_at.required' => 'Vui lòng chọn ngày trả phòng.',
            'ended_at.date_format' => 'Ngày trả phòng không hợp lệ.',
            'ended_at.before_or_equal' => 'Ngày trả phòng không được ở tương lai.'
        ]);
    }
}
