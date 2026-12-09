<?php

namespace App\Validators\Manage;

use App\Enums\Invoice\InvoiceItemType;
use App\Enums\Invoice\InvoiceStatus;
use App\Models\MeterReading;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class InvoiceValidator
{
    const MAX_ITEMS = 60;

    const MAX_AMOUNT = 10000000000;

    /**
     * Kỳ lập phiếu thu (+ khu tùy chọn khi lập hàng loạt).
     *
     * @param array $input
     * @return \Illuminate\Validation\Validator
     */
    public function generateValidator(array $input)
    {
        return Validator::make($input, [
            'period' => ['required', 'string', fn ($attribute, $value, $fail) => MeterReading::isValidPeriod($value) ?: $fail('Kỳ phiếu thu không hợp lệ.')],
            'property_id' => ['nullable', 'integer', 'exists:properties,id']
        ], [
            'period.required' => 'Vui lòng chọn kỳ phiếu thu.',
            'property_id.exists' => 'Khu trọ không tồn tại.'
        ]);
    }

    /**
     * Bộ lọc danh sách phiếu thu.
     *
     * @param array $input
     * @return \Illuminate\Validation\Validator
     */
    public function filterValidator(array $input)
    {
        return Validator::make($input, [
            'period' => ['required', 'string', fn ($attribute, $value, $fail) => MeterReading::isValidPeriod($value) ?: $fail('Kỳ không hợp lệ.')],
            'property_id' => ['nullable', 'integer'],
            'status' => ['nullable', Rule::in(InvoiceStatus::values())]
        ]);
    }

    /**
     * Sửa bản nháp: hạn thu, ghi chú, danh sách dòng.
     *
     * @param array $input
     * @return \Illuminate\Validation\Validator
     */
    public function updateValidator(array $input)
    {
        return Validator::make($input, [
            'due_date' => ['required', 'date_format:Y-m-d'],
            'note' => ['nullable', 'string', 'max:1000'],
            'items' => ['required', 'array', 'min:1', 'max:'.self::MAX_ITEMS],
            'items.*.type' => ['required', Rule::in(InvoiceItemType::values())],
            'items.*.description' => ['required', 'string', 'max:255'],
            'items.*.detail' => ['nullable', 'string', 'max:255'],
            'items.*.quantity' => ['required', 'numeric', 'min:0', 'max:1000000'],
            'items.*.unit' => ['nullable', 'string', 'max:30'],
            'items.*.unit_price' => ['required', 'integer', 'between:-'.self::MAX_AMOUNT.','.self::MAX_AMOUNT]
        ], [
            'due_date.required' => 'Vui lòng chọn hạn thu.',
            'due_date.date_format' => 'Hạn thu không hợp lệ.',
            'note.max' => 'Ghi chú tối đa 1000 ký tự.',
            'items.required' => 'Phiếu thu cần ít nhất một dòng.',
            'items.min' => 'Phiếu thu cần ít nhất một dòng.',
            'items.max' => 'Tối đa '.self::MAX_ITEMS.' dòng.',
            'items.*.description.required' => 'Vui lòng nhập nội dung từng dòng.',
            'items.*.description.max' => 'Nội dung dòng tối đa 255 ký tự.',
            'items.*.quantity.required' => 'Vui lòng nhập số lượng.',
            'items.*.quantity.numeric' => 'Số lượng phải là số.',
            'items.*.quantity.min' => 'Số lượng không được âm.',
            'items.*.unit_price.required' => 'Vui lòng nhập đơn giá.',
            'items.*.unit_price.integer' => 'Đơn giá phải là số nguyên (đồng).',
            'items.*.unit_price.between' => 'Đơn giá quá lớn.'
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
