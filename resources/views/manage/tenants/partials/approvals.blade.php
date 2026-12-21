{{--
    Việc chờ duyệt (Thành viên ở cùng & Khai báo CCCD), hỗ trợ phóng to + xoay ảnh CCCD trực tiếp trong trang.

    @param \Illuminate\Support\Collection $pendingMembers
    @param \Illuminate\Support\Collection $declarations
--}}
<div id="approvals" class="card border-amber-200/90 overflow-hidden">
    <div class="px-4 py-3 bg-amber-50/90 border-b border-amber-200/80 flex items-center justify-between gap-3">
        <div class="flex items-center gap-2 min-w-0">
            <i data-lucide="user-check" class="w-4 h-4 text-amber-700 shrink-0"></i>
            <p class="text-sm font-bold text-amber-950">Yêu cầu chờ duyệt</p>
        </div>
        <span class="min-w-[22px] h-5 px-1.5 rounded-full bg-amber-200 text-amber-950 text-xs font-bold flex items-center justify-center tabular-nums">{{ $pendingMembers->count() + $declarations->count() }}</span>
    </div>

    @if($pendingMembers->isNotEmpty())
        <p class="px-4 pt-3 pb-1 text-xs font-semibold text-slate-500">Thành viên chờ duyệt ({{ $pendingMembers->count() }})</p>
        <div class="divide-y divide-slate-100">
            @foreach($pendingMembers as $link)
                <div class="px-4 py-3.5 flex flex-col sm:flex-row sm:items-center gap-3">
                    <div class="flex items-center gap-3 min-w-0 flex-1">
                        @include('partials.avatar', ['name' => $link->tenant->full_name, 'size' => 'w-9 h-9 text-xs'])
                        <div class="min-w-0">
                            <p class="text-sm font-semibold text-slate-900 break-words">{{ $link->tenant->full_name }}</p>
                            <a href="{{ route('manage.rooms.show', $link->contract->room) }}" class="text-xs text-teal-700 hover:underline break-words">Phòng {{ $link->contract->room->name }} · {{ $link->contract->room->property->name }}</a>
                        </div>
                    </div>
                    <div class="grid grid-cols-2 sm:flex gap-2 shrink-0">
                        <button type="button" onclick="window.rejectMember({{ $link->id }}, @js($link->tenant->full_name))" class="btn btn-outline btn-sm">Từ chối</button>
                        <form method="POST" action="{{ route('manage.approvals.members.approve', $link) }}" onsubmit="window.showGlobalLoading()">
                            @csrf
                            <button type="submit" class="btn btn-success btn-sm w-full">Duyệt</button>
                        </form>
                    </div>
                </div>
            @endforeach
        </div>
    @endif

    @if($declarations->isNotEmpty())
        <p class="px-4 pt-3 pb-1 text-xs font-semibold text-slate-500 {{ $pendingMembers->isNotEmpty() ? 'border-t border-slate-100' : '' }}">Khai báo thông tin chờ duyệt ({{ $declarations->count() }})</p>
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
                <div class="px-4 py-4 grid grid-cols-1 lg:grid-cols-12 gap-4 items-center">
                    <div class="lg:col-span-5 space-y-2.5 min-w-0">
                        <div class="flex items-center gap-3">
                            @include('partials.avatar', ['name' => $tenant->full_name, 'size' => 'w-9 h-9 text-xs'])
                            <div class="min-w-0">
                                <p class="text-sm font-semibold text-slate-900 break-words">{{ $tenant->full_name }}</p>
                                <p class="text-xs text-slate-500">Gửi lúc {{ $tenant->updated_at?->format('H:i d/m/Y') }}</p>
                            </div>
                        </div>
                        <dl class="grid grid-cols-2 gap-x-4 gap-y-2 text-xs rounded-xl bg-slate-50 border border-slate-100 p-3">
                            @foreach($facts as $label => $value)
                                <div class="min-w-0 {{ $loop->last ? 'col-span-2' : '' }}">
                                    <dt class="text-slate-400">{{ $label }}</dt>
                                    <dd class="font-semibold text-slate-800 break-words mt-0.5 tabular-nums">{{ $value ?? '-' }}</dd>
                                </div>
                            @endforeach
                        </dl>
                    </div>

                    <div class="lg:col-span-5 min-w-0">
                        @if($images)
                            <div class="grid grid-cols-2 gap-2.5 max-w-md">
                                @foreach($images as $side => $label)
                                    @php $imgUrl = route('tenants.id-image', [$tenant, $side]); @endphp
                                    <button type="button" onclick="window.openImageViewer(@js($imgUrl), @js($tenant->full_name.' · CCCD '.$label))"
                                            class="group relative block w-full rounded-xl overflow-hidden border border-slate-200 bg-slate-100 aspect-[3/2] hover:border-teal-400 transition-colors text-left">
                                        <img src="{{ $imgUrl }}" loading="lazy" alt="CCCD {{ $label }}" class="w-full h-full object-cover group-hover:scale-[1.03] transition-transform duration-200">
                                        <span class="absolute left-2 bottom-2 px-2 py-0.5 rounded-md bg-slate-900/75 text-white text-[10px] font-medium">{{ $label }}</span>
                                        <span class="absolute right-2 top-2 w-6 h-6 rounded-md bg-slate-900/60 text-white flex items-center justify-center opacity-80 group-hover:opacity-100">
                                            <i data-lucide="maximize-2" class="w-3 h-3"></i>
                                        </span>
                                    </button>
                                @endforeach
                            </div>
                            <p class="text-[11px] text-slate-400 mt-1.5">Bấm vào ảnh CCCD để phóng to hoặc xoay 90° đối chiếu trực tiếp.</p>
                        @else
                            <p class="inline-flex items-center gap-1.5 rounded-lg bg-amber-50 border border-amber-200 text-amber-800 text-xs font-medium px-3 py-2">
                                <i data-lucide="image-off" class="w-3.5 h-3.5"></i> Chưa tải ảnh CCCD
                            </p>
                        @endif
                    </div>

                    <div class="lg:col-span-2 grid grid-cols-2 lg:flex lg:flex-col gap-2 shrink-0">
                        <form method="POST" action="{{ route('manage.approvals.declarations.verify', $tenant) }}" onsubmit="window.showGlobalLoading()">
                            @csrf
                            <button type="submit" class="btn btn-success btn-sm w-full"><i data-lucide="check" class="w-3.5 h-3.5"></i> Duyệt</button>
                        </form>
                        <button type="button" onclick="window.rejectMember({{ $tenant->id }}, @js($tenant->full_name), 'declaration')" class="btn btn-outline btn-sm w-full">Trả lại</button>
                    </div>
                </div>
            @endforeach
        </div>
    @endif
</div>

<form id="reject-form" method="POST" class="hidden">@csrf<input type="hidden" name="reason"></form>

@push('scripts')
<script>
    const rejectUrls = {
        member: @js(route('manage.approvals.members.reject', ['link' => '__ID__'])),
        declaration: @js(route('manage.approvals.declarations.return', ['tenant' => '__ID__']))
    };

    window.rejectMember = function (id, name, kind = 'member') {
        window.swalDanger.fire({
            icon: 'warning',
            iconColor: '#e11d48',
            titleText: (kind === 'declaration' ? 'Trả lại khai báo của ' : 'Từ chối ') + name + '?',
            input: 'textarea',
            inputPlaceholder: 'Nhập lý do',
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
