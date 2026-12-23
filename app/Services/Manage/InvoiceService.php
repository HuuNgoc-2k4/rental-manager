<?php

namespace App\Services\Manage;

use App\Enums\Contract\ContractDocumentStatus;
use App\Enums\Contract\ContractStatus;
use App\Enums\Invoice\InvoiceItemType;
use App\Enums\Invoice\InvoiceStatus;
use App\Enums\Meter\MeterType;
use App\Exceptions\BusinessException;
use App\Models\Contract;
use App\Models\Invoice;
use App\Models\MeterReading;
use App\Models\User;
use App\Repositories\Interfaces\ContractRepositoryInterface;
use App\Repositories\Interfaces\ContractTenantRepositoryInterface;
use App\Repositories\Interfaces\InvoiceRepositoryInterface;
use App\Repositories\Interfaces\MeterReadingRepositoryInterface;
use App\Repositories\Interfaces\RoomMeterRepositoryInterface;
use App\Services\BaseService;
use App\Services\Pdf\PdfService;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Phiếu thu kỳ (tháng) của một hợp đồng. Quy ước:
 * - Kỳ M gồm tiền phòng M + điện nước M (theo chỉ số chốt kỳ M) + phí cố định, hạn thu là ngày `payment_day` của tháng M+1.
 * - Đơn giá, phí cố định lấy từ văn bản hợp đồng ĐÃ DUYỆT, chưa duyệt thì chưa lập được.
 * - Tháng ở lẻ (vào giữa tháng / trả phòng giữa tháng): tiền phòng chia theo số ngày thực ở / số ngày của tháng, làm tròn đồng.
 *   điện nước theo tiêu thụ thực nên không chia, phí cố định tính đủ (admin sửa tay ở bản nháp nếu muốn).
 * - Bản nháp sửa tự do, chốt rồi thì khóa, sai thì hủy và lập lại. Phiếu thu không bao giờ bị xóa.
 */
class InvoiceService extends BaseService
{
    /** Đơn vị phí tính theo đầu người, các đơn vị khác tính 1 đơn vị (xe, phòng...) và admin chỉnh số lượng ở bản nháp. */
    const PER_PERSON_UNIT_KEYWORD = 'người';

    /** Số kỳ hiển thị trên biểu đồ chi phí của chi tiết phòng. */
    const TREND_PERIODS = 6;

    /** Số phòng bị bỏ qua tối đa liệt kê trong thông báo khi lập hàng loạt. */
    const MAX_SKIPPED_LISTED = 30;

    /** Độ dài tối đa của cột invoice_items.detail. */
    const MAX_DETAIL_LENGTH = 255;

    const UNITS = [MeterType::Electric->value => 'kWh', MeterType::Water->value => 'm³'];

    /**
     * @param Invoice $model
     * @param InvoiceRepositoryInterface $invoiceRepository
     * @param ContractRepositoryInterface $contractRepository
     * @param ContractTenantRepositoryInterface $linkRepository
     * @param RoomMeterRepositoryInterface $meterRepository
     * @param MeterReadingRepositoryInterface $readingRepository
     * @param PdfService $pdfService
     * @param PaymentQrService $qrService
     */
    public function __construct(
        Invoice $model,
        protected InvoiceRepositoryInterface $invoiceRepository,
        protected ContractRepositoryInterface $contractRepository,
        protected ContractTenantRepositoryInterface $linkRepository,
        protected RoomMeterRepositoryInterface $meterRepository,
        protected MeterReadingRepositoryInterface $readingRepository,
        protected PdfService $pdfService,
        protected PaymentQrService $qrService
    ) {
        parent::__construct($model);
    }

    /**
     * @param string $period YYYY-MM
     * @param int|null $propertyId
     * @param string|null $status
     * @return Collection
     */
    public function getByPeriod(string $period, ?int $propertyId = null, ?string $status = null): Collection
    {
        return $this->invoiceRepository->getByPeriod($period, $propertyId, $status);
    }

