<?php

use App\Http\Controllers\Admin\UserController as AdminUserController;
use App\Http\Controllers\Auth\AuthController;
use App\Http\Controllers\Auth\PasswordController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\Manage\ApprovalController;
use App\Http\Controllers\Manage\ContractController;
use App\Http\Controllers\Manage\ContractDocumentController;
use App\Http\Controllers\Manage\DebtController;
use App\Http\Controllers\Manage\InvoiceController;
use App\Http\Controllers\Manage\MeterReadingController;
use App\Http\Controllers\Manage\PaymentAccountController;
use App\Http\Controllers\Manage\PaymentController;
use App\Http\Controllers\Manage\PropertyController;
use App\Http\Controllers\Manage\ReminderController;
use App\Http\Controllers\Manage\ReportController;
use App\Http\Controllers\Manage\RoomController;
use App\Http\Controllers\Manage\SearchController;
use App\Http\Controllers\Manage\SettlementController;
use App\Http\Controllers\Manage\TenantController;
use App\Http\Controllers\Member\ContractController as MemberContractController;
use App\Http\Controllers\Member\HouseholdController;
use App\Http\Controllers\Member\InvoiceController as MemberInvoiceController;
use App\Http\Controllers\Member\ProfileController;
use App\Http\Controllers\TenantImageController;
use App\Http\Controllers\Webhook\SepayWebhookController;
use Illuminate\Support\Facades\Route;

Route::post('/webhooks/sepay', SepayWebhookController::class)->name('webhooks.sepay');

Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'showLoginForm'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:5,1');
});

