<?php

namespace App\Http\Controllers\Manage;

use App\Exceptions\BusinessException;
use App\Http\Controllers\Controller;
use App\Models\Invoice;
use App\Models\Payment;
use App\Services\Manage\PaymentService;
use App\Validators\Manage\PaymentValidator;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class PaymentController extends Controller
{
    /**
     * @param PaymentService $paymentService
     * @param PaymentValidator $paymentValidator
     */
    public function __construct(
        protected PaymentService $paymentService,
        protected PaymentValidator $paymentValidator
    ) {}

    /**
     * Lập biên lai cho phiếu thu.
     *
     * @param Request $request
     * @param Invoice $invoice
     * @return RedirectResponse
     */
    public function store(Request $request, Invoice $invoice)
    {
        $data = $request->only(['amount', 'method', 'paid_at', 'note']);

        // 1. Validate dữ liệu
        $validator = $this->paymentValidator->storeValidator($data);
        if ($validator->fails()) {
            return back()->withErrors($validator)->withInput();
        }

        // 2. Gọi Service xử lý
        $result = $this->paymentService->record($invoice, $data, $request->user());

        // 3. Phản hồi
        return back()->with($result['status'] ? 'success' : 'error', $result['message']);
    }

    /**
     * @param Request $request
     * @param Payment $payment
     * @return RedirectResponse
     */
    public function void(Request $request, Payment $payment)
    {
        $data = $request->only(['void_reason']);

        // 1. Validate dữ liệu
        $validator = $this->paymentValidator->voidValidator($data);
        if ($validator->fails()) {
            return back()->withErrors($validator);
        }

        // 2. Gọi Service xử lý
        $result = $this->paymentService->void($payment, $data['void_reason'], $request->user());

        // 3. Phản hồi
        return back()->with($result['status'] ? 'success' : 'error', $result['message']);
    }

    /**
     * @param Payment $payment
     * @return Response|RedirectResponse
     */
    public function receipt(Payment $payment)
    {
        try {
            $file = $this->paymentService->exportReceipt($payment);
        } catch (BusinessException $e) {
            return back()->with('error', $e->getMessage());
        }

        return response($file['content'], 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$file['file_name'].'"'
        ]);
    }
}
