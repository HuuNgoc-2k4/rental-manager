<?php

namespace App\Http\Controllers\Manage;

use App\Http\Controllers\Controller;
use App\Services\Manage\DebtService;
use App\Services\Manage\PropertyService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class DebtController extends Controller
{
    /**
     * @param DebtService $debtService
     * @param PropertyService $propertyService
     */
    public function __construct(
        protected DebtService $debtService,
        protected PropertyService $propertyService
    ) {}

    /**
     * Bảng công nợ theo hợp đồng và theo độ tuổi nợ.
     *
     * @param Request $request
     * @return View
     */
    public function index(Request $request)
    {
        $propertyId = $request->integer('property_id') ?: null;
        $properties = $this->propertyService->getList();
        if ($propertyId && !$properties->contains('id', $propertyId)) {
            $propertyId = null;
        }

        return view('manage.debts.index', [
            'overview' => $this->debtService->getOverview($propertyId),
            'properties' => $properties,
            'propertyId' => $propertyId
        ]);
    }
}
