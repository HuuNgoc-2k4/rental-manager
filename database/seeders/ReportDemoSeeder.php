<?php

namespace Database\Seeders;

use App\Enums\Contract\ContractDocumentStatus;
use App\Enums\Contract\ContractStatus;
use App\Enums\Contract\MemberApproval;
use App\Enums\Invoice\InvoiceItemType;
use App\Enums\Invoice\InvoiceStatus;
use App\Enums\Meter\MeterType;
use App\Enums\Payment\PaymentMethod;
use App\Enums\Property\RoomStatus;
use App\Enums\Reminder\ReminderType;
use App\Enums\Tenant\TenantInfoStatus;
use App\Enums\User\UserRole;
use App\Enums\User\UserStatus;
use App\Models\Contract;
use App\Models\ContractDocument;
use App\Models\ContractTenant;
use App\Models\DepositSettlement;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\MeterReading;
use App\Models\Payment;
use App\Models\PaymentAccount;
use App\Models\Property;
use App\Models\Reminder;
use App\Models\Room;
use App\Models\RoomMeter;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Manage\ContractDocumentService;
use App\Services\Manage\MeterReadingService;
use App\Services\Manage\ReminderService;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Dữ liệu demo bám theo docs/kich-ban-demo.md: 15 phòng vận hành bình thường với 11 kỳ phiếu thu cũ cho báo cáo, chỉ vài phòng giữ
 * tình huống dùng trong kịch bản (A102, A302, A303, B102). Đổi scenario() thì sửa kịch bản theo.
 * Mọi mốc thời gian tính theo kỳ trang Thu tiền tháng đang mở (offset 0) nên chạy ngày nào cũng ra đủ tình huống.
 * Chạy: php artisan demo:reset
 */
class ReportDemoSeeder extends Seeder
{
    /** Kỳ đầu / cuối đã khép lại (offset so với kỳ hiện tại): 11 kỳ gần nhất. */
    private const FIRST_OFFSET = -11;

    private const LAST_OFFSET = -1;

    private const ELECTRIC_PRICE = 3500;

    private const WATER_PRICE = 20000;

    private const DEFAULT_PAYMENT_DAY = 5;

    /** Điện cơ bản của phòng (kWh/tháng) + thêm theo đầu người. */
    private const ELECTRIC_BASE = 70;

    private const ELECTRIC_PER_PERSON = 40;

    private const WATER_PER_PERSON = 3.1;

    /** Hệ số điện nước theo tháng dương lịch (mùa hè dùng nhiều). */
    private const SEASON = [1 => 1.0, 2 => 0.9, 3 => 0.95, 4 => 1.1, 5 => 1.3, 6 => 1.5, 7 => 1.6, 8 => 1.55, 9 => 1.3, 10 => 1.05, 11 => 0.95, 12 => 1.0];

    /** Đồng hồ chưa chốt kỳ hiện tại: A303 chỉ còn điện để demo đọc ảnh, A102 và A302 chưa ghi số. */
    private const UNREAD_CURRENT = ['A102' => ['electric', 'water'], 'A302' => ['electric', 'water'], 'A303' => ['electric']];

    /** Ảnh công tơ demo meter-reader/data/eval-real/vn3.jpg đọc ra 9795, chỉ số đầu đặt sao cho tháng đầu dùng 160 kWh. */
    private const PHOTO_ROOM = 'A303';

    private const PHOTO_ROOM_INITIAL = 9635;

    private const MAINTENANCE_ROOM = 'A203';

    /** Hợp đồng mới ký: bắt đầu trước hôm nay mấy ngày, hoặc ngày này của kỳ hiện tại nếu demo rơi vào đầu tháng sau. */
    private const RECENT_DAYS = 4;

    private const RECENT_FALLBACK_DAY = 25;

    /** Mật khẩu chung của mọi tài khoản mẫu. */
    private const ACCOUNT_PASSWORD = 'password';

    private const NO_DOCUMENT = 'missing';

    private const SEPAY_REFERENCE = 'FT26DEMO0001';

    /** Số tiền còn thiếu của phiếu dùng để chuyển khoản thật lúc demo, mã QR sinh ra đúng số này. */
    private const LIVE_TRANSFER_AMOUNT = 50000;

    /** Hai toà, mỗi phòng: [diện tích m², giá thuê, loại phòng]. */
    private const BUILDINGS = [
        ['name' => 'Toà A', 'address' => 'Ngõ 12 Nguyễn Trãi, Thanh Xuân, Hà Nội', 'note' => 'Toà 3 tầng, có thang bộ, chỗ để xe tầng trệt.', 'rooms' => [
            'A101' => [22, 2500000, 'Phòng đơn'], 'A102' => [28, 3000000, 'Phòng đơn'], 'A103' => [35, 3800000, 'Có gác lửng'],
            'A201' => [24, 2800000, 'Phòng đơn'], 'A202' => [30, 3400000, 'Có gác lửng'], 'A203' => [32, 3600000, 'Studio'],
            'A301' => [26, 3100000, 'Studio'], 'A302' => [30, 3500000, 'Studio'], 'A303' => [38, 4200000, 'Căn hộ mini']
        ]],
        ['name' => 'Toà B', 'address' => 'Số 5 Lê Văn Lương, Thanh Xuân, Hà Nội', 'note' => 'Toà 2 tầng, gần trường đại học.', 'rooms' => [
            'B101' => [20, 2200000, 'Phòng đơn'], 'B102' => [30, 3200000, 'Phòng đơn'], 'B103' => [24, 2600000, 'Phòng đơn'],
            'B201' => [28, 3200000, 'Có gác lửng'], 'B202' => [22, 2500000, 'Phòng đơn'], 'B203' => [36, 4000000, 'Căn hộ mini']
        ]]
    ];

