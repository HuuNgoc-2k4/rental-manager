@extends('layouts.app')

@section('title', $onBehalf ? 'Khai hộ thông tin' : 'Hồ sơ của tôi')
@if($onBehalf)
    @section('subtitle', 'Khai cho người ở cùng chưa có tài khoản')
@endif

@use('App\Enums\Tenant\TenantInfoStatus')

@php
    if ($onBehalf) {
        $breadcrumbs = [
            ['name' => 'Phòng của tôi', 'url' => route('dashboard')],
            ['name' => 'Khai hộ thông tin', 'url' => '#']
        ];
    }
    $status = $tenant ? TenantInfoStatus::tryFrom($tenant->info_status) : null;
    $locked = fn (string $field) => in_array($field, $lockedFields, true);
    $val = fn (string $field, $default = null) => old($field, $tenant?->{$field} instanceof \Carbon\CarbonInterface ? $tenant->{$field}->toDateString() : ($tenant?->{$field} ?? $default));
    $currentStep = match ($status) {
        TenantInfoStatus::Verified => 3,
        TenantInfoStatus::Submitted, TenantInfoStatus::Rejected => 2,
        default => 1
    };
    $steps = [
        [1, 'Khai báo', 'file-pen-line'],
        [2, $status === TenantInfoStatus::Rejected ? 'Bị trả lại' : 'Chờ duyệt', $status === TenantInfoStatus::Rejected ? 'undo-2' : 'hourglass'],
        [3, 'Đã xác minh', 'badge-check']
    ];
    $lockIcon = fn (string $field) => $locked($field) ? '<i data-lucide="lock" class="inline w-3 h-3 ml-1 -mt-0.5 text-slate-400"></i>' : '';
@endphp

