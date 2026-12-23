@extends('layouts.app')

@php
    $vnd = fn ($amount) => number_format((int) $amount, 0, ',', '.').' đ';
    $settlement = $overview['settlement'];
    $deposit = $overview['deposit'];
    $debt = $overview['debt'];
    $invoices = $overview['invoices'];
    $room = $contract->room;
    $isActive = $overview['isActive'];
    $pageTitle = ($isActive ? 'Trả phòng ' : 'Tất toán phòng ').$room->name;
    $breadcrumbs = [
        ['name' => 'Công nợ & Tất toán', 'url' => route('manage.debts.index')],
        ['name' => $pageTitle, 'url' => '#']
    ];
    $endedAt = \Illuminate\Support\Carbon::parse($overview['endedAt']);
    $finalInvoice = $overview['finalInvoice'];
    $finalPeriodLabel = \App\Models\MeterReading::periodStart($overview['finalPeriod'])->format('m/Y');
    $missingPeriodLabel = $overview['missingPeriod'] ? \App\Models\MeterReading::periodStart($overview['missingPeriod'])->format('m/Y') : null;
    // Phiếu kỳ cuối đã có tiền thu mà tính đến ngày khác ngày trả: hệ thống không tự tính lại được.
    $billedToOtherDate = $isActive && $finalInvoice && $finalInvoice->paid_amount > 0 && !$finalInvoice->period_end->isSameDay($endedAt);
    $settleWarnings = $isActive ? array_values(array_filter([
        $missingPeriodLabel ? "Kỳ {$missingPeriodLabel} chưa có phiếu thu." : null,
        $billedToOtherDate ? "Phiếu kỳ {$finalPeriodLabel} đang tính đến ngày {$finalInvoice->period_end->format('d/m/Y')}, khác ngày trả phòng." : null
    ])) : [];
    $step1Done = $overview['isFinalReady'] && !$overview['hasDraft'];
@endphp

@section('title', $pageTitle)
@section('subtitle', $room->property->name.' · '.($overview['owner'] ?? '-').' · trả phòng '.$endedAt->format('d/m/Y'))

@section('title_action')
    @if($settlement)
        <span class="badge bg-emerald-50 text-emerald-700 ring-emerald-600/20">Đã tất toán</span>
    @else
        <span class="badge bg-amber-50 text-amber-800 ring-amber-600/20">{{ $isActive ? 'Chưa trả phòng' : 'Chờ tất toán' }}</span>
    @endif
@endsection