    /** Địa chỉ thường trú mẫu theo tỉnh (xoay vòng theo từng người). */
    private const ADDRESSES = [
        'Hà Nội' => ['Số 15 ngõ 120 Hoàng Quốc Việt, Cầu Giấy, Hà Nội', 'Thôn Đại Từ, xã Đại Thịnh, huyện Mê Linh, Hà Nội'],
        'Hải Phòng' => ['Số 8 phố Lạch Tray, Ngô Quyền, Hải Phòng', 'Thôn Kim Sơn, xã Đông Sơn, huyện Thủy Nguyên, Hải Phòng'],
        'Thái Bình' => ['Thôn Đông, xã Vũ Tiến, huyện Vũ Thư, Thái Bình', 'Số 22 đường Lê Lợi, phường Trần Lãm, TP Thái Bình'],
        'Nam Định' => ['Xóm 5, xã Hải Anh, huyện Hải Hậu, Nam Định', 'Số 31 phố Trần Hưng Đạo, TP Nam Định'],
        'Thanh Hóa' => ['Thôn 3, xã Hoằng Quang, TP Thanh Hóa', 'Xóm Tân Lập, xã Quảng Thịnh, huyện Quảng Xương, Thanh Hóa'],
        'Nghệ An' => ['Xóm 7, xã Diễn Kỷ, huyện Diễn Châu, Nghệ An', 'Số 12 đường Nguyễn Sỹ Sách, TP Vinh, Nghệ An'],
        'Bắc Giang' => ['Thôn Yên Thế, xã Tân Dĩnh, huyện Lạng Giang, Bắc Giang', 'Số 40 đường Hùng Vương, TP Bắc Giang'],
        'Hà Nam' => ['Thôn Nội, xã Liêm Chung, TP Phủ Lý, Hà Nam', 'Xóm 2, xã Nhân Mỹ, huyện Lý Nhân, Hà Nam']
    ];

    private const PROVINCE_CODES = ['Hà Nội' => 1, 'Hải Phòng' => 31, 'Thái Bình' => 34, 'Nam Định' => 36, 'Thanh Hóa' => 38, 'Nghệ An' => 40, 'Bắc Giang' => 24, 'Hà Nam' => 35];

    private const LANDLORD = [
        'full_name' => 'Phạm Văn Hùng', 'date_of_birth' => '1978-03-12', 'id_number' => '001078004321', 'id_issued_date' => '2021-08-15',
        'id_issued_place' => 'Cục Cảnh sát QLHC về TTXH', 'permanent_address' => 'Số 5 Lê Văn Lương, Thanh Xuân, Hà Nội', 'phone' => '0900000001'
    ];

    private Carbon $today;

    /** Ngày đầu của kỳ hiện tại, cùng kỳ trang Thu tiền tháng mở mặc định. */
    private Carbon $currentMonth;

    private User $admin;

    private int $personSeq = 0;

    /** @var array<string, Room> */
    private array $rooms = [];

    /** @var array<string, array<string, array{meter: RoomMeter, last: float}>> room name => type => meter đang dùng */
    private array $meterState = [];

    /** @var array<string, array<string, array<string, array{0: float, 1: float}>>> room => period => type => [trước, sau] */
    private array $readings = [];

    /** @var array<string, array<string, mixed>> */
    private array $contracts = [];

    /** @var array<int, array<string, mixed>> */
    private array $invoiceSpecs = [];

    /**
     * @return void
     */
    public function run(): void
    {
        if (Contract::query()->exists()) {
            $this->command?->warn('Đã có hợp đồng, bỏ qua ReportDemoSeeder (chạy migrate:fresh trước).');

            return;
        }

        mt_srand(20261220);
        $this->today = Carbon::parse(now(ReminderService::BUSINESS_TIMEZONE)->toDateString());
        $this->currentMonth = $this->today->copy()->startOfMonth()->subMonthsNoOverflow($this->today->day <= MeterReadingService::PREVIOUS_PERIOD_UNTIL_DAY ? 1 : 0);
        // Quản trị viên tạo trước; tài khoản chủ hộ / thành viên tạo sau khi đã có hợp đồng (seedAccounts).
        $this->admin = User::query()->updateOrCreate(['email' => 'admin@gmail.com'], [
            'name' => 'Quản trị viên',
            'phone' => '0987654321',
            'password' => 'password',
            'role' => UserRole::Admin->value,
            'status' => UserStatus::Active->value
        ]);

        DB::transaction(function () {
            $this->prepareRooms();
            $this->seedContracts();
            $this->seedAccounts();
            $this->seedReadings();
            $this->buildInvoiceSpecs();
            $this->buildSettlements();
            $this->persistBilling();
            $this->seedReminders();
            $this->syncRoomStatus();
            $this->seedPaymentAccount();
            $this->seedProspect();
        });
    }

    /**
     * Hai toà với diện tích, giá, nội thất từng phòng khác nhau; mỗi phòng có đồng hồ điện + nước, chỉ số đầu kỳ không bắt đầu từ 0.
     *
     * @return void
     */
    private function prepareRooms(): void
    {
        $index = 0;

        foreach (self::BUILDINGS as $building) {
            $property = $this->create(Property::class, ['name' => $building['name'], 'address' => $building['address'], 'note' => $building['note']], $this->today->copy()->subYears(2));

            foreach ($building['rooms'] as $name => [$area, $rent, $type]) {
                $room = $this->create(Room::class, [
                    'property_id' => $property->id,
                    'name' => (string) $name,
                    'room_type' => $type,
                    'area' => $area,
                    'furniture' => $name === self::MAINTENANCE_ROOM
                        ? array_replace_recursive($this->furnitureFor($type, $index), [1 => ['condition' => 'broken', 'note' => 'Rò điện, chờ thay mới']])
                        : $this->furnitureFor($type, $index),
                    'base_rent' => $rent,
                    'status' => RoomStatus::Vacant->value
                ], $this->today->copy()->subYears(2));
                // Đọc lại từ DB để diện tích cùng kiểu với lúc hệ thống so hồ sơ với văn bản hợp đồng.
                $room->refresh()->setRelation('property', $property);
                $this->rooms[$name] = $room;
                $index++;

                // Chỉ khai số đen: model quét ảnh bỏ qua số đỏ, khai thêm số lẻ thì ảnh nào cũng bị từ chối.
                foreach ([MeterType::Electric->value => mt_rand(800, 3000), MeterType::Water->value => mt_rand(40, 220)] as $meterType => $initial) {
                    if ($name === self::PHOTO_ROOM && $meterType === MeterType::Electric->value) {
                        $initial = self::PHOTO_ROOM_INITIAL;
                    }
                    $meter = $this->create(RoomMeter::class, [
                        'room_id' => $room->id,
                        'type' => $meterType,
                        'integer_digits' => 5,
                        'decimal_digits' => 0,
                        'initial_reading' => $initial,
                        'installed_at' => $this->today->copy()->subYear()->toDateString()
                    ], $this->today->copy()->subYear());
                    $this->meterState[$name][$meterType] = ['meter' => $meter, 'last' => (float) $initial];
                }
            }
        }
    }

