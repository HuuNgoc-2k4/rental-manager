@extends('layouts.app')

@section('title', 'Hợp đồng thuê')

@php
    $status = $document ? \App\Enums\Contract\ContractDocumentStatus::tryFrom($document->status) : null;
    $awaitingOwner = $isOwner && $status === \App\Enums\Contract\ContractDocumentStatus::Pending;
@endphp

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
        <div class="grid grid-cols-1 lg:grid-cols-3 gap-5 items-start">
            <div class="space-y-4 lg:order-2 lg:sticky lg:top-0">
                <div class="card p-4 sm:p-5 space-y-4">
                    <div class="flex items-center justify-between gap-3">
                        <div class="min-w-0">
                            <p class="section-label">Số hợp đồng</p>
                            <p class="text-sm font-bold text-slate-900 break-words mt-0.5">{{ $document->code }}</p>
                        </div>
                        @if($status)<span class="badge {{ $status->color() }}">{{ $status->label() }}</span>@endif
                    </div>

                    @if($awaitingOwner)
                        <p class="text-xs text-slate-600 rounded-lg bg-amber-50 p-3 break-words">Đọc kỹ toàn văn trước khi đồng ý. Bạn xác nhận thay cho cả hộ.</p>
                        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-1 gap-2">
                            <button type="button" class="btn btn-success"
                                    onclick="window.confirmSubmit('contract-approve-form', { title: 'Đồng ý hợp đồng?', html: '<p class=&quot;text-sm text-slate-600 break-words&quot;>Hợp đồng sẽ bị khóa để chủ nhà in ra cho hai bên ký.</p>', confirmText: 'Đồng ý' })">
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
                            <p class="text-xs font-bold text-rose-700">Bạn đã yêu cầu sửa</p>
                            <p class="text-sm font-medium text-rose-800 mt-1 break-words whitespace-pre-line">{{ $document->reject_reason }}</p>
                            <p class="text-xs text-rose-600 mt-2">Chờ chủ nhà cập nhật.</p>
                        </div>
                    @elseif($document->approved_at)
                        <p class="text-xs text-emerald-700 rounded-lg bg-emerald-50 p-3 break-words">Chủ hộ đã đồng ý lúc {{ $document->approved_at->format('H:i d/m/Y') }}.</p>
                    @endif
                </div>
            </div>

            <div class="lg:col-span-2 lg:order-1 card p-4 sm:p-8 min-w-0">
                @include('contracts.document', ['document' => $document, 'fontFamily' => "'Times New Roman', Times, serif", 'fontSize' => '15px'])
            </div>
        </div>

        @if($awaitingOwner)
            <div id="contract-reject-modal" data-close-fn="closeActiveModal" onclick="if (event.target === this) window.closeOverlay('contract-reject-modal')"
                 class="hidden fixed inset-0 z-50 bg-slate-900/40 opacity-0 transition-opacity duration-300 flex items-end sm:items-center justify-center sm:p-4">
                <form method="POST" action="{{ route('member.household.contract.reject') }}" data-panel onsubmit="window.showGlobalLoading()"
                      class="bg-white rounded-t-2xl sm:rounded-2xl w-full max-w-lg max-h-[92dvh] overflow-y-auto scale-95 transition-transform duration-300 pb-safe">
                    @csrf
                    <input type="hidden" name="version" value="{{ $document->updated_at?->timestamp }}">
                    @include('partials.modal-header', ['modalId' => 'contract-reject-modal', 'title' => 'Yêu cầu sửa hợp đồng'])
                    <div class="p-5 sm:p-6 space-y-3">
                        <label for="reject-reason" class="form-label">Cần sửa gì?</label>
                        <textarea id="reject-reason" name="reject_reason" rows="4" required maxlength="500" placeholder="VD: Sai ngày sinh của tôi, giá gửi xe đã thỏa thuận là 80.000đ" class="form-input">{{ old('reject_reason') }}</textarea>
                    </div>
                    <div class="px-5 sm:px-6 py-4 border-t border-slate-100 grid grid-cols-2 sm:flex sm:justify-end gap-3">
                        <button type="button" onclick="window.closeOverlay('contract-reject-modal')" class="btn btn-secondary">Đóng</button>
                        <button type="submit" class="btn btn-primary">Gửi yêu cầu</button>
                    </div>
                </form>
            </div>
        @endif
    @endif
@endsection
