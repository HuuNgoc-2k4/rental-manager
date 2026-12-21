<?php

namespace App\Http\Controllers\Manage;

use App\Enums\Contract\ContractDocumentStatus;
use App\Enums\Contract\MemberApproval;
use App\Enums\Property\RoomStatus;
use App\Http\Controllers\Controller;
use App\Models\Property;
use App\Models\Room;
use App\Services\Manage\ContractService;
use App\Services\Manage\DebtService;
use App\Services\Manage\InvoiceService;
use App\Services\Manage\PropertyService;
use App\Services\Manage\RoomService;
use App\Services\Manage\TenantService;
use App\Validators\Manage\RoomValidator;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class RoomController extends Controller
{
    protected RoomService $roomService;

    protected RoomValidator $roomValidator;

    protected PropertyService $propertyService;

    protected TenantService $tenantService;

    protected InvoiceService $invoiceService;

    protected DebtService $debtService;

    protected ContractService $contractService;

    /**
     * @param RoomService $roomService
     * @param RoomValidator $roomValidator
     * @param PropertyService $propertyService
     * @param TenantService $tenantService
     * @param InvoiceService $invoiceService
     * @param DebtService $debtService
     * @param ContractService $contractService
     */
    public function __construct(RoomService $roomService, RoomValidator $roomValidator, PropertyService $propertyService, TenantService $tenantService, InvoiceService $invoiceService, DebtService $debtService, ContractService $contractService)
    {
        $this->roomService = $roomService;
        $this->roomValidator = $roomValidator;
        $this->propertyService = $propertyService;
        $this->tenantService = $tenantService;
        $this->invoiceService = $invoiceService;
        $this->debtService = $debtService;
        $this->contractService = $contractService;
    }

    /**
     * Danh sách mọi phòng, gom theo khu.
     *
     * @return View
     */
    public function index()
    {
        $properties = $this->propertyService->getList();
        $roomsByProperty = $this->roomService->getOverview()->groupBy('property_id');
        $statuses = RoomStatus::cases();

        $overdueRooms = $this->debtService->getOverdueByRoom();

        return view('manage.rooms.index', compact('properties', 'roomsByProperty', 'statuses', 'overdueRooms'));
    }

    /**
     * Chi tiết phòng: thông tin, nội thất, hộ đang thuê, hợp đồng, đồng hồ, lịch sử hợp đồng.
     * Khi gọi AJAX với Accept: application/json sẽ trả dữ liệu gọn cho Quick-Inspect Drawer.
     *
     * @param Request $request
     * @param Room $room
     * @return View|JsonResponse
     */
    public function show(Request $request, Room $room)
    {
        $room = $this->roomService->getDetail($room);
        $invoices = $room->activeContract ? $this->invoiceService->getForContract($room->activeContract->id) : collect();

        if ($request->expectsJson()) {
            $contract = $room->activeContract;
            $document = $contract?->document;
            $links = $contract?->liveLinks ?? collect();
            $owner = $links->firstWhere('is_primary', true)?->tenant;
            $status = RoomStatus::tryFrom($room->status);
            $docStatus = $document ? ContractDocumentStatus::tryFrom($document->status) : null;
            $debt = $invoices->sum(fn ($inv) => $inv->remaining());
            $overdueDays = (int) ($invoices->max(fn ($inv) => $inv->overdueDays()) ?? 0);

            return response()->json([
                'id' => $room->id,
                'name' => $room->name,
                'property' => $room->property->name,
                'room_type' => $room->room_type,
                'area' => $room->area ? str_replace('.', ',', (string) (float) $room->area).' m²' : null,
                'rent' => (int) ($document->rent ?? $room->base_rent),
                'status' => $room->status,
                'status_label' => $status?->label(),
                'status_color' => $status?->color(),
                'detail_url' => route('manage.rooms.show', $room),
                'meter_url' => route('manage.meter-readings.index').'#room-'.$room->id,
                'contract' => $contract ? [
                    'start_date' => $contract->start_date->format('d/m/Y'),
                    'end_date' => $contract->end_date?->format('d/m/Y'),
                    'owner_name' => $owner?->full_name,
                    'owner_phone' => $owner?->phone,
                    'resident_count' => $links->where('approval_status', MemberApproval::Approved->value)->count(),
                    'document_code' => $document?->code,
                    'document_status_label' => $docStatus?->label(),
                    'document_status_color' => $docStatus?->color(),
                    'document_url' => $document ? route('manage.contracts.documents.show', $document) : null
                ] : null,
                'debt' => $debt,
                'overdue_days' => $overdueDays,
                'latest_invoice' => $invoices->first() ? [
                    'code' => $invoices->first()->code,
                    'period' => $invoices->first()->periodLabel(),
                    'total' => $invoices->first()->total,
                    'remaining' => $invoices->first()->remaining(),
                    'url' => route('manage.invoices.show', $invoices->first())
                ] : null,
                'meters' => $room->currentMeters->map(fn ($m) => [
                    'type' => $m->type,
                    'latest' => $m->latestReading ? (float) $m->latestReading->reading : (float) $m->initial_reading,
                    'period' => $m->latestReading?->period
                ])->values()
            ]);
        }

        $availableTenants = $this->tenantService->getAvailable();
        $transferTargets = $room->activeContract ? $this->roomService->getTransferTargets($room) : collect();
        $trend = $room->activeContract ? $this->invoiceService->getTrend($room->activeContract->id) : [];
        $pastContracts = $this->contractService->getPastForRoom($room->id);

        return view('manage.rooms.show', compact('room', 'availableTenants', 'invoices', 'transferTargets', 'trend', 'pastContracts'));
    }

    /**
     * @param Request $request
     * @param Property $property
     * @return RedirectResponse
     */
    public function store(Request $request, Property $property)
    {
        $data = $request->only([
            'name', 'room_type', 'area', 'base_rent', 'note',
            'electric_integer_digits', 'electric_decimal_digits', 'electric_initial_reading',
            'water_integer_digits', 'water_decimal_digits', 'water_initial_reading'
        ]);

        // 1. Validate dữ liệu
        $validator = $this->roomValidator->storeValidator($data, $property);
        if ($validator->fails()) {
            return back()->withErrors($validator)->withInput();
        }

        // 2. Gọi Service xử lý
        $result = $this->roomService->store($property, $data);

        // 3. Phản hồi
        return back()->with($result['status'] ? 'success' : 'error', $result['message']);
    }

    /**
     * @param Request $request
     * @param Room $room
     * @return RedirectResponse
     */
    public function update(Request $request, Room $room)
    {
        $data = $request->only([
            'name', 'room_type', 'area', 'base_rent', 'note',
            'electric_integer_digits', 'electric_decimal_digits', 'electric_initial_reading',
            'water_integer_digits', 'water_decimal_digits', 'water_initial_reading'
        ]);

        // 1. Validate dữ liệu
        $validator = $this->roomValidator->updateValidator($data, $room);
        if ($validator->fails()) {
            return back()->withErrors($validator)->withInput();
        }

        // 2. Gọi Service xử lý
        $result = $this->roomService->update($room, $data);

        // 3. Phản hồi
        return back()->with($result['status'] ? 'success' : 'error', $result['message']);
    }

    /**
     * @param Request $request
     * @param Room $room
     * @return RedirectResponse
     */
    public function updateFurniture(Request $request, Room $room)
    {
        $data = $request->only(['furniture']);

        // 1. Validate dữ liệu
        $validator = $this->roomValidator->furnitureValidator($data);
        if ($validator->fails()) {
            return back()->withErrors($validator)->withInput();
        }

        // 2. Gọi Service xử lý
        $result = $this->roomService->updateFurniture($room, $data['furniture'] ?? []);

        // 3. Phản hồi
        return back()->with($result['status'] ? 'success' : 'error', $result['message']);
    }

    /**
     * @param Request $request
     * @param Room $room
     * @return RedirectResponse
     */
    public function updateStatus(Request $request, Room $room)
    {
        $data = $request->only(['status']);

        // 1. Validate dữ liệu
        $validator = $this->roomValidator->statusValidator($data);
        if ($validator->fails()) {
            return back()->withErrors($validator);
        }

        // 2. Gọi Service xử lý
        $result = $this->roomService->updateStatus($room, $data['status']);

        // 3. Phản hồi
        return back()->with($result['status'] ? 'success' : 'error', $result['message']);
    }

    /**
     * @param Request $request
     * @param Room $room
     * @return RedirectResponse
     */
    public function replaceMeter(Request $request, Room $room)
    {
        $data = $request->only(['type', 'integer_digits', 'decimal_digits', 'initial_reading', 'final_reading', 'replaced_at']);

        // 1. Validate dữ liệu
        $validator = $this->roomValidator->replaceMeterValidator($data);
        if ($validator->fails()) {
            return back()->withErrors($validator)->withInput();
        }

        // 2. Gọi Service xử lý
        $result = $this->roomService->replaceMeter($room, $data, $request->user());

        // 3. Phản hồi
        return back()->with($result['status'] ? 'success' : 'error', $result['message']);
    }

    /**
     * @param Room $room
     * @return RedirectResponse
     */
    public function destroy(Room $room)
    {
        // 1. Gọi Service xử lý
        $result = $this->roomService->delete($room);

        if (!$result['status']) {
            return back()->with('error', $result['message']);
        }

        // 2. Phản hồi: trang chi tiết phòng không còn nên về danh sách
        return redirect()->route('manage.rooms.index')->with('success', $result['message']);
    }
}
