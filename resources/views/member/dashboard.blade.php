@extends('layouts.app')

@section('title', 'Phòng của tôi')

@if($household && $household['isOwner'])
    @section('page_actions')
        <button type="button" onclick="window.openOverlay('household-member-modal')" class="btn btn-primary w-full sm:w-auto">
            <i data-lucide="user-plus" class="w-4 h-4"></i> Thêm người ở cùng
        </button>
    @endsection
@endif

@php
    $trend = collect($trend ?? []);
    $profileDone = $profile && $profile->isVerified();
    $profileNeedsAction = $profile && in_array($profile->info_status, ['draft', 'rejected'], true);
@endphp

@section('content')
    <div class="space-y-4">
        @if(!$household)
            @if($profileNeedsAction)
                @php $isRejected = $profile->info_status === 'rejected'; @endphp
                <x-ui.alert :tone="$isRejected ? 'danger' : 'warning'" :icon="$isRejected ? 'alert-circle' : 'id-card'" :href="route('member.profile.edit')" :actionLabel="$isRejected ? 'Sửa ngay' : 'Khai báo'">
                    {{ $isRejected ? 'Hồ sơ bị trả lại, bấm để sửa và gửi lại.' : 'Bạn chưa khai báo thông tin cá nhân.' }}
                </x-ui.alert>
            @endif

            <div class="card">
                <x-ui.empty-state icon="door-closed" title="Bạn chưa thuộc phòng nào" text="Liên hệ chủ nhà nếu có nhầm lẫn." />
            </div>
            @include('member.invoices.partials.summary-card', ['billing' => $billing])
        @else
            @php
                $room = $household['room'];
                $residentCount = $household['links']->where('approval_status', \App\Enums\Contract\MemberApproval::Approved->value)->count();
                $contractStatus = $contractDocument ? \App\Enums\Contract\ContractDocumentStatus::tryFrom($contractDocument->status) : null;
                $contractAwaiting = $household['isOwner'] && $contractStatus === \App\Enums\Contract\ContractDocumentStatus::Pending;
                $contractApproved = $contractDocument && $contractDocument->isApproved();
                $showChecklist = $profileNeedsAction || $contractAwaiting;
            @endphp

            {{-- Thẻ Hero Phòng Cư dân --}}
            <div class="rounded-2xl bg-gradient-to-br from-teal-800 to-teal-950 text-white p-4 sm:p-6 shadow-md">
                <div class="flex items-start justify-between gap-3">
                    <div class="min-w-0">
                        <p class="text-xs font-medium text-teal-200/90 break-words">{{ $room->property->name }}</p>
                        <h2 class="text-xl sm:text-3xl font-bold tracking-tight mt-0.5 break-words">Phòng {{ $room->name }}</h2>
                        <p class="text-sm text-teal-100/80 break-words mt-1">{{ $room->property->address }}</p>
                    </div>
                    <span class="badge shrink-0 bg-white/15 text-white ring-white/25">{{ $household['isOwner'] ? 'Chủ hộ' : 'Thành viên' }}</span>
                </div>
                <div class="flex flex-wrap items-center gap-x-4 gap-y-1.5 text-xs text-teal-100/85 mt-4 pt-3.5 border-t border-white/15">
                    <span class="inline-flex items-center gap-1.5"><i data-lucide="calendar" class="w-3.5 h-3.5"></i> Vào ở {{ $household['contract']->start_date->format('d/m/Y') }}</span>
                    <span class="inline-flex items-center gap-1.5"><i data-lucide="users" class="w-3.5 h-3.5"></i> {{ $residentCount }} người đang ở</span>
                    @if($contractDocument)
                        <a href="{{ route('member.contract.show') }}" class="inline-flex items-center gap-1 font-semibold text-white underline underline-offset-2 sm:ml-auto">
                            HĐ {{ $contractDocument->code }} <i data-lucide="chevron-right" class="w-3.5 h-3.5"></i>
                        </a>
                    @endif
                </div>
            </div>

            {{-- Checklist hướng dẫn người mới (ẩn tự động khi đã xong) --}}
            @if($showChecklist)
                <x-ui.card title="Việc cần hoàn tất" subtitle="Hoàn thành nhanh hồ sơ và xác nhận hợp đồng để bắt đầu lưu trú.">
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <a href="{{ route('member.profile.edit') }}" class="flex items-center gap-3 rounded-xl border p-3.5 transition-colors {{ $profileDone ? 'border-emerald-200 bg-emerald-50/50' : ($profile->info_status === 'rejected' ? 'border-rose-200 bg-rose-50/60 hover:bg-rose-50' : 'border-amber-200 bg-amber-50/60 hover:bg-amber-50') }}">
                            <span class="w-8 h-8 rounded-full flex items-center justify-center shrink-0 {{ $profileDone ? 'bg-emerald-600 text-white' : ($profile->info_status === 'rejected' ? 'bg-rose-600 text-white' : 'bg-amber-500 text-white') }}">
                                <i data-lucide="{{ $profileDone ? 'check' : 'id-card' }}" class="w-4 h-4"></i>
                            </span>
                            <div class="min-w-0 flex-1">
                                <p class="text-sm font-semibold text-slate-900">1. Khai báo thông tin CCCD</p>
                                <p class="text-xs text-slate-600 mt-0.5 break-words">
                                    {{ $profileDone ? 'Đã xác minh' : ($profile->info_status === 'rejected' ? 'Bị trả lại, bấm để sửa ngay' : 'Điền thông tin và tải ảnh CCCD') }}
                                </p>
                            </div>
                            <i data-lucide="chevron-right" class="w-4 h-4 text-slate-400 shrink-0"></i>
                        </a>

                        @if($household['isOwner'])
                            <a href="{{ route('member.contract.show') }}" class="flex items-center gap-3 rounded-xl border p-3.5 transition-colors {{ $contractApproved ? 'border-emerald-200 bg-emerald-50/50' : ($contractAwaiting ? 'border-amber-200 bg-amber-50/60 hover:bg-amber-50' : 'border-slate-200 bg-slate-50/60') }}">
                                <span class="w-8 h-8 rounded-full flex items-center justify-center shrink-0 {{ $contractApproved ? 'bg-emerald-600 text-white' : ($contractAwaiting ? 'bg-amber-500 text-white' : 'bg-slate-300 text-white') }}">
                                    <i data-lucide="{{ $contractApproved ? 'check' : 'file-signature' }}" class="w-4 h-4"></i>
                                </span>
                                <div class="min-w-0 flex-1">
                                    <p class="text-sm font-semibold text-slate-900">2. Xem và duyệt hợp đồng</p>
                                    <p class="text-xs text-slate-600 mt-0.5 break-words">
                                        {{ $contractApproved ? 'Đã duyệt hợp đồng' : ($contractAwaiting ? 'Chủ nhà đã gửi hợp đồng, chờ bạn duyệt' : 'Chờ chủ nhà soạn hợp đồng') }}
                                    </p>
                                </div>
                                <i data-lucide="chevron-right" class="w-4 h-4 text-slate-400 shrink-0"></i>
                            </a>
                        @endif
                    </div>
                </x-ui.card>
            @endif

            {{-- Thẻ Thanh toán nhanh (Quick-Pay) --}}
            @include('member.invoices.partials.summary-card', ['billing' => $billing])

            <div class="grid grid-cols-1 lg:grid-cols-12 gap-4 items-start">
                {{-- Cột trái: Thông tin phòng + Biểu đồ điện nước của phòng --}}
                <div class="lg:col-span-7 space-y-4 min-w-0">
                    @if($trend->isNotEmpty())
                        <x-ui.card title="Điện nước các kỳ gần đây" subtitle="Theo dõi lượng tiêu thụ điện (kWh) và nước (m³) của phòng bạn.">
                            <div class="h-48 relative">
                                <canvas id="member-utility-chart" aria-label="Biểu đồ điện nước phòng {{ $room->name }}"></canvas>
                            </div>
                        </x-ui.card>
                    @endif

                    @include('partials.room-info', ['room' => $room, 'document' => $contractDocument, 'residentCount' => $residentCount])
                </div>

                {{-- Cột phải: Người trong phòng --}}
                <div class="lg:col-span-5 space-y-4 min-w-0">
                    <x-ui.card :title="'Người trong phòng ('.$household['links']->count().')'" :padded="false" :overflow="true">
                        <div class="divide-y divide-slate-100">
                            @foreach($household['links'] as $link)
                                @php
                                    $approval = \App\Enums\Contract\MemberApproval::tryFrom($link->approval_status);
                                    $isMe = $link->tenant->user_id === $user->id;
                                    $canManage = $household['isOwner'] && !$link->is_primary && $approval === \App\Enums\Contract\MemberApproval::Approved;
                                    $canDeclareFor = $household['isOwner'] && !$link->is_primary && !$link->tenant->user_id
                                        && $link->created_by === $user->id && !$link->tenant->isVerified();
                                @endphp
                                <div class="px-4 py-3.5 space-y-2.5">
                                    <div class="flex items-center gap-3 min-w-0">
                                        @include('partials.avatar', ['name' => $link->tenant->full_name, 'size' => 'w-9 h-9 text-xs'])
                                        <div class="min-w-0 flex-1">
                                            <p class="text-sm font-semibold text-slate-900 break-words">
                                                {{ $link->tenant->full_name }}
                                                @if($isMe)<span class="text-slate-400 font-normal">(bạn)</span>@endif
                                            </p>
                                            <div class="mt-0.5 flex flex-wrap items-center gap-1.5 text-xs text-slate-500">
                                                <span>{{ $link->tenant->phone ?? 'Chưa có SĐT' }}{{ $link->is_primary ? ' · Chủ hộ' : '' }}{{ $link->tenant->user_id ? ' · Có TK' : '' }}</span>
                                                @if($approval && !$link->is_primary && $approval !== \App\Enums\Contract\MemberApproval::Approved)
                                                    <span class="badge {{ $approval->color() }}">{{ $approval->label() }}</span>
                                                @endif
                                            </div>
                                        </div>
                                    </div>
                                    @if($canManage || $canDeclareFor)
                                        <div class="flex flex-wrap gap-2 pl-12">
                                            @if($canDeclareFor)
                                                <a href="{{ route('member.household.members.edit', $link->tenant) }}" class="btn btn-outline btn-sm">Khai hộ</a>
                                            @endif
                                            @if($canManage && !$link->tenant->user_id && $link->tenant->phone)
                                                <form method="POST" action="{{ route('member.household.members.account', $link->tenant) }}" onsubmit="window.showGlobalLoading()">
                                                    @csrf
                                                    <button type="submit" class="btn btn-outline btn-sm">Cấp tài khoản</button>
                                                </form>
                                            @elseif($canManage && $link->tenant->user_id)
                                                <form method="POST" action="{{ route('member.household.members.reset-password', $link->tenant) }}" onsubmit="window.showGlobalLoading()">
                                                    @csrf
                                                    <button type="submit" class="btn btn-outline btn-sm">Đặt lại mật khẩu</button>
                                                </form>
                                            @endif
                                        </div>
                                    @endif
                                </div>
                            @endforeach
                        </div>
                    </x-ui.card>
                </div>
            </div>

            @if($household['isOwner'])
                <x-ui.modal id="household-member-modal" title="Thêm người ở cùng" :formAction="route('member.household.members.store')" enctype="multipart/form-data">
                    <p class="text-xs text-slate-500">Yêu cầu sẽ gửi chủ nhà duyệt.</p>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div><label for="hm-name" class="form-label">Họ và tên</label><input type="text" id="hm-name" name="full_name" required maxlength="255" class="form-input"></div>
                        <div><label for="hm-phone" class="form-label">Số điện thoại</label><input type="text" id="hm-phone" name="phone" inputmode="numeric" class="form-input"></div>
                        <div><label for="hm-dob" class="form-label">Ngày sinh</label><input type="date" id="hm-dob" name="date_of_birth" class="form-input"></div>
                        <div><label for="hm-id" class="form-label">Số CCCD / CMND</label><input type="text" id="hm-id" name="id_number" inputmode="numeric" class="form-input"></div>
                    </div>
                    <div><label for="hm-addr" class="form-label">Địa chỉ thường trú</label><input type="text" id="hm-addr" name="permanent_address" class="form-input"></div>
                    <div class="grid grid-cols-2 gap-3">
                        @include('partials.image-input', ['inputId' => 'hm-front', 'name' => 'id_front', 'label' => 'CCCD mặt trước', 'url' => null])
                        @include('partials.image-input', ['inputId' => 'hm-back', 'name' => 'id_back', 'label' => 'CCCD mặt sau', 'url' => null])
                    </div>
                    <x-slot:footer>
                        <button type="button" onclick="window.closeOverlay('household-member-modal')" class="btn btn-secondary">Đóng</button>
                        <button type="submit" class="btn btn-primary">Gửi yêu cầu</button>
                    </x-slot:footer>
                </x-ui.modal>
            @endif
        @endif
    </div>
@endsection

@if($trend->isNotEmpty())
@push('scripts')
<script>
(function () {
    if (typeof Chart === 'undefined') return;
    const pts = @json($trend->values());
    const ctx = document.getElementById('member-utility-chart');
    if (!ctx) return;

    new Chart(ctx, {
        type: 'bar',
        data: {
            labels: pts.map(p => p.label),
            datasets: [
                { label: 'Điện (kWh)', data: pts.map(p => p.electricQty), backgroundColor: '#f59e0b', borderRadius: 4, maxBarThickness: 22 },
                { label: 'Nước (m³)', data: pts.map(p => p.waterQty), backgroundColor: '#0ea5e9', borderRadius: 4, maxBarThickness: 22 }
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
})();
</script>
@endpush
@endif
