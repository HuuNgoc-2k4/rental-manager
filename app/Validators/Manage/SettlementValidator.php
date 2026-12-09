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
            'damage_amount' => ['nullable', 'integer', 'min:0', 'max:'.PaymentValidator::MAX_AMOUNT],
            'damage_note' => ['nullable', 'string', 'max:500'],
            'lock_accounts' => ['nullable', 'boolean']
        ], [
            'damage_amount.integer' => 'Tiền hư hỏng phải là số nguyên (đồng).',
            'damage_amount.min' => 'Tiền hư hỏng không được âm.',
            'damage_note.max' => 'Ghi chú hư hỏng tối đa 500 ký tự.'
        ]);
    }
}
