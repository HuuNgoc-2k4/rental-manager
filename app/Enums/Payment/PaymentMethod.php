<?php

namespace App\Enums\Payment;

/**
 * Hình thức thu tiền. Deposit do hệ thống sinh khi tất toán (trừ cọc vào phiếu thu), không chọn tay.
 */
enum PaymentMethod: string
{
    case Cash = 'cash';
    case Transfer = 'transfer';
    case Deposit = 'deposit';

    /**
     * @return string
     */
    public function label(): string
    {
        return match ($this) {
            self::Cash => 'Tiền mặt',
            self::Transfer => 'Chuyển khoản',
            self::Deposit => 'Trừ tiền cọc'
        };
    }

    /**
     * @param string|null $value
     * @return bool
     */
    public static function isDeposit(?string $value = null): bool
    {
        return $value === self::Deposit->value;
    }

    /**
     * Hình thức admin được chọn khi lập biên lai.
     *
     * @return array<int, string>
     */
    public static function selectableValues(): array
    {
        return [self::Cash->value, self::Transfer->value];
    }
}
