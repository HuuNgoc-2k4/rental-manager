<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

#[Fillable(['room_meter_id', 'period', 'previous_reading', 'reading', 'suggested_reading', 'consumption', 'image_path', 'created_by'])]
class MeterReading extends Model
{
    /** Định dạng kỳ chốt YYYY-MM. */
    const PERIOD_FORMAT = 'Y-m';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['previous_reading' => 'float', 'reading' => 'float', 'suggested_reading' => 'float', 'consumption' => 'float'];
    }

    /**
     * @return BelongsTo
     */
    public function meter(): BelongsTo
    {
        return $this->belongsTo(RoomMeter::class, 'room_meter_id');
    }

    /**
     * Ngày đầu tháng của kỳ.
     *
     * @param string $period YYYY-MM
     * @return Carbon
     */
    public static function periodStart(string $period): Carbon
    {
        return Carbon::createFromFormat('!'.self::PERIOD_FORMAT, $period)->startOfMonth();
    }

    /**
     * Ngày cuối tháng của kỳ.
     *
     * @param string $period YYYY-MM
     * @return Carbon
     */
    public static function periodEnd(string $period): Carbon
    {
        return self::periodStart($period)->endOfMonth()->startOfDay();
    }

    /**
     * @param string $period
     * @return bool
     */
    public static function isValidPeriod(string $period): bool
    {
        return (bool) preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $period);
    }
}
