<?php

namespace App\Services\Manage;

use App\Enums\Contract\ContractStatus;
use App\Enums\Contract\MemberApproval;
use App\Enums\Property\RoomStatus;
use App\Enums\User\UserRole;
use App\Enums\User\UserStatus;
use App\Exceptions\BusinessException;
use App\Models\Contract;
use App\Models\ContractTenant;
use App\Models\Room;
use App\Models\Tenant;
use App\Models\User;
use App\Repositories\Interfaces\ContractDocumentRepositoryInterface;
use App\Repositories\Interfaces\ContractRepositoryInterface;
use App\Repositories\Interfaces\ContractTenantRepositoryInterface;
use App\Repositories\Interfaces\RoomRepositoryInterface;
use App\Repositories\Interfaces\TenantRepositoryInterface;
use App\Repositories\Interfaces\UserRepositoryInterface;
use App\Services\AccountService;
use App\Services\BaseService;
use Carbon\Carbon;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Hộ thuê = hợp đồng (khung T1). Giữ các bất biến: 1 hợp đồng hiệu lực / phòng, 1 người chỉ ở 1 hộ,
 * đúng 1 chủ hộ. Phòng không giới hạn số người ở.
 */
class ContractService extends BaseService
{
    /**
     * @param Contract $model
     * @param ContractRepositoryInterface $contractRepository
     * @param ContractDocumentRepositoryInterface $documentRepository
     * @param ContractTenantRepositoryInterface $linkRepository
     * @param RoomRepositoryInterface $roomRepository
     * @param TenantRepositoryInterface $tenantRepository
     * @param UserRepositoryInterface $userRepository
     * @param TenantService $tenantService
     * @param AccountService $accountService
     */
    public function __construct(
        Contract $model,
        protected ContractRepositoryInterface $contractRepository,
        protected ContractDocumentRepositoryInterface $documentRepository,
        protected ContractTenantRepositoryInterface $linkRepository,
        protected RoomRepositoryInterface $roomRepository,
        protected TenantRepositoryInterface $tenantRepository,
        protected UserRepositoryInterface $userRepository,
        protected TenantService $tenantService,
        protected AccountService $accountService
    ) {
        parent::__construct($model);
    }

    /**
     * Danh sách hợp đồng phân trang và bộ đếm theo từng giai đoạn vòng đời.
     *
     * @param array<string, mixed> $filters
     * @return array{contracts: LengthAwarePaginator, counts: array<string, int>}
     */
    public function getListing(array $filters): array
    {
        $propertyId = !empty($filters['property_id']) ? (int) $filters['property_id'] : null;

        return [
            'contracts' => $this->contractRepository->paginateWithFilters($filters),
            'counts' => $this->contractRepository->getLifecycleCounts($propertyId)
        ];
    }

    /**
     * Lịch sử hợp đồng đã kết thúc của một phòng.
     *
     * @param int $roomId
     * @return Collection
     */
    public function getPastForRoom(int $roomId): Collection
    {
        return $this->contractRepository->getPastForRoom($roomId);
    }

    /**
     * Cho thuê phòng: tạo hợp đồng, đặt chủ hộ, chuyển phòng sang Đang thuê, tùy chọn cấp tài khoản chủ hộ.
     *
     * @param Room $room
     * @param array $data tenant_id | full_name + phone, start_date, end_date, note, issue_account
     * @param User $actor
     * @return array{status: bool, message: string, credentials?: array}
     */
    public function rentOut(Room $room, array $data, User $actor): array
    {
        try {
            DB::beginTransaction();

            if (!RoomStatus::isVacant($room->status) || $this->roomRepository->hasActiveContract($room)) {
                throw new BusinessException('Phòng này không ở trạng thái trống nên không thể cho thuê.', 'room_not_vacant');
            }

            $tenant = $this->resolveTenant($data, $actor);
            $this->assertNotInHousehold($tenant);

            $contract = $this->contractRepository->create([
                'room_id' => $room->id,
                'start_date' => $data['start_date'],
                'end_date' => $data['end_date'] ?? null,
                'status' => ContractStatus::Active->value,
                'note' => $data['note'] ?? null
            ]);

            $this->linkRepository->create([
                'contract_id' => $contract->id,
                'tenant_id' => $tenant->id,
                'is_primary' => true,
                'approval_status' => MemberApproval::Approved->value,
                'joined_at' => $data['start_date'],
                'created_by' => $actor->id
            ]);

            $this->roomRepository->update($room, ['status' => RoomStatus::Occupied->value]);

            $result = ['status' => true, 'message' => "Đã cho {$tenant->full_name} thuê phòng {$room->name}."];

            // Khách đã có tài khoản (thuê lại) luôn được đồng bộ vai trò owner + mở khóa, kể cả khi không tick cấp tài khoản.
            if (!empty($data['issue_account']) || $tenant->user_id) {
                $credentials = $this->accountService->issueForTenant($tenant, UserRole::Owner);
                if (!empty($data['issue_account'])) {
                    $result['credentials'] = $credentials;
                }
            }

            DB::commit();

            return $result;
        } catch (BusinessException $e) {
            DB::rollBack();

            return ['status' => false, 'message' => $e->getMessage()];
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Rent out room error: '.$e->getMessage());

            return ['status' => false, 'message' => 'Có lỗi xảy ra khi cho thuê phòng.'];
        }
    }

