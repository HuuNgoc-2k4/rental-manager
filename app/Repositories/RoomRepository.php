<?php

namespace App\Repositories;

use App\Enums\Contract\ContractStatus;
use App\Enums\Property\RoomStatus;
use App\Models\MeterReading;
use App\Models\Room;
use App\Repositories\Interfaces\RoomRepositoryInterface;
use Illuminate\Database\Eloquent\Collection;

class RoomRepository extends BaseRepository implements RoomRepositoryInterface
{
    /**
     * @param Room $model
     */
    public function __construct(Room $model)
    {
        parent::__construct($model);
    }

    /**
     * @return Collection
     */
    public function getOverview(): Collection
    {
        return $this->newQuery()
            ->with(['activeContract.residents.tenant', 'activeContract.document'])
            // Độ dài trước để 201 đứng trước 1001.
            ->orderByRaw('LENGTH(name)')
            ->orderBy('name')
            ->get();
    }

    /**
     * Phòng có hợp đồng chạm vào kỳ (đang thuê hoặc vừa trả phòng trong kỳ) kèm đồng hồ dùng trong kỳ.
     *
     * @param string $period YYYY-MM
     * @return Collection
     */
    public function getForReadingSheet(string $period): Collection
    {
        $start = MeterReading::periodStart($period)->toDateString();
        $end = MeterReading::periodEnd($period)->toDateString();
        $overlapsPeriod = fn ($query) => $query->where('start_date', '<=', $end)
            ->where(fn ($q) => $q->whereNull('ended_at')->orWhere('ended_at', '>=', $start));

        return $this->newQuery()
            ->whereHas('contracts', $overlapsPeriod)
            ->with([
                'property',
                // Đồng hồ cũ thay giữa kỳ vẫn cần chốt số cuối nên lấy cả đồng hồ đã thay trong kỳ.
                'meters' => fn ($q) => $q->where('installed_at', '<=', $end)
                    ->where(fn ($w) => $w->whereNull('replaced_at')->orWhere('replaced_at', '>=', $start))
                    ->orderBy('type')->orderBy('installed_at'),
                'contracts' => $overlapsPeriod,
                'contracts.document',
                'contracts.contractTenants' => fn ($q) => $q->where('is_primary', true),
                'contracts.contractTenants.tenant'
            ])
            ->orderBy('property_id')
            ->orderByRaw('LENGTH(name)')
            ->orderBy('name')
            ->get();
    }

    /**
     * @param Room $room
     * @return Room
     */
    public function loadDetail(Room $room): Room
    {
        return $room->load(['property', 'currentMeters.latestReading', 'activeContract.liveLinks.tenant', 'activeContract.document', 'lastEndedContract.settlement']);
    }

    /**
     * Phòng trống (không tính phòng đang xem) để chọn khi đổi phòng.
     *
     * @param Room $except
     * @return Collection
     */
    public function getVacantExcept(Room $except): Collection
    {
        return $this->newQuery()
            ->where('status', RoomStatus::Vacant->value)
            ->where('id', '!=', $except->id)
            ->whereDoesntHave('contracts', fn ($q) => $q->where('status', ContractStatus::Active->value))
            ->with('property')
            ->orderBy('property_id')
            ->orderBy('name')
            ->get();
    }

    /**
     * @param Room $room
     * @return bool
     */
    public function hasContracts(Room $room): bool
    {
        return $room->contracts()->exists();
    }

    /**
     * Toàn bộ phòng kèm khu, hợp đồng đang hiệu lực, văn bản và danh sách cư dân đang ở.
     *
     * @param int|null $propertyId
     * @return Collection
     */
    public function getForPortfolio(?int $propertyId = null): Collection
    {
        return $this->newQuery()
            ->when($propertyId, fn ($q) => $q->where('property_id', $propertyId))
            ->with([
                'property',
                'activeContract.document',
                'activeContract.residents:id,contract_id'
            ])
            ->orderBy('property_id')
            ->orderByRaw('LENGTH(name)')
            ->orderBy('name')
            ->get();
    }

    /**
     * Tìm nhanh phòng theo tên phòng, khu hoặc tên chủ hộ đang thuê.
     *
     * @param string $keyword
     * @param int $limit
     * @return Collection
     */
    public function searchQuick(string $keyword, int $limit = 5): Collection
    {
        $like = '%'.addcslashes($keyword, '%_\\').'%';

        return $this->newQuery()
            ->with(['property', 'activeContract.residents.tenant'])
            ->where(function ($q) use ($like) {
                $q->where('name', 'like', $like)
                    ->orWhereHas('property', fn ($p) => $p->where('name', 'like', $like))
                    ->orWhereHas('activeContract.residents.tenant', fn ($t) => $t->where('full_name', 'like', $like));
            })
            ->orderByRaw('LENGTH(name)')
            ->orderBy('name')
            ->limit($limit)
            ->get();
    }

    /**
     * @param Room $room
     * @return bool
     */
    public function hasActiveContract(Room $room): bool
    {
        return $room->activeContract()->exists();
    }
}
