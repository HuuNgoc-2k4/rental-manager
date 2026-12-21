@extends('layouts.app')

@php
    $status = \App\Enums\Contract\ContractDocumentStatus::tryFrom($document->status);
    $editable = !$document->isApproved();
    $editing = $editable && $editing;
    $canSubmit = in_array($document->status, ['draft', 'rejected'], true);
    $breadcrumbs = [
        ['name' => 'Phòng trọ', 'url' => route('manage.rooms.index')],
        ['name' => 'Phòng '.$document->room_name, 'url' => route('manage.rooms.show', $document->contract->room_id)],
        ['name' => 'Hợp đồng', 'url' => '#']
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
            <div class="card p-4 space-y-3">
                <div class="flex items-center justify-between gap-2">
                    <h2 class="text-sm font-bold text-slate-900">Trạng thái</h2>
                    @if($status)<span class="badge {{ $status->color() }}">{{ $status->label() }}</span>@endif
                </div>

                @if($status === \App\Enums\Contract\ContractDocumentStatus::Rejected && $document->reject_reason)
                    <div class="rounded-lg bg-rose-50 border border-rose-100 p-3">
                        <p class="text-xs font-semibold text-rose-700">Chủ hộ yêu cầu sửa</p>
                        <p class="text-xs text-rose-800 mt-1 break-words whitespace-pre-line">{{ $document->reject_reason }}</p>
                    </div>
                @elseif($status === \App\Enums\Contract\ContractDocumentStatus::Pending)
                    <p class="text-xs text-amber-800 rounded-lg bg-amber-50 p-2.5 break-words">Đang chờ chủ hộ duyệt. Sửa lúc này sẽ đưa về bản nháp.</p>
                @elseif($status === \App\Enums\Contract\ContractDocumentStatus::Approved)
                    <p class="text-xs text-emerald-800 rounded-lg bg-emerald-50 p-2.5 break-words">Đã duyệt và khóa.</p>
                @endif

                @if($synced)
                    <p class="text-xs text-orange-800 rounded-lg bg-orange-50 border border-orange-200/70 p-2.5 break-words">Đã tự cập nhật theo hồ sơ: {{ implode(', ', $synced) }}.</p>
                @endif

                <ul class="space-y-1.5 text-xs text-slate-500 pt-1 border-t border-slate-100">
                    @foreach($timeline as [$icon, $label, $time])
                        <li class="flex justify-between gap-2"><span>{{ $label }}</span><b class="text-slate-700 tabular-nums">{{ $time->format('H:i d/m/Y') }}</b></li>
                    @endforeach
                </ul>

                @if($editing)
                    <p class="text-xs text-slate-500 pt-2 border-t border-slate-100 break-words">Bấm vào vùng nền cam nhạt trên văn bản để sửa trực tiếp.</p>
                @endif
            </div>

            @if($editable && $canSubmit)
                <form id="document-submit-form" method="POST" action="{{ route('manage.contracts.documents.submit', $document) }}" class="hidden">@csrf</form>
            @endif
        </div>

        @if($editing)
            <form id="document-form" method="POST" action="{{ route('manage.contracts.documents.update', $document) }}" class="lg:col-span-8 xl:col-span-9 lg:order-1 card p-4 sm:p-8 min-w-0">
                @csrf @method('PUT')
                @include('contracts.document', ['document' => $document, 'fontFamily' => "'Times New Roman', Times, serif", 'fontSize' => '15px', 'editable' => true])

                <div class="flex justify-end gap-2 mt-8 pt-4 border-t border-slate-100">
                    <a href="{{ route('manage.contracts.documents.show', $document) }}" class="btn btn-secondary">Hủy</a>
                    <button type="submit" class="btn btn-primary"><i data-lucide="save" class="w-4 h-4"></i> Lưu thay đổi</button>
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
<script>
    (function () {
        const form = document.getElementById('document-form');
        const numberTypes = ['int', 'day', 'money'];

        /** Bật chế độ gõ trực tiếp, trình duyệt cũ không có plaintext-only thì dùng true và tự chặn dán định dạng. */
        function enableTyping(root) {
            root.querySelectorAll('[data-name]:not(input)').forEach(function (el) {
                try { el.contentEditable = 'plaintext-only'; } catch (e) { el.contentEditable = 'true'; }
                if (el.contentEditable !== 'plaintext-only') el.contentEditable = 'true';
            });
        }

        /** Đánh lại STT và chỉ số trong tên field theo thứ tự dòng của từng bảng. */
        function renumber() {
            document.querySelectorAll('[data-rows]').forEach(function (body) {
                body.querySelectorAll('[data-row]').forEach(function (row, index) {
                    const stt = row.querySelector('[data-stt]');
                    if (stt) stt.textContent = index + 1 + Number(stt.dataset.offset || 0);
                    row.querySelectorAll('[data-name]').forEach(function (el) {
                        el.dataset.name = el.dataset.name.replace(/\[(\d+|\*)\]/, '[' + index + ']');
                    });
                });
            });
        }

        function formatMoney(el) {
            const digits = el.textContent.replace(/\D/g, '');
            el.textContent = digits === '' ? '' : Number(digits).toLocaleString('vi-VN');
        }

        form.addEventListener('keydown', function (event) {
            const el = event.target;
            if (event.key === 'Enter' && el.dataset && el.dataset.name && el.dataset.type !== 'multiline' && el.tagName !== 'INPUT') event.preventDefault();
        });

        form.addEventListener('input', function (event) {
            const el = event.target;
            if (!el.dataset || !el.dataset.type) return;
            let text = el.textContent;
            if (numberTypes.includes(el.dataset.type)) text = text.replace(/\D/g, '');
            else if (el.dataset.type === 'area') text = text.replace(/[^\d.,]/g, '');
            if (text !== el.textContent) {
                el.textContent = text;
                const range = document.createRange();
                range.selectNodeContents(el);
                range.collapse(false);
                const selection = window.getSelection();
                selection.removeAllRanges();
                selection.addRange(range);
            }
            // Firefox để lại <br> khi xóa hết chữ, làm mất gợi ý của ô trống
            if (el.textContent === '') el.innerHTML = '';
        });

        form.addEventListener('paste', function (event) {
            if (!event.target.dataset || !event.target.dataset.name || event.target.tagName === 'INPUT') return;
            event.preventDefault();
            const text = (event.clipboardData || window.clipboardData).getData('text');
            document.execCommand('insertText', false, event.target.dataset.type === 'multiline' ? text : text.replace(/\s+/g, ' '));
        });

        form.addEventListener('focusin', function (event) {
            const el = event.target;
            if (el.dataset && el.dataset.type === 'money') el.textContent = el.textContent.replace(/\D/g, '');
        });

        form.addEventListener('focusout', function (event) {
            const el = event.target;
            if (el.dataset && el.dataset.type === 'money') formatMoney(el);
        });

        form.addEventListener('click', function (event) {
            const add = event.target.closest('[data-add-row]');
            if (add) {
                const type = add.dataset.addRow;
                const body = document.querySelector('[data-rows="' + type + '"]');
                body.insertAdjacentHTML('beforeend', document.getElementById('cd-' + type + '-template').innerHTML);
                enableTyping(body.lastElementChild);
                renumber();
                const first = body.lastElementChild.querySelector('[data-name]');
                if (first) first.focus();
                return;
            }
            const remove = event.target.closest('[data-remove-row]');
            if (remove) {
                remove.closest('[data-row]').remove();
                renumber();
            }
        });

        // Theo dõi thay đổi chưa lưu: cảnh báo khi rời trang
        let dirty = false;
        form.addEventListener('input', function () { dirty = true; });
        form.addEventListener('change', function () { dirty = true; });
        window.addEventListener('beforeunload', function (event) {
            if (dirty) { event.preventDefault(); event.returnValue = ''; }
        });

        form.addEventListener('submit', function () {
            dirty = false;
            // Bỏ dòng bảng để trống hoàn toàn, tránh báo lỗi "thiếu họ tên / tên khoản phí"
            document.querySelectorAll('[data-rows] [data-row]').forEach(function (row) {
                const blank = Array.from(row.querySelectorAll('[data-name]')).every(function (el) {
                    return (el.tagName === 'INPUT' ? el.value : el.textContent).trim() === '';
                });
                if (blank) row.remove();
            });
            renumber();
            form.querySelectorAll('input[data-generated]').forEach(function (el) { el.remove(); });

            form.querySelectorAll('[data-name]').forEach(function (el) {
                if (el.tagName === 'INPUT') {
                    el.name = el.dataset.name;
                    return;
                }
                let value = (el.dataset.type === 'multiline' ? el.innerText : el.textContent).trim();
                if (numberTypes.includes(el.dataset.type)) value = value.replace(/\D/g, '');
                else if (el.dataset.type === 'area') value = value.replace(',', '.');
                const hidden = document.createElement('input');
                hidden.type = 'hidden';
                hidden.name = el.dataset.name;
                hidden.value = value;
                hidden.dataset.generated = '1';
                form.appendChild(hidden);
            });
            window.showGlobalLoading();
        });

        enableTyping(form);
        renumber();
    })();
</script>
@endpush
@endif
