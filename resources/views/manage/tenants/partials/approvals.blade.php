{{--
    Việc chờ duyệt, đặt đầu trang Thành viên. Chỉ render khi có mục chờ.

    @param \Illuminate\Support\Collection $pendingMembers
    @param \Illuminate\Support\Collection $declarations
--}}
<div id="approvals" class="card border-amber-200 overflow-hidden">
    <div class="px-4 py-3 bg-amber-50 border-b border-amber-200 flex items-center justify-between gap-3">
        <p class="text-sm font-bold text-amber-900">Chờ duyệt</p>
        <span class="min-w-[24px] h-6 px-2 rounded-full bg-amber-200 text-amber-900 text-xs font-bold flex items-center justify-center tabular-nums">{{ $pendingMembers->count() + $declarations->count() }}</span>
    </div>

    @if($pendingMembers->isNotEmpty())
        <p class="px-4 pt-3 text-xs font-semibold text-slate-500">Thành viên chờ duyệt</p>
        <div class="divide-y divide-slate-100">
            @foreach($pendingMembers as $link)
                <div class="px-4 py-3 flex flex-col sm:flex-row sm:items-center gap-3">
                    <div class="flex items-center gap-3 min-w-0 flex-1">
                        @include('partials.avatar', ['name' => $link->tenant->full_name, 'size' => 'w-10 h-10 text-xs'])
                        <div class="min-w-0">
                            <p class="text-sm font-semibold text-slate-900 break-words">{{ $link->tenant->full_name }}</p>
                            <a href="{{ route('manage.rooms.show', $link->contract->room) }}" class="text-xs text-indigo-600 hover:underline break-words">Phòng {{ $link->contract->room->name }}, {{ $link->contract->room->property->name }}</a>
                        </div>
                    </div>
                    <div class="grid grid-cols-2 sm:flex gap-2 shrink-0">
                        <button type="button" onclick="window.rejectMember({{ $link->id }}, @js($link->tenant->full_name))" class="btn btn-secondary">Từ chối</button>
                        <form method="POST" action="{{ route('manage.approvals.members.approve', $link) }}" onsubmit="window.showGlobalLoading()">
                            @csrf
                            <button type="submit" class="btn btn-success w-full">Duyệt</button>
                        </form>
                    </div>
                </div>
            @endforeach
        </div>
    @endif

    @if($declarations->isNotEmpty())
        <p class="px-4 pt-3 text-xs font-semibold text-slate-500">Khai báo thông tin chờ duyệt</p>
        <div class="divide-y divide-slate-100">
            @foreach($declarations as $tenant)
                @php
                    $facts = [
                        'CCCD' => $tenant->id_number,
                        'Ngày sinh' => $tenant->date_of_birth?->format('d/m/Y'),
                        'Điện thoại' => $tenant->phone,
                        'Thường trú' => $tenant->permanent_address
                    ];
                    $images = array_filter([
                        'front' => $tenant->id_front_path ? 'Mặt trước' : null,
                        'back' => $tenant->id_back_path ? 'Mặt sau' : null
                    ]);
                @endphp
                <div class="px-4 py-3 space-y-3">
                    <div class="flex items-center gap-3">
                        @include('partials.avatar', ['name' => $tenant->full_name, 'size' => 'w-10 h-10 text-xs'])
                        <div class="min-w-0 flex-1">
                            <p class="text-sm font-semibold text-slate-900 break-words">{{ $tenant->full_name }}</p>
                            <p class="text-xs text-slate-500">Gửi lúc {{ $tenant->updated_at?->format('H:i d/m/Y') }}</p>
                        </div>
                    </div>

                    <dl class="grid grid-cols-2 gap-x-3 gap-y-2 text-sm">
                        @foreach($facts as $label => $value)
                            <div class="min-w-0 {{ $loop->last ? 'col-span-2' : '' }}">
                                <dt class="text-xs text-slate-500">{{ $label }}</dt>
                                <dd class="font-semibold text-slate-800 break-words">{{ $value ?? 'Chưa có' }}</dd>
                            </div>
                        @endforeach
                    </dl>

                    @if($images)
                        <div class="grid grid-cols-2 gap-2">
                            @foreach($images as $side => $label)
                                <a href="{{ route('tenants.id-image', [$tenant, $side]) }}" target="_blank" rel="noopener" class="relative block rounded-lg overflow-hidden border border-slate-200 bg-slate-100 aspect-[3/2]">
                                    <img src="{{ route('tenants.id-image', [$tenant, $side]) }}" loading="lazy" alt="CCCD {{ $label }}" class="w-full h-full object-cover">
                                    <span class="absolute left-2 bottom-2 px-2 py-0.5 rounded bg-slate-900/70 text-white text-[10px] font-semibold">{{ $label }}</span>
                                </a>
                            @endforeach
                        </div>
                    @else
                        <p class="rounded-lg bg-amber-50 text-amber-700 text-xs font-semibold px-3 py-2">Chưa tải ảnh CCCD</p>
                    @endif

                    <div class="grid grid-cols-2 sm:flex sm:justify-end gap-2">
                        <button type="button" onclick="window.rejectMember({{ $tenant->id }}, @js($tenant->full_name), 'declaration')" class="btn btn-secondary">Trả lại</button>
                        <form method="POST" action="{{ route('manage.approvals.declarations.verify', $tenant) }}" onsubmit="window.showGlobalLoading()">
                            @csrf
                            <button type="submit" class="btn btn-success w-full">Duyệt</button>
                        </form>
                    </div>
                </div>
            @endforeach
        </div>
    @endif
    <div class="h-3"></div>
</div>

<form id="reject-form" method="POST" class="hidden">@csrf<input type="hidden" name="reason"></form>

@push('scripts')
<script>
    const rejectUrls = {
        member: @js(route('manage.approvals.members.reject', ['link' => '__ID__'])),
        declaration: @js(route('manage.approvals.declarations.return', ['tenant' => '__ID__']))
    };

    /** Từ chối bắt buộc có lý do: hỏi bằng Swal input rồi submit form ẩn. */
    window.rejectMember = function (id, name, kind = 'member') {
        window.swalDanger.fire({
            icon: 'warning',
            iconColor: '#e11d48',
            titleText: (kind === 'declaration' ? 'Trả lại khai báo của ' : 'Từ chối ') + name + '?',
            input: 'textarea',
            inputPlaceholder: 'Lý do từ chối (bắt buộc)',
            inputValidator: (v) => !v || !v.trim() ? 'Vui lòng nhập lý do.' : null,
            showCancelButton: true,
            confirmButtonText: 'Từ chối',
            cancelButtonText: 'Hủy'
        }).then(r => {
            if (!r.isConfirmed) return;
            const form = document.getElementById('reject-form');
            form.action = rejectUrls[kind].replace('__ID__', id);
            form.querySelector('[name="reason"]').value = r.value;
            window.showGlobalLoading();
            form.submit();
        });
    };
</script>
@endpush