    /**
     * @param Invoice $invoice
     * @return Invoice
     */
    public function getDetail(Invoice $invoice): Invoice
    {
        return $this->invoiceRepository->loadDetail($invoice);
    }

    /**
     * Mã QR thanh toán của phiếu (null nếu chưa chốt / đã thu đủ / chưa cài tài khoản nhận tiền).
     *
     * @param Invoice $invoice cần nạp sẵn room
     * @return array|null xem PaymentQrService::forInvoice
     */
    public function getPaymentQr(Invoice $invoice): ?array
    {
        return $this->qrService->forInvoice($invoice);
    }

    /**
     * @param int $contractId
     * @return Collection
     */
    public function getForContract(int $contractId): Collection
    {
        return $this->invoiceRepository->getForContract($contractId);
    }

    /**
     * Chi phí và tiêu thụ điện nước các kỳ gần nhất của hợp đồng, kỳ cũ nhất trước (để vẽ biểu đồ).
     * Một kỳ có nhiều phiếu thu thì cộng gộp.
     *
     * @param int $contractId
     * @return array<int, array{period: string, label: string, rent: int, electric: int, water: int, other: int, total: int, remaining: int, electricQty: float, waterQty: float}>
     */
    public function getTrend(int $contractId): array
    {
        $periods = [];
        foreach ($this->invoiceRepository->getRecentWithItems($contractId, self::TREND_PERIODS)->reverse() as $invoice) {
            $row = $periods[$invoice->period] ?? [
                'period' => $invoice->period,
                'label' => $invoice->periodLabel(),
                'rent' => 0, 'electric' => 0, 'water' => 0, 'other' => 0,
                'total' => 0, 'remaining' => 0, 'electricQty' => 0.0, 'waterQty' => 0.0
            ];
            foreach ($invoice->items as $item) {
                if ($item->type === InvoiceItemType::Rent->value) {
                    $row['rent'] += $item->amount;
                } elseif ($item->type === InvoiceItemType::Electric->value) {
                    $row['electric'] += $item->amount;
                    $row['electricQty'] += $item->quantity;
                } elseif ($item->type === InvoiceItemType::Water->value) {
                    $row['water'] += $item->amount;
                    $row['waterQty'] += $item->quantity;
                } else {
                    $row['other'] += $item->amount;
                }
            }
            $row['total'] += $invoice->total;
            $row['remaining'] += $invoice->remaining();
            $periods[$invoice->period] = $row;
        }

        return array_slice(array_values($periods), -self::TREND_PERIODS);
    }

    /**
     * Lập và phát hành ngay phiếu thu (kèm QR) cho một hợp đồng trong kỳ.
     *
     * @param Contract $contract
     * @param string $period YYYY-MM
     * @param User $actor
     * @param string|null $endedAt Y-m-d, ngày trả phòng dự kiến khi lập phiếu kỳ cuối (hợp đồng chưa kết thúc)
     * @return array{status: bool, message: string, invoice?: Invoice}
     */
    public function generate(Contract $contract, string $period, User $actor, ?string $endedAt = null): array
    {
        try {
            DB::beginTransaction();

            // Khóa hợp đồng để hai request song song không cùng thấy "chưa có phiếu thu".
            $contract = $this->contractRepository->findForUpdate($contract->id);
            if ($this->invoiceRepository->findActiveForPeriod($contract->id, $period)) {
                throw new BusinessException('Hợp đồng này đã có phiếu thu kỳ '.$this->periodLabel($period).'.', 'invoice_exists');
            }

            // Chỉ gán trên instance để build() tính đến ngày trả, hợp đồng chỉ thật sự kết thúc khi tất toán.
            $contract->ended_at = $endedAt ?? $contract->ended_at;
            $built = $this->build($contract, $period);
            $total = $this->sumItems($built['items']);
            $invoice = $this->invoiceRepository->create([
                'contract_id' => $contract->id,
                'room_id' => $contract->room_id,
                'period' => $period,
                'period_start' => $built['start'],
                'period_end' => $built['end'],
                'due_date' => $built['due_date'],
                'status' => InvoiceStatus::Issued->value,
                'issued_at' => now(),
                'total' => $total,
                'created_by' => $actor->id
            ]);
            $this->invoiceRepository->update($invoice, ['code' => $this->makeCode($invoice)]);
            $this->invoiceRepository->createItems($invoice, $built['items']);

            DB::commit();

            return ['status' => true, 'message' => 'Đã lập phiếu thu kỳ '.$this->periodLabel($period).'.', 'invoice' => $invoice];
        } catch (BusinessException $e) {
            DB::rollBack();

            return ['status' => false, 'message' => $e->getMessage()];
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Generate invoice error: '.$e->getMessage());

            return ['status' => false, 'message' => 'Có lỗi xảy ra khi lập phiếu thu.'];
        }
    }

