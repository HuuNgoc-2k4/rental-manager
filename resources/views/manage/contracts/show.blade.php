@extends('layouts.app')

@php
    $status = \App\Enums\Contract\ContractDocumentStatus::tryFrom($document->status);
    $editable = !$document->isApproved();
    $editing = $editable && $editing;
    $canSubmit = in_array($document->status, ['draft', 'rejected'], true);
    $breadcrumbs = [
        ['name' => 'Hợp đồng', 'url' => route('manage.contracts.index')],
        ['name' => 'Phòng '.$document->room_name, 'url' => route('manage.rooms.show', $document->contract->room_id)],
        ['name' => $document->code, 'url' => '#']
    ];
    $timeline = array_filter([
        ['file-plus-2', 'Lập lúc', $document->created_at],
        $document->submitted_at ? ['send', 'Gửi chủ hộ lúc', $document->submitted_at] : null,
        $document->approved_at ? ['badge-check', 'Chủ hộ duyệt lúc', $document->approved_at] : null
    ]);
@endphp

@section('title', 'Hợp đồng phòng '.$document->room_name)
@section('subtitle', 'Số '.$document->code.' · '.($document->tenant['full_name'] ?? 'Chưa có bên thuê'))

@section('title_action')
    @if($status)<span class="badge {{ $status->color() }}">{{ $status->label() }}</span>@endif
@endsection

@section('page_actions')
    <div class="flex gap-2 w-full sm:w-auto">
        @if($document->isApproved())
            <a href="{{ route('manage.contracts.documents.word', $document) }}" class="btn btn-outline flex-1 sm:flex-none"><i data-lucide="file-type" class="w-4 h-4"></i> Tải Word</a>
            <a href="{{ route('manage.contracts.documents.pdf', $document) }}" class="btn btn-primary flex-1 sm:flex-none"><i data-lucide="file-down" class="w-4 h-4"></i> Tải PDF</a>
        @elseif($editing)
            <a href="{{ route('manage.contracts.documents.show', $document) }}" class="btn btn-outline flex-1 sm:flex-none">Hủy</a>
            <button type="submit" form="document-form" class="btn btn-primary flex-1 sm:flex-none"><i data-lucide="save" class="w-4 h-4"></i> Lưu thay đổi</button>
        @else
            <a href="{{ route('manage.contracts.documents.show', [$document, 'edit' => 1]) }}" class="btn {{ $canSubmit ? 'btn-outline' : 'btn-primary' }} flex-1 sm:flex-none"><i data-lucide="pencil" class="w-4 h-4"></i> Sửa nội dung</a>
            @if($canSubmit)
                <button type="button" class="btn btn-primary flex-1 sm:flex-none" onclick="window.confirmSubmit('document-submit-form', { title: 'Gửi chủ hộ duyệt?', html: '<p class=\'text-sm text-slate-600 break-words\'>Chủ hộ sẽ thấy toàn văn hợp đồng để duyệt.</p>', confirmText: 'Gửi duyệt' })"><i data-lucide="send" class="w-4 h-4"></i> Gửi duyệt</button>
            @endif
        @endif
    </div>
@endsection

