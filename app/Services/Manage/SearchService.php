<?php

namespace App\Services\Manage;

use App\Enums\Invoice\InvoiceStatus;
use App\Enums\Property\RoomStatus;
use App\Repositories\Interfaces\InvoiceRepositoryInterface;
use App\Repositories\Interfaces\RoomRepositoryInterface;
use App\Repositories\Interfaces\TenantRepositoryInterface;

/**
 * Tìm kiếm nhanh toàn hệ thống cho hộp Command Palette (Ctrl+K) của chủ nhà.
 */
class SearchService
{
    public const MAX_RESULTS_PER_GROUP = 5;

    /**
     * @param RoomRepositoryInterface $roomRepository
     * @param TenantRepositoryInterface $tenantRepository
     * @param InvoiceRepositoryInterface $invoiceRepository
     */
    public function __construct(
        protected RoomRepositoryInterface $roomRepository,
        protected TenantRepositoryInterface $tenantRepository,
        protected InvoiceRepositoryInterface $invoiceRepository
    ) {}

    /**
     * Gom kết quả top phòng, cư dân và phiếu thu khớp từ khóa.
     *
     * @param string $keyword
     * @return array{rooms: array<int, array<string, mixed>>, tenants: array<int, array<string, mixed>>, invoices: array<int, array<string, mixed>>}
     */
    public function search(string $keyword): array
    {
        $clean = trim($keyword);
        if ($clean === '') {
            return ['rooms' => [], 'tenants' => [], 'invoices' => []];
        }

        $rooms = $this->roomRepository->searchQuick($clean, self::MAX_RESULTS_PER_GROUP)->map(function ($room) {
            $status = RoomStatus::tryFrom($room->status);
            $owner = $room->activeContract?->residents?->firstWhere('is_primary', true)?->tenant?->full_name;

            return [
                'title' => 'Phòng '.$room->name,
                'subtitle' => implode(' · ', array_filter([$room->property?->name, $owner])),
                'url' => route('manage.rooms.show', $room),
                'badge' => $status?->label(),
                'badge_class' => $status?->color()
            ];
        })->values()->all();

        $tenants = $this->tenantRepository->searchQuick($clean, self::MAX_RESULTS_PER_GROUP)->map(function ($tenant) {
            $room = $tenant->liveLink?->contract?->room;

            return [
                'title' => $tenant->full_name,
                'subtitle' => implode(' · ', array_filter([$tenant->phone, $room ? 'Phòng '.$room->name : null])),
                'url' => route('manage.tenants.index', ['keyword' => $tenant->full_name]),
                'badge' => $room ? 'Đang ở' : 'Chưa ở phòng',
                'badge_class' => $room ? 'bg-blue-50 text-blue-700 ring-blue-600/20' : 'bg-slate-100 text-slate-600 ring-slate-500/15'
            ];
        })->values()->all();

        $invoices = $this->invoiceRepository->searchQuick($clean, self::MAX_RESULTS_PER_GROUP)->map(function ($invoice) {
            $status = InvoiceStatus::tryFrom($invoice->status);
            $remaining = $invoice->remaining();

            return [
                'title' => $invoice->code.' · Phòng '.$invoice->room->name,
                'subtitle' => 'Kỳ '.$invoice->periodLabel().' · Tổng '.number_format((int) $invoice->total, 0, ',', '.').' đ'.($remaining > 0 ? ' · Còn '.number_format($remaining, 0, ',', '.').' đ' : ''),
                'url' => route('manage.invoices.show', $invoice),
                'badge' => $status?->label(),
                'badge_class' => $status?->color()
            ];
        })->values()->all();

        return [
            'rooms' => $rooms,
            'tenants' => $tenants,
            'invoices' => $invoices
        ];
    }
}