    /**
     * Phiếu thu kỳ cuối trước khi trả phòng: lập mới, hoặc tính lại phiếu đã có, chỉ tính đến ngày trả.
     *
     * @param Contract $contract
     * @param string $endedAt Y-m-d
     * @param User $actor
     * @return array{status: bool, message: string}
     */
    public function prepareFinal(Contract $contract, string $endedAt, User $actor): array
    {
        if (!ContractStatus::isActive($contract->status)) {
            return ['status' => false, 'message' => 'Hợp đồng đã kết thúc, ngày trả phòng không đổi được nữa.'];
        }

        $period = substr($endedAt, 0, 7);
        $existing = $this->invoiceRepository->findActiveForPeriod($contract->id, $period);

        return $existing ? $this->recalculate($existing, $endedAt) : $this->generate($contract, $period, $actor, $endedAt);
    }

    /**
     * Cộng phần hư hỏng tiền cọc không trừ hết vào phiếu thu kỳ trả phòng (chưa có thì lập phiếu riêng) để thu tiếp như nợ thường.
     * Gọi trong transaction tất toán, sau khi đã trừ cọc: phiếu đã thu đủ sẽ mở lại đúng bằng phần hư hỏng còn thiếu.
     *
     * @param Contract $contract
     * @param string $endedAt Y-m-d
     * @param int $amount
     * @param string|null $note
     * @param User $actor
     * @return void
     */
    public function chargeDamage(Contract $contract, string $endedAt, int $amount, ?string $note, User $actor): void
    {
        $period = substr($endedAt, 0, 7);
        $existing = $this->invoiceRepository->findActiveForPeriod($contract->id, $period);
        $detail = filled($note) ? mb_substr(trim($note), 0, self::MAX_DETAIL_LENGTH) : null;
        $item = $this->makeItem(InvoiceItemType::Extra->value, 'Hư hỏng vượt tiền cọc', $detail, 1, null, $amount);

        if ($existing) {
            $invoice = $this->invoiceRepository->findForUpdate($existing->id);
            $this->invoiceRepository->createItems($invoice, [$item + ['sort' => $invoice->items()->count()]]);
            $this->invoiceRepository->update($invoice, ['total' => $invoice->total + $amount, 'status' => InvoiceStatus::Issued->value]);

            return;
        }

        $invoice = $this->invoiceRepository->create([
            'contract_id' => $contract->id,
            'room_id' => $contract->room_id,
            'period' => $period,
            'period_start' => $endedAt,
            'period_end' => $endedAt,
            'due_date' => $endedAt,
            'status' => InvoiceStatus::Issued->value,
            'issued_at' => now(),
            'total' => $amount,
            'created_by' => $actor->id
        ]);
        $this->invoiceRepository->update($invoice, ['code' => $this->makeCode($invoice)]);
        $this->invoiceRepository->createItems($invoice, [$item]);
    }