    /**
     * @param string $type
     * @param int $index
     * @return array<int, array{name: string, quantity: int, condition: string, note: string|null}>
     */
    private function furnitureFor(string $type, int $index): array
    {
        $items = [['Điều hòa', 1], ['Bình nóng lạnh', 1], ['Giường', 1], ['Tủ quần áo', 1]];
        if ($type === 'Có gác lửng') {
            $items = array_merge($items, [['Bàn học', 1], ['Kệ bếp', 1]]);
        } elseif ($type !== 'Phòng đơn') {
            $items = array_merge($items, [['Bếp', 1], ['Tủ lạnh', 1], ['Rèm cửa', 2]], $type === 'Căn hộ mini' ? [['Máy giặt', 1]] : []);
        }

        return array_map(fn ($item, $position) => [
            'name' => $item[0], 'quantity' => $item[1], 'condition' => ($index + $position) % 7 === 0 ? 'worn' : 'good', 'note' => null
        ], $items, array_keys($items));
    }

    /**
     * Mỗi hợp đồng: khách, liên kết ở, văn bản hợp đồng (đã duyệt, bản nháp hoặc chưa lập).
     *
     * @return void
     */
    private function seedContracts(): void
    {
        foreach ($this->scenario() as $key => $spec) {
            $room = $this->rooms[$spec['room']];
            $start = $this->at($spec['start']);
            $ended = isset($spec['ended']) ? $this->at($spec['ended']) : null;
            $contract = $this->create(Contract::class, [
                'room_id' => $room->id,
                'start_date' => $start->toDateString(),
                'end_date' => isset($spec['end']) ? $this->at($spec['end'])->toDateString() : null,
                'ended_at' => $ended?->toDateString(),
                'status' => ($ended ? ContractStatus::Ended : ContractStatus::Active)->value
            ], $start->copy()->subDays(2), $ended);

            $people = [];
            foreach ($spec['people'] as $position => $person) {
                $tenant = $this->makeTenant($person, $start);
                $this->create(ContractTenant::class, [
                    'contract_id' => $contract->id,
                    'tenant_id' => $tenant->id,
                    'is_primary' => $position === 0,
                    'approval_status' => MemberApproval::Approved->value,
                    'joined_at' => $start->toDateString(),
                    'left_at' => $ended?->toDateString(),
                    'created_by' => $this->admin->id
                ], $start);
                $people[] = $tenant;
            }

            $this->contracts[$key] = ['model' => $contract, 'spec' => $spec, 'people' => $people, 'room' => $room, 'start' => $start, 'ended' => $ended];
            $this->makeDocument($key);
        }
    }

    /**
     * Tài khoản đăng nhập (mật khẩu `password`) cho người đang ở: chủ hộ → Owner (chuhoN@gmail.com, khai trong scenario()),
     * còn lại → Member (thanhvienN@gmail.com, đánh số theo thứ tự phòng).
     *
     * @return void
     */
    private function seedAccounts(): void
    {
        $memberNumber = 0;
        foreach ($this->contracts as $entry) {
            foreach ($entry['ended'] ? [] : $entry['people'] as $position => $tenant) {
                $user = $this->create(User::class, [
                    'name' => $tenant->full_name,
                    'email' => $tenant->email ?? 'thanhvien'.++$memberNumber.'@gmail.com',
                    'phone' => $tenant->phone,
                    'password' => self::ACCOUNT_PASSWORD,
                    'role' => ($position === 0 ? UserRole::Owner : UserRole::Member)->value,
                    'status' => UserStatus::Active->value,
                    'must_change_password' => false
                ], $entry['start']->copy()->addDay()->setTime(11, 0));

                $tenant->timestamps = false;
                $tenant->update(['user_id' => $user->id]);
            }
        }
    }

    /**
     * @param string $key
     * @return void
     */
    private function makeDocument(string $key): void
    {
        $entry = $this->contracts[$key];
        $spec = $entry['spec'];
        $room = $entry['room'];
        $status = $spec['document'] ?? ContractDocumentStatus::Approved->value;
        if ($status === self::NO_DOCUMENT) {
            return;
        }
        $approved = ContractDocumentStatus::isApproved($status);
        $parties = array_map(fn ($tenant) => $this->party($tenant), $entry['people']);
        $members = array_map(fn ($party) => array_intersect_key($party, array_flip(ContractDocumentService::MEMBER_FIELDS)), array_slice($parties, 1));
        $signed = $entry['start']->copy()->subDays(1);
        $rent = (int) $room->base_rent;
        $snapshot = [
            'tenant' => $parties[0],
            'members' => $members,
            'property_address' => $room->property->address,
            'room_name' => $room->name,
            'room_area' => $room->area,
            'max_occupants' => count($entry['people']),
            'equipment_items' => $room->furniture
        ];
        $profile = [];
        foreach ($parties[0] as $field => $value) {
            $profile['tenant.'.$field] = $value;
        }

        $document = $this->create(ContractDocument::class, $snapshot + [
            'contract_id' => $entry['model']->id,
            'code' => (string) $entry['model']->id,
            'status' => $status,
            'extra_terms' => $spec['extra_terms'] ?? null,
            'signed_date' => $signed->toDateString(),
            'signed_place' => $room->property->address,
            'start_date' => $entry['start']->toDateString(),
            'end_date' => $entry['model']->end_date?->toDateString(),
            'landlord' => self::LANDLORD,
            'profile_snapshot' => $profile + array_diff_key($snapshot, ['tenant' => 1]),
            'rent' => $rent,
            'deposit' => $rent * ($spec['deposit_months'] ?? ContractDocumentService::DEFAULT_DEPOSIT_MONTHS),
            'electric_price' => self::ELECTRIC_PRICE,
            'water_price' => self::WATER_PRICE,
            'services' => ContractDocumentService::DEFAULT_SERVICES,
            'payment_day' => self::DEFAULT_PAYMENT_DAY,
            'payment_method' => ContractDocumentService::DEFAULT_PAYMENT_METHOD,
            'submitted_at' => ContractDocumentStatus::isDraft($status) ? null : $signed->copy()->setTime(10, 0),
            'approved_at' => $approved ? $signed->copy()->setTime(18, 30) : null,
            'created_by' => $this->admin->id
        ], $signed->copy()->setTime(9, 0));

        $document->update(['code' => sprintf('%03d/%d/%s', $document->id, $signed->year, ContractDocumentService::CODE_SUFFIX)]);
        $this->contracts[$key]['document'] = $document;
    }

