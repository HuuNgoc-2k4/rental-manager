<?php

namespace App\Validators\Manage;

use App\Models\MeterReading;
use Illuminate\Support\Facades\Validator;

class ReportValidator
{
    const MIN_YEAR = 2020;

    const MAX_YEAR = 2100;

    /**
     * Bộ lọc báo cáo: năm, tháng (bỏ trống = cả năm), kỳ (tiêu thụ), khu.
     *
     * @param array $input
     * @return \Illuminate\Validation\Validator
     */
    public function filterValidator(array $input)
    {
        return Validator::make($input, [
            'year' => ['required', 'integer', 'between:'.self::MIN_YEAR.','.self::MAX_YEAR],
            'month' => ['nullable', 'integer', 'between:1,12'],
            'period' => ['required', 'string', fn ($attribute, $value, $fail) => MeterReading::isValidPeriod($value) ?: $fail('Kỳ không hợp lệ.')],
            'property_id' => ['nullable', 'integer']
        ]);
    }
}
