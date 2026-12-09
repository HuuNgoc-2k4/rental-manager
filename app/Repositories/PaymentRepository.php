<?php

namespace App\Repositories;

use App\Models\Payment;
use App\Repositories\Interfaces\PaymentRepositoryInterface;

class PaymentRepository extends BaseRepository implements PaymentRepositoryInterface
{
    /**
     * @param Payment $model
     */
    public function __construct(Payment $model)
    {
        parent::__construct($model);
    }

    /**
     * @param int $id
     * @return Payment
     */
    public function findForUpdate(int $id): Payment
    {
        return $this->newQuery()->lockForUpdate()->findOrFail($id);
    }
}
