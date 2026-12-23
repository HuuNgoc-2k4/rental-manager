<?php

namespace App\Http\Controllers\Manage;

use App\Http\Controllers\Controller;
use App\Models\Contract;
use App\Services\Manage\InvoiceService;
use App\Services\Manage\SettlementService;
use App\Validators\Manage\SettlementValidator;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class SettlementController extends Controller
{
    /**
     * @param SettlementService $settlementService
     * @param SettlementValidator $settlementValidator
     * @param InvoiceService $invoiceService
     */
    public function __construct(
        protected SettlementService $settlementService,
        protected SettlementValidator $settlementValidator,
        protected InvoiceService $invoiceService
    ) {}

    /**
     * Trang trả phòng và tất toán: chọn ngày trả → phiếu thu kỳ cuối → trừ cọc và kết thúc hợp đồng.
     *
     * @param Request $request
     * @param Contract $contract
     * @return View
     */
    public function show(Request $request, Contract $contract)
    {
        $data = $request->only(['ended_at']);
        $isValidDate = $this->settlementValidator->finalInvoiceValidator($data)->passes();

        return view('manage.settlements.show', [
            'contract' => $contract,
            'overview' => $this->settlementService->getOverview($contract, $isValidDate ? $data['ended_at'] : now()->toDateString())
        ]);
    }

    /**
     * Lập hoặc tính lại phiếu thu kỳ cuối đến ngày trả phòng (hợp đồng chưa kết thúc).
     *
     * @param Request $request
     * @param Contract $contract
     * @return RedirectResponse
     */
    public function storeFinalInvoice(Request $request, Contract $contract)
    {
        $data = $request->only(['ended_at']);

        // 1. Validate dữ liệu
        $validator = $this->settlementValidator->finalInvoiceValidator($data);
        if ($validator->fails()) {
            return back()->withErrors($validator);
        }

        // 2. Gọi Service xử lý
        $result = $this->invoiceService->prepareFinal($contract, $data['ended_at'], $request->user());

        // 3. Phản hồi
        return redirect()
            ->route('manage.contracts.settlement.show', ['contract' => $contract, 'ended_at' => $data['ended_at']])
            ->with($result['status'] ? 'success' : 'error', $result['message']);
    }

    /**
     * @param Request $request
     * @param Contract $contract
     * @return RedirectResponse
     */
    public function store(Request $request, Contract $contract)
    {
        $data = $request->only(['ended_at', 'damage_amount', 'damage_note', 'lock_accounts']);

        // 1. Validate dữ liệu
        $validator = $this->settlementValidator->storeValidator($data);
        if ($validator->fails()) {
            return back()->withErrors($validator)->withInput();
        }

        // 2. Gọi Service xử lý
        $result = $this->settlementService->settle($contract, $data, $request->user());

        // 3. Phản hồi
        return back()->with($result['status'] ? 'success' : 'error', $result['message']);
    }
}