    /**
     * Chốt điện nước từng tháng cho mọi phòng có người ở; chỉ số liền mạch theo từng đồng hồ.
     *
     * @return void
     */
    private function seedReadings(): void
    {
        foreach ($this->rooms as $roomName => $room) {
            // Tính cả tháng hiện tại: chỉ số đã chốt tới hôm nay để trang Thu tiền / Tổng quan kỳ hiện tại không trống.
            for ($offset = self::FIRST_OFFSET; $offset <= 0; $offset++) {
                $occupancy = $this->occupancy($roomName, $offset);
                if (!$occupancy) {
                    continue;
                }

                $period = $this->monthStart($offset)->format(MeterReading::PERIOD_FORMAT);
                $takenAt = min($this->monthStart($offset + 1), $this->today->copy())->setTime(8, 0);
                $unread = $offset === 0 ? (self::UNREAD_CURRENT[$roomName] ?? []) : [];
                foreach (array_diff([MeterType::Electric->value, MeterType::Water->value], $unread) as $type) {
                    $this->readings[$roomName][$period][$type] = $this->readMeter($roomName, $type, $period, $offset, $occupancy, $takenAt);
                }
            }
        }
    }

    /**
     * @param string $roomName
     * @param string $type
     * @param string $period
     * @param int $offset
     * @param array{persons: int, fraction: float} $occupancy
     * @param Carbon $takenAt
     * @return array{0: float, 1: float} chỉ số [trước, sau]
     */
    private function readMeter(string $roomName, string $type, string $period, int $offset, array $occupancy, Carbon $takenAt): array
    {
        $month = (int) substr($period, 5, 2);
        $jitter = mt_rand(850, 1150) / 1000;
        $usage = $type === MeterType::Electric->value
            ? max(5, (int) round((self::ELECTRIC_BASE + self::ELECTRIC_PER_PERSON * $occupancy['persons']) * self::SEASON[$month] * $jitter * $occupancy['fraction']))
            : max(1, (int) round(self::WATER_PER_PERSON * $occupancy['persons'] * $jitter * $occupancy['fraction']));

        $state = &$this->meterState[$roomName][$type];
        $newLast = round($state['last'] + $usage, 3);
        $reading = $this->saveReading($state['meter'], $period, $state['last'], $newLast, $takenAt);
        $state['last'] = $newLast;

        return $reading;
    }

    /**
     * @param RoomMeter $meter
     * @param string $period
     * @param float|int $previous
     * @param float|int $reading
     * @param Carbon $takenAt
     * @return array{0: float, 1: float}
     */
    private function saveReading(RoomMeter $meter, string $period, float|int $previous, float|int $reading, Carbon $takenAt): array
    {
        $this->create(MeterReading::class, [
            'room_meter_id' => $meter->id,
            'period' => $period,
            'previous_reading' => $previous,
            'reading' => $reading,
            'consumption' => round($reading - $previous, 3),
            'created_by' => $this->admin->id
        ], $takenAt);

        return [(float) $previous, (float) $reading];
    }

    /**
     * Phiếu thu mỗi hợp đồng mỗi kỳ, công thức giống InvoiceService (ở lẻ tính theo ngày, điện nước theo chỉ số chốt).
     *
     * @return void
     */
    private function buildInvoiceSpecs(): void
    {
        foreach ($this->contracts as $key => $entry) {
            if (($entry['spec']['document'] ?? 'approved') !== 'approved') {
                continue;
            }

            $lastOffset = isset(self::UNREAD_CURRENT[$entry['spec']['room']]) ? self::LAST_OFFSET : 0;
            for ($offset = self::FIRST_OFFSET; $offset <= $lastOffset; $offset++) {
                if (!$this->overlaps($entry, $offset)) {
                    continue;
                }

                $spec = $this->invoiceSpec($key, $offset);
                $spec['payments'] = $this->planPayments($entry['spec'], $spec, $offset);
                $this->invoiceSpecs[] = $spec;
            }
        }
    }

    /**
     * @param string $key
     * @param int $offset
     * @return array<string, mixed>
     */
    private function invoiceSpec(string $key, int $offset): array
    {
        $entry = $this->contracts[$key];
        $document = $entry['document'];
        $room = $entry['room'];
        $periodStart = $this->monthStart($offset);
        $periodEnd = $periodStart->copy()->endOfMonth()->startOfDay();
        $from = $entry['start']->greaterThan($periodStart) ? $entry['start']->copy() : $periodStart->copy();
        $to = $entry['ended'] && $entry['ended']->lessThan($periodEnd) ? $entry['ended']->copy() : $periodEnd->copy();
        $period = $periodStart->format(MeterReading::PERIOD_FORMAT);

        $items = [$this->rentItem($document->rent, $from, $to, $periodStart, $periodEnd)];
        foreach ([MeterType::Electric, MeterType::Water] as $type) {
            [$previous, $reading] = $this->readings[$room->name][$period][$type->value];
            $detail = 'Chỉ số '.$this->trim($previous).' → '.$this->trim($reading);
            $isElectric = $type === MeterType::Electric;
            $items[] = $this->item($type->value, 'Tiền '.($isElectric ? 'điện' : 'nước'), $detail, round($reading - $previous, 3), $isElectric ? 'kWh' : 'm³', $isElectric ? $document->electric_price : $document->water_price);
        }
        foreach ($document->services as $service) {
            $perPerson = mb_stripos($service['unit'], 'người') !== false;
            $items[] = $this->item(InvoiceItemType::Service->value, $service['name'], null, $perPerson ? count($entry['people']) : 1, $service['unit'], $service['amount']);
        }

        $endedInPeriod = $entry['ended'] && $entry['ended']->lessThanOrEqualTo($periodEnd);
        $nextMonth = $periodEnd->copy()->addDay();
        $due = $endedInPeriod ? $entry['ended']->copy() : $nextMonth->copy()->day(min($document->payment_day, $nextMonth->daysInMonth));
        $issuedAt = $endedInPeriod ? $entry['ended']->copy()->setTime(17, 0) : $nextMonth->copy()->addDays(mt_rand(0, 2))->setTime(9, 0);
        if ($offset === 0) {
            $issuedAt = min($nextMonth, $this->today)->copy()->setTime(9, 0);
        }

        return [
            'contract' => $key, 'period' => $period, 'offset' => $offset, 'room' => $room->name, 'start' => $from, 'end' => $to, 'due' => $due,
            'issued_at' => $issuedAt, 'items' => $items, 'total' => array_sum(array_column($items, 'amount')), 'payments' => []
        ];
    }

