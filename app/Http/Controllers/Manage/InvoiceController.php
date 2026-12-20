<?php

namespace App\Http\Controllers\Manage;

use App\Enums\Invoice\InvoiceStatus;
use App\Exceptions\BusinessException;
use App\Http\Controllers\Controller;
use App\Models\Contract;
use App\Models\Invoice;
use App\Models\MeterReading;
use App\Services\Manage\InvoiceService;
use App\Services\Manage\MeterReadingService;
use App\Services\Manage\PropertyService;
use App\Services\Manage\SepayService;
use App\Validators\Manage\InvoiceValidator;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class InvoiceController extends Controller
{
    /** BOM UTF-8 để Excel mở file CSV tiếng Việt không lỗi font. */
    const CSV_BOM = "\xEF\xBB\xBF";

    /**
     * @param InvoiceService $invoiceService
     * @param InvoiceValidator $invoiceValidator
     * @param MeterReadingService $readingService
     * @param PropertyService $propertyService
     * @param SepayService $sepayService
     */
    public function __construct(
        protected InvoiceService $invoiceService,
        protected InvoiceValidator $invoiceValidator,
        protected MeterReadingService $readingService,
        protected PropertyService $propertyService,
        protected SepayService $sepayService
    ) {}

    /**
     * Phiếu thu của một kỳ, lọc theo khu / trạng thái.
     *
     * @param Request $request
     * @return View
     */
    public function index(Request $request)
    {
        $filters = $this->filters($request);
        $invoices = $this->invoiceService->getByPeriod($filters['period'], $filters['property_id'], $filters['status']);
        $periodStart = MeterReading::periodStart($filters['period']);

        return view('manage.invoices.index', [
            'filters' => $filters,
            'invoices' => $invoices,
            'properties' => $this->propertyService->getList(),
            'statuses' => InvoiceStatus::cases(),
            'totals' => [
                'total' => $invoices->where('status', '!=', InvoiceStatus::Draft->value)->sum('total'),
                'paid' => $invoices->sum('paid_amount'),
                'remaining' => $invoices->sum(fn (Invoice $invoice) => $invoice->remaining())
            ],
            'previousPeriod' => $periodStart->copy()->subMonthNoOverflow()->format(MeterReading::PERIOD_FORMAT),
            'nextPeriod' => $periodStart->copy()->addMonthNoOverflow()->format(MeterReading::PERIOD_FORMAT),
            'currentPeriod' => now()->format(MeterReading::PERIOD_FORMAT)
        ]);
    }

    /**
     * Lập nháp hàng loạt cho mọi hợp đồng chưa có phiếu thu trong kỳ.
     *
     * @param Request $request
     * @return RedirectResponse
     */
    public function generateBulk(Request $request)
    {
        $data = $request->only(['period', 'property_id']);

        // 1. Validate dữ liệu
        $validator = $this->invoiceValidator->generateValidator($data);
        if ($validator->fails()) {
            return back()->withErrors($validator);
        }

        // 2. Gọi Service xử lý
        $result = $this->invoiceService->generateForPeriod($data['period'], $request->user(), $data['property_id'] ?? null);

        // 3. Phản hồi
        return redirect()
            ->route('manage.invoices.index', array_filter(['period' => $data['period'], 'property_id' => $data['property_id'] ?? null]))
            ->with('success', $result['message'])
            ->with('skipped', $result['skipped']);
    }

    /**
     * Lập và phát hành phiếu thu một hợp đồng (hỗ trợ JSON cho nút Tạo QR nhanh trên bảng Thu tiền).
     *
     * @param Request $request
     * @param Contract $contract
     * @return RedirectResponse|JsonResponse
     */
    public function store(Request $request, Contract $contract)
    {
        $data = $request->only(['period']);

        // 1. Validate dữ liệu
        $validator = $this->invoiceValidator->generateValidator($data);
        if ($validator->fails()) {
            if ($request->expectsJson()) {
                return response()->json(['status' => false, 'message' => $validator->errors()->first()], 422);
            }

            return back()->withErrors($validator);
        }

        // 2. Gọi Service xử lý
        $result = $this->invoiceService->generate($contract, $data['period'], $request->user());

        // 3. Phản hồi
        if ($request->expectsJson()) {
            $invoice = $result['invoice'] ?? null;

            return response()->json([
                'status' => $result['status'],
                'message' => $result['message'],
                'invoice' => $invoice ? $this->invoiceSummary($invoice) : null
            ]);
        }

        if (!$result['status']) {
            return back()->with('error', $result['message']);
        }

        return redirect()->route('manage.invoices.show', $result['invoice'])->with('success', $result['message']);
    }

    /**
     * @param Request $request
     * @param Invoice $invoice
     * @return View|JsonResponse
     */
    public function show(Request $request, Invoice $invoice)
    {
        $invoice = $this->invoiceService->getDetail($invoice);
        $qr = $this->invoiceService->getPaymentQr($invoice);

        if ($request->expectsJson()) {
            $owner = $invoice->contract->contractTenants->first()?->tenant;

            return response()->json([
                'id' => $invoice->id,
                'code' => $invoice->code,
                'period_label' => $invoice->periodLabel(),
                'room_name' => $invoice->room->name,
                'property_name' => $invoice->room->property->name,
                'owner_name' => $owner?->full_name,
                'status' => $invoice->status,
                'due_date' => $invoice->due_date->format('d/m/Y'),
                'total' => $invoice->total,
                'paid_amount' => $invoice->paid_amount,
                'remaining' => $invoice->remaining(),
                'note' => $invoice->note,
                'items' => $invoice->items->map(fn ($item) => [
                    'description' => $item->description,
                    'detail' => $item->detail,
                    'quantity' => $item->quantity,
                    'unit' => $item->unit,
                    'unit_price' => $item->unit_price,
                    'amount' => $item->amount
                ])->values()->all(),
                'qr' => $qr,
                'show_url' => route('manage.invoices.show', $invoice),
                'pdf_url' => route('manage.invoices.pdf', $invoice),
                'pay_url' => route('manage.invoices.payments.store', $invoice),
                'verify_url' => route('manage.invoices.verify-payment', $invoice),
                'sepay_enabled' => $this->sepayService->isConfigured(),
                'verify_cooldown' => $this->sepayService->verifyCooldownRemaining($invoice->id),
                'payment_account_url' => route('manage.payment-accounts.index')
            ]);
        }

        return view('manage.invoices.show', [
            'invoice' => $invoice,
            'qr' => $qr,
            'sepayEnabled' => $this->sepayService->isConfigured(),
            'verifyCooldown' => $this->sepayService->verifyCooldownRemaining($invoice->id)
        ]);
    }

    /**
     * @param Request $request
     * @param Invoice $invoice
     * @return RedirectResponse
     */
    public function update(Request $request, Invoice $invoice)
    {
        $data = $request->only(['due_date', 'note', 'items']);

        // 1. Validate dữ liệu
        $validator = $this->invoiceValidator->updateValidator($data);
        if ($validator->fails()) {
            return back()->withErrors($validator)->withInput();
        }

        // 2. Gọi Service xử lý
        $result = $this->invoiceService->updateDraft($invoice, $data);

        // 3. Phản hồi
        return back()->with($result['status'] ? 'success' : 'error', $result['message']);
    }

    /**
     * @param Invoice $invoice
     * @return RedirectResponse
     */
    public function recalculate(Invoice $invoice)
    {
        $result = $this->invoiceService->recalculate($invoice);

        return back()->with($result['status'] ? 'success' : 'error', $result['message']);
    }

    /**
     * @param Request $request
     * @param Invoice $invoice
     * @return RedirectResponse|JsonResponse
     */
    public function issue(Request $request, Invoice $invoice)
    {
        $result = $this->invoiceService->issue($invoice);

        if ($request->expectsJson()) {
            return response()->json([
                'status' => $result['status'],
                'message' => $result['message'],
                'invoice' => $result['status'] ? $this->invoiceSummary($invoice->fresh()) : null
            ]);
        }

        return back()->with($result['status'] ? 'success' : 'error', $result['message']);
    }

    /**
     * Dữ liệu tóm tắt một phiếu thu cho giao diện AJAX trên bảng Thu tiền.
     *
     * @param Invoice $invoice
     * @return array<string, mixed>
     */
    private function invoiceSummary(Invoice $invoice): array
    {
        return [
            'id' => $invoice->id,
            'code' => $invoice->code,
            'status' => $invoice->status,
            'total' => $invoice->total,
            'paid_amount' => $invoice->paid_amount,
            'remaining' => $invoice->remaining(),
            'due_date' => $invoice->due_date->format('d/m'),
            'show_url' => route('manage.invoices.show', $invoice),
            'pdf_url' => route('manage.invoices.pdf', $invoice),
            'pay_url' => route('manage.invoices.payments.store', $invoice),
            'verify_url' => route('manage.invoices.verify-payment', $invoice),
            'issue_url' => route('manage.invoices.issue', $invoice)
        ];
    }

    /**
     * @param Request $request
     * @param Invoice $invoice
     * @return RedirectResponse
     */
    public function void(Request $request, Invoice $invoice)
    {
        $data = $request->only(['void_reason']);

        // 1. Validate dữ liệu
        $validator = $this->invoiceValidator->voidValidator($data);
        if ($validator->fails()) {
            return back()->withErrors($validator);
        }

        // 2. Gọi Service xử lý
        $result = $this->invoiceService->void($invoice, $data['void_reason']);

        // 3. Phản hồi
        return back()->with($result['status'] ? 'success' : 'error', $result['message']);
    }

    /**
     * @param Invoice $invoice
     * @return Response|RedirectResponse
     */
    public function pdf(Invoice $invoice)
    {
        try {
            $file = $this->invoiceService->exportPdf($invoice);
        } catch (BusinessException $e) {
            return back()->with('error', $e->getMessage());
        }

        return response($file['content'], 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$file['file_name'].'"'
        ]);
    }

    /**
     * Excel (CSV UTF-8 có BOM) phiếu thu của kỳ, lọc theo khu.
     *
     * @param Request $request
     * @return StreamedResponse
     */
    public function export(Request $request)
    {
        $filters = $this->filters($request);
        $rows = $this->invoiceService->exportRows($filters['period'], $filters['property_id']);

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fwrite($out, self::CSV_BOM);
            foreach ($rows as $row) {
                fputcsv($out, $row);
            }
            fclose($out);
        }, 'hoa-don-'.$filters['period'].'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * Bộ lọc hợp lệ (kỳ sai thì về kỳ mặc định, bỏ lọc sai).
     *
     * @param Request $request
     * @return array{period: string, property_id: int|null, status: string|null}
     */
    private function filters(Request $request): array
    {
        $input = $request->only(['period', 'property_id', 'status']);
        $input['period'] = $input['period'] ?? $this->readingService->defaultPeriod();

        $validator = $this->invoiceValidator->filterValidator($input);
        $errors = $validator->errors();

        return [
            'period' => $errors->has('period') ? $this->readingService->defaultPeriod() : $input['period'],
            'property_id' => $errors->has('property_id') || empty($input['property_id']) ? null : (int) $input['property_id'],
            'status' => $errors->has('status') || empty($input['status']) ? null : $input['status']
        ];
    }
}
