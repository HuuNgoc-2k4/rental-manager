<?php

namespace App\Repositories;

use App\Models\PaymentAccount;
use App\Repositories\Interfaces\PaymentAccountRepositoryInterface;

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
     * @return PaymentAccount|null
     */
    public function findShared(): ?PaymentAccount
    {
        return $this->newQuery()
            ->whereNull('property_id')
            ->first();
    }
}
