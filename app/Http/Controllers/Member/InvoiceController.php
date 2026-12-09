<?php

namespace App\Http\Controllers\Member;

use App\Http\Controllers\Controller;
use App\Models\Invoice;
use App\Services\Member\BillingService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;

class InvoiceController extends Controller
{
    /**
     * @param BillingService $billingService
     */
    public function __construct(protected BillingService $billingService) {}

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
            'qr' => $this->billingService->getPaymentQr($invoice)
        ]);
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
