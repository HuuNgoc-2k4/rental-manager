<?php

namespace App\Repositories;

use App\Models\Reminder;
use App\Repositories\Interfaces\ReminderRepositoryInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

class ReminderRepository extends BaseRepository implements ReminderRepositoryInterface
{
    /**
     * @param Reminder $model
     */
    public function __construct(Reminder $model)
    {
        parent::__construct($model);
    }

    /**
     * @param string $dedupeKey
     * @param int $tenantId
     * @return bool
     */
    public function wasSent(string $dedupeKey, int $tenantId): bool
    {
        return $this->newQuery()
            ->where('dedupe_key', $dedupeKey)
            ->where('tenant_id', $tenantId)
            ->where('status', Reminder::STATUS_SENT)
            ->exists();
    }

    /**
     * @param array{type?: string|null, status?: string|null} $filters
     * @param int $perPage
     * @return LengthAwarePaginator
     */
    public function paginateLog(array $filters, int $perPage = 20): LengthAwarePaginator
    {
        return $this->newQuery()
            ->with(['contract.room', 'tenant'])
            ->when($filters['type'] ?? null, fn ($q, $type) => $q->where('type', $type))
            ->when($filters['status'] ?? null, fn ($q, $status) => $q->where('status', $status))
            ->orderByDesc('id')
            ->paginate($perPage)
            ->withQueryString();
    }
}
