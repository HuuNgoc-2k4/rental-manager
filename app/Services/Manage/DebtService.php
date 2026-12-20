<?php

namespace App\Services\Manage;

use App\Models\Contract;
use App\Models\Invoice;
use App\Repositories\Interfaces\ContractRepositoryInterface;
use App\Repositories\Interfaces\InvoiceRepositoryInterface;
use App\Services\BaseService;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * Công nợ: phiếu thu đã chốt còn nợ, gom theo hợp đồng và theo độ tuổi quá hạn.
 */
class DebtService extends BaseService
{
    /** Cận trên (ngày quá hạn) của các nhóm tuổi nợ, nhóm cuối là "trên cận cuối". */
    const AGING_BUCKETS = [30, 60];

    /**
     * @param Invoice $model
     * @param InvoiceRepositoryInterface $invoiceRepository
     * @param ContractRepositoryInterface $contractRepository
     */
    public function __construct(
        Invoice $model,
        protected InvoiceRepositoryInterface $invoiceRepository,
        protected ContractRepositoryInterface $contractRepository
    ) {
        parent::__construct($model);
    }

    /**
     * Bảng công nợ: mỗi hợp đồng một dòng (quá hạn lâu nhất trước), tổng theo nhóm tuổi nợ, và hợp đồng đã kết thúc chưa tất toán cọc.
     *
     * @param int|null $propertyId
     * @return array{rows: Collection, buckets: array<string, int>, totals: array{remaining: int, overdue: int, overdue_contracts: int}, unsettled: Collection}
     */
    public function getOverview(?int $propertyId = null): array
    {
        $invoices = $this->invoiceRepository->getOutstanding($propertyId);
        $buckets = $this->emptyBuckets();

        $rows = $invoices->groupBy('contract_id')->map(function (Collection $group) use (&$buckets) {
            /** @var Invoice $first */
            $first = $group->first();
            $maxDays = $group->max(fn (Invoice $invoice) => $invoice->overdueDays());

            foreach ($group as $invoice) {
                $buckets[$this->bucketKey($invoice->overdueDays())] += $invoice->remaining();
            }

            return [
                'contract' => $first->contract,
                'room' => $first->room,
                'owner' => $first->contract->contractTenants->first()?->tenant?->full_name,
                'remaining' => $group->sum(fn (Invoice $invoice) => $invoice->remaining()),
                'overdue_remaining' => $group->filter(fn (Invoice $invoice) => $invoice->overdueDays() > 0)->sum(fn (Invoice $invoice) => $invoice->remaining()),
                'max_days' => $maxDays,
                'invoice_count' => $group->count(),
                'oldest' => $group->first()
            ];
        })->sortByDesc(fn (array $row) => [$row['max_days'], $row['remaining']])->values();

        return [
            'rows' => $rows,
            'buckets' => $buckets,
            'totals' => [
                'remaining' => $rows->sum('remaining'),
                'overdue' => $rows->sum('overdue_remaining'),
                'overdue_contracts' => $rows->where('max_days', '>', 0)->count()
            ],
            'unsettled' => $this->contractRepository->getEndedUnsettled($propertyId)
        ];
    }

    /**
     * Nợ quá hạn theo phòng cho danh sách phòng: [room_id => {remaining, days}].
     *
     * @return array<int, array{remaining: int, days: int}>
     */
    public function getOverdueByRoom(): array
    {
        return collect($this->invoiceRepository->getOverdueByRoom())
            ->map(fn (array $row) => ['remaining' => $row['remaining'], 'days' => (int) Carbon::parse($row['oldest_due'])->diffInDays(now()->startOfDay())])
            ->all();
    }

    /**
     * Số nợ còn lại của một hợp đồng.
     *
     * @param Contract $contract
     * @return int
     */
    public function getContractDebt(Contract $contract): int
    {
        return (int) $this->invoiceRepository->getForContract($contract->id)->sum(fn (Invoice $invoice) => $invoice->remaining());
    }

    /**
     * @return array<string, int>
     */
    private function emptyBuckets(): array
    {
        $keys = ['not_due', ...array_map(fn ($limit) => "up_to_{$limit}", self::AGING_BUCKETS), 'over_'.max(self::AGING_BUCKETS)];

        return array_fill_keys($keys, 0);
    }

    /**
     * @param int $overdueDays
     * @return string
     */
    private function bucketKey(int $overdueDays): string
    {
        if ($overdueDays <= 0) {
            return 'not_due';
        }

        foreach (self::AGING_BUCKETS as $limit) {
            if ($overdueDays <= $limit) {
                return "up_to_{$limit}";
            }
        }

        return 'over_'.max(self::AGING_BUCKETS);
    }
}
