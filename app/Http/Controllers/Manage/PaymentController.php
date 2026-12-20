<?php

namespace App\Http\Controllers\Manage;

use App\Enums\Payment\PaymentMethod;
use App\Exceptions\BusinessException;
use App\Http\Controllers\Controller;
use App\Models\Invoice;
use App\Models\Payment;
use App\Services\Manage\PaymentService;
use App\Services\Manage\SepayService;
use App\Validators\Manage\PaymentValidator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class PaymentController extends Controller
{
    /**
     * @param PaymentService $paymentService
     * @param PaymentValidator $paymentValidator
     * @param SepayService $sepayService
     */
    public function __construct(
        protected PaymentService $paymentService,
        protected PaymentValidator $paymentValidator,
        protected SepayService $sepayService
    ) {}

    /**
     * Xác nhận đã nhận tiền cho phiếu thu (mặc định thu đủ hôm nay nếu không nhập chi tiết).
     *
     * @param Request $request
     * @param Invoice $invoice
     * @return RedirectResponse|JsonResponse
     */
    public function store(Request $request, Invoice $invoice)
    {
        $data = $request->only(['amount', 'method', 'paid_at', 'note']);

        // 1. Validate dữ liệu
        $validator = $this->paymentValidator->storeValidator($data);
        if ($validator->fails()) {
            if ($request->expectsJson()) {
                return response()->json(['status' => false, 'message' => $validator->errors()->first()], 422);
            }

            return back()->withErrors($validator)->withInput();
        }

        // 2. Điền mặc định cho thao tác xác nhận nhanh 1 chạm
        $payload = [
            'amount' => filled($data['amount'] ?? null) ? (int) $data['amount'] : $invoice->remaining(),
            'method' => filled($data['method'] ?? null) ? $data['method'] : PaymentMethod::Transfer->value,
            'paid_at' => filled($data['paid_at'] ?? null) ? $data['paid_at'] : now()->toDateString(),
            'note' => $data['note'] ?? null
        ];

        // 3. Gọi Service xử lý
        $result = $this->paymentService->record($invoice, $payload, $request->user());

        // 4. Phản hồi
        if ($request->expectsJson()) {
            $fresh = $invoice->fresh();

            return response()->json([
                'status' => $result['status'],
                'message' => $result['message'],
                'invoice' => [
                    'id' => $fresh->id,
                    'code' => $fresh->code,
                    'status' => $fresh->status,
                    'total' => $fresh->total,
                    'paid_amount' => $fresh->paid_amount,
                    'remaining' => $fresh->remaining()
                ]
            ]);
        }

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

    /**
     * Đồng bộ thủ công các giao dịch chuyển khoản mới nhất từ SePay để gạch nợ ngay.
     *
     * @param Request $request
     * @return RedirectResponse|JsonResponse
     */
    public function syncSepay(Request $request)
    {
        // 1. Gọi Service kéo giao dịch từ SePay
        $result = $this->sepayService->syncRecentTransactions($request->user());

        // 2. Phản hồi
        if ($request->expectsJson()) {
            return response()->json($result, $result['status'] ? 200 : 422);
        }

        return back()->with($result['status'] ? 'success' : 'error', $result['message']);
    }

    /**
     * Kiểm tra giao dịch trên SePay cho đúng một phiếu thu (giới hạn 5 giây mỗi lần bấm).
     *
     * @param Request $request
     * @param Invoice $invoice
     * @return RedirectResponse|JsonResponse
     */
    public function verifySepay(Request $request, Invoice $invoice)
    {
        // 1. Gọi Service kéo API SePay kiểm tra cho phiếu thu này
        $result = $this->sepayService->verifyInvoicePayment($invoice, $request->user());

        // 2. Phản hồi
        if ($request->expectsJson()) {
            return response()->json($result, $result['http_status']);
        }

        return back()->with($result['paid'] ? 'success' : 'error', $result['message']);
    }
}
