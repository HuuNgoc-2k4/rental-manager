<?php

namespace App\Validators\Manage;

use App\Models\MeterReading;
use App\Services\Manage\MeterRecognitionService;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class MeterReadingValidator
{
    const MAX_READING = 9999999999;

    const MAX_IMAGE_KB = 8192;

    /** Số box chữ số tối đa nhận từ trình duyệt, dư so với đồng hồ dài nhất để không chặn nhầm. */
    const MAX_DETECTED_DIGITS = 20;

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
     * Kết quả thô do model chạy trên trình duyệt gửi lên, cùng định dạng với service Python (`/read-meter`).
     *
     * @param array $input
     * @return \Illuminate\Validation\Validator
     */
    public function interpretValidator(array $input)
    {
        return Validator::make($input, [
            'period' => ['required', 'string', fn ($attribute, $value, $fail) => MeterReading::isValidPeriod($value) ?: $fail('Kỳ chốt số không hợp lệ.')],
            'reject_reason' => ['nullable', 'string', Rule::in(array_keys(MeterRecognitionService::REJECT_MESSAGES))],
            'counter' => ['nullable', 'array'],
            'counter.box' => ['nullable', 'array', 'size:4'],
            'counter.box.*' => ['numeric'],
            'digits' => ['present', 'array', 'max:'.self::MAX_DETECTED_DIGITS],
            'digits.*.digit' => ['required', 'integer', 'between:0,9'],
            'digits.*.confidence' => ['required', 'numeric', 'between:0,1'],
            'digits.*.box' => ['required', 'array', 'size:4'],
            'digits.*.box.*' => ['numeric']
        ], [
            'period.required' => 'Vui lòng chọn kỳ chốt số.',
            'digits.present' => 'Thiếu kết quả nhận diện.',
            'digits.max' => 'Kết quả nhận diện không hợp lệ.'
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
