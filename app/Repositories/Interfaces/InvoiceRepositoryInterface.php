<?php

namespace App\Repositories\Interfaces;

use App\Models\Invoice;
use Illuminate\Database\Eloquent\Collection;

interface InvoiceRepositoryInterface extends BaseRepositoryInterface
{
    /**
     * Khóa dòng phiếu thu trong transaction.
     *
     * @param int $id
     * @return Invoice
     */
    public function findForUpdate(int $id): Invoice;

    /**
     * Tìm phiếu thu theo mã (vd: HD202611-0001) để đối soát giao dịch ngân hàng.
     *
     * @param string $code
     * @return Invoice|null
     */
    public function findByCode(string $code): ?Invoice;

    /**
     * Phiếu thu còn hiệu lực (không phải đã hủy) của hợp đồng trong kỳ.
     *
     * @param int $contractId
     * @param string $period YYYY-MM
     * @return Invoice|null
     */
    public function findActiveForPeriod(int $contractId, string $period): ?Invoice;

    /**
     * Phiếu thu của một kỳ kèm phòng, khu, chủ hộ, lọc theo khu / trạng thái.
     *
     * @param string $period YYYY-MM
     * @param int|null $propertyId
     * @param string|null $status
     * @return Collection
     */
    public function getByPeriod(string $period, ?int $propertyId = null, ?string $status = null): Collection;

    /**
     * Phiếu thu của một hợp đồng, kỳ mới nhất trước (không gồm phiếu thu đã hủy).
     *
     * @param int $contractId
     * @return Collection
     */
    public function getForContract(int $contractId): Collection;

    /**
     * Các phiếu thu gần nhất của một hợp đồng kèm dòng chi tiết (không gồm đã hủy), kỳ mới nhất trước.
     *
     * @param int $contractId
     * @param int $limit
     * @return Collection
     */
    public function getRecentWithItems(int $contractId, int $limit): Collection;

    /**
     * Phiếu thu hiệu lực (không gồm đã hủy) của kỳ, khóa theo room_id.
     *
     * @param string $period YYYY-MM
     * @return Collection<int, Invoice>
     */
    public function getActiveByPeriodKeyedByRoom(string $period): Collection;

    /**
     * Id các phòng đã có phiếu thu chốt trong kỳ.
     *
     * @param string $period YYYY-MM
     * @return array<int, int>
     */
    public function getBilledRoomIds(string $period): array;

    /**
     * Id các phòng đã ghi nhận thanh toán trong kỳ (khóa chỉ số điện nước kỳ đó).
     *
     * @param string $period YYYY-MM
     * @return array<int, int>
     */
    public function getPaidRoomIds(string $period): array;

    /**
     * @param int $roomId
     * @param string $period YYYY-MM
     * @return bool
     */
    public function existsBilledForRoom(int $roomId, string $period): bool;

    /**
     * Phòng đã có khoản thu tiền nào cho phiếu thu kỳ này chưa.
     *
     * @param int $roomId
     * @param string $period YYYY-MM
     * @return bool
     */
    public function existsPaidForRoom(int $roomId, string $period): bool;

    /**
     * Nạp dòng phiếu thu, phòng, khu, văn bản hợp đồng và chủ hộ.
     *
     * @param Invoice $invoice
     * @return Invoice
     */
    public function loadDetail(Invoice $invoice): Invoice;

    /**
     * Thay toàn bộ dòng của phiếu thu (chỉ dùng cho bản nháp).
     *
     * @param Invoice $invoice
     * @param array<int, array<string, mixed>> $items
     * @return void
     */
    public function replaceItems(Invoice $invoice, array $items): void;

    /**
     * Xóa các dòng do hệ thống tính (giữ dòng phát sinh thêm tay), chỉ dùng cho bản nháp.
     *
     * @param Invoice $invoice
     * @return void
     */
    public function deleteAutoItems(Invoice $invoice): void;

    /**
     * @param Invoice $invoice
     * @param array<int, array<string, mixed>> $items
     * @return void
     */
    public function createItems(Invoice $invoice, array $items): void;

    /**
     * Phiếu thu đã chốt còn nợ, kèm phòng, khu, chủ hộ (cho bảng công nợ).
     *
     * @param int|null $propertyId
     * @return Collection
     */
    public function getOutstanding(?int $propertyId = null): Collection;

    /**
     * Nợ quá hạn theo phòng: [room_id => {remaining, due_date sớm nhất}].
     *
     * @return array<int, array{remaining: int, oldest_due: string}>
     */
    public function getOverdueByRoom(): array;

    /**
     * Phiếu thu còn nợ của một hợp đồng, hạn sớm nhất trước, khóa dòng (dùng khi trừ cọc).
     *
     * @param int $contractId
     * @return Collection
     */
    public function getOpenForContractLocked(int $contractId): Collection;

    /**
     * @param int $contractId
     * @return bool
     */
    public function hasDraftForContract(int $contractId): bool;

    /**
     * Phiếu thu đã chốt / thu đủ của các hợp đồng (cổng hộ thuê), kỳ mới nhất trước.
     *
     * @param array<int, int> $contractIds
     * @return Collection
     */
    public function getBilledForContracts(array $contractIds): Collection;

    /**
     * Tìm nhanh phiếu thu theo mã phiếu, tên phòng hoặc tên chủ hộ.
     *
     * @param string $keyword
     * @param int $limit
     * @return Collection
     */
    public function searchQuick(string $keyword, int $limit = 5): Collection;

    /**
     * Đếm phiếu thu chưa thu xong (nháp và đã phát hành còn nợ) trong kỳ.
     *
     * @param string $period YYYY-MM
     * @return int
     */
    public function countOpenInPeriod(string $period): int;

    /**
     * Tổng tiền các dòng chi tiết phiếu thu (phòng, điện, nước, dịch vụ, phát sinh) trong năm hoặc trong một kỳ.
     *
     * @param int $year
     * @param int|null $month 1-12, null = cả năm
     * @param int|null $propertyId
     * @return array<string, int>
     */
    public function sumItemsByType(int $year, ?int $month = null, ?int $propertyId = null): array;

    /**
     * Tổng phải thu và phần đã thu của chính các phiếu đó theo từng khu trọ, trong năm hoặc trong một kỳ (chỉ tính phiếu đã phát hành / đã thu).
     *
     * @param int $year
     * @param int|null $month 1-12, null = cả năm
     * @return array<int, array{billed: int, paid: int}>
     */
    public function sumBilledByProperty(int $year, ?int $month = null): array;

    /**
     * Thống kê phễu thu tiền trong một kỳ (số phòng phát hành, thu đủ, tổng tiền).
     *
     * @param string $period YYYY-MM
     * @param int|null $propertyId
     * @return array{issued_rooms: int, paid_rooms: int, billed: int, paid: int, remaining: int}
     */
    public function getPeriodFunnelStats(string $period, ?int $propertyId = null): array;

    /**
     * Tổng tiền đã chốt theo kỳ trong một năm (kỳ dạng Y-m), không tính nháp / đã hủy.
     *
     * @param int $year
     * @param int|null $propertyId
     * @return array<string, int>
     */
    public function sumBilledByPeriod(int $year, ?int $propertyId = null): array;
}
