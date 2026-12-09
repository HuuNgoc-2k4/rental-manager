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
use App\Validators\Manage\InvoiceValidator;
use Illuminate\Contracts\View\View;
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
     */
    public function __construct(
        protected InvoiceService $invoiceService,
        protected InvoiceValidator $invoiceValidator,
        protected MeterReadingService $readingService,
        protected PropertyService $propertyService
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
     * Lập phiếu thu nháp một hợp đồng rồi mở luôn để kiểm tra.
     *
     * @param Request $request
     * @param Contract $contract
     * @return RedirectResponse
     */
    public function store(Request $request, Contract $contract)
    {
        $data = $request->only(['period']);

        // 1. Validate dữ liệu
        $validator = $this->invoiceValidator->generateValidator($data);
        if ($validator->fails()) {
            return back()->withErrors($validator);
        }

        // 2. Gọi Service xử lý
        $result = $this->invoiceService->generate($contract, $data['period'], $request->user());

        // 3. Phản hồi
        if (!$result['status']) {
            return back()->with('error', $result['message']);
        }

        return redirect()->route('manage.invoices.show', $result['invoice'])->with('success', $result['message']);
    }

    /**
     * @param Invoice $invoice
     * @return View
     */
    public function show(Invoice $invoice)
    {
        $invoice = $this->invoiceService->getDetail($invoice);

        return view('manage.invoices.show', [
            'invoice' => $invoice,
            'qr' => $this->invoiceService->getPaymentQr($invoice)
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
     * @param Invoice $invoice
     * @return RedirectResponse
     */
    public function issue(Invoice $invoice)
    {
        $result = $this->invoiceService->issue($invoice);

        return back()->with($result['status'] ? 'success' : 'error', $result['message']);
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