    /**
     * Thêm người ở cùng. Admin thêm thì duyệt luôn, chủ hộ thêm thì chờ admin duyệt.
     *
     * @param Contract $contract
     * @param array $data tenant_id | full_name + phone (+ thông tin khai hộ)
     * @param User $actor
     * @param array $files
     * @return array{status: bool, message: string}
     */
    public function addMember(Contract $contract, array $data, User $actor, array $files = []): array
    {
        try {
            DB::beginTransaction();

            if (!ContractStatus::isActive($contract->status)) {
                throw new BusinessException('Hợp đồng đã kết thúc, không thể thêm người.', 'contract_ended');
            }

            $tenant = $this->resolveTenant($data, $actor, $files);
            $this->assertNotInHousehold($tenant);

            $approved = $actor->isAdmin();
            $fields = [
                'is_primary' => false,
                'approval_status' => ($approved ? MemberApproval::Approved : MemberApproval::Pending)->value,
                'reject_reason' => null,
                'joined_at' => now()->toDateString(),
                'left_at' => null,
                'created_by' => $actor->id
            ];

            // Người từng rời / bị từ chối trong cùng hợp đồng: mở lại dòng cũ vì unique(contract_id, tenant_id).
            $previous = $this->linkRepository->findAnyLink($contract->id, $tenant->id);
            if ($previous) {
                $this->linkRepository->update($previous, $fields);
            } else {
                $this->linkRepository->create($fields + ['contract_id' => $contract->id, 'tenant_id' => $tenant->id]);
            }

            // Vai trò theo vị trí: người từng rời (tài khoản bị khóa) hoặc từng là chủ hộ quay lại làm thành viên.
            if ($approved && $tenant->user_id) {
                $this->accountService->issueForTenant($tenant, UserRole::Member);
            }

            DB::commit();

            return [
                'status' => true,
                'message' => $approved ? "Đã thêm {$tenant->full_name} vào phòng." : "Đã gửi yêu cầu thêm {$tenant->full_name}, chờ chủ nhà duyệt."
            ];
        } catch (BusinessException $e) {
            DB::rollBack();

            return ['status' => false, 'message' => $e->getMessage()];
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Add member error: '.$e->getMessage());

            return ['status' => false, 'message' => 'Có lỗi xảy ra khi thêm người ở cùng.'];
        }
    }

    /**
     * Thành viên rời đi: đặt left_at và khóa tài khoản vì không còn quan hệ thuê. Chủ hộ không rời được.
     *
     * @param ContractTenant $link
     * @return array{status: bool, message: string}
     */
    public function leave(ContractTenant $link): array
    {
        try {
            DB::beginTransaction();

            if ($link->left_at) {
                throw new BusinessException('Người này đã rời khỏi phòng.', 'already_left');
            }
            if ($link->is_primary) {
                throw new BusinessException('Chủ hộ không thể rời đi. Hãy trả phòng để kết thúc hợp đồng.', 'primary_cannot_leave');
            }

            $this->linkRepository->update($link, ['left_at' => now()->toDateString()]);

            $tenant = $this->tenantRepository->findOrFail($link->tenant_id);
            if ($tenant->user_id) {
                $user = $this->userRepository->findOrFail($tenant->user_id);
                if (!$user->isAdmin()) {
                    $this->userRepository->update($user, ['status' => UserStatus::Blocked->value]);
                }
            }

            DB::commit();

            return ['status' => true, 'message' => "{$tenant->full_name} đã rời phòng, tài khoản (nếu có) đã bị khóa."];
        } catch (BusinessException $e) {
            DB::rollBack();

            return ['status' => false, 'message' => $e->getMessage()];
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Leave household error: '.$e->getMessage());

            return ['status' => false, 'message' => 'Có lỗi xảy ra khi cập nhật người rời phòng.'];
        }
    }