    /**
     * @param int $rent
     * @param Carbon $from
     * @param Carbon $to
     * @param Carbon $periodStart
     * @param Carbon $periodEnd
     * @return array<string, mixed>
     */
    private function rentItem(int $rent, Carbon $from, Carbon $to, Carbon $periodStart, Carbon $periodEnd): array
    {
        if ($from->equalTo($periodStart) && $to->equalTo($periodEnd)) {
            return $this->item(InvoiceItemType::Rent->value, 'Tiền phòng', null, 1, 'tháng', $rent);
        }

        $days = (int) $from->diffInDays($to) + 1;
        $detail = "{$days}/{$periodStart->daysInMonth} ngày (".$from->format('d/m').' - '.$to->format('d/m').')';

        return $this->item(InvoiceItemType::Rent->value, 'Tiền phòng', $detail, 1, 'tháng', (int) round($rent * $days / $periodStart->daysInMonth));
    }

    /**
     * Khách trả đủ trong vài ngày sau khi có phiếu. Chỉ phiếu ở kỳ `unpaid` của hợp đồng là chưa thu, hoặc còn thiếu `remaining`.
     *
     * @param array<string, mixed> $contractSpec
     * @param array<string, mixed> $spec
     * @param int $offset
     * @return array<int, array<string, mixed>>
     */
    private function planPayments(array $contractSpec, array $spec, int $offset): array
    {
        if ($offset === ($contractSpec['unpaid'] ?? null)) {
            return isset($contractSpec['remaining'])
                ? [['amount' => $spec['total'] - $contractSpec['remaining'], 'paid_at' => $spec['issued_at']->copy()->startOfDay(), 'method' => $this->pickMethod($contractSpec['method']), 'note' => null]]
                : [];
        }
        if ($offset === 0 && !empty($contractSpec['sepay'])) {
            return [['amount' => $spec['total'], 'paid_at' => $this->today->copy(), 'method' => PaymentMethod::Transfer->value,
                'note' => 'SePay tự động, mã GD '.self::SEPAY_REFERENCE, 'external_ref' => 'sepay:ref:'.self::SEPAY_REFERENCE]];
        }

        // Phiếu cuối của hợp đồng đã trả phòng (hạn = ngày trả) thu ngay hôm đó, không trễ hơn ngày tất toán.
        $issuedDay = $spec['issued_at']->copy()->startOfDay();
        $paidAt = $issuedDay->copy()->addDays(mt_rand(0, min(3, max(0, (int) $issuedDay->diffInDays($spec['due'], false)))));

        return [['amount' => $spec['total'], 'paid_at' => min($paidAt, $this->today->copy()), 'method' => $this->pickMethod($contractSpec['method'] ?? 'mixed'), 'note' => null]];
    }

    /**
     * Tất toán cọc của khách đã trả phòng: hết nợ, trừ hư hỏng, còn lại hoàn.
     *
     * @return void
     */
    private function buildSettlements(): void
    {
        foreach ($this->contracts as $key => $entry) {
            if (!$entry['ended']) {
                continue;
            }

            $deposit = (int) $entry['document']->deposit;
            $damage = $entry['spec']['damage'];
            $this->contracts[$key]['settlement'] = [
                'contract_id' => $entry['model']->id,
                'deposit_amount' => $deposit,
                'debt_deducted' => 0,
                'damage_amount' => $damage,
                'damage_deducted' => $damage,
                'damage_note' => $entry['spec']['damage_note'],
                'refund_amount' => $deposit - $damage,
                'shortfall' => 0,
                'settled_at' => $entry['ended']->copy()->addDays(2)->setTime(10, 0),
                'settled_by' => $this->admin->id
            ];
        }
    }

    /**
     * Ghi phiếu thu theo thứ tự kỳ (mã HD theo id) rồi biên lai theo ngày thu (mã PT theo id), cuối cùng biên bản tất toán.
     *
     * @return void
     */
    private function persistBilling(): void
    {
        usort($this->invoiceSpecs, fn ($a, $b) => [$a['period'], $a['room']] <=> [$b['period'], $b['room']]);

        $payments = [];
        foreach ($this->invoiceSpecs as &$spec) {
            $contract = $this->contracts[$spec['contract']]['model'];
            $paid = array_sum(array_column($spec['payments'], 'amount'));
            $createdAt = $spec['issued_at'];

            $invoice = $this->create(Invoice::class, [
                'contract_id' => $contract->id,
                'room_id' => $contract->room_id,
                'period' => $spec['period'],
                'period_start' => $spec['start']->toDateString(),
                'period_end' => $spec['end']->toDateString(),
                'due_date' => $spec['due']->toDateString(),
                'status' => ($paid >= $spec['total'] ? InvoiceStatus::Paid : InvoiceStatus::Issued)->value,
                'total' => $spec['total'],
                'paid_amount' => $paid,
                'issued_at' => $spec['issued_at'],
                'created_by' => $this->admin->id
            ], $createdAt);
            $invoice->update(['code' => 'HD'.str_replace('-', '', $spec['period']).'-'.str_pad((string) $invoice->id, 4, '0', STR_PAD_LEFT)]);
            $spec['id'] = $invoice->id;

            foreach ($spec['items'] as $sort => $item) {
                $this->create(InvoiceItem::class, $item + ['invoice_id' => $invoice->id, 'sort' => $sort], $createdAt);
            }
            foreach ($spec['payments'] as $payment) {
                $payments[] = $payment + ['invoice_id' => $invoice->id, 'contract_id' => $contract->id];
            }
        }
        unset($spec);

        usort($payments, fn ($a, $b) => [$a['paid_at']->timestamp, $a['invoice_id']] <=> [$b['paid_at']->timestamp, $b['invoice_id']]);
        foreach ($payments as $payment) {
            $at = $payment['paid_at']->copy()->setTime(mt_rand(8, 20), mt_rand(0, 59));
            $row = $this->create(Payment::class, [
                'invoice_id' => $payment['invoice_id'],
                'contract_id' => $payment['contract_id'],
                'amount' => $payment['amount'],
                'method' => $payment['method'],
                'paid_at' => $payment['paid_at']->toDateString(),
                'note' => $payment['note'],
                'external_ref' => $payment['external_ref'] ?? null,
                'received_by' => isset($payment['external_ref']) ? null : $this->admin->id
            ], $at);
            $row->update(['code' => 'PT'.str_pad((string) $row->id, 6, '0', STR_PAD_LEFT)]);
        }

        foreach ($this->contracts as $entry) {
            if (isset($entry['settlement'])) {
                $this->create(DepositSettlement::class, $entry['settlement'], $entry['settlement']['settled_at']);
            }
        }
    }