@section('content')
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-4 items-start">
        <div class="lg:col-span-4 xl:col-span-3 space-y-4 lg:order-2 lg:sticky lg:top-0">
            <x-ui.card title="Trạng thái văn bản">
                <x-slot:actions>
                    @if($status)<span class="badge {{ $status->color() }}">{{ $status->label() }}</span>@endif
                </x-slot:actions>

                <div class="space-y-3">
                    @if($status === \App\Enums\Contract\ContractDocumentStatus::Rejected && $document->reject_reason)
                        <div class="rounded-xl bg-rose-50 border border-rose-200 p-3">
                            <p class="text-xs font-semibold text-rose-700">Chủ hộ yêu cầu sửa</p>
                            <p class="text-xs text-rose-800 mt-1 break-words whitespace-pre-line">{{ $document->reject_reason }}</p>
                        </div>
                    @elseif($status === \App\Enums\Contract\ContractDocumentStatus::Pending)
                        <p class="text-xs text-amber-800 rounded-xl bg-amber-50 border border-amber-200 p-3 break-words">Đang chờ chủ hộ duyệt. Sửa lúc này sẽ đưa về bản nháp.</p>
                    @elseif($status === \App\Enums\Contract\ContractDocumentStatus::Approved)
                        <p class="text-xs text-emerald-800 rounded-xl bg-emerald-50 border border-emerald-200 p-3 break-words">Đã duyệt và khóa để ký bản in.</p>
                    @endif

                    @if($synced)
                        <p class="text-xs text-teal-900 rounded-xl bg-teal-50 border border-teal-200 p-3 break-words">Đã tự cập nhật theo hồ sơ: {{ implode(', ', $synced) }}.</p>
                    @endif

                    <ul class="space-y-2 text-xs text-slate-500 pt-2 border-t border-slate-100">
                        @foreach($timeline as [$icon, $label, $time])
                            <li class="flex justify-between gap-2">
                                <span>{{ $label }}</span>
                                <b class="text-slate-700 tabular-nums">{{ $time->format('H:i d/m/Y') }}</b>
                            </li>
                        @endforeach
                    </ul>
                </div>
            </x-ui.card>

            @if($editable && $canSubmit)
                <form id="document-submit-form" method="POST" action="{{ route('manage.contracts.documents.submit', $document) }}" class="hidden">@csrf</form>
            @endif
        </div>

        @if($editing)
            <form id="document-form" method="POST" action="{{ route('manage.contracts.documents.update', $document) }}" class="lg:col-span-8 xl:col-span-9 lg:order-1 space-y-3 min-w-0">
                @csrf @method('PUT')

                {{-- Sticky Editor Toolbar --}}
                <div class="sticky top-0 z-20 card px-4 py-2.5 flex flex-wrap items-center justify-between gap-2 bg-white/95 backdrop-blur">
                    <div class="flex items-center gap-2 text-xs text-slate-600 min-w-0">
                        <span class="w-2 h-2 rounded-full bg-teal-600 shrink-0"></span>
                        <span class="break-words">Bấm trực tiếp vào các vùng tô sáng trên hợp đồng để chỉnh sửa.</span>
                        <span id="doc-dirty-badge" class="hidden badge bg-amber-50 text-amber-800 ring-amber-600/20">Chưa lưu</span>
                    </div>
                    <div class="flex items-center gap-2 shrink-0">
                        <button type="button" id="doc-jump-empty-btn" class="hidden btn btn-soft btn-sm">
                            Ô trống (<span id="doc-missing-count" class="tabular-nums">0</span>)
                        </button>
                        <button type="submit" class="btn btn-primary btn-sm"><i data-lucide="save" class="w-3.5 h-3.5"></i> Lưu</button>
                    </div>
                </div>

                <div class="card p-4 sm:p-8 min-w-0">
                    @include('contracts.document', ['document' => $document, 'fontFamily' => "'Times New Roman', Times, serif", 'fontSize' => '15px', 'editable' => true])

                    <div class="flex justify-end gap-2 mt-8 pt-4 border-t border-slate-100">
                        <a href="{{ route('manage.contracts.documents.show', $document) }}" class="btn btn-secondary">Hủy</a>
                        <button type="submit" class="btn btn-primary"><i data-lucide="save" class="w-4 h-4"></i> Lưu thay đổi</button>
                    </div>
                </div>
            </form>
        @else
            <div class="lg:col-span-8 xl:col-span-9 lg:order-1 card p-4 sm:p-8 min-w-0">
                @include('contracts.document', ['document' => $document, 'fontFamily' => "'Times New Roman', Times, serif", 'fontSize' => '15px', 'editable' => false])
            </div>
        @endif
    </div>
@endsection

@if($editing)
    @push('scripts')
        <script src="{{ asset('js/pages/contract-editor.js') }}"></script>
    @endpush
@endif