Route::middleware(['auth', 'check.status', 'password.changed'])->group(function () {
    Route::get('/', [DashboardController::class, 'index'])->name('dashboard');
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
    Route::get('/password', [PasswordController::class, 'edit'])->name('password.edit');
    Route::get('/tenants/{tenant}/id-image/{side}', [TenantImageController::class, 'show'])->whereIn('side', ['front', 'back'])->name('tenants.id-image');
    Route::put('/password', [PasswordController::class, 'update'])->name('password.update');

    /**
     * Quản trị hệ thống, chỉ admin
     */
    Route::middleware('can:is-admin')->prefix('admin')->name('admin.')->group(function () {
        Route::prefix('users')->name('users.')->group(function () {
            Route::get('/', [AdminUserController::class, 'index'])->name('index');
            Route::put('/{user}', [AdminUserController::class, 'update'])->name('update');
            Route::patch('/{user}/status', [AdminUserController::class, 'updateStatus'])->name('status');
            Route::post('/{user}/reset-password', [AdminUserController::class, 'resetPassword'])->name('reset-password');
        });
    });

    /**
     * Khu quản lý nhà trọ, chỉ admin (chủ nhà)
     */
    Route::middleware('can:manage-rental')->prefix('manage')->name('manage.')->group(function () {
        Route::prefix('properties')->name('properties.')->group(function () {
            Route::post('/', [PropertyController::class, 'store'])->name('store');
            Route::put('/{property}', [PropertyController::class, 'update'])->name('update');
            Route::delete('/{property}', [PropertyController::class, 'destroy'])->name('destroy');
            Route::post('/{property}/rooms', [RoomController::class, 'store'])->name('rooms.store');
        });

        Route::prefix('tenants')->name('tenants.')->group(function () {
            Route::get('/', [TenantController::class, 'index'])->name('index');
            Route::post('/', [TenantController::class, 'store'])->name('store');
            Route::put('/{tenant}', [TenantController::class, 'update'])->name('update');
            Route::delete('/{tenant}', [TenantController::class, 'destroy'])->name('destroy');
            Route::post('/{tenant}/account', [ContractController::class, 'issueAccount'])->name('account');
        });

        Route::get('/search', [SearchController::class, 'index'])->name('search');

        Route::post('rooms/{room}/rent', [ContractController::class, 'store'])->name('rooms.rent');
        Route::prefix('contracts')->name('contracts.')->group(function () {
            Route::get('/', [ContractController::class, 'index'])->name('index');
            Route::post('/{contract}/document', [ContractDocumentController::class, 'store'])->name('documents.store');
            Route::prefix('documents/{document}')->name('documents.')->group(function () {
                Route::get('/', [ContractDocumentController::class, 'show'])->name('show');
                Route::put('/', [ContractDocumentController::class, 'update'])->name('update');
                Route::post('/submit', [ContractDocumentController::class, 'submit'])->name('submit');
                Route::get('/pdf', [ContractDocumentController::class, 'pdf'])->name('pdf');
                Route::get('/word', [ContractDocumentController::class, 'word'])->name('word');
            });
            Route::post('/{contract}/members', [ContractController::class, 'addMember'])->name('members.store');
            Route::post('/{contract}/extend', [ContractController::class, 'extend'])->name('extend');
            Route::post('/{contract}/transfer', [ContractController::class, 'transfer'])->name('transfer');
        });
        Route::prefix('approvals')->name('approvals.')->group(function () {
            Route::post('/members/{link}/approve', [ApprovalController::class, 'approveMember'])->name('members.approve');
            Route::post('/members/{link}/reject', [ApprovalController::class, 'rejectMember'])->name('members.reject');
            Route::post('/declarations/{tenant}/verify', [ApprovalController::class, 'verifyDeclaration'])->name('declarations.verify');
            Route::post('/declarations/{tenant}/return', [ApprovalController::class, 'returnDeclaration'])->name('declarations.return');
        });

        Route::prefix('meter-readings')->name('meter-readings.')->group(function () {
            Route::get('/', [MeterReadingController::class, 'index'])->name('index');
            Route::post('/', [MeterReadingController::class, 'store'])->name('store');
            Route::post('/meters/{meter}/recognize', [MeterReadingController::class, 'recognize'])->name('recognize');
            Route::post('/meters/{meter}/interpret', [MeterReadingController::class, 'interpret'])->name('interpret');
            Route::get('/models/{stage}', [MeterReadingController::class, 'model'])->whereIn('stage', ['counter', 'digits'])->name('model');
            Route::get('/{reading}/image', [MeterReadingController::class, 'image'])->name('image');
        });

        Route::prefix('invoices')->name('invoices.')->group(function () {
            Route::get('/', [InvoiceController::class, 'index'])->name('index');
            Route::get('/export', [InvoiceController::class, 'export'])->name('export');
            Route::post('/generate', [InvoiceController::class, 'generateBulk'])->name('generate');
            Route::get('/{invoice}', [InvoiceController::class, 'show'])->name('show');
            Route::put('/{invoice}', [InvoiceController::class, 'update'])->name('update');
            Route::post('/{invoice}/recalculate', [InvoiceController::class, 'recalculate'])->name('recalculate');
            Route::post('/{invoice}/issue', [InvoiceController::class, 'issue'])->name('issue');
            Route::post('/{invoice}/void', [InvoiceController::class, 'void'])->name('void');
            Route::get('/{invoice}/pdf', [InvoiceController::class, 'pdf'])->name('pdf');
        });
        Route::post('contracts/{contract}/invoices', [InvoiceController::class, 'store'])->name('contracts.invoices.store');
        Route::post('invoices/{invoice}/payments', [PaymentController::class, 'store'])->name('invoices.payments.store');
        Route::post('invoices/{invoice}/verify-payment', [PaymentController::class, 'verifySepay'])->name('invoices.verify-payment');
        Route::post('payments/{payment}/void', [PaymentController::class, 'void'])->name('payments.void');
        Route::get('payments/{payment}/receipt', [PaymentController::class, 'receipt'])->name('payments.receipt');
        Route::prefix('payment-accounts')->name('payment-accounts.')->group(function () {
            Route::get('/', [PaymentAccountController::class, 'index'])->name('index');
            Route::post('/', [PaymentAccountController::class, 'save'])->name('save');
            Route::delete('/{account}', [PaymentAccountController::class, 'destroy'])->name('destroy');
        });
        Route::get('debts', [DebtController::class, 'index'])->name('debts.index');
        Route::get('reports', [ReportController::class, 'index'])->name('reports.index');
        Route::get('reports/revenue/export', [ReportController::class, 'exportRevenue'])->name('reports.revenue.export');
        Route::get('reminders', [ReminderController::class, 'index'])->name('reminders.index');
        Route::post('reminders/run', [ReminderController::class, 'run'])->name('reminders.run');
        Route::get('contracts/{contract}/settlement', [SettlementController::class, 'show'])->name('contracts.settlement.show');
        Route::post('contracts/{contract}/settlement', [SettlementController::class, 'store'])->name('contracts.settlement.store');
        Route::post('contracts/{contract}/settlement/final-invoice', [SettlementController::class, 'storeFinalInvoice'])->name('contracts.settlement.final-invoice');

        Route::delete('members/{link}', [ContractController::class, 'leave'])->name('members.leave');

        Route::prefix('rooms')->name('rooms.')->group(function () {
            Route::get('/', [RoomController::class, 'index'])->name('index');
            Route::get('/{room}', [RoomController::class, 'show'])->name('show');
            Route::put('/{room}', [RoomController::class, 'update'])->name('update');
            Route::put('/{room}/furniture', [RoomController::class, 'updateFurniture'])->name('furniture');
            Route::patch('/{room}/status', [RoomController::class, 'updateStatus'])->name('status');
            Route::post('/{room}/meters/replace', [RoomController::class, 'replaceMeter'])->name('meters.replace');
            Route::delete('/{room}', [RoomController::class, 'destroy'])->name('destroy');
        });
    });

    /**
     * Cổng hộ thuê, chủ hộ + thành viên xem phòng, hồ sơ của mình
     */
    Route::middleware('can:access-member-portal')->prefix('member')->name('member.')->group(function () {
        Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
        Route::put('/profile', [ProfileController::class, 'update'])->name('profile.update');
        Route::get('/contract', [MemberContractController::class, 'show'])->name('contract.show');
        Route::get('/invoices', [MemberInvoiceController::class, 'index'])->name('invoices.index');
        Route::get('/invoices/{invoice}', [MemberInvoiceController::class, 'show'])->name('invoices.show');
        Route::get('/invoices/{invoice}/status', [MemberInvoiceController::class, 'status'])->name('invoices.status');
        Route::post('/invoices/{invoice}/verify-payment', [MemberInvoiceController::class, 'verifyPayment'])->name('invoices.verify-payment');
        Route::get('/invoices/{invoice}/pdf', [MemberInvoiceController::class, 'pdf'])->name('invoices.pdf');

        Route::middleware('can:manage-household')->prefix('household')->name('household.')->group(function () {
            Route::post('/members', [HouseholdController::class, 'storeMember'])->name('members.store');
            Route::get('/members/{tenant}/edit', [ProfileController::class, 'editMember'])->name('members.edit');
            Route::put('/members/{tenant}', [ProfileController::class, 'updateMember'])->name('members.update');
            Route::post('/members/{tenant}/account', [HouseholdController::class, 'issueAccount'])->name('members.account');
            Route::post('/members/{tenant}/reset-password', [HouseholdController::class, 'resetPassword'])->name('members.reset-password');
            Route::post('/contract/approve', [MemberContractController::class, 'approve'])->name('contract.approve');
            Route::post('/contract/reject', [MemberContractController::class, 'reject'])->name('contract.reject');
        });
    });
});