    /**
     * Nhật ký nhắc nợ như lịch tự động đã chạy: sắp đến hạn, quá hạn theo từng tuần, hợp đồng sắp hết hạn. Chỉ gửi cho chủ hộ có email.
     *
     * @return void
     */
    private function seedReminders(): void
    {
        foreach ($this->invoiceSpecs as $spec) {
            $entry = $this->contracts[$spec['contract']];
            $primary = $entry['people'][0];
            if (array_sum(array_column($spec['payments'], 'amount')) >= $spec['total']) {
                continue;
            }

            $code = Invoice::query()->whereKey($spec['id'])->value('code');
            $overdueDays = (int) $spec['due']->diffInDays($this->today, false);
            if ($overdueDays >= -ReminderService::DUE_SOON_DAYS) {
                $this->remind(ReminderType::DueSoon, "due_soon:{$spec['id']}", $entry, $primary, $spec['id'], "Phiếu thu {$code} sắp đến hạn", $spec['due']->copy()->subDays(ReminderService::DUE_SOON_DAYS));
            }
            for ($bucket = 0; $overdueDays > 0 && $bucket <= intdiv($overdueDays - 1, ReminderService::OVERDUE_REPEAT_DAYS); $bucket++) {
                $lateDays = 1 + $bucket * ReminderService::OVERDUE_REPEAT_DAYS;
                $this->remind(ReminderType::Overdue, "overdue:{$spec['id']}:{$bucket}", $entry, $primary, $spec['id'], "Phiếu thu {$code} đã quá hạn {$lateDays} ngày", $spec['due']->copy()->addDays($lateDays));
            }
        }

        foreach ($this->contracts as $entry) {
            $end = $entry['model']->end_date;
            $primary = $entry['people'][0];
            if ($entry['ended'] || !$end) {
                continue;
            }
            foreach (ReminderService::EXPIRING_DAYS as $days) {
                $sentAt = $end->copy()->subDays($days);
                if ($sentAt->lessThanOrEqualTo($this->today)) {
                    $this->remind(ReminderType::ContractExpiring, "contract_expiring:{$entry['model']->id}:{$end->format('Ymd')}:{$days}", $entry, $primary, null, "Hợp đồng phòng {$entry['room']->name} sắp hết hạn", $sentAt);
                }
            }
        }
    }

    /**
     * @param ReminderType $type
     * @param string $key
     * @param array<string, mixed> $entry
     * @param Tenant $tenant
     * @param int|null $invoiceId
     * @param string $subject
     * @param Carbon $sentAt
     * @return void
     */
    private function remind(ReminderType $type, string $key, array $entry, Tenant $tenant, ?int $invoiceId, string $subject, Carbon $sentAt): void
    {
        $this->create(Reminder::class, [
            'dedupe_key' => $key,
            'type' => $type->value,
            'invoice_id' => $invoiceId,
            'contract_id' => $entry['model']->id,
            'tenant_id' => $tenant->id,
            'channel' => Reminder::CHANNEL_EMAIL,
            'recipient' => $tenant->email,
            'status' => Reminder::STATUS_SENT,
            'subject' => $subject
        ], $sentAt->copy()->setTime(8, 0));
    }

    /**
     * @return void
     */
    private function syncRoomStatus(): void
    {
        foreach ($this->rooms as $room) {
            $active = Contract::query()->where('room_id', $room->id)->where('status', ContractStatus::Active->value)->exists();
            $maintenance = $room->name === self::MAINTENANCE_ROOM;
            $room->update([
                'status' => ($active ? RoomStatus::Occupied : ($maintenance ? RoomStatus::Maintenance : RoomStatus::Vacant))->value,
                'note' => $maintenance ? 'Đang sửa chống thấm trần, dự kiến xong đầu tháng sau.' : null
            ]);
        }
    }

    /**
     * @return void
     */
    private function seedPaymentAccount(): void
    {
        PaymentAccount::query()->firstOrCreate(['property_id' => null], [
            'provider_code' => 'TPB', 'account_number' => '10001234567', 'account_name' => 'PHAM VAN HUNG'
        ]);
    }

    /**
     * Khách đã có hồ sơ nhưng chưa ở phòng nào, để demo cho thuê phòng trống mà không phải nhập hồ sơ.
     *
     * @return void
     */
    private function seedProspect(): void
    {
        $this->makeTenant(['Phùng Thu Trang', '1999-11-03', 'F', 'Hải Phòng', 'Lễ tân khách sạn', 'chuho13@gmail.com'], $this->today);
    }

