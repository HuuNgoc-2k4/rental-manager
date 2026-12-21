<?php

namespace App\Enums\Reminder;

/**
 * Loại nhắc tự động gửi cho chủ hộ.
 */
enum ReminderType: string
{
    case DueSoon = 'due_soon';
    case Overdue = 'overdue';
    case ContractExpiring = 'contract_expiring';

    /**
     * @return string
     */
    public function label(): string
    {
        return match ($this) {
            self::DueSoon => 'Sắp đến hạn',
            self::Overdue => 'Quá hạn',
            self::ContractExpiring => 'Hợp đồng sắp hết hạn'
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
            self::DueSoon => 'bg-amber-50 text-amber-800 ring-amber-600/20',
            self::Overdue => 'bg-rose-50 text-rose-700 ring-rose-600/20',
            self::ContractExpiring => 'bg-amber-50 text-amber-800 ring-amber-600/20'
        };
    }
}
