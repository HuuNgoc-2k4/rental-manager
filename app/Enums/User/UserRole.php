<?php

namespace App\Enums\User;

/**
 * Ba vai trò của hệ thống. Mỗi user giữ đúng 1 vai trò (cột users.role).
 */
enum UserRole: string
{
    case Admin = 'admin';
    case Owner = 'owner';
    case Member = 'member';

    /**
     * @return string
     */
    public function label(): string
    {
        return match ($this) {
            self::Admin => 'Quản trị viên',
            self::Owner => 'Chủ hộ',
            self::Member => 'Thành viên'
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
            self::Admin => 'bg-slate-900 text-white ring-slate-900/10',
            self::Owner => 'bg-slate-100 text-slate-700 ring-slate-500/15',
            self::Member => 'bg-slate-50 text-slate-600 ring-slate-500/15'
        };
    }

    /**
     * @param string|null $role
     * @return bool
     */
    public static function isAdmin(?string $role = null): bool
    {
        return $role === self::Admin->value;
    }

    /**
     * @param string|null $role
     * @return bool
     */
    public static function isOwner(?string $role = null): bool
    {
        return $role === self::Owner->value;
    }

    /**
     * @param string|null $role
     * @return bool
     */
    public static function isMember(?string $role = null): bool
    {
        return $role === self::Member->value;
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
