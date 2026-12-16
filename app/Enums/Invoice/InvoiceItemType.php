<?php

namespace App\Enums\Invoice;

/**
 * Loại dòng trên phiếu thu. Rent / Electric / Water / Service do hệ thống tính, Extra là dòng admin thêm tay (phát sinh, giảm trừ).
 */
enum InvoiceItemType: string
{
    case Rent = 'rent';
    case Electric = 'electric';
    case Water = 'water';
    case Service = 'service';
    case Extra = 'extra';

    /**
     * @return string
     */
    public function label(): string
    {
        return match ($this) {
            self::Rent => 'Tiền phòng',
            self::Electric => 'Điện',
            self::Water => 'Nước',
            self::Service => 'Phí dịch vụ',
            self::Extra => 'Phát sinh / giảm trừ'
        };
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
