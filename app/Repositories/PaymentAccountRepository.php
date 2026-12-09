<?php

namespace App\Repositories;

use App\Models\PaymentAccount;
use App\Repositories\Interfaces\PaymentAccountRepositoryInterface;
use Illuminate\Database\Eloquent\Collection;

class PaymentAccountRepository extends BaseRepository implements PaymentAccountRepositoryInterface
{
    /**
     * @param PaymentAccount $model
     */
    public function __construct(PaymentAccount $model)
    {
        parent::__construct($model);
    }

    /**
     * @param int|null $propertyId
     * @return PaymentAccount|null
     */
    public function findByProperty(?int $propertyId): ?PaymentAccount
    {
        return $this->newQuery()
            ->where('property_id', $propertyId)
            ->first();
    }

    /**
     * @return Collection
     */
    public function getAllKeyedByProperty(): Collection
    {
        return $this->newQuery()->get()->keyBy(fn (PaymentAccount $account) => (string) $account->property_id);
    }
}
