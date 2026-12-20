@extends('layouts.app')

@section('title', 'Phòng của tôi')

@if($household && $household['isOwner'])
    @section('page_actions')
        <button type="button" onclick="window.openOverlay('household-member-modal')" class="btn btn-primary w-full sm:w-auto">
            <i data-lucide="user-plus" class="w-4 h-4"></i> Thêm người ở cùng
        </button>
    @endsection
@endif

@section('content')
    <div class="space-y-4">
        {{-- Thông báo việc cần làm ngay (chỉ hiện khi có) --}}
        @if($profile && in_array($profile->info_status, ['draft', 'rejected'], true))
            @php $isRejected = $profile->info_status === 'rejected'; @endphp
            <a href="{{ route('member.profile.edit') }}"
               class="flex items-center gap-3 rounded-xl border px-4 py-3 transition-colors {{ $isRejected ? 'bg-rose-50 border-rose-200 hover:bg-rose-100/70' : 'bg-amber-50 border-amber-200 hover:bg-amber-100/70' }}">
                <i data-lucide="{{ $isRejected ? 'alert-circle' : 'id-card' }}" class="w-4 h-4 shrink-0 {{ $isRejected ? 'text-rose-600' : 'text-amber-600' }}"></i>
                <span class="min-w-0 flex-1 text-sm font-medium break-words {{ $isRejected ? 'text-rose-800' : 'text-amber-900' }}">
                    {{ $isRejected ? 'Hồ sơ bị trả lại, bấm để sửa và gửi lại.' : 'Chưa khai báo thông tin cá nhân.' }}
                </span>
                <span class="text-xs font-semibold whitespace-nowrap {{ $isRejected ? 'text-rose-700' : 'text-amber-800' }}">{{ $isRejected ? 'Sửa ngay' : 'Khai báo' }}</span>
                <i data-lucide="chevron-right" class="w-4 h-4 shrink-0 {{ $isRejected ? 'text-rose-400' : 'text-amber-500' }}"></i>
            </a>
        @endif

        @if(!$household)
            <div class="card">
                @include('partials.empty-state', ['icon' => 'door-closed', 'title' => 'Bạn chưa thuộc phòng nào', 'text' => 'Liên hệ chủ nhà nếu có nhầm lẫn.'])
            </div>
            @include('member.invoices.partials.summary-card', ['billing' => $billing])
        @else
            @php
                $room = $household['room'];
                $residentCount = $household['links']->where('approval_status', \App\Enums\Contract\MemberApproval::Approved->value)->count();
                $contractStatus = $contractDocument ? \App\Enums\Contract\ContractDocumentStatus::tryFrom($contractDocument->status) : null;
                $contractAwaiting = $household['isOwner'] && $contractStatus === \App\Enums\Contract\ContractDocumentStatus::Pending;
            @endphp

            @if($contractAwaiting)
                <a href="{{ route('member.contract.show') }}"
                   class="flex items-center gap-3 rounded-xl border px-4 py-3 bg-amber-50 border-amber-200 hover:bg-amber-100/70 transition-colors">
                    <i data-lucide="file-signature" class="w-4 h-4 text-amber-600 shrink-0"></i>
                    <span class="min-w-0 flex-1 text-sm font-medium text-amber-900 break-words">Chủ nhà đã gửi hợp đồng, chờ bạn duyệt.</span>
                    <span class="text-xs font-semibold text-amber-800 whitespace-nowrap">Xem và duyệt</span>
                    <i data-lucide="chevron-right" class="w-4 h-4 text-amber-500 shrink-0"></i>
                </a>
            @endif

            <div class="grid grid-cols-1 lg:grid-cols-12 gap-4 items-start">
                {{-- Cột trái: Thông tin phòng đang thuê --}}
                <div class="lg:col-span-7 space-y-4 min-w-0">
                    <div class="card p-4 sm:p-5">
                        <div class="flex items-start justify-between gap-3">
                            <div class="min-w-0">
                                <p class="text-xs text-slate-500 break-words">{{ $room->property->name }}</p>
                                <p class="text-2xl font-bold text-slate-900 tracking-tight break-words mt-0.5">Phòng {{ $room->name }}</p>
                                <p class="text-sm text-slate-500 break-words mt-0.5">{{ $room->property->address }}</p>
                            </div>
                            <span class="badge shrink-0 {{ $household['isOwner'] ? 'bg-indigo-50 text-indigo-700 ring-indigo-600/20' : 'bg-sky-50 text-sky-700 ring-sky-600/20' }}">{{ $household['isOwner'] ? 'Chủ hộ' : 'Thành viên' }}</span>
                        </div>
                        <div class="flex flex-wrap items-center gap-x-4 gap-y-1 text-xs text-slate-500 mt-3 pt-3 border-t border-slate-100">
                            <span>Vào ở {{ $household['contract']->start_date->format('d/m/Y') }}</span>
                            @if($contractDocument)
                                <a href="{{ route('member.contract.show') }}" class="font-medium text-indigo-600 hover:underline">HĐ {{ $contractDocument->code }}</a>
                            @endif
                        </div>
                    </div>

                    @include('partials.room-info', ['room' => $room, 'document' => $contractDocument, 'residentCount' => $residentCount])
                </div>

                {{-- Cột phải: Công nợ + Người trong phòng --}}
                <div class="lg:col-span-5 space-y-4 min-w-0">
                    @include('member.invoices.partials.summary-card', ['billing' => $billing])

                    <div class="card overflow-hidden">
                        <div class="card-header">
                            <h2 class="text-sm font-bold text-slate-900">Người trong phòng</h2>
                            <span class="text-xs text-slate-400">{{ $household['links']->count() }} người</span>
                        </div>
                        <div class="divide-y divide-slate-100">
                            @foreach($household['links'] as $link)
                                @php
                                    $approval = \App\Enums\Contract\MemberApproval::tryFrom($link->approval_status);
                                    $isMe = $link->tenant->user_id === $user->id;
                                    $canManage = $household['isOwner'] && !$link->is_primary && $approval === \App\Enums\Contract\MemberApproval::Approved;
                                    $canDeclareFor = $household['isOwner'] && !$link->is_primary && !$link->tenant->user_id
                                        && $link->created_by === $user->id && !$link->tenant->isVerified();
                                @endphp
                                <div class="px-4 py-3 space-y-2.5">
                                    <div class="flex items-center gap-3 min-w-0">
                                        @include('partials.avatar', ['name' => $link->tenant->full_name, 'size' => 'w-9 h-9 text-xs'])
                                        <div class="min-w-0 flex-1">
                                            <p class="text-sm font-semibold text-slate-900 break-words">
                                                {{ $link->tenant->full_name }}
                                                @if($isMe)<span class="text-slate-400 font-normal">(bạn)</span>@endif
                                            </p>
                                            <div class="mt-0.5 flex flex-wrap items-center gap-1.5 text-xs text-slate-500">
                                                <span>{{ $link->tenant->phone ?? 'Chưa có SĐT' }}</span>
                                                @if($link->is_primary)<span class="badge bg-indigo-50 text-indigo-700 ring-indigo-600/20">Chủ hộ</span>@endif
                                                @if($approval && !$link->is_primary)<span class="badge {{ $approval->color() }}">{{ $approval->label() }}</span>@endif
                                                @if($link->tenant->user_id)<span class="badge bg-emerald-50 text-emerald-700 ring-emerald-600/20">Có TK</span>@endif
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
                    </div>
                </div>
            </div>

            @if($household['isOwner'])
                <div id="household-member-modal" data-close-fn="closeActiveModal" onclick="if (event.target === this) window.closeOverlay('household-member-modal')"
                     class="hidden fixed inset-0 z-50 bg-slate-900/40 opacity-0 transition-opacity duration-300 flex items-end sm:items-center justify-center sm:p-4">
                    <form method="POST" action="{{ route('member.household.members.store') }}" enctype="multipart/form-data" data-panel onsubmit="window.showGlobalLoading()"
                          class="bg-white rounded-t-2xl sm:rounded-2xl w-full max-w-lg max-h-[92dvh] overflow-y-auto scale-95 transition-transform duration-300 pb-safe">
                        @csrf
                        @include('partials.modal-header', ['modalId' => 'household-member-modal', 'title' => 'Thêm người ở cùng'])
                        <div class="p-5 sm:p-6 space-y-4">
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
                        </div>
                        <div class="px-5 sm:px-6 py-4 border-t border-slate-100 grid grid-cols-2 sm:flex sm:justify-end gap-2">
                            <button type="button" onclick="window.closeOverlay('household-member-modal')" class="btn btn-secondary">Đóng</button>
                            <button type="submit" class="btn btn-primary">Gửi yêu cầu</button>
                        </div>
                    </form>
                </div>
            @endif
        @endif
    </div>
@endsection