    /**
     * Đồng bộ phiếu thu sau khi chốt hoặc sửa chỉ số điện nước của một phòng.
     * Đủ điện nước + có hợp đồng đã duyệt -> tự tạo phiếu thu kèm QR (hoặc tự tính lại nếu chưa thu tiền).
     *
     * @param int $roomId
     * @param string $period YYYY-MM
     * @param User $actor
     * @return Invoice|null
     */
    public function syncAfterReadings(int $roomId, string $period, User $actor): ?Invoice
    {
        $contract = $this->contractRepository->findForRoomInPeriod($roomId, $period);
        if (!$contract || !$contract->document || $contract->document->status !== ContractDocumentStatus::Approved->value) {
            return null;
        }

        $existing = $this->invoiceRepository->findActiveForPeriod($contract->id, $period);
        if ($existing) {
            if ($existing->paid_amount === 0) {
                $this->recalculate($existing);
            }

            return $existing->fresh();
        }

        $result = $this->generate($contract, $period, $actor);

        return $result['status'] ? ($result['invoice'] ?? null) : null;
    }

    /**
     * Lập hàng loạt cho mọi hợp đồng chưa có phiếu thu trong kỳ, hợp đồng thiếu điều kiện được bỏ qua kèm lý do.
     *
     * @param string $period YYYY-MM
     * @param User $actor
     * @param int|null $propertyId
     * @return array{status: bool, message: string, skipped: array<int, array{room: string, reason: string}>}
     */
    public function generateForPeriod(string $period, User $actor, ?int $propertyId = null): array
    {
        $created = 0;
        $skipped = [];

        foreach ($this->contractRepository->getWithoutInvoice($period, $propertyId) as $contract) {
            $result = $this->generate($contract, $period, $actor);
            if ($result['status']) {
                $created++;
            } else {
                $skipped[] = ['room' => $contract->room->name, 'reason' => $result['message']];
            }
        }

        return [
            'status' => true,
            'message' => "Đã lập {$created} phiếu thu kỳ ".$this->periodLabel($period).($skipped ? ', bỏ qua '.count($skipped).' phòng (xem lý do bên dưới).' : '.'),
            'skipped' => array_slice($skipped, 0, self::MAX_SKIPPED_LISTED)
        ];
    }

    /**
     * Tính lại các dòng hệ thống của phiếu thu chưa thu tiền (sau khi sửa chỉ số / hợp đồng), dòng phát sinh thêm tay được giữ.
     *
     * @param Invoice $invoice
     * @param string|null $endedAt Y-m-d, ngày trả phòng dự kiến (hợp đồng chưa kết thúc)
     * @return array{status: bool, message: string}
     */
    public function recalculate(Invoice $invoice, ?string $endedAt = null): array
    {
        try {
            DB::beginTransaction();

            $invoice = $this->lockEditable($invoice);
            $contract = $this->contractRepository->findForUpdate($invoice->contract_id);
            $contract->ended_at = $endedAt ?? $contract->ended_at;
            $built = $this->build($contract, $invoice->period);

            $this->invoiceRepository->deleteAutoItems($invoice);
            $this->invoiceRepository->createItems($invoice, $built['items']);
            $this->invoiceRepository->update($invoice, [
                'period_start' => $built['start'],
                'period_end' => $built['end'],
                'due_date' => $built['due_date'],
                'total' => (int) $invoice->items()->sum('amount')
            ]);

            DB::commit();

            return ['status' => true, 'message' => 'Đã tính lại phiếu thu theo chỉ số và hợp đồng mới nhất.'];
        } catch (BusinessException $e) {
            DB::rollBack();

            return ['status' => false, 'message' => $e->getMessage()];
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Recalculate invoice error: '.$e->getMessage());

            return ['status' => false, 'message' => 'Có lỗi xảy ra khi tính lại phiếu thu.'];
        }
    }

