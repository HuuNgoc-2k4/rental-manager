<?php

namespace App\Repositories\Interfaces;

use App\Models\DepositSettlement;

interface DepositSettlementRepositoryInterface extends BaseRepositoryInterface
{
    /**
     * @param int $contractId
     * @return DepositSettlement|null
     */
    public function findByContract(int $contractId): ?DepositSettlement;
}
