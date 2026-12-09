<?php

namespace App\Models;

use App\Enums\Contract\ContractStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Fillable(['property_id', 'name', 'room_type', 'area', 'furniture', 'base_rent', 'status', 'note'])]
class Room extends Model
{
    /** Gợi ý loại phòng và món nội thất phổ biến khi nhập (vẫn nhập tự do được). */
    const ROOM_TYPE_SUGGESTIONS = ['Phòng đơn', 'Có gác lửng', 'Studio', 'Căn hộ mini'];

    const FURNITURE_SUGGESTIONS = ['Điều hòa', 'Bình nóng lạnh', 'Giường', 'Nệm', 'Tủ quần áo', 'Bàn học', 'Quạt', 'Tủ lạnh', 'Máy giặt', 'Bếp', 'Kệ bếp', 'Rèm cửa', 'Khóa cửa'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['furniture' => 'array'];
    }

    /**
     * @return BelongsTo
     */
    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }

    /**
     * @return HasMany
     */
    public function meters(): HasMany
    {
        return $this->hasMany(RoomMeter::class);
    }

    /**
     * @return HasMany
     */
    public function contracts(): HasMany
    {
        return $this->hasMany(Contract::class);
    }

    /**
     * Hợp đồng đang hiệu lực (tối đa 1 theo bất biến của service).
     *
     * @return HasOne
     */
    public function activeContract(): HasOne
    {
        return $this->hasOne(Contract::class)->where('status', ContractStatus::Active->value);
    }

    /**
     * Hợp đồng đã kết thúc gần nhất (để tất toán cọc / thu nợ sau khi trả phòng).
     *
     * @return HasOne
     */
    public function lastEndedContract(): HasOne
    {
        return $this->hasOne(Contract::class)->ofMany(['id' => 'max'], fn ($query) => $query->where('status', ContractStatus::Ended->value));
    }

    /**
     * Đồng hồ đang dùng (chưa thay).
     *
     * @return HasMany
     */
    public function currentMeters(): HasMany
    {
        return $this->hasMany(RoomMeter::class)->whereNull('replaced_at');
    }
}
