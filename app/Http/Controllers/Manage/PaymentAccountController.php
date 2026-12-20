<?php

namespace App\Http\Controllers\Manage;

use App\Http\Controllers\Controller;
use App\Models\PaymentAccount;
use App\Services\Manage\PaymentAccountService;
use App\Services\Manage\SepayService;
use App\Validators\Manage\PaymentAccountValidator;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class PaymentAccountController extends Controller
{
    /**
     * @param PaymentAccountService $accountService
     * @param PaymentAccountValidator $accountValidator
     * @param SepayService $sepayService
     */
    public function __construct(
        protected PaymentAccountService $accountService,
        protected PaymentAccountValidator $accountValidator,
        protected SepayService $sepayService
    ) {}

    /**
     * @return View
     */
    public function index()
    {
        return view('manage.payment-accounts.index', [
            'account' => $this->accountService->getAccount(),
            'providers' => config('vietqr.providers'),
            'sepayEnabled' => $this->sepayService->isConfigured(),
            'sepayWebhookEnabled' => $this->sepayService->isWebhookConfigured()
        ]);
    }

    /**
     * Lưu (thêm hoặc sửa) tài khoản nhận tiền.
     *
     * @param Request $request
     * @return RedirectResponse
     */
    public function save(Request $request)
    {
        $data = $request->only(['provider_code', 'account_number', 'account_name']);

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
