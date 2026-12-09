<?php

namespace App\Enums\Invoice;

/**
 * Trạng thái hóa đơn kỳ: nháp (còn sửa) → đã phát hành → đã thu đủ; hủy khi lập sai. "Thu một phần" suy từ paid_amount.
 */
enum InvoiceStatus: string
{
    case Draft = 'draft';
    case Issued = 'issued';
    case Paid = 'paid';
    case Void = 'void';

    /**
     * @return string
     */
    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Bản nháp',
            self::Issued => 'Chưa thu đủ',
            self::Paid => 'Đã thu đủ',
            self::Void => 'Đã hủy'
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
            self::Draft => 'bg-slate-50 text-slate-700 ring-slate-600/20',
            self::Issued => 'bg-amber-50 text-amber-700 ring-amber-600/20',
            self::Paid => 'bg-green-50 text-green-700 ring-green-600/20',
            self::Void => 'bg-rose-50 text-rose-700 ring-rose-600/20'
        };
    }

    /**
     * @param string|null $value
     * @return bool
     */
    public static function isDraft(?string $value = null): bool
    {
        return $value === self::Draft->value;
    }

    /**
     * @param string|null $value
     * @return bool
     */
    public static function isIssued(?string $value = null): bool
    {
        return $value === self::Issued->value;
    }

    /**
     * @param string|null $value
     * @return bool
     */
    public static function isPaid(?string $value = null): bool
    {
        return $value === self::Paid->value;
    }

    /**
     * @param string|null $value
     * @return bool
     */
    public static function isVoid(?string $value = null): bool
    {
        return $value === self::Void->value;
    }

    /**
     * Hóa đơn đã phát hành và còn hiệu lực (khóa chỉ số, tính công nợ).
     *
     * @return array<int, string>
     */
    public static function billedValues(): array
    {
        return [self::Issued->value, self::Paid->value];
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
