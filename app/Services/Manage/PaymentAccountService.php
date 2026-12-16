<?php

namespace App\Services\Manage;

use App\Models\PaymentAccount;
use App\Repositories\Interfaces\PaymentAccountRepositoryInterface;
use App\Services\BaseService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Tài khoản ngân hàng / ví điện tử nhận tiền thuê, dùng để sinh mã QR trên phiếu thu.
 * Cả hệ thống chỉ có một tài khoản (property_id = null), chưa cài thì phiếu thu không có QR.
 * Tài khoản chỉ là cấu hình, không phải dữ liệu đối soát: đổi / xóa thì QR của phiếu chưa thu đổi theo, phiếu đã thu không còn QR.
 */
class PaymentAccountService extends BaseService
{
    /**
     * @param PaymentAccount $model
     * @param PaymentAccountRepositoryInterface $accountRepository
     */
    public function __construct(
        PaymentAccount $model,
        protected PaymentAccountRepositoryInterface $accountRepository
    ) {
        parent::__construct($model);
    }

    /**
     * Tài khoản nhận tiền đang cài (null nếu chưa cài).
     *
     * @return PaymentAccount|null
     */
    public function getAccount(): ?PaymentAccount
    {
        return $this->accountRepository->findShared();
    }

    /**
     * Thêm hoặc cập nhật tài khoản nhận tiền.
     *
     * @param array{provider_code: string, account_number: string, account_name: string} $data
     * @return array{status: bool, message: string}
     */
    public function save(array $data): array
    {
        $payload = [
            'property_id' => null,
            'provider_code' => $data['provider_code'],
            'account_number' => preg_replace('/\s+/', '', $data['account_number']),
            'account_name' => trim($data['account_name'])
        ];

        try {
            DB::beginTransaction();
            $existing = $this->accountRepository->findShared();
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
