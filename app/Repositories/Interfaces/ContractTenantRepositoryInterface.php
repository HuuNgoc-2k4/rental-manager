<?php

namespace App\Repositories\Interfaces;

use App\Models\Contract;
use App\Models\ContractTenant;
use Illuminate\Database\Eloquent\Collection;

interface ContractTenantRepositoryInterface extends BaseRepositoryInterface
{
    /**
     * Người đang nằm trong hộ (chưa rời, kể cả chờ duyệt) kèm hồ sơ và tài khoản.
     *
     * @param Contract $contract
     * @return Collection
     */
    public function getLiveLinks(Contract $contract): Collection;

    /**
     * Dòng hộ đang hiệu lực của một khách (chưa rời, hợp đồng còn hiệu lực), null nếu khách không ở hộ nào.
     *
     * @param int $tenantId
     * @return ContractTenant|null
     */
    public function findLiveLinkForTenant(int $tenantId): ?ContractTenant;

    /**
     * Dòng bất kỳ (kể cả đã rời / bị từ chối) của khách trong hợp đồng — unique(contract_id, tenant_id) nên phải mở lại thay vì chèn mới.
     *
     * @param int $contractId
     * @param int $tenantId
     * @return ContractTenant|null
     */
    public function findAnyLink(int $contractId, int $tenantId): ?ContractTenant;

    /**
     * Dòng hộ đang ở của người đăng nhập (users → tenants.user_id → contract_tenants chưa rời, hợp đồng hiệu lực).
     * Đây là nguồn DUY NHẤT xác định "hộ của tôi"; không bao giờ lấy contract_id từ request.
     *
     * @param int $userId
     * @return ContractTenant|null
     */
    public function findLiveLinkForUser(int $userId): ?ContractTenant;

    /**
     * Người được thêm vào hộ đang chờ admin duyệt.
     *
     * @return Collection
     */
    public function getPending(): Collection;

    /**
     * Số người đã duyệt từng ở trong hợp đồng ít nhất một ngày của khoảng [from, to].
     *
     * @param int $contractId
     * @param string $from Y-m-d
     * @param string $to Y-m-d
     * @return int
     */
    public function countResidentsBetween(int $contractId, string $from, string $to): int;

    /**
     * Hợp đồng mà khách còn thuộc về: đang ở, hoặc rời cùng lúc hợp đồng kết thúc (hộ đã trả phòng vẫn xem công nợ).
     *
     * @param int $tenantId
     * @return array<int, int>
     */
    public function getBillingContractIds(int $tenantId): array;

    /**
     * Mọi dòng (kể cả đã rời) của hợp đồng kèm hồ sơ và tài khoản.
     *
     * @param int $contractId
     * @return Collection
     */
    public function getAllLinks(int $contractId): Collection;
}