    /**
     * Trả phòng: kết thúc hợp đồng, đóng mọi dòng đang ở, phòng về Trống. Tài khoản cả hộ vẫn mở
     * để xem công nợ còn lại (khóa thủ công sau khi tất toán).
     *
     * @param Contract $contract
     * @param string $endedAt Y-m-d
     * @return array{status: bool, message: string}
     */
    public function checkout(Contract $contract, string $endedAt): array
    {
        try {
            DB::beginTransaction();

            if (!ContractStatus::isActive($contract->status)) {
                throw new BusinessException('Hợp đồng này đã kết thúc.', 'contract_ended');
            }
            if ($endedAt < $contract->start_date->toDateString()) {
                throw new BusinessException('Ngày trả phòng không được trước ngày vào ở.', 'invalid_end_date');
            }

            $this->closeContract($contract, $endedAt);

            DB::commit();

            return ['status' => true, 'message' => 'Đã trả phòng, phòng chuyển về trạng thái trống.'];
        } catch (BusinessException $e) {
            DB::rollBack();

            return ['status' => false, 'message' => $e->getMessage()];
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Checkout error: '.$e->getMessage());

            return ['status' => false, 'message' => 'Có lỗi xảy ra khi trả phòng.'];
        }
    }

    /**
     * Gia hạn: dời ngày hết hạn của hợp đồng đang hiệu lực. Văn bản hợp đồng (nếu có) đổi theo để bản in khớp,
     * và vì nhắc "sắp hết hạn" tính theo ngày mới nên hợp đồng được nhắc lại ở kỳ hạn mới.
     *
     * @param Contract $contract
     * @param string $newEndDate Y-m-d
     * @return array{status: bool, message: string}
     */
    public function extend(Contract $contract, string $newEndDate): array
    {
        try {
            DB::beginTransaction();

            if (!ContractStatus::isActive($contract->status)) {
                throw new BusinessException('Hợp đồng đã kết thúc, không thể gia hạn.', 'contract_ended');
            }
            if (!$contract->end_date) {
                throw new BusinessException('Hợp đồng không thời hạn nên không cần gia hạn.', 'no_end_date');
            }
            if ($newEndDate <= $contract->end_date->toDateString()) {
                throw new BusinessException('Ngày hết hạn mới phải sau ngày hết hạn hiện tại ('.$contract->end_date->format('d/m/Y').').', 'invalid_end_date');
            }

            $this->contractRepository->update($contract, ['end_date' => $newEndDate]);

            $document = $this->documentRepository->findByContract($contract->id);
            if ($document) {
                $this->documentRepository->update($document, ['end_date' => $newEndDate]);
            }

            DB::commit();

            return ['status' => true, 'message' => 'Đã gia hạn hợp đồng đến '.Carbon::parse($newEndDate)->format('d/m/Y').'.'];
        } catch (BusinessException $e) {
            DB::rollBack();

            return ['status' => false, 'message' => $e->getMessage()];
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Extend contract error: '.$e->getMessage());

            return ['status' => false, 'message' => 'Có lỗi xảy ra khi gia hạn hợp đồng.'];
        }
    }

    /**
     * Đổi phòng: kết thúc hợp đồng ở phòng cũ vào ngày chuyển và lập hợp đồng mới ở phòng mới với cùng hộ.
     * Tách hai hợp đồng để phiếu thu, chỉ số điện nước và công nợ mỗi phòng tính đúng số ngày thực ở.
     * công nợ và cọc của hợp đồng cũ giữ nguyên để tất toán riêng.
     *
     * @param Contract $contract
     * @param int $targetRoomId
     * @param string $movedAt Y-m-d
     * @return array{status: bool, message: string, room?: Room}
     */
    public function transferRoom(Contract $contract, int $targetRoomId, string $movedAt): array
    {
        try {
            DB::beginTransaction();

            $target = $this->roomRepository->findOrFail($targetRoomId);

            if (!ContractStatus::isActive($contract->status)) {
                throw new BusinessException('Hợp đồng đã kết thúc, không thể đổi phòng.', 'contract_ended');
            }
            if ($target->id === $contract->room_id) {
                throw new BusinessException('Vui lòng chọn phòng khác phòng hiện tại.', 'same_room');
            }
            if (!RoomStatus::isVacant($target->status) || $this->roomRepository->hasActiveContract($target)) {
                throw new BusinessException("Phòng {$target->name} không ở trạng thái trống.", 'room_not_vacant');
            }
            if ($movedAt < $contract->start_date->toDateString()) {
                throw new BusinessException('Ngày chuyển không được trước ngày vào ở.', 'invalid_moved_at');
            }

            $links = $this->linkRepository->getLiveLinks($contract);
            $this->closeContract($contract, $movedAt);

            $next = $this->contractRepository->create([
                'room_id' => $target->id,
                'previous_contract_id' => $contract->id,
                'start_date' => $movedAt,
                'end_date' => $contract->end_date?->toDateString(),
                'status' => ContractStatus::Active->value,
                'note' => $contract->note
            ]);

            foreach ($links as $link) {
                $this->linkRepository->create([
                    'contract_id' => $next->id,
                    'tenant_id' => $link->tenant_id,
                    'is_primary' => $link->is_primary,
                    'approval_status' => $link->approval_status,
                    'joined_at' => $movedAt,
                    'created_by' => $link->created_by
                ]);
            }

            $this->roomRepository->update($target, ['status' => RoomStatus::Occupied->value]);

            DB::commit();

            return [
                'status' => true,
                'message' => "Đã chuyển hộ sang phòng {$target->name}. Hãy lập hợp đồng cho phòng mới và chốt số điện nước phòng cũ.",
                'room' => $target
            ];
        } catch (BusinessException $e) {
            DB::rollBack();

            return ['status' => false, 'message' => $e->getMessage()];
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Transfer room error: '.$e->getMessage());

            return ['status' => false, 'message' => 'Có lỗi xảy ra khi đổi phòng.'];
        }
    }

