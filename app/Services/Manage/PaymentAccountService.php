<?php

namespace App\Services\Manage;

use App\Models\PaymentAccount;
use App\Models\Property;
use App\Repositories\Interfaces\PaymentAccountRepositoryInterface;
use App\Repositories\Interfaces\PropertyRepositoryInterface;
use App\Services\BaseService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Tài khoản ngân hàng / ví điện tử nhận tiền thuê, dùng để sinh mã QR trên phiếu thu.
 * Mỗi khu có thể có tài khoản riêng; khu chưa cài thì dùng tài khoản chung (property_id = null); cả hai đều chưa có thì phiếu thu không có QR.
 * Tài khoản chỉ là cấu hình, không phải dữ liệu đối soát: đổi / xóa thì QR của phiếu chưa thu đổi theo, phiếu đã thu không còn QR.
 */
class PaymentAccountService extends BaseService
{
    /**
     * @param PaymentAccount $model
     * @param PaymentAccountRepositoryInterface $accountRepository
     * @param PropertyRepositoryInterface $propertyRepository
     */
    public function __construct(
        PaymentAccount $model,
        protected PaymentAccountRepositoryInterface $accountRepository,
        protected PropertyRepositoryInterface $propertyRepository
    ) {
        parent::__construct($model);
    }

    /**
     * Mỗi phạm vi một dòng: tài khoản chung trước, rồi từng khu (account = null nếu chưa cài).
     *
     * @return array<int, array{property: Property|null, account: PaymentAccount|null}>
     */
    public function getScopes(): array
    {
        $accounts = $this->accountRepository->getAllKeyedByProperty();
        $scopes = [['property' => null, 'account' => $accounts->get('')]];

        foreach ($this->propertyRepository->findByConditions() as $property) {
            $scopes[] = ['property' => $property, 'account' => $accounts->get((string) $property->id)];
        }

        return $scopes;
    }

    /**
     * Tài khoản dùng cho một khu: của khu, không có thì tài khoản chung.
     *
     * @param int $propertyId
     * @return PaymentAccount|null
     */
    public function resolveForProperty(int $propertyId): ?PaymentAccount
    {
        return $this->accountRepository->findByProperty($propertyId) ?? $this->accountRepository->findByProperty(null);
    }

    /**
     * Thêm hoặc cập nhật tài khoản của một phạm vi.
     *
     * @param array{property_id?: int|string|null, provider_code: string, account_number: string, account_name: string} $data
     * @return array{status: bool, message: string}
     */
    public function save(array $data): array
    {
        $propertyId = filled($data['property_id'] ?? null) ? (int) $data['property_id'] : null;
        $payload = [
            'property_id' => $propertyId,
            'provider_code' => $data['provider_code'],
            'account_number' => preg_replace('/\s+/', '', $data['account_number']),
            'account_name' => trim($data['account_name'])
        ];

        try {
            DB::beginTransaction();
            $existing = $this->accountRepository->findByProperty($propertyId);
            $existing ? $this->accountRepository->update($existing, $payload) : $this->accountRepository->create($payload);
            DB::commit();

            return ['status' => true, 'message' => 'Đã lưu tài khoản nhận tiền.'];
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Save payment account error: '.$e->getMessage());

            return ['status' => false, 'message' => 'Không lưu được tài khoản nhận tiền. Vui lòng thử lại.'];
        }
    }

    /**
     * @param PaymentAccount $account
     * @return array{status: bool, message: string}
     */
    public function delete(PaymentAccount $account): array
    {
        try {
            $this->accountRepository->delete($account);

            return ['status' => true, 'message' => 'Đã xóa tài khoản nhận tiền.'];
        } catch (\Exception $e) {
            Log::error('Delete payment account error: '.$e->getMessage());

            return ['status' => false, 'message' => 'Không xóa được tài khoản nhận tiền. Vui lòng thử lại.'];
        }
    }
}
