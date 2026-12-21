@extends('layouts.app')

@section('title', 'Hợp đồng thuê')

@php
    $status = $document ? \App\Enums\Contract\ContractDocumentStatus::tryFrom($document->status) : null;
    $awaitingOwner = $isOwner && $status === \App\Enums\Contract\ContractDocumentStatus::Pending;
@endphp

@section('title_action')
    @if($status)<span class="badge {{ $status->color() }}">{{ $status->label() }}</span>@endif
@endsection

@section('content')
    @if(!$household)
        <div class="card">
            @include('partials.empty-state', ['icon' => 'door-closed', 'title' => 'Bạn chưa thuộc phòng nào', 'text' => 'Liên hệ chủ nhà nếu có nhầm lẫn.'])
        </div>
    @elseif(!$document)
        <div class="card">
            @include('partials.empty-state', [
                'icon' => 'file-clock',
                'title' => 'Chưa có hợp đồng để xem',
                'text' => $isOwner ? 'Hợp đồng hiện ở đây khi chủ nhà gửi duyệt.' : 'Hợp đồng hiện ở đây sau khi chủ hộ duyệt.'
            ])
        </div>
    @else
        <div class="grid grid-cols-1 lg:grid-cols-12 gap-4 items-start">
            <div class="lg:col-span-4 xl:col-span-3 space-y-4 lg:order-2 lg:sticky lg:top-0">
                <div class="card p-4 space-y-3.5">
                    <div class="flex items-center justify-between gap-2">
                        <div class="min-w-0">
                            <p class="section-label">Số hợp đồng</p>
                            <p class="text-sm font-bold text-slate-900 break-words mt-0.5">{{ $document->code }}</p>
                        </div>
                        @if($status)<span class="badge {{ $status->color() }}">{{ $status->label() }}</span>@endif
                    </div>

                    @if($awaitingOwner)
                        <p class="text-xs text-amber-800 rounded-lg bg-amber-50 p-3 break-words">Đọc kỹ nội dung trước khi xác nhận thay cho cả hộ.</p>
                        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-1 gap-2">
                            <button type="button" class="btn btn-success"
                                    onclick="window.confirmSubmit('contract-approve-form', { title: 'Đồng ý hợp đồng?', html: '<p class=&quot;text-sm text-slate-600 break-words&quot;>Hợp đồng sẽ khóa để hai bên ký bản in.</p>', confirmText: 'Đồng ý' })">
                                Đồng ý hợp đồng
                            </button>
                            <button type="button" onclick="window.openOverlay('contract-reject-modal')" class="btn btn-danger-soft">
                                Yêu cầu sửa
                            </button>
                        </div>
                        <form id="contract-approve-form" method="POST" action="{{ route('member.household.contract.approve') }}" class="hidden">
                            @csrf
                            <input type="hidden" name="version" value="{{ $document->updated_at?->timestamp }}">
                        </form>
                    @elseif($status === \App\Enums\Contract\ContractDocumentStatus::Rejected)
                        <div class="rounded-lg bg-rose-50 border border-rose-100 p-3">
                            <p class="text-xs font-semibold text-rose-700">Đã yêu cầu sửa</p>
                            <p class="text-xs text-rose-800 mt-1 break-words whitespace-pre-line">{{ $document->reject_reason }}</p>
                        </div>
                    @elseif($document->approved_at)
                        <p class="text-xs text-emerald-800 rounded-lg bg-emerald-50 p-3 break-words">Đã đồng ý lúc {{ $document->approved_at->format('H:i d/m/Y') }}.</p>
                    @endif
                </div>
            </div>

            <div class="lg:col-span-8 xl:col-span-9 lg:order-1 card p-4 sm:p-8 min-w-0">
                @include('contracts.document', ['document' => $document, 'fontFamily' => "'Times New Roman', Times, serif", 'fontSize' => '15px'])
            </div>
        </div>

        @if($awaitingOwner)
            <x-ui.modal id="contract-reject-modal" title="Yêu cầu sửa hợp đồng" :formAction="route('member.household.contract.reject')">
                <input type="hidden" name="version" value="{{ $document->updated_at?->timestamp }}">
                <div>
                    <label for="reject-reason" class="form-label">Nội dung cần sửa</label>
                    <textarea id="reject-reason" name="reject_reason" rows="4" required maxlength="500" placeholder="VD: Sai ngày sinh, giá gửi xe là 80.000đ" class="form-input">{{ old('reject_reason') }}</textarea>
                </div>
                <x-slot:footer>
                    <button type="button" onclick="window.closeOverlay('contract-reject-modal')" class="btn btn-secondary">Đóng</button>
                    <button type="submit" class="btn btn-primary">Gửi yêu cầu</button>
                </x-slot:footer>
            </x-ui.modal>
        @endif
    @endif
@endsection
