<?php

namespace App\Http\Controllers\Manage;

use App\Http\Controllers\Controller;
use App\Models\Contract;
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
     */
    public function __construct(
        protected SettlementService $settlementService,
        protected SettlementValidator $settlementValidator
    ) {}

    /**
     * Trang tất toán hợp đồng đã kết thúc: chốt số cuối → phiếu thu cuối → thu nợ / trừ cọc.
     *
     * @param Contract $contract
     * @return View|RedirectResponse
     */
    public function show(Contract $contract)
    {
        if ($contract->status !== 'ended') {
            return redirect()->route('manage.rooms.show', $contract->room_id)->with('error', 'Hợp đồng còn hiệu lực. Hãy trả phòng trước khi tất toán.');
        }

        return view('manage.settlements.show', [
            'contract' => $contract,
            'overview' => $this->settlementService->getOverview($contract)
        ]);
    }

    /**
     * @param Request $request
     * @param Contract $contract
     * @return RedirectResponse
     */
    public function store(Request $request, Contract $contract)
    {
        $data = $request->only(['damage_amount', 'damage_note', 'lock_accounts']);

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
