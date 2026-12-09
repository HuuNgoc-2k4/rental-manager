<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Fillable(['room_id', 'type', 'integer_digits', 'decimal_digits', 'initial_reading', 'installed_at', 'replaced_at'])]
class RoomMeter extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['installed_at' => 'date', 'replaced_at' => 'date'];
    }

    /**
     * @return BelongsTo
     */
    public function room(): BelongsTo
    {
        return $this->belongsTo(Room::class);
    }

    /**
     * @return HasMany
     */
    public function readings(): HasMany
    {
        return $this->hasMany(MeterReading::class);
    }

    /**
     * Chỉ số của kỳ mới nhất.
     *
     * @return HasOne
     */
    public function latestReading(): HasOne
    {
        return $this->hasOne(MeterReading::class)->latestOfMany('period');
    }
}