    /**
     * Lưu chỉnh sửa phiếu thu chưa thu tiền: hạn thu, ghi chú và toàn bộ dòng.
     *
     * @param Invoice $invoice
     * @param array $data due_date, note, items[{type, description, detail, quantity, unit, unit_price}]
     * @return array{status: bool, message: string}
     */
    public function updateDraft(Invoice $invoice, array $data): array
    {
        try {
            DB::beginTransaction();

            $invoice = $this->lockEditable($invoice);
            $items = array_map(fn (array $item) => $this->makeItem(
                $item['type'],
                trim($item['description']),
                filled($item['detail'] ?? null) ? trim($item['detail']) : null,
                (float) $item['quantity'],
                filled($item['unit'] ?? null) ? trim($item['unit']) : null,
                (int) $item['unit_price']
            ), array_values($data['items']));

            $total = $this->sumItems($items);
            if ($total < 0) {
                throw new BusinessException('Tổng phiếu thu không được âm.', 'negative_total');
            }

            $this->invoiceRepository->replaceItems($invoice, $items);
            $this->invoiceRepository->update($invoice, [
                'due_date' => $data['due_date'],
                'note' => filled($data['note'] ?? null) ? trim($data['note']) : null,
                'total' => $total
            ]);

            DB::commit();

            return ['status' => true, 'message' => 'Đã lưu thay đổi phiếu thu.'];
        } catch (BusinessException $e) {
            DB::rollBack();

            return ['status' => false, 'message' => $e->getMessage()];
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Update draft invoice error: '.$e->getMessage());

            return ['status' => false, 'message' => 'Có lỗi xảy ra khi lưu phiếu thu.'];
        }
    }

    /**
     * Chốt: khóa phiếu thu và khóa chỉ số của kỳ.
     *
     * @param Invoice $invoice
     * @return array{status: bool, message: string}
     */
    public function issue(Invoice $invoice): array
    {
        try {
            DB::beginTransaction();

            $invoice = $this->lockDraft($invoice);
            if ($invoice->total <= 0) {
                throw new BusinessException('Phiếu thu phải có tổng lớn hơn 0 mới chốt được.', 'empty_invoice');
            }

            $this->invoiceRepository->update($invoice, ['status' => InvoiceStatus::Issued->value, 'issued_at' => now()]);
            DB::commit();

            return ['status' => true, 'message' => "Đã chốt phiếu thu {$invoice->code}."];
        } catch (BusinessException $e) {
            DB::rollBack();

            return ['status' => false, 'message' => $e->getMessage()];
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Issue invoice error: '.$e->getMessage());

            return ['status' => false, 'message' => 'Có lỗi xảy ra khi chốt phiếu thu.'];
        }
    }

    /**
     * Hủy phiếu thu lập sai (giữ lại để đối soát). Đã có tiền thu thì phải hủy biên lai trước.
     *
     * @param Invoice $invoice
     * @param string $reason
     * @return array{status: bool, message: string}
     */
    public function void(Invoice $invoice, string $reason): array
    {
        try {
            DB::beginTransaction();

            $invoice = $this->invoiceRepository->findForUpdate($invoice->id);
            if (InvoiceStatus::isVoid($invoice->status)) {
                throw new BusinessException('Phiếu thu này đã hủy.', 'already_void');
            }
            if ($invoice->paid_amount > 0) {
                throw new BusinessException('Phiếu thu đã có tiền thu. Hãy hủy các biên lai trước khi hủy phiếu thu.', 'has_payments');
            }

            $this->invoiceRepository->update($invoice, [
                'status' => InvoiceStatus::Void->value,
                'voided_at' => now(),
                'void_reason' => trim($reason)
            ]);
            DB::commit();

            return ['status' => true, 'message' => "Đã hủy phiếu thu {$invoice->code}."];
        } catch (BusinessException $e) {
            DB::rollBack();

            return ['status' => false, 'message' => $e->getMessage()];
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Void invoice error: '.$e->getMessage());

            return ['status' => false, 'message' => 'Có lỗi xảy ra khi hủy phiếu thu.'];
        }
    }