    /**
     * @param array<int, mixed> $person [tên, ngày sinh, giới tính M/F, tỉnh, nghề, email|null]
     * @param Carbon $since ngày bắt đầu ở, hồ sơ được tạo / duyệt quanh mốc này
     * @return Tenant
     */
    private function makeTenant(array $person, Carbon $since): Tenant
    {
        [$name, $birth, $gender, $province, $job, $email] = $person;
        $this->personSeq++;
        $year = (int) substr($birth, 0, 4);
        $genderDigit = ($year >= 2000 ? 2 : 0) + ($gender === 'F' ? 1 : 0);
        $issued = Carbon::parse($birth)->addYears(14);

        return $this->create(Tenant::class, [
            'user_id' => null,
            'full_name' => $name,
            'phone' => sprintf('09%08d', 31000000 + $this->personSeq * 1731),
            'email' => $email,
            'date_of_birth' => $birth,
            'gender' => $gender === 'F' ? 'female' : 'male',
            'id_number' => sprintf('%03d%d%02d%06d', self::PROVINCE_CODES[$province], $genderDigit, $year % 100, $this->personSeq * 7919 % 1000000),
            'id_issued_date' => $issued->toDateString(),
            'id_issued_place' => 'Cục Cảnh sát QLHC về TTXH',
            'permanent_address' => self::ADDRESSES[$province][$this->personSeq % count(self::ADDRESSES[$province])],
            'occupation' => $job,
            'info_status' => TenantInfoStatus::Verified->value,
            'info_verified_at' => $since->copy()->addDay()->setTime(10, 0),
            'info_verified_by' => $this->admin->id
        ], $since->copy()->subDays(3)->setTime(9, 0), $since->copy()->addDay()->setTime(10, 0));
    }

    /**
     * @param Tenant $tenant
     * @return array<string, mixed>
     */
    private function party(Tenant $tenant): array
    {
        return [
            'full_name' => $tenant->full_name,
            'date_of_birth' => $tenant->date_of_birth?->toDateString(),
            'id_number' => $tenant->id_number,
            'id_issued_date' => $tenant->id_issued_date?->toDateString(),
            'id_issued_place' => $tenant->id_issued_place,
            'permanent_address' => $tenant->permanent_address,
            'phone' => $tenant->phone
        ];
    }

    /**
     * Số người và tỷ lệ số ngày ở trong tháng (hợp đồng bắt đầu / kết thúc giữa tháng thì điện nước ít hơn).
     *
     * @param string $roomName
     * @param int $offset
     * @return array{persons: int, fraction: float}|null null nếu phòng trống cả tháng
     */
    private function occupancy(string $roomName, int $offset): ?array
    {
        $monthStart = $this->monthStart($offset);
        $monthEnd = min($monthStart->copy()->endOfMonth()->startOfDay(), $this->today->copy());

        foreach ($this->contracts as $entry) {
            if ($entry['room']->name !== $roomName || !$this->overlaps($entry, $offset)) {
                continue;
            }
            $from = $entry['start']->greaterThan($monthStart) ? $entry['start'] : $monthStart;
            $to = $entry['ended'] && $entry['ended']->lessThan($monthEnd) ? $entry['ended'] : $monthEnd;

            return [
                'persons' => count($entry['people']),
                'fraction' => ((int) $from->diffInDays($to) + 1) / $monthStart->daysInMonth
            ];
        }

        return null;
    }

    /**
     * @param array<string, mixed> $entry
     * @param int $offset
     * @return bool
     */
    private function overlaps(array $entry, int $offset): bool
    {
        $monthStart = $this->monthStart($offset);

        return $entry['start']->lessThanOrEqualTo($monthStart->copy()->endOfMonth()) && (!$entry['ended'] || $entry['ended']->greaterThanOrEqualTo($monthStart));
    }

    /**
     * @param string $preference transfer|cash|mixed
     * @return string
     */
    private function pickMethod(string $preference): string
    {
        $transferShare = ['transfer' => 100, 'cash' => 0, 'mixed' => 65][$preference];

        return mt_rand(1, 100) <= $transferShare ? PaymentMethod::Transfer->value : PaymentMethod::Cash->value;
    }

    /**
     * @param string $type
     * @param string $description
     * @param string|null $detail
     * @param float|int $quantity
     * @param string|null $unit
     * @param int $unitPrice
     * @return array<string, mixed>
     */
    private function item(string $type, string $description, ?string $detail, float|int $quantity, ?string $unit, int $unitPrice): array
    {
        return [
            'type' => $type, 'description' => $description, 'detail' => $detail, 'quantity' => $quantity, 'unit' => $unit,
            'unit_price' => $unitPrice, 'amount' => (int) round($quantity * $unitPrice)
        ];
    }

    /**
     * @param float $value
     * @return string
     */
    private function trim(float $value): string
    {
        return rtrim(rtrim(number_format($value, 3, '.', ''), '0'), '.');
    }

    /**
     * @param int $offset
     * @return Carbon ngày đầu của tháng (offset 0 = kỳ hiện tại)
     */
    private function monthStart(int $offset): Carbon
    {
        return $this->currentMonth->copy()->addMonthsNoOverflow($offset);
    }

    /**
     * @param array{0: int, 1: int}|int|string $point [offset tháng, ngày] | số ngày so với hôm nay | 'recent' (hợp đồng mới ký)
     * @return Carbon
     */
    private function at(array|int|string $point): Carbon
    {
        if ($point === 'recent') {
            return $this->today->isSameMonth($this->currentMonth) ? $this->today->copy()->subDays(self::RECENT_DAYS) : $this->at([0, self::RECENT_FALLBACK_DAY]);
        }
        if (is_int($point)) {
            return $this->today->copy()->addDays($point);
        }

        $month = $this->monthStart($point[0]);

        return $month->copy()->day(min($point[1], $month->daysInMonth));
    }

    /**
     * Tạo bản ghi với mốc created_at / updated_at lịch sử thay vì "bây giờ".
     *
     * @param class-string<Model> $class
     * @param array<string, mixed> $attributes
     * @param Carbon|null $createdAt
     * @param Carbon|null $updatedAt
     * @return Model
     */
    private function create(string $class, array $attributes, ?Carbon $createdAt = null, ?Carbon $updatedAt = null): Model
    {
        $model = new $class;
        $model->forceFill($attributes);
        if ($createdAt) {
            $model->forceFill(['created_at' => $createdAt, 'updated_at' => $updatedAt ?? $createdAt]);
        }
        $model->save();

        return $model;
    }