@section('content')
    @if(!$tenant)
        <div class="card">
            @include('partials.empty-state', ['icon' => 'user-x', 'title' => 'Tài khoản chưa có hồ sơ khách thuê', 'text' => 'Liên hệ chủ nhà để được tạo hồ sơ.'])
        </div>
    @else
        <div class="space-y-4">
            {{-- Tiến trình khai báo --}}
            <div class="card p-4">
                <div class="flex items-center max-w-xl mx-auto">
                    @foreach($steps as [$number, $label, $icon])
                        @php
                            $isDone = $number < $currentStep || ($number === 3 && $currentStep === 3);
                            $isCurrent = $number === $currentStep && !$isDone;
                            $isRejectedStep = $isCurrent && $status === TenantInfoStatus::Rejected;
                            $circle = $isDone ? 'bg-emerald-600 text-white' : ($isRejectedStep ? 'bg-rose-500 text-white' : ($isCurrent ? 'bg-orange-600 text-white' : 'bg-slate-100 text-slate-400'));
                        @endphp
                        <div class="flex flex-col items-center gap-1 shrink-0 w-20 sm:w-24">
                            <span class="w-7 h-7 rounded-full flex items-center justify-center {{ $circle }}">
                                <i data-lucide="{{ $isDone ? 'check' : $icon }}" class="w-3.5 h-3.5"></i>
                            </span>
                            <span class="text-xs font-medium text-center leading-tight {{ $isDone || $isCurrent ? 'text-slate-900' : 'text-slate-400' }}">{{ $label }}</span>
                        </div>
                        @if(!$loop->last)
                            <span class="flex-1 h-0.5 rounded-full -mt-5 {{ $number < $currentStep ? 'bg-emerald-500' : 'bg-slate-200' }}"></span>
                        @endif
                    @endforeach
                </div>
            </div>

            @if($tenant->info_reject_reason && $status === TenantInfoStatus::Rejected)
                <div class="rounded-xl bg-rose-50 border border-rose-200 p-3.5">
                    <p class="text-xs font-semibold text-rose-700">Lý do trả lại</p>
                    <p class="text-sm text-rose-800 break-words mt-0.5">{{ $tenant->info_reject_reason }}</p>
                </div>
            @endif
            @if($tenant->isVerified())
                <p class="rounded-xl bg-emerald-50 border border-emerald-200 p-3.5 text-sm text-emerald-800 break-words">
                    Thông tin định danh đã xác minh. Liên hệ chủ nhà nếu cần chỉnh sửa.
                </p>
            @endif

            <form method="POST" action="{{ $action }}" enctype="multipart/form-data" onsubmit="window.showGlobalLoading()" class="space-y-4">
                @csrf
                @method('PUT')

                <div class="grid grid-cols-1 lg:grid-cols-2 gap-4 items-start">
                    <div class="card p-4 sm:p-5 space-y-3.5">
                        <h2 class="text-sm font-bold text-slate-900">Thông tin cá nhân</h2>
                        <div>
                            <label for="p-full_name" class="form-label">Họ và tên{!! $lockIcon('full_name') !!}</label>
                            <input type="text" id="p-full_name" name="full_name" required maxlength="255" value="{{ $val('full_name') }}" @disabled($locked('full_name')) class="form-input">
                        </div>
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            <div>
                                <label for="p-date_of_birth" class="form-label">Ngày sinh{!! $lockIcon('date_of_birth') !!}</label>
                                <input type="date" id="p-date_of_birth" name="date_of_birth" value="{{ $val('date_of_birth') }}" @disabled($locked('date_of_birth')) class="form-input">
                            </div>
                            <div>
                                <label for="p-gender" class="form-label">Giới tính{!! $lockIcon('gender') !!}</label>
                                <select id="p-gender" name="gender" @disabled($locked('gender')) class="form-input">
                                    <option value="">Chưa chọn</option>
                                    @foreach($genders as $g)<option value="{{ $g->value }}" @selected($val('gender') === $g->value)>{{ $g->label() }}</option>@endforeach
                                </select>
                            </div>
                        </div>
                        <div>
                            <label for="p-occupation" class="form-label">Nghề nghiệp</label>
                            <input type="text" id="p-occupation" name="occupation" value="{{ $val('occupation') }}" class="form-input">
                        </div>
                        <div>
                            <label for="p-email" class="form-label">Email</label>
                            <input type="email" id="p-email" name="email" value="{{ $val('email') }}" placeholder="ban@example.com" class="form-input">
                        </div>
                    </div>

                    <div class="card p-4 sm:p-5 space-y-3.5">
                        <h2 class="text-sm font-bold text-slate-900">Giấy tờ tùy thân</h2>
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            <div>
                                <label for="p-id_number" class="form-label">Số CCCD / CMND{!! $lockIcon('id_number') !!}</label>
                                <input type="text" id="p-id_number" name="id_number" inputmode="numeric" value="{{ $val('id_number') }}" @disabled($locked('id_number')) class="form-input">
                            </div>
                            <div>
                                <label for="p-id_issued_date" class="form-label">Ngày cấp{!! $lockIcon('id_issued_date') !!}</label>
                                <input type="date" id="p-id_issued_date" name="id_issued_date" value="{{ $val('id_issued_date') }}" @disabled($locked('id_issued_date')) class="form-input">
                            </div>
                        </div>
                        <div>
                            <label for="p-id_issued_place" class="form-label">Nơi cấp{!! $lockIcon('id_issued_place') !!}</label>
                            <input type="text" id="p-id_issued_place" name="id_issued_place" value="{{ $val('id_issued_place') }}" @disabled($locked('id_issued_place')) class="form-input">
                        </div>
                        <div>
                            <label for="p-permanent_address" class="form-label">Địa chỉ thường trú{!! $lockIcon('permanent_address') !!}</label>
                            <input type="text" id="p-permanent_address" name="permanent_address" value="{{ $val('permanent_address') }}" @disabled($locked('permanent_address')) class="form-input">
                        </div>

                        @unless($tenant->isVerified())
                            <div class="grid grid-cols-2 gap-3 pt-1">
                                @foreach(['front' => 'CCCD mặt trước', 'back' => 'CCCD mặt sau'] as $side => $label)
                                    @include('partials.image-input', [
                                        'inputId' => 'p-id_'.$side,
                                        'name' => 'id_'.$side,
                                        'label' => $label,
                                        'url' => ($side === 'front' ? $tenant->id_front_path : $tenant->id_back_path) ? route('tenants.id-image', [$tenant, $side]) : null
                                    ])
                                @endforeach
                            </div>
                        @endunless
                    </div>
                </div>

                <div class="card p-4 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                    @unless($tenant->isVerified())
                        <label class="flex items-start gap-2.5 text-sm text-slate-600 cursor-pointer min-w-0 flex-1">
                            <input type="checkbox" name="consent" value="1" class="form-check mt-0.5">
                            <span class="break-words min-w-0">Đồng ý cho chủ nhà xử lý dữ liệu cá nhân để lập hợp đồng và đăng ký tạm trú (Nghị định 13/2023/NĐ-CP).</span>
                        </label>
                    @else
                        <span class="text-xs text-slate-500">Có thể cập nhật nghề nghiệp và email bất cứ lúc nào.</span>
                    @endunless

                    <button type="submit" class="btn btn-primary w-full sm:w-auto shrink-0">
                        {{ $tenant->isVerified() ? 'Lưu liên hệ' : 'Gửi khai báo' }}
                    </button>
                </div>
            </form>
        </div>
    @endif
@endsection
