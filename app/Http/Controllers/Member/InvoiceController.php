<?php

namespace App\Http\Controllers\Member;

use App\Http\Controllers\Controller;
use App\Models\Invoice;
use App\Services\Manage\SepayService;
use App\Services\Member\BillingService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;

class InvoiceController extends Controller
{
    /**
     * @param BillingService $billingService
     * @param SepayService $sepayService
     */
    public function __construct(
        protected BillingService $billingService,
        protected SepayService $sepayService
    ) {}

    /**
     * Phiếu thu và công nợ của hộ mình.
     *
     * @return View
     */
    public function index()
    {
        $user = Auth::user();

        return view('member.invoices.index', [
            'invoices' => $this->billingService->getInvoices($user),
            'summary' => $this->billingService->getSummary($user)
        ]);
    }

    /**
     * @param Invoice $invoice
     * @return View
     */
    public function show(Invoice $invoice)
    {
        $invoice = $this->billingService->getOwnInvoice(Auth::user(), $invoice);

        return view('member.invoices.show', [
            'invoice' => $invoice,
            'qr' => $this->billingService->getPaymentQr($invoice),
            'sepayMode' => $this->sepayService->mode(),
            'verifyCooldown' => $this->sepayService->verifyCooldownRemaining($invoice->id)
        ]);
    }

    /**
     * Số tiền đã thu hiện tại, trang phiếu thu hỏi định kỳ để tự tải lại khi tiền về.
     *
     * @param Invoice $invoice
     * @return JsonResponse
     */
    public function status(Invoice $invoice)
    {
        return response()->json(['paid_amount' => $this->billingService->getPaidAmount(Auth::user(), $invoice)]);
    }

    /**
     * Khách bấm xác nhận sau khi chuyển khoản: kéo API SePay kiểm tra giao dịch khớp phiếu thu này (giới hạn 5 giây/lần).
     *
     * @param Request $request
     * @param Invoice $invoice
     * @return JsonResponse|RedirectResponse
     */
    public function verifyPayment(Request $request, Invoice $invoice)
    {
        // 1. Kiểm tra phiếu thu đúng thuộc hộ đang đăng nhập (chống IDOR)
        $ownInvoice = $this->billingService->getOwnInvoice($request->user(), $invoice);

        // 2. Gọi SePay kiểm tra giao dịch khớp mã phiếu thu
        $result = $this->sepayService->verifyInvoicePayment($ownInvoice);

        // 3. Phản hồi
        if ($request->expectsJson()) {
            return response()->json($result, $result['http_status']);
        }

        return back()->with($result['paid'] ? 'success' : 'error', $result['message']);
    }

    /**
     * @param Invoice $invoice
     * @return Response
     */
    public function pdf(Invoice $invoice)
    {
        $file = $this->billingService->exportPdf(Auth::user(), $invoice);

        return response($file['content'], 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$file['file_name'].'"'
        ]);
    }
}