    /**
     * Hợp đồng của từng phòng, mốc thời gian theo at(). Khách: [tên, ngày sinh, M/F, tỉnh, nghề, email]; người đầu tiên là chủ hộ.
     * document: bỏ trống = đã duyệt, 'draft' hoặc NO_DOCUMENT. unpaid: đúng một kỳ chưa thu (offset), remaining: kỳ đó đã trả gần đủ, chỉ còn thiếu số này, sepay: kỳ hiện tại trả qua SePay.
     *
     * @return array<string, array<string, mixed>>
     */
    private function scenario(): array
    {
        return [
            // Còn thiếu 50.000 đ, để chuyển khoản thật bằng mã QR lúc demo.
            'a101' => [
                'room' => 'A101', 'start' => [-15, 1], 'method' => 'transfer', 'unpaid' => 0, 'remaining' => self::LIVE_TRANSFER_AMOUNT,
                'people' => [
                    ['Nguyễn Văn An', '1995-05-20', 'M', 'Hà Nội', 'Nhân viên văn phòng', 'chuho1@gmail.com'],
                    ['Trần Thị Bích', '1996-08-02', 'F', 'Hà Nội', 'Kế toán', null]
                ]
            ],
            // Quá hạn đúng một phiếu, là phiếu gần nhất.
            'a102' => [
                'room' => 'A102', 'start' => [-11, 11], 'unpaid' => -1,
                'people' => [
                    ['Lê Văn Cường', '1992-03-10', 'M', 'Nam Định', 'Thợ điện', 'chuho3@gmail.com'],
                    ['Nguyễn Thị Dung', '1993-09-05', 'F', 'Nam Định', 'Buôn bán nhỏ', null]
                ]
            ],
            'a103' => [
                'room' => 'A103', 'start' => [-8, 15], 'method' => 'transfer',
                'people' => [['Đặng Thu Hà', '1994-02-14', 'F', 'Hải Phòng', 'Nhân viên ngân hàng', 'chuho4@gmail.com']]
            ],
            'a201' => [
                'room' => 'A201', 'start' => [-14, 1], 'method' => 'transfer', 'sepay' => true,
                'people' => [['Vũ Thị Hoa', '1990-04-12', 'F', 'Thái Bình', 'Giáo viên', 'chuho5@gmail.com']]
            ],
            // Đã trả phòng và tất toán xong, phòng đang trống.
            'a202' => [
                'room' => 'A202', 'start' => [-10, 1], 'ended' => [-3, 31], 'method' => 'transfer', 'damage' => 300000, 'damage_note' => 'Hỏng khóa cửa phòng.',
                'people' => [['Vũ Đức Anh', '1999-10-09', 'M', 'Nghệ An', 'Nhân viên bán hàng', 'chuho14@gmail.com']]
            ],
            'a301' => [
                'room' => 'A301', 'start' => [-13, 1], 'method' => 'transfer',
                'people' => [
                    ['Đinh Công Minh', '1993-01-26', 'M', 'Hà Nam', 'Kỹ sư phần mềm', 'chuho6@gmail.com'],
                    ['Hồ Thị Phương', '1994-06-17', 'F', 'Hà Nam', 'Nhân viên marketing', null]
                ]
            ],
            // Khách vừa vào, chưa lập hợp đồng.
            'a302' => [
                'room' => 'A302', 'start' => 'recent', 'end' => [12, 28], 'document' => self::NO_DOCUMENT,
                'people' => [['Tạ Đình Phong', '1997-09-14', 'M', 'Bắc Giang', 'Đầu bếp', 'chuho7@gmail.com']]
            ],
            // Phòng của mạch demo chính: hợp đồng nháp đã nhập đủ, chỉ còn thiếu chỉ số điện (đọc từ ảnh).
            'a303' => [
                'room' => 'A303', 'start' => [0, 1], 'end' => [11, 31], 'document' => 'draft',
                'extra_terms' => 'Bên B được nuôi một mèo, tự chịu chi phí vệ sinh khi trả phòng.',
                'people' => [
                    ['Kiều Anh Tuấn', '1986-11-11', 'M', 'Nam Định', 'Chủ cửa hàng tạp hóa', 'chuho2@gmail.com'],
                    ['Lê Mai Hương', '1988-02-23', 'F', 'Nam Định', 'Buôn bán nhỏ', null]
                ]
            ],
            'b101' => [
                'room' => 'B101', 'start' => [-9, 1],
                'people' => [
                    ['Trịnh Quốc Bảo', '1989-09-19', 'M', 'Bắc Giang', 'Kinh doanh online', 'chuho8@gmail.com'],
                    ['Bùi Thị Lan', '1991-03-03', 'F', 'Bắc Giang', 'Nội trợ', null]
                ]
            ],
            // Sắp hết hạn, để demo trả phòng. Cọc 2 tháng nên trừ phiếu cuối xong vẫn còn hoàn.
            'b102' => [
                'room' => 'B102', 'start' => [-12, 15], 'end' => 5, 'deposit_months' => 2, 'method' => 'transfer', 'unpaid' => 0,
                'people' => [
                    ['Ngô Thị Mai', '2003-05-27', 'F', 'Thanh Hóa', 'Sinh viên', 'chuho9@gmail.com'],
                    ['Lý Khánh Linh', '2003-08-16', 'F', 'Thanh Hóa', 'Sinh viên', null]
                ]
            ],
            'b201' => [
                'room' => 'B201', 'start' => [-10, 1], 'method' => 'cash',
                'people' => [
                    ['Đỗ Văn Hải', '1987-04-04', 'M', 'Nam Định', 'Thợ xây', 'chuho10@gmail.com'],
                    ['Trần Thị Yến', '1989-10-21', 'F', 'Nam Định', 'Buôn bán nhỏ', null]
                ]
            ],
            'b202' => [
                'room' => 'B202', 'start' => [-6, 1], 'method' => 'transfer',
                'people' => [['Cao Thị Thanh', '1997-12-12', 'F', 'Hà Nội', 'Nhân viên spa', 'chuho11@gmail.com']]
            ],
            'b203' => [
                'room' => 'B203', 'start' => [-5, 1],
                'people' => [
                    ['Mai Xuân Trường', '1996-03-28', 'M', 'Thái Bình', 'Nhân viên IT', 'chuho12@gmail.com'],
                    ['Lương Thị Hoa', '1997-07-07', 'F', 'Thái Bình', 'Thiết kế đồ họa', null]
                ]
            ]
        ];
    }
}