    /**
     * Kết thúc hợp đồng: đóng mọi dòng đang ở, đánh dấu đã kết thúc, trả phòng về Trống (dùng chung cho trả phòng và đổi phòng).
     *
     * @param Contract $contract
     * @param string $endedAt Y-m-d
     * @return void
     */
    private function closeContract(Contract $contract, string $endedAt): void
    {
        foreach ($this->linkRepository->getLiveLinks($contract) as $link) {
            $this->linkRepository->update($link, ['left_at' => $endedAt]);
        }

        $this->contractRepository->update($contract, ['status' => ContractStatus::Ended->value, 'ended_at' => $endedAt]);
        $this->roomRepository->update($this->roomRepository->findOrFail($contract->room_id), ['status' => RoomStatus::Vacant->value]);
    }

    /**
     * Cấp tài khoản cho người đã được duyệt trong hộ, vai trò theo vị trí (chủ hộ = owner, còn lại = member).
     *
     * @param Tenant $tenant
     * @return array{status: bool, message: string, credentials?: array}
     */
    public function issueAccount(Tenant $tenant): array
    {
        try {
            DB::beginTransaction();

            $link = $this->linkRepository->findLiveLinkForTenant($tenant->id);
            if (!$link || !MemberApproval::isApproved($link->approval_status)) {
                throw new BusinessException('Chỉ cấp tài khoản cho người đã được duyệt và đang ở trong một phòng.', 'not_in_household');
            }

            $credentials = $this->accountService->issueForTenant($tenant, $link->is_primary ? UserRole::Owner : UserRole::Member);
            DB::commit();

            return ['status' => true, 'message' => "Đã cấp tài khoản cho {$tenant->full_name}.", 'credentials' => $credentials];
        } catch (BusinessException $e) {
            DB::rollBack();

            return ['status' => false, 'message' => $e->getMessage()];
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Issue account error: '.$e->getMessage());

            return ['status' => false, 'message' => 'Có lỗi xảy ra khi cấp tài khoản.'];
        }
    }

    /**
     * Khách có sẵn (chỉ admin được chọn) hoặc tạo hồ sơ mới từ dữ liệu form.
     *
     * @param array $data
     * @param User $actor
     * @param array $files
     * @return Tenant
     *
     * @throws BusinessException
     */
    private function resolveTenant(array $data, User $actor, array $files = []): Tenant
    {
        if (!empty($data['tenant_id'])) {
            if (!$actor->isAdmin()) {
                throw new BusinessException('Bạn chỉ có thể thêm người mới, không chọn hồ sơ có sẵn.', 'forbidden_existing');
            }

            return $this->tenantRepository->findOrFail((int) $data['tenant_id']);
        }

        return $this->tenantService->createProfile($data, $files, $actor);
    }

    /**
     * @param Tenant $tenant
     * @return void
     *
     * @throws BusinessException
     */
    private function assertNotInHousehold(Tenant $tenant): void
    {
        if ($this->linkRepository->findLiveLinkForTenant($tenant->id)) {
            throw new BusinessException("{$tenant->full_name} đang thuộc một hộ khác.", 'tenant_in_household');
        }
    }
}