@section('content')
    <div class="space-y-4">
        {{-- Thanh tiến trình 3 bước tất toán --}}
        <div class="card p-3.5 sm:p-4">
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 text-xs">
                <div class="flex items-center gap-2.5">
                    <span class="w-6 h-6 rounded-full flex items-center justify-center font-bold shrink-0 {{ $step1Done || $settlement ? 'bg-emerald-600 text-white' : 'bg-teal-700 text-white' }}">
                        @if($step1Done || $settlement)<i data-lucide="check" class="w-3.5 h-3.5"></i>@else 1 @endif
                    </span>
                    <div class="min-w-0">
                        <p class="font-semibold text-slate-900">Bước 1: Chốt kỳ cuối</p>
                        <p class="text-slate-500">Chốt số điện nước và phát hành phiếu thu {{ $finalPeriodLabel }}</p>
                    </div>
                </div>
                <div class="flex items-center gap-2.5">
                    <span class="w-6 h-6 rounded-full flex items-center justify-center font-bold shrink-0 {{ $settlement ? 'bg-emerald-600 text-white' : ($step1Done ? 'bg-teal-700 text-white' : 'bg-slate-200 text-slate-600') }}">
                        @if($settlement)<i data-lucide="check" class="w-3.5 h-3.5"></i>@else 2 @endif
                    </span>
                    <div class="min-w-0">
                        <p class="font-semibold text-slate-900">Bước 2: Đối trừ cọc</p>
                        <p class="text-slate-500">Trừ công nợ phiếu thu và chi phí hư hỏng</p>
                    </div>
                </div>
                <div class="flex items-center gap-2.5">
                    <span class="w-6 h-6 rounded-full flex items-center justify-center font-bold shrink-0 {{ $settlement ? 'bg-emerald-600 text-white' : 'bg-slate-200 text-slate-600' }}">
                        @if($settlement)<i data-lucide="check" class="w-3.5 h-3.5"></i>@else 3 @endif
                    </span>
                    <div class="min-w-0">
                        <p class="font-semibold text-slate-900">Bước 3: Hoàn tất &amp; Khóa TK</p>
                        <p class="text-slate-500">Hoàn lại khách hoặc ghi nhận thiếu, hợp đồng kết thúc</p>
                    </div>
                </div>
            </div>
        </div>

        <div class="grid grid-cols-1 lg:grid-cols-12 gap-4 items-start">
            <div class="lg:col-span-7 space-y-4">
                @if($isActive)
                    <x-ui.card title="Bước 1: Ngày trả và phiếu thu kỳ cuối">
                        <x-slot:actions>
                            <a href="{{ route('manage.meter-readings.index', ['period' => $overview['finalPeriod']]) }}#room-{{ $room->id }}" class="card-link">Mở bảng chốt số</a>
                        </x-slot:actions>
                        <div class="space-y-3">
                            <form method="GET" action="{{ route('manage.contracts.settlement.show', $contract) }}">
                                <label for="ended-at" class="form-label">Ngày trả phòng</label>
                                <input type="date" id="ended-at" name="ended_at" required value="{{ $overview['endedAt'] }}" min="{{ $contract->start_date->toDateString() }}" max="{{ now()->toDateString() }}" onchange="this.form.submit()" class="form-input sm:max-w-[13rem]">
                            </form>
                            @if(!$overview['canInvoice'])
                                <x-ui.alert tone="warning">Hợp đồng chưa có văn bản được duyệt nên không lập được phiếu thu kỳ cuối. Vẫn trả phòng được, tiền điện nước và tiền phòng còn lại phải thu ngoài hệ thống.</x-ui.alert>
                            @else
                                @if($missingPeriodLabel)
                                    <x-ui.alert tone="warning" :href="route('manage.rooms.show', $room).'#invoices'" actionLabel="Lập phiếu">Kỳ {{ $missingPeriodLabel }} chưa có phiếu thu. Hãy chốt số và lập phiếu kỳ đó trước khi chốt số kỳ cuối. Nếu đã chốt số kỳ cuối, thêm tiền kỳ thiếu thành dòng phát sinh ở phiếu kỳ cuối.</x-ui.alert>
                                @endif
                                @if($billedToOtherDate)
                                    <x-ui.alert tone="warning" :href="route('manage.invoices.show', $finalInvoice)" actionLabel="Xem phiếu">Phiếu kỳ {{ $finalPeriodLabel }} đã có tiền thu và đang tính đến ngày {{ $finalInvoice->period_end->format('d/m/Y') }}. Muốn tính lại đến ngày trả, hãy hủy biên lai của phiếu trước.</x-ui.alert>
                                @elseif($overview['isFinalReady'])
                                    <x-ui.alert tone="success">Phiếu kỳ {{ $finalPeriodLabel }} đã tính đến ngày {{ $endedAt->format('d/m/Y') }}.</x-ui.alert>
                                @else
                                    <p class="text-xs text-slate-500 break-words">Chốt chỉ số điện nước kỳ {{ $finalPeriodLabel }} trước, sau đó lập phiếu để tiền phòng tính đúng số ngày ở.</p>
                                @endif
                                @if(!$finalInvoice || $finalInvoice->paid_amount === 0)
                                    <form method="POST" action="{{ route('manage.contracts.settlement.final-invoice', $contract) }}" onsubmit="window.showGlobalLoading()">
                                        @csrf
                                        <input type="hidden" name="ended_at" value="{{ $overview['endedAt'] }}">
                                        <button type="submit" class="btn {{ $overview['isFinalReady'] ? 'btn-outline' : 'btn-primary' }} w-full sm:w-auto"><i data-lucide="calculator" class="w-4 h-4"></i> {{ $finalInvoice ? 'Tính lại đến ngày '.$endedAt->format('d/m/Y') : 'Lập phiếu kỳ cuối' }}</button>
                                    </form>
                                @endif
                            @endif
                        </div>
                    </x-ui.card>
                @elseif(!$settlement)
                    <x-ui.card :title="'Bước 1: Phiếu thu kỳ cuối ('.$finalPeriodLabel.')'">
                        <x-slot:actions>
                            <a href="{{ route('manage.meter-readings.index', ['period' => $overview['finalPeriod']]) }}#room-{{ $room->id }}" class="card-link">Mở bảng chốt số</a>
                        </x-slot:actions>
                        <p class="text-xs text-slate-500 mb-3">Chốt chỉ số điện nước kỳ cuối, lập và phát hành phiếu thu trước khi tất toán cọc.</p>
                        <form method="POST" action="{{ route('manage.contracts.invoices.store', $contract) }}" onsubmit="window.showGlobalLoading()" class="flex flex-col sm:flex-row gap-2">
                            @csrf
                            <label for="final-period" class="sr-only">Kỳ phiếu thu</label>
                            <input type="month" id="final-period" name="period" required value="{{ $overview['finalPeriod'] }}" max="{{ now()->format('Y-m') }}" class="form-input flex-1 sm:max-w-[13rem] min-w-0">
                            <button type="submit" class="btn btn-primary w-full sm:w-auto shrink-0"><i data-lucide="plus" class="w-4 h-4"></i> Lập phiếu thu</button>
                        </form>
                    </x-ui.card>
                @endif

                <x-ui.card title="Phiếu thu của hợp đồng" :padded="false" :overflow="true">
                    @if($invoices->isEmpty())
                        <x-ui.empty-state icon="receipt-text" title="Chưa có phiếu thu nào" />
                    @else
                        <div class="divide-y divide-slate-100">
                            @foreach($invoices as $invoice)
                                @php $status = \App\Enums\Invoice\InvoiceStatus::from($invoice->status); @endphp
                                <a href="{{ route('manage.invoices.show', $invoice) }}" class="flex items-center gap-3 px-4 py-3.5 hover:bg-slate-50 transition-colors">
                                    <div class="min-w-0 flex-1 flex items-center gap-2 flex-wrap">
                                        <span class="text-sm font-semibold text-slate-900">Kỳ {{ $invoice->periodLabel() }}</span>
                                        <span class="badge {{ $status->color() }}">{{ $status->label() }}</span>
                                    </div>
                                    <div class="text-right shrink-0">
                                        <p class="text-sm font-semibold text-slate-900 tabular-nums">{{ $vnd($invoice->total) }}</p>
                                        @if($invoice->remaining() > 0)<p class="text-xs font-medium text-rose-600 tabular-nums">Còn {{ $vnd($invoice->remaining()) }}</p>@endif
                                    </div>
                                    <i data-lucide="chevron-right" class="w-4 h-4 text-slate-300 shrink-0"></i>
                                </a>
                            @endforeach
                        </div>
                    @endif
                </x-ui.card>
            </div>

            {{-- Cột phải: Bước 2 & 3 Đối trừ tiền cọc --}}
            <div class="lg:col-span-5">
                <x-ui.card title="Đối trừ và Tất toán tiền cọc">
                    @if($settlement)
                        <div class="space-y-4">
                            <dl class="divide-y divide-slate-100 text-sm">
                                <div class="flex justify-between gap-3 py-2 first:pt-0"><dt class="text-slate-500">Tiền cọc</dt><dd class="font-semibold text-slate-900 tabular-nums">{{ $vnd($settlement->deposit_amount) }}</dd></div>
                                <div class="flex justify-between gap-3 py-2"><dt class="text-slate-500">Trừ nợ phiếu thu</dt><dd class="font-semibold text-slate-900 tabular-nums">- {{ $vnd($settlement->debt_deducted) }}</dd></div>
                                <div class="flex justify-between gap-3 py-2"><dt class="text-slate-500">Trừ hư hỏng</dt><dd class="font-semibold text-slate-900 tabular-nums">- {{ $vnd($settlement->damage_deducted) }}</dd></div>
                            </dl>

                            <div class="rounded-xl p-4 {{ $settlement->shortfall > 0 ? 'bg-rose-50 border border-rose-200' : 'bg-emerald-50 border border-emerald-200' }} space-y-1.5">
                                <div class="flex justify-between items-baseline gap-3">
                                    <span class="text-xs font-semibold text-slate-700">Hoàn lại khách</span>
                                    <span class="text-lg font-bold text-emerald-700 tabular-nums">{{ $vnd($settlement->refund_amount) }}</span>
                                </div>
                                @if($settlement->shortfall > 0)
                                    <div class="flex justify-between items-baseline gap-3 pt-1 border-t border-rose-200/70">
                                        <span class="text-xs font-semibold text-rose-700">Khách còn thiếu</span>
                                        <span class="text-lg font-bold text-rose-700 tabular-nums">{{ $vnd($settlement->shortfall) }}</span>
                                    </div>
                                @endif
                            </div>

                            @if($settlement->damage_note)<p class="text-xs text-slate-500 break-words">Hư hỏng: {{ $settlement->damage_note }}</p>@endif
                            <p class="text-xs text-slate-400">Đã tất toán lúc {{ $settlement->settled_at->format('H:i d/m/Y') }}.</p>
                        </div>
                    @else
                        <form id="settle-form" method="POST" action="{{ route('manage.contracts.settlement.store', $contract) }}" onsubmit="window.showGlobalLoading()" class="space-y-4"
                              data-deposit="{{ $deposit }}" data-debt="{{ $debt }}">
                            @csrf
                            @if($isActive)<input type="hidden" name="ended_at" value="{{ $overview['endedAt'] }}">@endif
                            <dl class="divide-y divide-slate-100 text-sm">
                                <div class="flex justify-between gap-3 py-2 first:pt-0"><dt class="text-slate-500">Tiền cọc hiện có</dt><dd class="font-semibold text-slate-900 tabular-nums">{{ $vnd($deposit) }}</dd></div>
                                <div class="flex justify-between gap-3 py-2"><dt class="text-slate-500">Nợ phiếu thu còn lại</dt><dd class="font-semibold text-rose-600 tabular-nums">{{ $vnd($debt) }}</dd></div>
                            </dl>
                            <div>
                                <label for="damage_amount" class="form-label">Khấu trừ hư hỏng (đ)</label>
                                <input type="number" inputmode="numeric" step="1" min="0" id="damage_amount" name="damage_amount" value="{{ old('damage_amount', 0) }}" class="form-input tabular-nums">
                            </div>
                            <div>
                                <label for="damage_note" class="form-label">Ghi chú hư hỏng</label>
                                <input type="text" id="damage_note" name="damage_note" maxlength="500" value="{{ old('damage_note') }}" class="form-input" placeholder="VD: Hỏng khóa cửa">
                                <p class="text-xs text-slate-500 mt-1.5 break-words">Phần vượt quá tiền cọc được cộng vào phiếu thu kỳ {{ $finalPeriodLabel }} và theo dõi ở Công nợ.</p>
                            </div>
                            <label class="flex items-center gap-2.5 min-h-[44px] rounded-xl border border-slate-200 px-3 text-sm text-slate-700 cursor-pointer">
                                <input type="checkbox" name="lock_accounts" value="1" checked class="form-check">
                                <span class="min-w-0 font-medium">Khóa tài khoản cả hộ sau tất toán</span>
                            </label>
                            <div class="rounded-xl bg-slate-50 border border-slate-200/80 p-3.5 space-y-2 text-sm">
                                <div class="flex justify-between items-baseline gap-3"><span class="text-slate-600">Hoàn lại khách</span><b id="preview-refund" class="text-base text-emerald-700 tabular-nums">-</b></div>
                                <div class="flex justify-between items-baseline gap-3 pt-1.5 border-t border-slate-200/70"><span class="text-slate-600">Khách còn thiếu</span><b id="preview-shortfall" class="text-base text-rose-600 tabular-nums">-</b></div>
                            </div>
                            @if($overview['hasDraft'])
                                <x-ui.alert tone="warning">Còn phiếu thu nháp, hãy phát hành hoặc hủy trước khi tất toán.</x-ui.alert>
                            @endif
                            @if($isActive && !$overview['isFinalReady'])
                                <x-ui.alert tone="warning">Hoàn thành bước 1 để tất toán và trả phòng.</x-ui.alert>
                            @endif
                            <button type="button" onclick="window.settleContract()" @disabled($isActive && !$step1Done) class="btn btn-primary w-full"><i data-lucide="badge-check" class="w-4 h-4"></i> {{ $isActive ? 'Tất toán và trả phòng' : 'Xác nhận tất toán' }}</button>
                        </form>
                    @endif
                </x-ui.card>
            </div>
        </div>
    </div>
