<?php

namespace App\Repositories;

use App\Models\DepositSettlement;
use App\Repositories\Interfaces\DepositSettlementRepositoryInterface;

class DepositSettlementRepository extends BaseRepository implements DepositSettlementRepositoryInterface
{
    /**
     * @param DepositSettlement $model
     */
    public function __construct(DepositSettlement $model)
    {
        parent::__construct($model);
    }

    /**
     * @param int $contractId
     * @return DepositSettlement|null
     */
    public function findByContract(int $contractId): ?DepositSettlement
    {
        return $this->newQuery()->where('contract_id', $contractId)->first();
    }
}
