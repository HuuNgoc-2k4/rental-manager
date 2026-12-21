<?php

namespace App\Repositories;

use App\Enums\Contract\ContractStatus;
use App\Enums\Tenant\TenantInfoStatus;
use App\Models\Tenant;
use App\Repositories\Interfaces\TenantRepositoryInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

class TenantRepository extends BaseRepository implements TenantRepositoryInterface
{
    /**
     * @param Tenant $model
     */
    public function __construct(Tenant $model)
    {
        parent::__construct($model);
    }

    /**
     * @param array $filters
     * @param int $perPage
     * @return LengthAwarePaginator
     */
    public function paginate(array $filters, int $perPage = 20): LengthAwarePaginator
    {
        $query = $this->newQuery()->with('liveLink.contract.room.property');

        if (!empty($filters['keyword'])) {
            $keyword = '%'.$filters['keyword'].'%';
            $query->where(function (Builder $q) use ($keyword) {
                $q->where('full_name', 'like', $keyword)
                    ->orWhere('phone', 'like', $keyword)
                    ->orWhere('id_number', 'like', $keyword);
            });
        }

        if (!empty($filters['info_status'])) {
            $query->where('info_status', $filters['info_status']);
        }

        return $query->orderByDesc('id')->paginate($perPage)->withQueryString();
    }

    /**
     * @param Tenant $tenant
     * @return bool
     */
    public function hasContractHistory(Tenant $tenant): bool
    {
        return $tenant->contractTenants()->exists();
    }

    /**
     * Tìm nhanh cư dân theo tên, SĐT hoặc CCCD.
     *
     * @param string $keyword
     * @param int $limit
     * @return Collection
     */
    public function searchQuick(string $keyword, int $limit = 5): Collection
    {
        $like = '%'.addcslashes($keyword, '%_\\').'%';

        return $this->newQuery()
            ->with('liveLink.contract.room.property')
            ->where(function (Builder $q) use ($like) {
                $q->where('full_name', 'like', $like)
                    ->orWhere('phone', 'like', $like)
                    ->orWhere('id_number', 'like', $like);
            })
            ->orderBy('full_name')
            ->limit($limit)
            ->get();
    }

    /**
     * @param int $userId
     * @return Tenant|null
     */
    public function findByUserId(int $userId): ?Tenant
    {
        return $this->newQuery()->where('user_id', $userId)->first();
    }

    /**
     * @return Collection
     */
    public function getWithoutLiveHousehold(): Collection
    {
        return $this->newQuery()
            ->whereDoesntHave('contractTenants', fn ($q) => $q
                ->whereNull('left_at')
                ->whereHas('contract', fn ($c) => $c->where('status', ContractStatus::Active->value)))
            ->orderBy('full_name')
            ->get(['id', 'full_name', 'phone']);
    }

    /**
     * @return Collection
     */
    public function getSubmitted(): Collection
    {
        return $this->newQuery()->where('info_status', TenantInfoStatus::Submitted->value)->orderBy('updated_at')->get();
    }
}