@endsection

@push('scripts')
    @unless($settlement)
        <script>
            const form = document.getElementById('settle-form');
            const deposit = parseInt(form.dataset.deposit);
            const debt = parseInt(form.dataset.debt);

            const preview = function () {
                const damage = Math.max(0, parseInt(document.getElementById('damage_amount').value) || 0);
                const debtDeducted = Math.min(deposit, debt);
                const damageDeducted = Math.min(damage, deposit - debtDeducted);
                document.getElementById('preview-refund').textContent = window.formatVnd(deposit - debtDeducted - damageDeducted);
                const shortfall = (debt - debtDeducted) + (damage - damageDeducted);
                document.getElementById('preview-shortfall').textContent = window.formatVnd(shortfall);
                // Còn thiếu tiền thì để khách đăng nhập được mà xem QR và trả nốt.
                form.elements.lock_accounts.checked = shortfall === 0;
            };

            document.getElementById('damage_amount').addEventListener('input', preview);
            preview();

            window.settleContract = function () {
                const refund = document.getElementById('preview-refund').textContent;
                const shortfall = document.getElementById('preview-shortfall').textContent;
                window.confirmSubmit('settle-form', {
                    title: @js($isActive ? 'Tất toán và trả phòng?' : 'Tất toán hợp đồng?'),
                    html: `<p class="text-sm text-slate-600 break-words">Hoàn lại khách <b>${refund}</b>, khách còn thiếu <b>${shortfall}</b>. ${@js($isActive ? 'Hợp đồng kết thúc ngày '.$endedAt->format('d/m/Y').', phòng về trống. ' : '')}Thao tác không hoàn tác được.</p>` + @js($settleWarnings).map((text) => `<p class="mt-2 text-sm font-medium text-amber-800 break-words">${window.escapeHtml(text)}</p>`).join(''),
                    confirmText: @js($isActive ? 'Trả phòng' : 'Tất toán')
                });
            };
        </script>
    @endunless
@endpush
