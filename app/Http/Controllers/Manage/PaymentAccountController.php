<?php

namespace App\Http\Controllers\Manage;

use App\Http\Controllers\Controller;
use App\Models\PaymentAccount;
use App\Services\Manage\PaymentAccountService;
use App\Validators\Manage\PaymentAccountValidator;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class PaymentAccountController extends Controller
{
    /**
     * @param PaymentAccountService $accountService
     * @param PaymentAccountValidator $accountValidator
     */
    public function __construct(
        protected PaymentAccountService $accountService,
        protected PaymentAccountValidator $accountValidator
    ) {}

    /**
     * @return View
     */
    public function index()
    {
        return view('manage.payment-accounts.index', [
            'scopes' => $this->accountService->getScopes(),
            'providers' => config('vietqr.providers')
        ]);
    }

    /**
     * Lưu (thêm hoặc sửa) tài khoản của một phạm vi: một khu hoặc dùng chung.
     *
     * @param Request $request
     * @return RedirectResponse
     */
    public function save(Request $request)
    {
        $data = $request->only(['property_id', 'provider_code', 'account_number', 'account_name']);

        // 1. Validate dữ liệu
        $validator = $this->accountValidator->saveValidator($data);
        if ($validator->fails()) {
            return back()->withErrors($validator)->withInput();
        }

        // 2. Gọi Service xử lý
        $result = $this->accountService->save($data);

        // 3. Phản hồi
        return back()->with($result['status'] ? 'success' : 'error', $result['message']);
    }

    /**
     * @param PaymentAccount $account
     * @return RedirectResponse
     */
    public function destroy(PaymentAccount $account)
    {
        $result = $this->accountService->delete($account);

        return back()->with($result['status'] ? 'success' : 'error', $result['message']);
    }
}
