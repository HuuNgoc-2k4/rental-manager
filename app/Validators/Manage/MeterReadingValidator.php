<?php

namespace App\Validators\Manage;

use App\Models\MeterReading;
use Illuminate\Support\Facades\Validator;

class MeterReadingValidator
{
    const MAX_READING = 9999999999;

    const MAX_IMAGE_KB = 8192;

    /**
     * Kỳ xem bảng chốt số.
     *
     * @param array $input
     * @return \Illuminate\Validation\Validator
     */
    public function periodValidator(array $input)
    {
        return Validator::make($input, [
            'period' => ['required', 'string', fn ($attribute, $value, $fail) => MeterReading::isValidPeriod($value) ?: $fail('Kỳ chốt số không hợp lệ.')]
        ], ['period.required' => 'Vui lòng chọn kỳ chốt số.']);
    }

    /**
     * Đọc chỉ số từ ảnh: chỉ nhận định dạng service nhận dạng giải mã được (HEIC thì chụp lại dạng JPEG).
     *
     * @param array $input
     * @return \Illuminate\Validation\Validator
     */
    public function recognizeValidator(array $input)
    {
        return Validator::make($input, [
            'period' => ['required', 'string', fn ($attribute, $value, $fail) => MeterReading::isValidPeriod($value) ?: $fail('Kỳ chốt số không hợp lệ.')],
            'image' => ['required', 'file', 'mimes:jpg,jpeg,png,webp', 'max:'.self::MAX_IMAGE_KB]
        ], [
            'period.required' => 'Vui lòng chọn kỳ chốt số.',
            'image.required' => 'Vui lòng chụp ảnh đồng hồ.',
            'image.mimes' => 'Ảnh để đọc chỉ số phải là JPG, PNG hoặc WEBP.',
            'image.max' => 'Ảnh đồng hồ tối đa '.(self::MAX_IMAGE_KB / 1024).'MB.',
            'image.uploaded' => 'Không tải được ảnh đồng hồ (quá dung lượng cho phép của máy chủ).'
        ]);
    }

    /**
     * Chốt số một phòng: readings[meter_id] = {value, image}.
     *
     * @param array $input
     * @return \Illuminate\Validation\Validator
     */
    public function storeValidator(array $input)
    {
        return Validator::make($input, [
            'period' => ['required', 'string', fn ($attribute, $value, $fail) => MeterReading::isValidPeriod($value) ?: $fail('Kỳ chốt số không hợp lệ.')],
            'readings' => ['required', 'array'],
            'readings.*.value' => ['nullable', 'numeric', 'min:0', 'max:'.self::MAX_READING],
            'readings.*.suggested' => ['nullable', 'numeric', 'min:0', 'max:'.self::MAX_READING],
            'readings.*.image' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp,heic', 'max:'.self::MAX_IMAGE_KB]
        ], [
            'period.required' => 'Vui lòng chọn kỳ chốt số.',
            'readings.required' => 'Vui lòng nhập ít nhất một chỉ số.',
            'readings.*.value.numeric' => 'Chỉ số phải là số.',
            'readings.*.value.min' => 'Chỉ số không được âm.',
            'readings.*.value.max' => 'Chỉ số quá lớn.',
            'readings.*.image.mimes' => 'Ảnh đồng hồ phải là JPG, PNG, WEBP hoặc HEIC.',
            'readings.*.image.max' => 'Ảnh đồng hồ tối đa '.(self::MAX_IMAGE_KB / 1024).'MB.',
            'readings.*.image.uploaded' => 'Không tải được ảnh đồng hồ (quá dung lượng cho phép của máy chủ).'
        ]);
    }
}
