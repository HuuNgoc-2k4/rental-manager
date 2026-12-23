<?php

namespace App\Http\Controllers\Webhook;

use App\Http\Controllers\Controller;
use App\Services\Manage\SepayService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SepayWebhookController extends Controller
{
    /**
     * @param SepayService $sepayService
     */
    public function __construct(protected SepayService $sepayService) {}

    /**
     * Nhận thông báo giao dịch chuyển khoản từ SePay và tự động gạch nợ phiếu thu khớp mã.
     *
     * @param Request $request
     * @return JsonResponse
     */
    public function __invoke(Request $request): JsonResponse
    {
        // 1. Xác thực khóa bí mật từ header Authorization: Apikey <secret>
        if (!$this->sepayService->verifyWebhookAuth($request->header('Authorization'))) {
            return response()->json(['success' => false, 'message' => 'Unauthorized'], 401);
        }

        // 2. Đối soát giao dịch vào phiếu thu (giao dịch không khớp vẫn trả 200 để SePay không gửi lại)
        $result = $this->sepayService->processWebhook($request->only([
            'id',
            'gateway',
            'transactionDate',
            'accountNumber',
            'subAccount',
            'content',
            'transferType',
            'transferAmount',
            'referenceCode'
        ]));

        // Lỗi kỹ thuật thì trả 500 để SePay gửi lại, nếu không khoản tiền này sẽ mất dấu.
        if ($result['reason'] === SepayService::REASON_ERROR) {
            return response()->json(['success' => false, 'message' => 'Processing error'], 500);
        }

        // 3. Phản hồi theo chuẩn SePay Webhook
        return response()->json([
            'success' => true,
            'matched' => $result['matched'],
            'reason' => $result['reason']
        ]);
    }
}
