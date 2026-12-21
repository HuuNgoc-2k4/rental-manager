<?php

namespace App\Enums\Meter;

/**
 * Loại đồng hồ trong phòng.
 */
enum MeterType: string
{
    case Electric = 'electric';
    case Water = 'water';

    /**
     * @return string
     */
    public function label(): string
    {
        return match ($this) {
            self::Electric => 'Điện',
            self::Water => 'Nước'
        };
    }

    /**
     * Class badge Tailwind cho UI.
     *
     * @return string
     */
    public function color(): string
    {
        return match ($this) {
            self::Electric => 'bg-slate-100 text-slate-700 ring-slate-500/15',
            self::Water => 'bg-slate-100 text-slate-700 ring-slate-500/15'
        };
    }

    /**
     * @param string|null $value
     * @return bool
     */
    public static function isElectric(?string $value = null): bool
    {
        return $value === self::Electric->value;
    }

    /**
     * @param string|null $value
     * @return bool
     */
    public static function isWater(?string $value = null): bool
    {
        return $value === self::Water->value;
    }

    /**
     * Danh sách value dùng cho rule validate / dropdown.
     *
     * @return array
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