    /**
     * @param Invoice $invoice
     * @return array{content: string, file_name: string}
     *
     * @throws BusinessException
     */
    public function exportPdf(Invoice $invoice): array
    {
        if (InvoiceStatus::isVoid($invoice->status)) {
            throw new BusinessException('Phiếu thu đã hủy, không xuất PDF.', 'invoice_void');
        }

        $invoice = $this->invoiceRepository->loadDetail($invoice);
        $html = view('invoices.print', [
            'invoice' => $invoice,
            'qr' => $this->getPaymentQr($invoice),
            'fontFamily' => PdfService::FONT
        ])->render();

        return [
            'content' => $this->pdfService->render($html, 'Phiếu thu '.$invoice->code),
            'file_name' => 'hoa-don-'.$invoice->code.'.pdf'
        ];
    }

    /**
     * Bảng phiếu thu của kỳ cho file Excel: tiêu đề + các dòng.
     *
     * @param string $period YYYY-MM
     * @param int|null $propertyId
     * @return array<int, array<int, string|int>>
     */
    public function exportRows(string $period, ?int $propertyId = null): array
    {
        $rows = [['Mã phiếu thu', 'Khu', 'Phòng', 'Chủ hộ', 'Kỳ', 'Tiền phòng', 'Điện', 'Nước', 'Phí dịch vụ', 'Phát sinh', 'Tổng', 'Đã thu', 'Còn nợ', 'Hạn thu', 'Trạng thái']];

        foreach ($this->invoiceRepository->getByPeriod($period, $propertyId) as $invoice) {
            $byType = fn (InvoiceItemType $type) => $invoice->items->where('type', $type->value)->sum('amount');
            $rows[] = [
                $invoice->code,
                $invoice->room->property->name,
                $invoice->room->name,
                $invoice->contract->contractTenants->first()?->tenant?->full_name,
                $invoice->periodLabel(),
                $byType(InvoiceItemType::Rent),
                $byType(InvoiceItemType::Electric),
                $byType(InvoiceItemType::Water),
                $byType(InvoiceItemType::Service),
                $byType(InvoiceItemType::Extra),
                $invoice->total,
                $invoice->paid_amount,
                $invoice->remaining(),
                $invoice->due_date->format('d/m/Y'),
                InvoiceStatus::from($invoice->status)->label()
            ];
        }

        return $rows;
    }

    /**
     * @param string $period YYYY-MM
     * @return string MM/YYYY
     */
    public function periodLabel(string $period): string
    {
        return MeterReading::periodStart($period)->format('m/Y');
    }

    /**
     * Tính khoảng ngày, hạn thu và các dòng hệ thống cho hợp đồng trong kỳ.
     *
     * @param Contract $contract
     * @param string $period
     * @return array{start: string, end: string, due_date: string, items: array<int, array<string, mixed>>}
     *
     * @throws BusinessException
     */
    private function build(Contract $contract, string $period): array
    {
        $document = $contract->document;
        if (!$document || $document->status !== ContractDocumentStatus::Approved->value) {
            throw new BusinessException('Hợp đồng chưa có văn bản được chủ hộ duyệt nên chưa lập được phiếu thu.', 'no_approved_document');
        }
        if ($period > now()->format(MeterReading::PERIOD_FORMAT)) {
            throw new BusinessException('Không lập phiếu thu cho kỳ ở tương lai.', 'future_period');
        }

        $periodStart = MeterReading::periodStart($period);
        $periodEnd = MeterReading::periodEnd($period);
        $start = $contract->start_date->greaterThan($periodStart) ? $contract->start_date->copy() : $periodStart->copy();
        $end = $contract->ended_at && $contract->ended_at->lessThan($periodEnd) ? $contract->ended_at->copy() : $periodEnd->copy();

        if ($start->greaterThan($end)) {
            throw new BusinessException('Hợp đồng không có ngày nào trong kỳ '.$this->periodLabel($period).'.', 'outside_period');
        }

        $items = array_merge(
            [$this->rentItem($document->rent, $start, $end, $periodStart, $periodEnd)],
            $this->utilityItems($contract, $period, $document->electric_price, $document->water_price),
            $this->serviceItems($contract, $document->services ?? [], $start, $end)
        );

        return [
            'start' => $start->toDateString(),
            'end' => $end->toDateString(),
            'due_date' => $this->dueDate($contract, $periodEnd, (int) $document->payment_day)->toDateString(),
            'items' => $items
        ];
    }

