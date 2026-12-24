@extends('layouts.app')

@section('title', 'Báo cáo & Phân tích')

@php
    $vnd = fn ($amount) => number_format((int) $amount, 0, ',', '.').' đ';
    $kwh = fn ($value) => rtrim(rtrim(number_format((float) $value, 1, ',', '.'), '0'), ',');
    $currentYear = (int) now()->year;
    $yearOptions = range(max($currentYear, (int) $filters['year']), min($currentYear - 4, (int) $filters['year']));
    $exportQuery = ['year' => $filters['year'], 'month' => $filters['month'], 'property_id' => $filters['property_id']];
    $totalBilled = (int) $revenue['totals']['billed'];
    $totalCollected = (int) $revenue['totals']['collected'];
    // Lọc theo tháng: thẻ, cơ cấu và bảng khu lấy số của tháng, hai biểu đồ 12 tháng giữ nguyên và tô đậm tháng đang chọn.
    $month = $filters['month'];
    $scopeShort = $month ? $month.'/'.$filters['year'] : (string) $filters['year'];
    $scopeLabel = ($month ? 'tháng ' : 'năm ').$scopeShort;
    $scopeRevenue = $month ? $revenue['rows'][$month - 1] : $revenue['totals'];
    $scopeTurnover = $month ? $turnover['rows'][$month - 1] : $turnover['totals'];
    $collectionRate = $scopeRevenue['billed'] > 0 ? (int) round($propertyMatrix->sum('recovered') * 100 / $scopeRevenue['billed']) : 0;
    $periodLabel = \App\Models\MeterReading::periodStart($filters['period'])->format('m/Y');
    $netTurnover = $scopeTurnover['move_ins'] - $scopeTurnover['move_outs'];
    $avgElec = $consumption['rows']->isNotEmpty() ? round($consumption['totals']['electric'] / $consumption['rows']->count(), 1) : 0;
    $avgWater = $consumption['rows']->isNotEmpty() ? round($consumption['totals']['water'] / $consumption['rows']->count(), 1) : 0;
@endphp

@section('page_actions')
    <div class="grid grid-cols-2 md:flex items-center gap-2 w-full sm:w-72 md:w-auto">
        <form id="report-filter" method="GET" action="{{ route('manage.reports.index') }}" class="col-span-2 md:col-span-1 grid grid-cols-2 md:flex items-center gap-2">
            <select name="property_id" onchange="this.form.submit()" class="form-input col-span-2 md:w-40" aria-label="Khu trọ">
                <option value="">Tất cả khu</option>
                @foreach($properties as $property)
                    <option value="{{ $property->id }}" @selected($filters['property_id'] === $property->id)>{{ $property->name }}</option>
                @endforeach
            </select>
            <select name="month" onchange="this.form.submit()" class="form-input md:w-[120px] shrink-0 whitespace-nowrap tabular-nums" aria-label="Tháng">
                <option value="">Cả năm</option>
                @foreach(range(1, 12) as $monthOption)
                    <option value="{{ $monthOption }}" @selected($month === $monthOption)>Tháng {{ $monthOption }}</option>
                @endforeach
            </select>
            <select name="year" onchange="this.form.submit()" class="form-input md:w-[132px] shrink-0 whitespace-nowrap tabular-nums" aria-label="Năm">
                @foreach($yearOptions as $yearOption)
                    <option value="{{ $yearOption }}" @selected((int) $filters['year'] === $yearOption)>Năm {{ $yearOption }}</option>
                @endforeach
            </select>
        </form>
        <a href="{{ route('manage.reports.revenue.export', $exportQuery) }}" class="btn btn-outline col-span-2 md:col-span-1 shrink-0">
            <i data-lucide="download" class="w-4 h-4"></i> Xuất CSV
        </a>
    </div>
@endsection

