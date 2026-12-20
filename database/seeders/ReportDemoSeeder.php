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
use App\Services\Manage\ReminderService;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Dữ liệu mẫu giống hệ thống đã chạy gần một năm để xem báo cáo: 15 phòng, 15 hợp đồng (đang ở, đã trả phòng, đổi phòng,
 * sắp hết hạn, chờ duyệt), chốt điện nước + phiếu thu + biên lai từng tháng, nợ quá hạn, thu nhiều đợt, phiếu hủy, tất toán cọc, nhắc nợ.
 * Mọi mốc thời gian tính theo "tháng hiện tại" (offset 0) nên chạy lúc nào cũng ra 11 kỳ gần nhất.
 * Chạy: php artisan migrate:fresh --seed --seeder=ReportDemoSeeder
 */
class ReportDemoSeeder extends Seeder
{
    /** Kỳ đầu / cuối được lập phiếu (offset so với tháng hiện tại): 11 kỳ gần nhất, kỳ hiện tại chưa chốt. */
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

    /** Thay đồng hồ điện phòng 101 giữa kỳ: [offset tháng, ngày]. */
    private const METER_REPLACEMENT = ['room' => 'A101', 'type' => 'electric', 'at' => [-4, 12]];

    private const INSTALLMENT_FIRST_RATIO = 0.5;

    /** Phòng chưa chốt chỉ số tháng hiện tại, để demo nhập chỉ số và lập phiếu thu ngay trên màn hình. */
    private const UNREAD_CURRENT_ROOMS = ['A301', 'B101'];

    /** Mật khẩu chung của mọi tài khoản mẫu; tuổi tối thiểu để được cấp tài khoản. */
    private const ACCOUNT_PASSWORD = 'password';

    private const ADULT_AGE = 18;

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

    private User $admin;

    private int $personSeq = 0;

    /** @var array<string, Room> */
    private array $rooms = [];

    /** @var array<string, array<string, array{meter: RoomMeter, last: float}>> room name => type => meter đang dùng */
    private array $meterState = [];