    /**
     * Tháng đủ thì thu nguyên tiền phòng, tháng lẻ thì chia theo số ngày thực ở.
     *
     * @param int $rent
     * @param Carbon $start
     * @param Carbon $end
     * @param Carbon $periodStart
     * @param Carbon $periodEnd
     * @return array
     */
    private function rentItem(int $rent, Carbon $start, Carbon $end, Carbon $periodStart, Carbon $periodEnd): array
    {
        if ($start->equalTo($periodStart) && $end->equalTo($periodEnd)) {
            return $this->makeItem(InvoiceItemType::Rent->value, 'Tiền phòng', null, 1, 'tháng', $rent);
        }

        $days = (int) $start->diffInDays($end) + 1;
        $daysInMonth = $periodStart->daysInMonth;

        return $this->makeItem(InvoiceItemType::Rent->value, 'Tiền phòng', "{$days}/{$daysInMonth} ngày (".$start->format('d/m').' - '.$end->format('d/m').')', 1, 'tháng', (int) round($rent * $days / $daysInMonth));
    }

    /**
     * Điện, nước = tổng tiêu thụ các đồng hồ dùng trong kỳ (đồng hồ thay giữa kỳ cộng hai đoạn) × đơn giá hợp đồng.
     *
     * @param Contract $contract
     * @param string $period
     * @param int $electricPrice
     * @param int $waterPrice
     * @return array<int, array>
     *
     * @throws BusinessException
     */
    private function utilityItems(Contract $contract, string $period, int $electricPrice, int $waterPrice): array
    {
        $meters = $this->meterRepository->getForPeriod($contract->room_id, $period);
        $readings = $this->readingRepository->getForMetersInPeriod($meters->pluck('id')->all(), $period);
        $prices = [MeterType::Electric->value => $electricPrice, MeterType::Water->value => $waterPrice];
        $items = [];

        foreach (MeterType::cases() as $type) {
            $segments = [];
            $consumption = 0.0;

            foreach ($meters->where('type', $type->value) as $meter) {
                $reading = $readings->get($meter->id);
                if (!$reading) {
                    throw new BusinessException("Chưa chốt chỉ số {$type->label()} kỳ ".$this->periodLabel($period).' của phòng '.$contract->room->name.'.', 'missing_reading');
                }
                $consumption += $reading->consumption;
                $segments[] = $this->trimNumber($reading->previous_reading).' → '.$this->trimNumber($reading->reading);
            }

            if (!$segments) {
                throw new BusinessException("Phòng {$contract->room->name} chưa khai báo đồng hồ {$type->label()}.", 'missing_meter');
            }

            $items[] = $this->makeItem($type->value, 'Tiền '.mb_strtolower($type->label()), 'Chỉ số '.implode(' + ', $segments), round($consumption, 3), self::UNITS[$type->value], $prices[$type->value]);
        }

        return $items;
    }