@section('content')
    <div class="space-y-4 sm:space-y-5">
        {{-- Hàng 1: 4 Chỉ số Kinh doanh Cốt lõi cho Chủ tòa nhà --}}
        <div class="grid grid-cols-2 lg:grid-cols-4 gap-2.5 sm:gap-3">
            <x-ui.stat-card
                label="Thực thu {{ $scopeLabel }}"
                :value="$vnd($scopeRevenue['collected'])"
                :sub="$month ? 'Phiếu kỳ '.$scopeShort.' đã thu '.$collectionRate.'% / '.$vnd($scopeRevenue['billed']) : 'Thu hồi '.$collectionRate.'% / '.$vnd($scopeRevenue['billed'])"
                icon="wallet"
                tone="emerald"
                :hero="true"
            />
            <x-ui.stat-card
                label="Hiệu suất khai thác kinh tế"
                :value="$portfolio['economic_rate'].'%'"
                :sub="'Hiện tại '.number_format($portfolio['actual_rent'] / 1000000, 1, ',', '').'tr / '.number_format($portfolio['potential_rent'] / 1000000, 1, ',', '').'tr tiềm năng'"
                icon="gauge"
                :tone="$portfolio['economic_rate'] >= 85 ? 'teal' : 'amber'"
                :hero="true"
            />
            <x-ui.stat-card
                label="TB / phòng (RevPAR)"
                :value="$vnd($portfolio['revpar'])"
                :sub="'Hiện giữ cọc '.$vnd($portfolio['deposits_held'])"
                icon="landmark"
                tone="blue"
                :hero="true"
            />
            <x-ui.stat-card
                label="Biến động {{ $scopeLabel }}"
                :value="'+'.$scopeTurnover['move_ins'].' / -'.$scopeTurnover['move_outs'].' HĐ'"
                :sub="$portfolio['residents_count'].' cư dân đang ở'"
                icon="arrow-left-right"
                :tone="$netTurnover >= 0 ? 'slate' : 'rose'"
                :hero="true"
            />
        </div>

        {{-- Hàng 2: Biểu đồ Donut Tỷ lệ Lấp đầy & Kinh tế phòng + Cơ cấu Nguồn thu --}}
        <div class="grid grid-cols-1 lg:grid-cols-12 gap-4 items-stretch">
            {{-- Trái (5/12): Tỷ lệ lấp đầy vật lý vs kinh tế --}}
            <div class="lg:col-span-5">
                <x-ui.card title="Tỷ lệ lấp đầy và Công suất tài sản" subtitle="Số liệu hiện tại, không đổi theo tháng hay năm đang lọc" class="h-full">
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 items-center">
                        <div class="relative h-44 flex items-center justify-center">
                            <canvas id="report-occupancy-donut" aria-label="Biểu đồ tròn tỷ lệ lấp đầy"></canvas>
                            <div class="absolute inset-0 flex flex-col items-center justify-center pointer-events-none">
                                <span class="text-2xl font-bold text-slate-900 tabular-nums">{{ $portfolio['occupancy_rate'] }}%</span>
                                <span class="text-[11px] font-medium text-slate-500">Lấp đầy phòng</span>
                            </div>
                        </div>

                        <div class="space-y-2.5 text-xs">
                            <div class="flex items-center justify-between gap-2">
                                <span class="inline-flex items-center gap-1.5 text-slate-600"><span class="w-2.5 h-2.5 rounded-full bg-blue-500"></span>Đang thuê</span>
                                <b class="text-slate-900 tabular-nums">{{ $portfolio['occupied'] }} phòng</b>
                            </div>
                            <div class="flex items-center justify-between gap-2">
                                <span class="inline-flex items-center gap-1.5 text-slate-600"><span class="w-2.5 h-2.5 rounded-full bg-emerald-400"></span>Phòng trống</span>
                                <b class="text-emerald-700 tabular-nums">{{ $portfolio['vacant'] }} phòng</b>
                            </div>
                            <div class="flex items-center justify-between gap-2">
                                <span class="inline-flex items-center gap-1.5 text-slate-600"><span class="w-2.5 h-2.5 rounded-full bg-amber-400"></span>Đang sửa chữa</span>
                                <b class="text-amber-700 tabular-nums">{{ $portfolio['maintenance'] }} phòng</b>
                            </div>
                            <div class="pt-2 border-t border-slate-100 flex items-center justify-between gap-2">
                                <span class="text-slate-500">Tổng quy mô</span>
                                <b class="text-slate-900 tabular-nums">{{ $portfolio['total'] }} phòng</b>
                            </div>
                        </div>
                    </div>

                    <dl class="mt-4 pt-3.5 border-t border-slate-100 space-y-2 text-xs">
                        <div class="flex justify-between gap-2">
                            <dt class="text-slate-500 min-w-0">Tiềm năng tối đa (kín 100%)</dt>
                            <dd class="font-semibold text-slate-900 tabular-nums whitespace-nowrap shrink-0">{{ $vnd($portfolio['potential_rent']) }}/th</dd>
                        </div>
                        <div class="flex justify-between gap-2">
                            <dt class="text-slate-500 min-w-0">Đang khai thác thực tế</dt>
                            <dd class="font-semibold text-teal-800 tabular-nums whitespace-nowrap shrink-0">{{ $vnd($portfolio['actual_rent']) }}/th ({{ $portfolio['economic_rate'] }}%)</dd>
                        </div>
                        <div class="flex justify-between gap-2">
                            <dt class="text-slate-500 min-w-0">Thất thoát do phòng trống &amp; sửa</dt>
                            <dd class="font-bold {{ $portfolio['vacancy_loss'] > 0 ? 'text-rose-600' : 'text-emerald-700' }} tabular-nums whitespace-nowrap shrink-0">
                                {{ $portfolio['vacancy_loss'] > 0 ? '- '.$vnd($portfolio['vacancy_loss']).'/th' : '0 đ' }}
                            </dd>
                        </div>
                        <div class="flex justify-between gap-2 pt-1.5 border-t border-slate-100">
                            <dt class="text-slate-500 min-w-0">Quỹ tiền cọc đang giữ</dt>
                            <dd class="font-semibold text-slate-900 tabular-nums whitespace-nowrap shrink-0">{{ $vnd($portfolio['deposits_held']) }}</dd>
                        </div>
                    </dl>
                </x-ui.card>
            </div>

            {{-- Phải (7/12): Cơ cấu nguồn thu theo năm hoặc tháng đang lọc --}}
            <div class="lg:col-span-7">
                <x-ui.card :title="'Cơ cấu nguồn thu '.$scopeLabel" subtitle="Phân tách tiền phòng, điện, nước, dịch vụ và phát sinh từ các phiếu thu đã phát hành" class="h-full">
                    @if($revenueBreakdown['total'] <= 0)
                        <x-ui.empty-state icon="pie-chart" :title="'Chưa có dữ liệu doanh thu '.$scopeLabel" text="Các phiếu thu phát hành trong kỳ sẽ tự động phân tích tỷ trọng từng nguồn thu tại đây." />
                    @else
                        <div class="grid grid-cols-1 sm:grid-cols-12 gap-4 items-center">
                            <div class="sm:col-span-5 relative h-48">
                                <canvas id="report-breakdown-chart" aria-label="Biểu đồ cơ cấu nguồn thu"></canvas>
                            </div>
                            <div class="sm:col-span-7 space-y-3">
                                @foreach($revenueBreakdown['items'] as $bItem)
                                    <div class="space-y-1">
                                        <div class="flex items-center justify-between gap-2 text-xs">
                                            <span class="inline-flex items-center gap-1.5 font-medium text-slate-700">
                                                <span class="w-2.5 h-2.5 rounded-sm shrink-0" style="background-color: {{ $bItem['color'] }}"></span>
                                                {{ $bItem['label'] }}
                                            </span>
                                            <span class="tabular-nums">
                                                <b class="text-slate-900">{{ $vnd($bItem['amount']) }}</b>
                                                <span class="text-slate-400 ml-1">({{ $bItem['share'] }}%)</span>
                                            </span>
                                        </div>
                                        <div class="h-1.5 rounded-full bg-slate-100 overflow-hidden">
                                            <div class="h-full rounded-full" style="width: {{ max(0, min(100, $bItem['share'])) }}%; background-color: {{ $bItem['color'] }}"></div>
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                        </div>
                    @endif
                </x-ui.card>
            </div>
        </div>

        {{-- Hàng 3: Xu hướng Doanh thu 12 tháng + Đối chiếu chi tiết --}}
        <x-ui.card :title="'Doanh thu năm '.$filters['year']" subtitle="So sánh phải thu theo kỳ và thực thu theo ngày nộp (bấm vào cột tháng để mở bảng thu tiền kỳ đó)">
            <x-slot:actions>
                <span class="text-xs text-slate-500 tabular-nums hidden sm:inline">
                    Phải thu <b class="text-teal-800">{{ $vnd($totalBilled) }}</b> · Thực thu <b class="text-emerald-700">{{ $vnd($totalCollected) }}</b>
                </span>
            </x-slot:actions>

            <div class="h-64 relative">
                <canvas id="report-revenue-chart" aria-label="Biểu đồ doanh thu năm {{ $filters['year'] }}"></canvas>
            </div>

            <details class="mt-4 pt-3 border-t border-slate-100 group">
                <summary class="flex items-center justify-between gap-2 cursor-pointer text-xs font-semibold text-teal-700 list-none [&::-webkit-details-marker]:hidden min-h-[36px]">
                    <span>Xem bảng đối chiếu chi tiết 12 tháng</span>
                    <i data-lucide="chevron-down" class="w-4 h-4 transition-transform group-open:rotate-180"></i>
                </summary>
                <div class="mt-3 overflow-x-auto">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th class="data-th">Tháng</th>
                                <th class="data-th text-right">Phải thu</th>
                                <th class="data-th text-right">Thực thu</th>
                                <th class="data-th text-right">Chênh lệch</th>
                                <th class="data-th text-right">Tỷ lệ thu hồi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @foreach($revenue['rows'] as $row)
                                @php
                                    $diff = $row['collected'] - $row['billed'];
                                    $rate = $row['billed'] > 0 ? (int) round($row['collected'] * 100 / $row['billed']) : null;
                                @endphp
                                <tr class="{{ $month === $loop->iteration ? 'bg-teal-50' : 'hover:bg-slate-50/80' }}">
                                    <td class="data-td font-semibold text-slate-800">
                                        <a href="{{ route('manage.meter-readings.index', ['period' => $row['month']]) }}" class="hover:text-teal-700">
                                            Tháng {{ ltrim(substr($row['month'], 5), '0') }}/{{ $filters['year'] }}
                                        </a>
                                    </td>
                                    <td class="data-td text-right tabular-nums text-slate-700">{{ $vnd($row['billed']) }}</td>
                                    <td class="data-td text-right tabular-nums font-semibold text-emerald-700">{{ $vnd($row['collected']) }}</td>
                                    <td class="data-td text-right tabular-nums {{ $diff < 0 ? 'text-rose-600' : 'text-slate-500' }}">
                                        {{ $diff === 0 ? '0 đ' : ($diff > 0 ? '+' : '').$vnd($diff) }}
                                    </td>
                                    <td class="data-td text-right tabular-nums text-slate-600">{{ $rate !== null ? $rate.'%' : '-' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </details>
        </x-ui.card>

        {{-- Hàng 4: Bảng So sánh Hiệu suất từng Khu trọ / Tòa nhà (Card mobile + Bảng desktop) --}}
        <x-ui.card title="Hiệu suất kinh doanh theo tòa nhà" :padded="false" :overflow="true">
            @if($propertyMatrix->isEmpty())
                <x-ui.empty-state icon="building-2" title="Chưa có khu trọ nào" />
            @else
                {{-- Mobile cards --}}
                <div class="divide-y divide-slate-100 lg:hidden">
                    @foreach($propertyMatrix as $p)
                        <div class="p-4 space-y-2.5">
                            <div class="flex items-baseline justify-between gap-2">
                                <a href="{{ route('manage.rooms.index').'#property-'.$p['property']->id }}" class="text-sm font-bold text-slate-900 hover:text-teal-700 break-words">
                                    {{ $p['property']->name }}
                                </a>
                                <span class="text-xs font-bold text-teal-700 tabular-nums shrink-0">{{ $p['occupancy_rate'] }}% ({{ $p['occupied'] }}/{{ $p['total'] }})</span>
                            </div>
                            <div class="h-1.5 rounded-full bg-slate-100 overflow-hidden">
                                <div class="h-full bg-teal-600 rounded-full" style="width: {{ $p['occupancy_rate'] }}%"></div>
                            </div>
                            <dl class="grid grid-cols-2 gap-2 text-xs pt-1">
                                <div>
                                    <dt class="text-slate-400">Khai thác / th</dt>
                                    <dd class="font-semibold text-slate-900 tabular-nums">{{ $vnd($p['actual_rent']) }}</dd>
                                </div>
                                <div>
                                    <dt class="text-slate-400">Trống mất / th</dt>
                                    <dd class="font-semibold tabular-nums {{ $p['vacancy_loss'] > 0 ? 'text-rose-600' : 'text-slate-400' }}">{{ $vnd($p['vacancy_loss']) }}</dd>
                                </div>
                                <div>
                                    <dt class="text-slate-400">Thực thu {{ $scopeShort }}</dt>
                                    <dd class="font-semibold text-emerald-700 tabular-nums">{{ $vnd($p['collected']) }} @if($p['collection_rate'] !== null)<span class="text-slate-400 font-normal">({{ $p['collection_rate'] }}%)</span>@endif</dd>
                                </div>
                                <div>
                                    <dt class="text-slate-400">Nợ hiện tại</dt>
                                    <dd class="font-semibold tabular-nums {{ $p['debt_remaining'] > 0 ? 'text-rose-600' : 'text-slate-400' }}">{{ $vnd($p['debt_remaining']) }}</dd>
                                </div>
                            </dl>
                        </div>
                    @endforeach
                </div>

                {{-- Desktop table --}}
                <div class="hidden lg:block overflow-x-auto">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th class="data-th">Khu / Tòa nhà</th>
                                <th class="data-th">Lấp đầy</th>
                                <th class="data-th text-right">Đang khai thác / th</th>
                                <th class="data-th text-right">Thất thoát trống / th</th>
                                <th class="data-th text-right">Thực thu / Phải thu ({{ $scopeShort }})</th>
                                <th class="data-th text-right">Thu hồi</th>
                                <th class="data-th text-right">Nợ hiện tại</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @foreach($propertyMatrix as $p)
                                <tr class="hover:bg-slate-50/80">
                                    <td class="data-td">
                                        <a href="{{ route('manage.rooms.index').'#property-'.$p['property']->id }}" class="font-semibold text-slate-900 hover:text-teal-700 break-words">
                                            {{ $p['property']->name }}
                                        </a>
                                        <p class="text-xs text-slate-500 tabular-nums">{{ $p['residents_count'] }} cư dân · Cọc giữ {{ $vnd($p['deposits_held']) }}</p>
                                    </td>
                                    <td class="data-td min-w-[140px]">
                                        <div class="flex items-center justify-between text-xs tabular-nums mb-1">
                                            <b class="text-slate-800">{{ $p['occupancy_rate'] }}%</b>
                                            <span class="text-slate-500">{{ $p['occupied'] }}/{{ $p['total'] }}</span>
                                        </div>
                                        <div class="h-1.5 rounded-full bg-slate-100 overflow-hidden">
                                            <div class="h-full bg-blue-500 rounded-full" style="width: {{ $p['occupancy_rate'] }}%"></div>
                                        </div>
                                    </td>
                                    <td class="data-td text-right font-semibold text-slate-900 tabular-nums whitespace-nowrap">{{ $vnd($p['actual_rent']) }}</td>
                                    <td class="data-td text-right tabular-nums whitespace-nowrap {{ $p['vacancy_loss'] > 0 ? 'text-rose-600 font-semibold' : 'text-slate-400' }}">
                                        {{ $p['vacancy_loss'] > 0 ? $vnd($p['vacancy_loss']) : '0 đ' }}
                                    </td>
                                    <td class="data-td text-right whitespace-nowrap">
                                        <p class="font-semibold text-emerald-700 tabular-nums">{{ $vnd($p['collected']) }}</p>
                                        <p class="text-xs text-slate-400 tabular-nums">/ {{ $vnd($p['billed']) }}</p>
                                    </td>
                                    <td class="data-td text-right tabular-nums whitespace-nowrap">
                                        @if($p['collection_rate'] !== null)
                                            <span class="badge {{ $p['collection_rate'] >= 90 ? 'bg-emerald-50 text-emerald-700 ring-emerald-600/20' : 'bg-amber-50 text-amber-800 ring-amber-600/20' }}">{{ $p['collection_rate'] }}%</span>
                                        @else
                                            <span class="text-slate-400">-</span>
                                        @endif
                                    </td>
                                    <td class="data-td text-right font-semibold tabular-nums whitespace-nowrap {{ $p['debt_remaining'] > 0 ? 'text-rose-600' : 'text-slate-400' }}">
                                        {{ $vnd($p['debt_remaining']) }}
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </x-ui.card>

        {{-- Hàng 5: Biến động Khách Vào / Ra 12 tháng + Tiêu thụ Điện nước kỳ --}}
        <div class="grid grid-cols-1 lg:grid-cols-12 gap-4 items-start">
            <div class="lg:col-span-6">
                <x-ui.card :title="'Biến động khách thuê năm '.$filters['year']" subtitle="Số hợp đồng ký mới và số phòng trả theo từng tháng để nhận diện mùa trả phòng">
                    <div class="h-60 relative">
                        <canvas id="report-turnover-chart" aria-label="Biểu đồ biến động khách vào và trả phòng"></canvas>
                    </div>
                </x-ui.card>
            </div>

            <div class="lg:col-span-6">
                <x-ui.card :title="'Tiêu thụ điện nước kỳ '.$periodLabel" subtitle="Phòng tiêu thụ cao nhất đứng trước để phát hiện bất thường">
                    @if(!$month)
                        <x-slot:actions>
                            <input type="month" name="period" form="report-filter" value="{{ $filters['period'] }}" onchange="this.form.submit()" class="form-input w-44 shrink-0" aria-label="Kỳ điện nước">
                        </x-slot:actions>
                    @endif

                    @if($consumption['rows']->isEmpty())
                        <x-ui.empty-state icon="gauge" :title="'Chưa chốt số kỳ '.$periodLabel" text="Chọn kỳ khác hoặc mở mục Chốt số để ghi nhận chỉ số." />
                    @else
                        <div class="grid grid-cols-2 gap-2.5 mb-3 text-xs">
                            <div class="rounded-lg bg-amber-50/70 border border-amber-100 px-3 py-2">
                                <span class="text-amber-800 block">Tổng điện / TB phòng</span>
                                <b class="text-sm text-amber-900 tabular-nums">{{ $kwh($consumption['totals']['electric']) }} kWh</b>
                                <span class="text-amber-700/80 tabular-nums">({{ $kwh($avgElec) }}/phòng)</span>
                            </div>
                            <div class="rounded-lg bg-sky-50/70 border border-sky-100 px-3 py-2">
                                <span class="text-sky-800 block">Tổng nước / TB phòng</span>
                                <b class="text-sm text-sky-900 tabular-nums">{{ $kwh($consumption['totals']['water']) }} m³</b>
                                <span class="text-sky-700/80 tabular-nums">({{ $kwh($avgWater) }}/phòng)</span>
                            </div>
                        </div>

                        <div class="h-48 relative">
                            <canvas id="report-consumption-chart" aria-label="Biểu đồ điện nước kỳ {{ $periodLabel }}"></canvas>
                        </div>
                    @endif
                </x-ui.card>
            </div>
        </div>
    </div>
@endsection

@push('scripts')
<script>
(function () {
    if (typeof Chart === 'undefined') return;

    // Tháng đang lọc giữ màu đậm, các tháng khác mờ đi. Lọc cả năm thì cột nào cũng đậm.
    const selectedMonth = @json($filters['month']);
    const byMonth = (strong, faded) => Array.from({ length: 12 }, (_, i) => !selectedMonth || i + 1 === selectedMonth ? strong : faded);

    // 1. Donut Tỷ lệ lấp đầy
    const occCtx = document.getElementById('report-occupancy-donut');
    if (occCtx) {
        const occValues = [{{ $portfolio['occupied'] }}, {{ $portfolio['vacant'] }}, {{ $portfolio['maintenance'] }}];
        const hasAnyRoom = occValues.some(v => v > 0);
        new Chart(occCtx, {
            type: 'doughnut',
            data: {
                labels: ['Đang thuê', 'Phòng trống', 'Đang sửa'],
                datasets: [{
                    data: hasAnyRoom ? occValues : [1],
                    backgroundColor: hasAnyRoom ? ['#3b82f6', '#34d399', '#fbbf24'] : ['#e2e8f0'],
                    borderWidth: 0,
                    hoverOffset: 4
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                cutout: '72%',
                plugins: {
                    legend: { display: false },
                    tooltip: { enabled: hasAnyRoom }
                }
            }
        });
    }

    // 2. Cơ cấu nguồn thu
    const breakdownItems = @json($revenueBreakdown['items']);
    const bdCtx = document.getElementById('report-breakdown-chart');
    if (bdCtx) {
        const positive = breakdownItems.filter(i => i.amount > 0);
        if (positive.length > 0) {
            new Chart(bdCtx, {
                type: 'doughnut',
                data: {
                    labels: positive.map(i => i.label),
                    datasets: [{
                        data: positive.map(i => i.amount),
                        backgroundColor: positive.map(i => i.color),
                        borderWidth: 0,
                        hoverOffset: 4
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    cutout: '64%',
                    plugins: {
                        legend: { display: false },
                        tooltip: {
                            callbacks: {
                                label: (c) => c.label + ': ' + window.formatVnd(c.parsed)
                            }
                        }
                    }
                }
            });
        }
    }

    // 3. Doanh thu 12 tháng (Phải thu vs Thực thu)
    const revenueRows = @json($revenue['rows']);
    const meterSheetUrl = @js(route('manage.meter-readings.index'));
    const revCtx = document.getElementById('report-revenue-chart');
    if (revCtx) {
        new Chart(revCtx, {
            type: 'bar',
            data: {
                labels: revenueRows.map(r => 'T' + Number(r.month.slice(5))),
                datasets: [
                    {
                        label: 'Phải thu',
                        data: revenueRows.map(r => r.billed),
                        backgroundColor: byMonth('rgba(15, 118, 110, 0.25)', 'rgba(15, 118, 110, 0.08)'),
                        borderColor: byMonth('#0f766e', 'rgba(15, 118, 110, 0.3)'),
                        borderWidth: 1,
                        borderRadius: 5,
                        maxBarThickness: 22
                    },
                    {
                        label: 'Thực thu',
                        data: revenueRows.map(r => r.collected),
                        backgroundColor: byMonth('#059669', 'rgba(5, 150, 105, 0.25)'),
                        borderRadius: 5,
                        maxBarThickness: 22
                    }
                ]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                interaction: { mode: 'index', intersect: false },
                onClick: (_, elements) => {
                    if (elements.length > 0) {
                        const row = revenueRows[elements[0].index];
                        if (row) window.location.href = meterSheetUrl + '?period=' + encodeURIComponent(row.month);
                    }
                },
                plugins: {
                    legend: { position: 'bottom', labels: { boxWidth: 10, usePointStyle: true, pointStyle: 'rectRounded' } },
                    tooltip: {
                        callbacks: { label: (ctx) => ctx.dataset.label + ': ' + window.formatVnd(ctx.parsed.y) }
                    }
                },
                scales: {
                    x: { grid: { display: false } },
                    y: {
                        beginAtZero: true,
                        border: { display: false },
                        grid: { color: '#f1f5f9' },
                        ticks: { callback: (v) => window.shortVnd(v) }
                    }
                }
            }
        });
    }

    // 4. Biến động khách vào / trả phòng 12 tháng
    const turnoverRows = @json($turnover['rows']);
    const turnCtx = document.getElementById('report-turnover-chart');
    if (turnCtx) {
        new Chart(turnCtx, {
            type: 'bar',
            data: {
                labels: turnoverRows.map(r => 'T' + Number(r.month.slice(5))),
                datasets: [
                    { label: 'Ký mới (Vào)', data: turnoverRows.map(r => r.move_ins), backgroundColor: byMonth('#0d9488', 'rgba(13, 148, 136, 0.25)'), borderRadius: 4, maxBarThickness: 16 },
                    { label: 'Trả phòng (Ra)', data: turnoverRows.map(r => r.move_outs), backgroundColor: byMonth('#f43f5e', 'rgba(244, 63, 94, 0.25)'), borderRadius: 4, maxBarThickness: 16 }
                ]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                interaction: { mode: 'index', intersect: false },
                plugins: {
                    legend: { position: 'bottom', labels: { boxWidth: 10, usePointStyle: true, pointStyle: 'rectRounded' } }
                },
                scales: {
                    x: { grid: { display: false } },
                    y: { beginAtZero: true, border: { display: false }, grid: { color: '#f1f5f9' }, ticks: { precision: 0 } }
                }
            }
        });
    }

    // 5. Tiêu thụ điện nước theo phòng
    const consumptionRows = @json($consumption['rows']->take(10)->values());
    const consCtx = document.getElementById('report-consumption-chart');
    if (consCtx && consumptionRows.length > 0) {
        new Chart(consCtx, {
            type: 'bar',
            data: {
                labels: consumptionRows.map(r => 'P.' + r.room_name),
                datasets: [
                    { label: 'Điện (kWh)', data: consumptionRows.map(r => r.electric), backgroundColor: '#f59e0b', borderRadius: 4, maxBarThickness: 18 },
                    { label: 'Nước (m³)', data: consumptionRows.map(r => r.water), backgroundColor: '#0ea5e9', borderRadius: 4, maxBarThickness: 18 }
                ]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                interaction: { mode: 'index', intersect: false },
                plugins: {
                    legend: { position: 'bottom', labels: { boxWidth: 10, usePointStyle: true, pointStyle: 'rectRounded' } }
                },
                scales: {
                    x: { grid: { display: false } },
                    y: { beginAtZero: true, border: { display: false }, grid: { color: '#f1f5f9' } }
                }
            }
        });
    }
})();
</script>
@endpush
