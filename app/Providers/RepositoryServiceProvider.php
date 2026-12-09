<?php

namespace App\Providers;

use App\Repositories\ContractDocumentRepository;
use App\Repositories\ContractRepository;
use App\Repositories\ContractTenantRepository;
use App\Repositories\DepositSettlementRepository;
use App\Repositories\Interfaces\ContractDocumentRepositoryInterface;
use App\Repositories\Interfaces\ContractRepositoryInterface;
use App\Repositories\Interfaces\ContractTenantRepositoryInterface;
use App\Repositories\Interfaces\DepositSettlementRepositoryInterface;
use App\Repositories\Interfaces\InvoiceRepositoryInterface;
use App\Repositories\Interfaces\MeterReadingRepositoryInterface;
use App\Repositories\Interfaces\PaymentAccountRepositoryInterface;
use App\Repositories\Interfaces\PaymentRepositoryInterface;
use App\Repositories\Interfaces\PropertyRepositoryInterface;
use App\Repositories\Interfaces\ReminderRepositoryInterface;
use App\Repositories\Interfaces\RoomMeterRepositoryInterface;
use App\Repositories\Interfaces\RoomRepositoryInterface;
use App\Repositories\Interfaces\TenantRepositoryInterface;
use App\Repositories\Interfaces\UserRepositoryInterface;
use App\Repositories\InvoiceRepository;
use App\Repositories\MeterReadingRepository;
use App\Repositories\PaymentAccountRepository;
use App\Repositories\PaymentRepository;
use App\Repositories\PropertyRepository;
use App\Repositories\ReminderRepository;
use App\Repositories\RoomMeterRepository;
use App\Repositories\RoomRepository;
use App\Repositories\TenantRepository;
use App\Repositories\UserRepository;
use Illuminate\Support\ServiceProvider;

class RepositoryServiceProvider extends ServiceProvider
{
    /**
     * Danh sách binding Interface → Implementation
     */
    protected array $repositories = [
        UserRepositoryInterface::class => UserRepository::class,
        PropertyRepositoryInterface::class => PropertyRepository::class,
        RoomRepositoryInterface::class => RoomRepository::class,
        RoomMeterRepositoryInterface::class => RoomMeterRepository::class,
        TenantRepositoryInterface::class => TenantRepository::class,
        ContractRepositoryInterface::class => ContractRepository::class,
        ContractTenantRepositoryInterface::class => ContractTenantRepository::class,
        ContractDocumentRepositoryInterface::class => ContractDocumentRepository::class,
        MeterReadingRepositoryInterface::class => MeterReadingRepository::class,
        InvoiceRepositoryInterface::class => InvoiceRepository::class,
        PaymentRepositoryInterface::class => PaymentRepository::class,
        DepositSettlementRepositoryInterface::class => DepositSettlementRepository::class,
        ReminderRepositoryInterface::class => ReminderRepository::class,
        PaymentAccountRepositoryInterface::class => PaymentAccountRepository::class
    ];

    public function register(): void
    {
        foreach ($this->repositories as $interface => $implementation) {
            $this->app->bind($interface, $implementation);
        }
    }
}