    /** @var array<string, array<string, array<string, array<int, array{0: float, 1: float}>>>> room => period => type => [[trước, sau]] */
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
                    'furniture' => $this->furnitureFor($type, $index),
                    'base_rent' => $rent,
                    'status' => RoomStatus::Vacant->value
                ], $this->today->copy()->subYears(2));
                $room->setRelation('property', $property);
                $this->rooms[$name] = $room;
                $index++;

                foreach ([MeterType::Electric->value => [0, mt_rand(800, 3000)], MeterType::Water->value => [1, mt_rand(400, 2200) / 10]] as $meterType => [$decimals, $initial]) {
                    $meter = $this->create(RoomMeter::class, [
                        'room_id' => $room->id,
                        'type' => $meterType,
                        'integer_digits' => 5,
                        'decimal_digits' => $decimals,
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
     * Mỗi hợp đồng: khách, liên kết ở, văn bản hợp đồng (bản duyệt hoặc chờ duyệt).
     *
     * @return void
     */
    private function seedContracts(): void
    {
        $tenantsByKey = [];

        foreach ($this->scenario() as $key => $spec) {
            $room = $this->rooms[$spec['room']];
            $start = $this->at($spec['start']);
            $ended = isset($spec['ended']) ? $this->at($spec['ended']) : null;
            $contract = $this->create(Contract::class, [
                'room_id' => $room->id,
                'previous_contract_id' => isset($spec['prev']) ? $this->contracts[$spec['prev']]['model']->id : null,
                'start_date' => $start->toDateString(),
                'end_date' => isset($spec['end']) ? $this->at($spec['end'])->toDateString() : null,
                'ended_at' => $ended?->toDateString(),
                'status' => ($ended ? ContractStatus::Ended : ContractStatus::Active)->value,
                'note' => $spec['note'] ?? null
            ], $start->copy()->subDays(2), $ended);

            $people = [];
            foreach ($spec['people'] ?? $this->contracts[$spec['same_people_as']]['spec']['people'] as $position => $person) {
                $tenant = $tenantsByKey[$person[0]] ??= $this->makeTenant($person, $start);
                $options = $person[6] ?? [];
                $joined = isset($options['joined']) ? $this->at($options['joined']) : $start->copy();
                $left = isset($options['left']) ? $this->at($options['left']) : $ended?->copy();
                $pending = !empty($options['pending']);
                $this->create(ContractTenant::class, [
                    'contract_id' => $contract->id,
                    'tenant_id' => $tenant->id,
                    'is_primary' => $position === 0,
                    'approval_status' => ($pending ? MemberApproval::Pending : MemberApproval::Approved)->value,
                    'joined_at' => $joined->toDateString(),
                    'left_at' => $left?->toDateString(),
                    'created_by' => $this->admin->id
                ], $joined);
                $people[] = ['tenant' => $tenant, 'pending' => $pending, 'joined' => $joined, 'left' => $left, 'options' => $options];
            }

            $this->contracts[$key] = ['model' => $contract, 'spec' => $spec, 'people' => $people, 'room' => $room, 'start' => $start, 'ended' => $ended];
            $this->makeDocument($key);
        }
    }

    /**
     * Tài khoản đăng nhập (mật khẩu `password`, email tạo từ tên) cho người lớn đang ở và đã được duyệt: chủ hộ → Owner, còn lại → Member.
     * Bỏ qua người có option no_account (để demo "cấp tài khoản"); option blocked là khách đã trả phòng bị khóa tài khoản.
     *
     * @return void
     */
    private function seedAccounts(): void
    {
        foreach ($this->contracts as $entry) {
            foreach ($entry['people'] as $position => $person) {
                $tenant = $person['tenant'];
                $blocked = !empty($person['options']['blocked']);
                $eligible = $entry['ended'] ? $blocked : !$person['pending'] && empty($person['options']['no_account']);
                if (!$eligible || $tenant->user_id || $tenant->date_of_birth->diffInYears($this->today) < self::ADULT_AGE) {
                    continue;
                }

                $user = $this->create(User::class, [
                    'name' => $tenant->full_name,
                    'email' => $tenant->email ?? $this->emailFromName($tenant->full_name),
                    'phone' => $tenant->phone,
                    'password' => self::ACCOUNT_PASSWORD,
                    'role' => ($position === 0 ? UserRole::Owner : UserRole::Member)->value,
                    'status' => ($blocked ? UserStatus::Blocked : UserStatus::Active)->value,
                    'must_change_password' => false
                ], $entry['start']->copy()->addDay()->setTime(11, 0));

                $tenant->timestamps = false;
                $tenant->update(['user_id' => $user->id]);
            }
        }
    }

    /**
     * Email kiểu "tên.họ" (Bùi Thị Lan → lan.bui@example.com).
     *
     * @param string $fullName
     * @return string
     */
    private function emailFromName(string $fullName): string
    {
        $words = explode(' ', $fullName);

        return Str::slug(end($words)).'.'.Str::slug($words[0]).'@example.com';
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
        $pending = ($spec['document'] ?? 'approved') === 'pending';
        $residents = array_values(array_filter($entry['people'], fn ($person) => !$person['pending']));
        $parties = array_map(fn ($person) => $this->party($person['tenant']), $residents);
        $members = array_map(fn ($party) => array_intersect_key($party, array_flip(ContractDocumentService::MEMBER_FIELDS)), array_slice($parties, 1));
        $signed = $entry['start']->copy()->subDays(1);
        $rent = (int) $room->base_rent;
        $snapshot = [
            'tenant' => $parties[0],
            'members' => $members,
            'property_address' => $room->property->address,
            'room_name' => $room->name,
            'room_area' => $room->area,
            'max_occupants' => count($residents),
            'equipment_items' => $room->furniture
        ];
        $profile = [];
        foreach ($parties[0] as $field => $value) {
            $profile['tenant.'.$field] = $value;
        }

        $document = $this->create(ContractDocument::class, $snapshot + [
            'contract_id' => $entry['model']->id,
            'code' => (string) $entry['model']->id,
            'status' => ($pending ? ContractDocumentStatus::Pending : ContractDocumentStatus::Approved)->value,
            'signed_date' => $signed->toDateString(),
            'signed_place' => $room->property->address,
            'start_date' => $entry['start']->toDateString(),
            'end_date' => $entry['model']->end_date?->toDateString(),
            'landlord' => self::LANDLORD,
            'profile_snapshot' => $profile + array_diff_key($snapshot, ['tenant' => 1]),
            'rent' => $rent,
            'deposit' => $rent * ContractDocumentService::DEFAULT_DEPOSIT_MONTHS,
            'electric_price' => self::ELECTRIC_PRICE,
            'water_price' => self::WATER_PRICE,
            'services' => ContractDocumentService::DEFAULT_SERVICES,
            'payment_day' => $spec['payment_day'] ?? self::DEFAULT_PAYMENT_DAY,
            'payment_method' => ContractDocumentService::DEFAULT_PAYMENT_METHOD,
            'submitted_at' => $pending ? $this->today->copy()->subDays(3)->setTime(15, 20) : $signed->copy()->setTime(10, 0),
            'approved_at' => $pending ? null : $signed->copy()->setTime(18, 30),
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
                if (!$occupancy || ($offset === 0 && in_array($roomName, self::UNREAD_CURRENT_ROOMS, true))) {
                    continue;
                }

                $period = $this->monthStart($offset)->format(MeterReading::PERIOD_FORMAT);
                $takenAt = ($offset < 0 ? $this->monthStart($offset + 1) : $this->today->copy())->setTime(8, 0);
                foreach ([MeterType::Electric->value, MeterType::Water->value] as $type) {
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
     * @return array<int, array{0: float, 1: float}> các đoạn chỉ số [trước, sau] (2 đoạn khi thay đồng hồ giữa kỳ)
     */
    private function readMeter(string $roomName, string $type, string $period, int $offset, array $occupancy, Carbon $takenAt): array
    {
        $month = (int) substr($period, 5, 2);
        $jitter = mt_rand(850, 1150) / 1000;
        $usage = $type === MeterType::Electric->value
            ? max(5, (int) round((self::ELECTRIC_BASE + self::ELECTRIC_PER_PERSON * $occupancy['persons']) * self::SEASON[$month] * $jitter * $occupancy['fraction']))
            : max(0.5, round(self::WATER_PER_PERSON * $occupancy['persons'] * $jitter * $occupancy['fraction'], 1));

        $state = &$this->meterState[$roomName][$type];
        $replacement = self::METER_REPLACEMENT;
        $segments = [];

        if ($replacement['room'] === $roomName && $replacement['type'] === $type && $replacement['at'][0] === $offset) {
            $replacedAt = $this->at($replacement['at']);
            $partial = max(1, (int) round($usage * $replacedAt->day / $replacedAt->daysInMonth));
            $oldFinal = round($state['last'] + $partial, 3);
            $segments[] = $this->saveReading($state['meter'], $period, $state['last'], $oldFinal, $takenAt);
            $state['meter']->update(['replaced_at' => $replacedAt->toDateString()]);

            $newMeter = $this->create(RoomMeter::class, [
                'room_id' => $state['meter']->room_id,
                'type' => $type,
                'integer_digits' => $state['meter']->integer_digits,
                'decimal_digits' => $state['meter']->decimal_digits,
                'initial_reading' => 0,
                'installed_at' => $replacedAt->toDateString()
            ], $replacedAt);
            $rest = max(1, $usage - $partial);
            $segments[] = $this->saveReading($newMeter, $period, 0, $rest, $takenAt);
            $state = ['meter' => $newMeter, 'last' => (float) $rest];

            return $segments;
        }

        $newLast = round($state['last'] + $usage, 3);
        $segments[] = $this->saveReading($state['meter'], $period, $state['last'], $newLast, $takenAt);
        $state['last'] = $newLast;

        return $segments;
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

            for ($offset = self::FIRST_OFFSET; $offset <= self::LAST_OFFSET; $offset++) {
                if (!$this->overlaps($entry, $offset)) {
                    continue;
                }

                $spec = $this->invoiceSpec($key, $offset);
                $voidOffset = $entry['spec']['void_invoice'] ?? null;
                if ($voidOffset === $offset) {
                    $this->invoiceSpecs[] = $this->voidedCopy($spec);
                    $spec['issued_at'] = $spec['issued_at']->copy()->addDay();
                }
                $spec['payments'] = $this->planPayments($entry, $spec, $offset);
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
            $segments = $this->readings[$room->name][$period][$type->value];
            $usage = array_sum(array_map(fn ($segment) => $segment[1] - $segment[0], $segments));
            $detail = 'Chỉ số '.implode(' + ', array_map(fn ($segment) => $this->trim($segment[0]).' → '.$this->trim($segment[1]), $segments));
            $isElectric = $type === MeterType::Electric;
            $items[] = $this->item($type->value, 'Tiền '.($isElectric ? 'điện' : 'nước'), $detail, round($usage, 3), $isElectric ? 'kWh' : 'm³', $isElectric ? $document->electric_price : $document->water_price);
        }
        $persons = $this->countResidents($entry['people'], $from, $to);
        foreach ($document->services as $service) {
            $perPerson = mb_stripos($service['unit'], 'người') !== false;
            $items[] = $this->item(InvoiceItemType::Service->value, $service['name'], null, $perPerson ? max(1, $persons) : 1, $service['unit'], $service['amount']);
        }

        $endedInPeriod = $entry['ended'] && $entry['ended']->lessThanOrEqualTo($periodEnd);
        $nextMonth = $periodEnd->copy()->addDay();
        $due = $endedInPeriod ? $entry['ended']->copy() : $nextMonth->copy()->day(min($document->payment_day, $nextMonth->daysInMonth));
        $issuedAt = $endedInPeriod ? $entry['ended']->copy()->setTime(17, 0) : $nextMonth->copy()->addDays(mt_rand(0, 2))->setTime(9, 0);

        return [
            'contract' => $key, 'period' => $period, 'offset' => $offset, 'room' => $room->name, 'start' => $from, 'end' => $to, 'due' => $due,
            'issued_at' => $issuedAt, 'items' => $items, 'total' => array_sum(array_column($items, 'amount')), 'status' => InvoiceStatus::Issued->value,
            'void_reason' => null, 'payments' => []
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
     * Phiếu lập sai (nhập nhầm chỉ số điện) đã hủy trước khi lập lại đúng.
     *
     * @param array<string, mixed> $spec
     * @return array<string, mixed>
     */
    private function voidedCopy(array $spec): array
    {
        $extraKwh = 40;
        foreach ($spec['items'] as &$item) {
            if ($item['type'] === InvoiceItemType::Electric->value) {
                $item['quantity'] += $extraKwh;
                $item['amount'] = (int) round($item['quantity'] * $item['unit_price']);
            }
        }
        unset($item);

        $spec['total'] = array_sum(array_column($spec['items'], 'amount'));
        $spec['status'] = InvoiceStatus::Void->value;
        $spec['void_reason'] = 'Nhập sai chỉ số điện, hủy để lập lại.';
        $spec['voided_at'] = $spec['issued_at']->copy()->addDay()->setTime(14, 0);

        return $spec;
    }

    /**
     * Hành vi trả tiền theo hồ sơ khách: đúng hạn, trả chậm, chia hai đợt; khoản dự kiến sau hôm nay thì chưa có.
     *
     * @param array<string, mixed> $entry
     * @param array<string, mixed> $spec
     * @param int $offset
     * @return array<int, array<string, mixed>>
     */
    private function planPayments(array $entry, array &$spec, int $offset): array
    {
        $contractSpec = $entry['spec'];
        if (($contractSpec['draft_invoice'] ?? null) === $offset) {
            $spec['status'] = InvoiceStatus::Draft->value;
            $spec['issued_at'] = null;

            return [];
        }
        if ($offset >= ($contractSpec['unpaid_from'] ?? PHP_INT_MAX)) {
            return [];
        }

        $total = $spec['total'];
        $plan = [];
        switch ($contractSpec['profile'] ?? 'punctual') {
            case 'late':
                $plan[] = [$total, $spec['due']->copy()->addDays(mt_rand(2, 18))];
                break;
            case 'installments':
                $first = (int) (round($total * self::INSTALLMENT_FIRST_RATIO / 1000) * 1000);
                $plan[] = [$first, $spec['due']->copy()->subDays(mt_rand(0, 3))];
                $plan[] = [$total - $first, $spec['due']->copy()->addDays(mt_rand(5, 20))];
                break;
            default:
                // Phiếu cuối của hợp đồng đã trả phòng (hạn = ngày trả) thu ngay hôm đó, không trễ hơn ngày tất toán.
                $issuedDay = $spec['issued_at']->copy()->startOfDay();
                $plan[] = [$total, $issuedDay->copy()->addDays(mt_rand(0, min(3, max(0, (int) $issuedDay->diffInDays($spec['due'], false)))))];
        }

        $payments = [];
        foreach ($plan as $index => [$amount, $paidAt]) {
            if ($paidAt->greaterThan($this->today)) {
                continue;
            }
            $payments[] = [
                'amount' => $amount, 'paid_at' => $paidAt, 'method' => $this->pickMethod($contractSpec['method'] ?? 'mixed'),
                'note' => count($plan) > 1 ? 'Thu đợt '.($index + 1).'/'.count($plan) : null, 'voided' => false
            ];
        }

        if ($payments && ($contractSpec['void_payment'] ?? null) === $offset) {
            $wrong = $payments[0];
            $wrong['amount'] = $total - 500000;
            $wrong['voided'] = true;
            $wrong['note'] = 'Nhập nhầm số tiền, hủy và thu lại.';
            array_unshift($payments, $wrong);
        }

        return $payments;
    }

    /**
     * Tất toán cọc khi trả phòng, giống SettlementService: trừ nợ cũ nhất trước, rồi hư hỏng, còn lại hoàn; thiếu thì ghi shortfall.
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
            $invoiceKeys = [];
            foreach ($this->invoiceSpecs as $index => $spec) {
                if ($spec['contract'] === $key && in_array($spec['status'], [InvoiceStatus::Issued->value], true)) {
                    $invoiceKeys[] = $index;
                }
            }
            usort($invoiceKeys, fn ($a, $b) => strcmp($this->invoiceSpecs[$a]['period'], $this->invoiceSpecs[$b]['period']));

            $debt = 0;
            foreach ($invoiceKeys as $index) {
                $debt += $this->remainingOf($this->invoiceSpecs[$index]);
            }
            $damage = (int) ($entry['spec']['damage'] ?? 0);
            $debtDeducted = min($deposit, $debt);
            $damageDeducted = min($damage, $deposit - $debtDeducted);
            $settledAt = $entry['ended']->copy()->addDays(2)->setTime(10, 0);

            $toDeduct = $debtDeducted;
            foreach ($invoiceKeys as $index) {
                $part = min($toDeduct, $this->remainingOf($this->invoiceSpecs[$index]));
                if ($part > 0) {
                    $this->invoiceSpecs[$index]['payments'][] = [
                        'amount' => $part, 'paid_at' => $settledAt->copy()->startOfDay(), 'method' => PaymentMethod::Deposit->value,
                        'note' => 'Trừ vào tiền cọc khi tất toán', 'voided' => false
                    ];
                    $toDeduct -= $part;
                }
            }

            $this->contracts[$key]['settlement'] = [
                'contract_id' => $entry['model']->id,
                'deposit_amount' => $deposit,
                'debt_deducted' => $debtDeducted,
                'damage_amount' => $damage,
                'damage_deducted' => $damageDeducted,
                'damage_note' => $entry['spec']['damage_note'] ?? null,
                'refund_amount' => $deposit - $debtDeducted - $damageDeducted,
                'shortfall' => ($debt - $debtDeducted) + ($damage - $damageDeducted),
                'settled_at' => $settledAt,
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
        usort($this->invoiceSpecs, fn ($a, $b) => [$a['period'], $a['room'], $a['status'] === InvoiceStatus::Void->value ? 0 : 1] <=> [$b['period'], $b['room'], $b['status'] === InvoiceStatus::Void->value ? 0 : 1]);

        $payments = [];
        foreach ($this->invoiceSpecs as $index => &$spec) {
            $contract = $this->contracts[$spec['contract']]['model'];
            $paid = array_sum(array_map(fn ($payment) => $payment['voided'] ? 0 : $payment['amount'], $spec['payments']));
            $status = $spec['status'];
            if ($status === InvoiceStatus::Issued->value && $paid >= $spec['total']) {
                $status = InvoiceStatus::Paid->value;
            }
            $createdAt = $spec['issued_at'] ?? $this->monthStart($spec['offset'] + 1)->setTime(9, 0);

            $invoice = $this->create(Invoice::class, [
                'contract_id' => $contract->id,
                'room_id' => $contract->room_id,
                'period' => $spec['period'],
                'period_start' => $spec['start']->toDateString(),
                'period_end' => $spec['end']->toDateString(),
                'due_date' => $spec['due']->toDateString(),
                'status' => $status,
                'total' => $spec['total'],
                'paid_amount' => $paid,
                'issued_at' => $spec['issued_at'],
                'voided_at' => $spec['voided_at'] ?? null,
                'void_reason' => $spec['void_reason'],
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
                'received_by' => $this->admin->id,
                'voided_at' => $payment['voided'] ? $at->copy()->addHours(2) : null,
                'voided_by' => $payment['voided'] ? $this->admin->id : null,
                'void_reason' => $payment['voided'] ? 'Nhập nhầm số tiền' : null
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
        $failedOnce = false;

        foreach ($this->invoiceSpecs as $spec) {
            $entry = $this->contracts[$spec['contract']];
            $primary = $entry['people'][0]['tenant'];
            $remaining = $this->remainingOf($spec);
            if (!$primary->email || $spec['status'] !== InvoiceStatus::Issued->value || $remaining <= 0) {
                continue;
            }

            $code = Invoice::query()->whereKey($spec['id'])->value('code');
            $overdueDays = (int) $spec['due']->diffInDays($this->today, false);
            if ($spec['offset'] >= self::LAST_OFFSET - 1 && $overdueDays >= -ReminderService::DUE_SOON_DAYS) {
                $this->remind(ReminderType::DueSoon, "due_soon:{$spec['id']}", $entry, $primary, $spec['id'], "Phiếu thu {$code} sắp đến hạn", $spec['due']->copy()->subDays(ReminderService::DUE_SOON_DAYS), false);
            }
            for ($bucket = 0; $overdueDays > 0 && $bucket <= intdiv($overdueDays - 1, ReminderService::OVERDUE_REPEAT_DAYS); $bucket++) {
                $lateDays = 1 + $bucket * ReminderService::OVERDUE_REPEAT_DAYS;
                $failed = !$failedOnce && $bucket === 0;
                $failedOnce = $failedOnce || $failed;
                $this->remind(ReminderType::Overdue, "overdue:{$spec['id']}:{$bucket}", $entry, $primary, $spec['id'], "Phiếu thu {$code} đã quá hạn {$lateDays} ngày", $spec['due']->copy()->addDays($lateDays), $failed);
            }
        }

        foreach ($this->contracts as $entry) {
            $end = $entry['model']->end_date;
            $primary = $entry['people'][0]['tenant'];
            if ($entry['ended'] || !$end || !$primary->email) {
                continue;
            }
            foreach (ReminderService::EXPIRING_DAYS as $days) {
                $sentAt = $end->copy()->subDays($days);
                if ($sentAt->lessThanOrEqualTo($this->today)) {
                    $this->remind(ReminderType::ContractExpiring, "contract_expiring:{$entry['model']->id}:{$end->format('Ymd')}:{$days}", $entry, $primary, null, "Hợp đồng phòng {$entry['room']->name} sắp hết hạn", $sentAt, false);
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
     * @param bool $failed
     * @return void
     */
    private function remind(ReminderType $type, string $key, array $entry, Tenant $tenant, ?int $invoiceId, string $subject, Carbon $sentAt, bool $failed): void
    {
        $this->create(Reminder::class, [
            'dedupe_key' => $key,
            'type' => $type->value,
            'invoice_id' => $invoiceId,
            'contract_id' => $entry['model']->id,
            'tenant_id' => $tenant->id,
            'channel' => Reminder::CHANNEL_EMAIL,
            'recipient' => $tenant->email,
            'status' => $failed ? Reminder::STATUS_FAILED : Reminder::STATUS_SENT,
            'subject' => $subject,
            'error' => $failed ? 'Máy chủ thư từ chối kết nối, sẽ thử lại ở lần chạy sau.' : null
        ], $sentAt->copy()->setTime(8, 0));
    }

    /**
     * @return void
     */
    private function syncRoomStatus(): void
    {
        foreach ($this->rooms as $room) {
            $active = Contract::query()->where('room_id', $room->id)->where('status', ContractStatus::Active->value)->exists();
            $maintenance = $room->name === 'A203';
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
     * @param array<int, mixed> $person [tên, ngày sinh, giới tính M/F, tỉnh, nghề, email|null, options]
     * @param Carbon $since ngày bắt đầu ở, hồ sơ được tạo / duyệt quanh mốc này
     * @return Tenant
     */
    private function makeTenant(array $person, Carbon $since): Tenant
    {
        [$name, $birth, $gender, $province, $job, $email] = array_pad($person, 6, null);
        $options = $person[6] ?? [];
        $this->personSeq++;
        $year = (int) substr($birth, 0, 4);
        $genderDigit = ($year >= 2000 ? 2 : 0) + ($gender === 'F' ? 1 : 0);
        $hasProfile = !isset($options['no_id']);
        $status = $options['status'] ?? TenantInfoStatus::Verified;
        $issued = Carbon::parse($birth)->addYears(14);
        $recent = in_array($status, [TenantInfoStatus::Submitted, TenantInfoStatus::Rejected], true);

        return $this->create(Tenant::class, [
            'user_id' => null,
            'full_name' => $name,
            'phone' => sprintf('09%08d', 31000000 + $this->personSeq * 1731),
            'email' => $email,
            'date_of_birth' => $birth,
            'gender' => $gender === 'F' ? 'female' : 'male',
            'id_number' => $hasProfile ? sprintf('%03d%d%02d%06d', self::PROVINCE_CODES[$province], $genderDigit, $year % 100, $this->personSeq * 7919 % 1000000) : null,
            'id_issued_date' => $hasProfile ? $issued->toDateString() : null,
            'id_issued_place' => $hasProfile ? 'Cục Cảnh sát QLHC về TTXH' : null,
            'permanent_address' => $hasProfile ? self::ADDRESSES[$province][$this->personSeq % count(self::ADDRESSES[$province])] : null,
            'occupation' => $job,
            'info_status' => $status->value,
            'info_reject_reason' => $status === TenantInfoStatus::Rejected ? 'Ảnh CCCD bị mờ, vui lòng chụp lại.' : null,
            'info_verified_at' => $status === TenantInfoStatus::Verified ? $since->copy()->addDay()->setTime(10, 0) : null,
            'info_verified_by' => $status === TenantInfoStatus::Verified ? $this->admin->id : null
        ], $since->copy()->subDays(3)->setTime(9, 0), $recent ? $this->today->copy()->subDays(3)->setTime(15, 20) : $since->copy()->addDay()->setTime(10, 0));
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
        $monthEnd = $offset < 0 ? $monthStart->copy()->endOfMonth()->startOfDay() : $this->today->copy();

        foreach ($this->contracts as $entry) {
            if ($entry['room']->name !== $roomName || !$this->overlaps($entry, $offset)) {
                continue;
            }
            $from = $entry['start']->greaterThan($monthStart) ? $entry['start'] : $monthStart;
            $to = $entry['ended'] && $entry['ended']->lessThan($monthEnd) ? $entry['ended'] : $monthEnd;

            return [
                'persons' => max(1, $this->countResidents($entry['people'], $from, $to)),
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
     * @param array<int, array<string, mixed>> $people
     * @param Carbon $from
     * @param Carbon $to
     * @return int
     */
    private function countResidents(array $people, Carbon $from, Carbon $to): int
    {
        return count(array_filter($people, fn ($person) => !$person['pending'] && $person['joined']->lessThanOrEqualTo($to) && (!$person['left'] || $person['left']->greaterThanOrEqualTo($from))));
    }

    /**
     * @param array<string, mixed> $spec
     * @return int
     */
    private function remainingOf(array $spec): int
    {
        return $spec['total'] - array_sum(array_map(fn ($payment) => $payment['voided'] ? 0 : $payment['amount'], $spec['payments']));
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
     * @return Carbon ngày đầu của tháng (offset 0 = tháng hiện tại)
     */
    private function monthStart(int $offset): Carbon
    {
        return $this->today->copy()->startOfMonth()->addMonthsNoOverflow($offset);
    }

    /**
     * @param array{0: int, 1: int} $point [offset tháng, ngày]
     * @return Carbon
     */
    private function at(array $point): Carbon
    {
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
     * Kịch bản 15 phòng. Offset tháng so với tháng hiện tại (0), [offset, ngày].
     * Khách: [tên, ngày sinh, M/F, tỉnh, nghề, email, options]; người đầu tiên là chủ hộ.
     * Options: pending (chờ duyệt vào ở), no_account (chưa cấp tài khoản), blocked (đã trả phòng, tài khoản bị khóa), status, no_id, joined.
     * Hồ sơ trả tiền: punctual (đúng hạn), late (trễ), installments (2 đợt); unpaid_from = từ kỳ này không trả.
     *
     * @return array<string, array<string, mixed>>
     */
    private function scenario(): array
    {
        return [
            'a101' => [
                'room' => 'A101', 'start' => [-15, 1], 'profile' => 'punctual', 'method' => 'transfer',
                'people' => [
                    ['Nguyễn Văn An', '1995-05-20', 'M', 'Hà Nội', 'Nhân viên văn phòng', 'an.nguyen@example.com'],
                    ['Trần Thị Bích', '1996-08-02', 'F', 'Hà Nội', 'Kế toán', null]
                ]
            ],
            'a201' => [
                'room' => 'A201', 'start' => [-14, 1], 'profile' => 'punctual', 'method' => 'cash', 'void_invoice' => -6, 'draft_invoice' => -1,
                'people' => [
                    ['Vũ Thị Hoa', '1990-04-12', 'F', 'Thái Bình', 'Giáo viên', 'hoa.vu@example.com'],
                    ['Phạm Văn Đức', '1988-11-30', 'M', 'Thái Bình', 'Lái xe công nghệ', null],
                    ['Phạm Gia Bảo', '2020-06-15', 'M', 'Hà Nội', 'Trẻ em', null, ['no_id' => true, 'status' => TenantInfoStatus::Draft]]
                ]
            ],
            'a102' => [
                'room' => 'A102', 'start' => [-11, 11], 'end' => [1, 10], 'profile' => 'late', 'method' => 'mixed', 'unpaid_from' => -2,
                'people' => [
                    ['Lê Văn Cường', '1992-03-10', 'M', 'Nam Định', 'Thợ điện', 'cuong.le@example.com'],
                    ['Nguyễn Thị Dung', '1993-09-05', 'F', 'Nam Định', 'Buôn bán nhỏ', null, ['no_account' => true]],
                    ['Lê Hoàng Nam', '2001-01-18', 'M', 'Nam Định', 'Sinh viên', null, ['pending' => true, 'joined' => [0, 17], 'no_id' => true, 'status' => TenantInfoStatus::Draft]]
                ]
            ],
            'a103x' => [
                'room' => 'A103', 'start' => [-12, 1], 'ended' => [-6, 30], 'profile' => 'punctual', 'method' => 'cash',
                'damage' => 300000, 'damage_note' => 'Hỏng khóa cửa phòng.',
                'people' => [['Hoàng Minh Tuấn', '1998-07-22', 'M', 'Thanh Hóa', 'Lập trình viên', 'tuan.hoang@example.com']]
            ],
            'a103y' => [
                'room' => 'A103', 'start' => [-4, 15], 'end' => [8, 14], 'profile' => 'punctual', 'method' => 'transfer',
                'people' => [
                    ['Đặng Thu Hà', '1994-02-14', 'F', 'Hải Phòng', 'Nhân viên ngân hàng', 'ha.dang@example.com', ['status' => TenantInfoStatus::Rejected]],
                    ['Phan Văn Long', '1993-12-01', 'M', 'Hải Phòng', 'Kỹ sư xây dựng', null]
                ]
            ],
            'a202' => [
                'room' => 'A202', 'start' => [-10, 1], 'ended' => [-3, 30], 'profile' => 'punctual', 'method' => 'transfer', 'unpaid_from' => -3,
                'note' => 'Khách bỏ cọc trừ nợ, còn thiếu một phần tiền phòng cuối.',
                'people' => [['Vũ Đức Anh', '1999-10-09', 'M', 'Nghệ An', 'Nhân viên bán hàng', 'anh.vu@example.com', ['blocked' => true]]]
            ],
            'a203' => [
                'room' => 'A203', 'start' => [-12, 1], 'ended' => [-8, 30], 'profile' => 'punctual', 'method' => 'mixed',
                'people' => [
                    ['Bùi Quang Huy', '1991-06-25', 'M', 'Hà Nam', 'Thợ cơ khí', 'huy.bui@example.com'],
                    ['Nguyễn Thị Nga', '1992-01-08', 'F', 'Hà Nam', 'Công nhân may', null]
                ]
            ],
            'a301' => [
                'room' => 'A301', 'start' => [-13, 1], 'profile' => 'punctual', 'method' => 'transfer',
                'people' => [
                    ['Đinh Công Minh', '1993-01-26', 'M', 'Hà Nam', 'Kỹ sư phần mềm', 'minh.dinh@example.com'],
                    ['Hồ Thị Phương', '1994-06-17', 'F', 'Hà Nam', 'Nhân viên marketing', null, ['no_account' => true]]
                ]
            ],
            'a303' => [
                'room' => 'A303', 'start' => [-6, 5], 'profile' => 'installments', 'method' => 'mixed',
                'people' => [
                    ['Kiều Anh Tuấn', '1986-11-11', 'M', 'Nam Định', 'Chủ cửa hàng tạp hóa', 'tuan.kieu@example.com'],
                    ['Lê Mai Hương', '1988-02-23', 'F', 'Nam Định', 'Buôn bán nhỏ', null, ['no_account' => true]],
                    ['Kiều Gia Hân', '2014-09-02', 'F', 'Nam Định', 'Học sinh', null, ['no_id' => true, 'status' => TenantInfoStatus::Draft]],
                    ['Kiều Gia Huy', '2019-04-19', 'M', 'Nam Định', 'Trẻ em', null, ['no_id' => true, 'status' => TenantInfoStatus::Draft]]
                ]
            ],
            'b101' => [
                'room' => 'B101', 'start' => [-9, 1], 'payment_day' => 10, 'profile' => 'punctual', 'method' => 'mixed', 'void_payment' => -8,
                'people' => [
                    ['Trịnh Quốc Bảo', '1989-09-19', 'M', 'Bắc Giang', 'Kinh doanh online', 'bao.trinh@example.com'],
                    ['Bùi Thị Lan', '1991-03-03', 'F', 'Bắc Giang', 'Nội trợ', null]
                ]
            ],
            'b102' => [
                'room' => 'B102', 'start' => [-12, 15], 'end' => [0, 31], 'profile' => 'installments', 'method' => 'transfer',
                'people' => [
                    ['Ngô Thị Mai', '2003-05-27', 'F', 'Thanh Hóa', 'Sinh viên', 'mai.ngo@example.com'],
                    ['Lý Khánh Linh', '2003-08-16', 'F', 'Thanh Hóa', 'Sinh viên', null],
                    ['Vương Thảo Nhi', '2004-02-11', 'F', 'Nghệ An', 'Sinh viên', null, ['no_account' => true]]
                ]
            ],
            'b103' => [
                'room' => 'B103', 'start' => [-10, 1], 'ended' => [-4, 31], 'profile' => 'punctual', 'method' => 'cash',
                'people' => [
                    ['Đỗ Văn Hải', '1987-04-04', 'M', 'Nam Định', 'Thợ xây', 'hai.do@example.com'],
                    ['Trần Thị Yến', '1989-10-21', 'F', 'Nam Định', 'Buôn bán nhỏ', null],
                    ['Đỗ Minh Khang', '2018-09-09', 'M', 'Nam Định', 'Trẻ em', null, ['no_id' => true, 'status' => TenantInfoStatus::Draft]]
                ]
            ],
            'b201' => [
                'room' => 'B201', 'start' => [-3, 1], 'prev' => 'b103', 'same_people_as' => 'b103', 'profile' => 'installments', 'method' => 'cash',
                'note' => 'Chuyển từ phòng B103 sang.'
            ],
            'b202' => [
                'room' => 'B202', 'start' => [-7, 10], 'profile' => 'late', 'method' => 'transfer', 'unpaid_from' => -1,
                'people' => [['Cao Thị Thanh', '1997-12-12', 'F', 'Hà Nội', 'Nhân viên spa', 'thanh.cao@example.com']]
            ],
            'b203' => [
                'room' => 'B203', 'start' => [0, 15], 'document' => 'pending', 'profile' => 'punctual', 'method' => 'transfer',
                'people' => [
                    ['Mai Xuân Trường', '1996-03-28', 'M', 'Thái Bình', 'Nhân viên IT', 'truong.mai@example.com', ['status' => TenantInfoStatus::Submitted, 'no_account' => true]],
                    ['Lương Thị Hoa', '1997-07-07', 'F', 'Thái Bình', 'Thiết kế đồ họa', null, ['status' => TenantInfoStatus::Submitted, 'no_account' => true]]
                ]
            ]
        ];
    }
}