    /**
     * @param Contract $contract
     * @param array<int, array{name: string, amount: int, unit: string}> $services
     * @param Carbon $start
     * @param Carbon $end
     * @return array<int, array>
     */
    private function serviceItems(Contract $contract, array $services, Carbon $start, Carbon $end): array
    {
        $residents = max(1, $this->linkRepository->countResidentsBetween($contract->id, $start->toDateString(), $end->toDateString()));

        return array_map(function (array $service) use ($residents) {
            $perPerson = mb_stripos($service['unit'] ?? '', self::PER_PERSON_UNIT_KEYWORD) !== false;

            return $this->makeItem(InvoiceItemType::Service->value, $service['name'], null, $perPerson ? $residents : 1, $service['unit'] ?? null, (int) $service['amount']);
        }, array_values($services));
    }

    /**
     * Kỳ M thu vào ngày payment_day của tháng M+1, hợp đồng đã kết thúc trong kỳ thì thu ngay ngày trả phòng.
     *
     * @param Contract $contract
     * @param Carbon $periodEnd
     * @param int $paymentDay
     * @return Carbon
     */
    private function dueDate(Contract $contract, Carbon $periodEnd, int $paymentDay): Carbon
    {
        if ($contract->ended_at && $contract->ended_at->lessThanOrEqualTo($periodEnd)) {
            return $contract->ended_at->copy();
        }

        $nextMonth = $periodEnd->copy()->addDay();

        return $nextMonth->copy()->day(min($paymentDay, $nextMonth->daysInMonth));
    }

    /**
     * @param string $type
     * @param string $description
     * @param string|null $detail
     * @param float|int $quantity
     * @param string|null $unit
     * @param int $unitPrice
     * @return array
     */
    private function makeItem(string $type, string $description, ?string $detail, float|int $quantity, ?string $unit, int $unitPrice): array
    {
        return [
            'type' => $type,
            'description' => $description,
            'detail' => $detail,
            'quantity' => $quantity,
            'unit' => $unit,
            'unit_price' => $unitPrice,
            // Làm tròn tới đồng (half away from zero) một lần trên từng dòng.
            'amount' => (int) round($quantity * $unitPrice)
        ];
    }

    /**
     * @param array<int, array{amount: int}> $items
     * @return int
     */
    private function sumItems(array $items): int
    {
        return (int) array_sum(array_column($items, 'amount'));
    }

    /**
     * Khóa dòng phiếu thu và bảo đảm còn sửa được (chưa hủy và chưa ghi nhận thanh toán nào).
     *
     * @param Invoice $invoice
     * @return Invoice
     *
     * @throws BusinessException
     */
    private function lockEditable(Invoice $invoice): Invoice
    {
        $locked = $this->invoiceRepository->findForUpdate($invoice->id);
        if (InvoiceStatus::isVoid($locked->status) || $locked->paid_amount > 0) {
            throw new BusinessException('Phiếu thu đã thu tiền hoặc đã hủy, không sửa được.', 'invoice_locked');
        }

        return $locked;
    }

    /**
     * Khóa dòng phiếu thu và bảo đảm còn là bản nháp (dùng cho thao tác chốt bản nháp cũ).
     *
     * @param Invoice $invoice
     * @return Invoice
     *
     * @throws BusinessException
     */
    private function lockDraft(Invoice $invoice): Invoice
    {
        $locked = $this->invoiceRepository->findForUpdate($invoice->id);
        if (!InvoiceStatus::isDraft($locked->status)) {
            throw new BusinessException('Phiếu thu đã chốt hoặc đã hủy, không sửa được.', 'not_draft');
        }

        return $locked;
    }

    /**
     * @param Invoice $invoice
     * @return string HD202611-0007
     */
    private function makeCode(Invoice $invoice): string
    {
        return 'HD'.str_replace('-', '', $invoice->period).'-'.str_pad((string) $invoice->id, 4, '0', STR_PAD_LEFT);
    }

    /**
     * @param float $value
     * @return string
     */
    private function trimNumber(float $value): string
    {
        return rtrim(rtrim(number_format($value, 3, '.', ''), '0'), '.');
    }
}
