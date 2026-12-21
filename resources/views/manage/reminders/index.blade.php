@extends('layouts.app')

@php
    $types = \App\Enums\Reminder\ReminderType::cases();
@endphp

@section('title', 'Cài đặt')

@section('page_actions')
    <form id="reminder-run-form" method="POST" action="{{ route('manage.reminders.run') }}" class="w-full sm:w-auto">
        @csrf
        <button type="button" class="btn btn-primary w-full sm:w-auto" onclick="window.confirmSubmit('reminder-run-form', {title: 'Gửi nhắc ngay?', html: 'Chỉ gửi các khoản đến hạn chưa được nhắc.', confirmText: 'Gửi ngay'})">
            <i data-lucide="send" class="w-4 h-4"></i> Gửi nhắc ngay
        </button>
    </form>
@endsection

@section('content')
    <x-ui.settings-layout>
        <div class="space-y-4">
            {{-- 3 Thẻ quy tắc lịch tự động trực quan --}}
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                <div class="card p-3.5">
                    <p class="text-xs font-medium text-slate-500">Giờ chạy tự động</p>
                    <p class="text-base font-bold text-slate-900 mt-1 tabular-nums">08:00 hằng ngày</p>
                    <p class="text-xs text-slate-500 mt-0.5">Kênh Email và Telegram</p>
                </div>
                <div class="card p-3.5">
                    <p class="text-xs font-medium text-slate-500">Nhắc phiếu thu</p>
                    <p class="text-base font-bold text-slate-900 mt-1">Trước {{ \App\Services\Manage\ReminderService::DUE_SOON_DAYS }} ngày</p>
                    <p class="text-xs text-slate-500 mt-0.5">Quá hạn lặp mỗi {{ \App\Services\Manage\ReminderService::OVERDUE_REPEAT_DAYS }} ngày</p>
                </div>
                <div class="card p-3.5">
                    <p class="text-xs font-medium text-slate-500">Nhắc hết hạn hợp đồng</p>
                    <p class="text-base font-bold text-slate-900 mt-1 tabular-nums">Còn {{ implode(', ', \App\Services\Manage\ReminderService::EXPIRING_DAYS) }} ngày</p>
                    <p class="text-xs text-slate-500 mt-0.5">Gửi cho chủ hộ và chủ nhà</p>
                </div>
            </div>

            <form method="GET" action="{{ route('manage.reminders.index') }}" class="grid grid-cols-2 gap-2 sm:flex">
                <select name="type" onchange="this.form.submit()" class="form-input sm:w-52" aria-label="Loại nhắc">
                    <option value="">Tất cả loại</option>
                    @foreach($types as $type)<option value="{{ $type->value }}" @selected($filters['type'] === $type->value)>{{ $type->label() }}</option>@endforeach
                </select>
                <select name="status" onchange="this.form.submit()" class="form-input sm:w-44" aria-label="Kết quả">
                    <option value="">Tất cả kết quả</option>
                    <option value="sent" @selected($filters['status'] === 'sent')>Đã gửi</option>
                    <option value="failed" @selected($filters['status'] === 'failed')>Lỗi</option>
                </select>
                @if($filters['type'] || $filters['status'])
                    <a href="{{ route('manage.reminders.index') }}" class="btn btn-secondary col-span-2 sm:col-span-1 shrink-0">Xóa lọc</a>
                @endif
            </form>

            <div class="card overflow-hidden">
                @if($reminders->isEmpty())
                    <x-ui.empty-state icon="bell-ring" title="Chưa có lịch sử nhắc" text="Các lượt gửi nhắc tự động hoặc thủ công sẽ hiển thị tại đây." />
                @else
                    <div class="divide-y divide-slate-100 lg:hidden">
                        @foreach($reminders as $reminder)
                            @php $type = \App\Enums\Reminder\ReminderType::tryFrom($reminder->type); @endphp
                            <div class="px-4 py-3.5 flex items-start gap-3">
                                <div class="min-w-0 flex-1">
                                    <div class="flex items-center gap-1.5 flex-wrap">
                                        @if($type)<span class="badge {{ $type->color() }}">{{ $type->label() }}</span>@endif
                                        <span class="badge {{ $reminder->status === 'sent' ? 'bg-emerald-50 text-emerald-700 ring-emerald-600/20' : 'bg-rose-50 text-rose-700 ring-rose-600/20' }}">{{ $reminder->status === 'sent' ? 'Đã gửi' : 'Lỗi' }}</span>
                                    </div>
                                    <p class="text-sm font-medium text-slate-900 mt-1 break-words">{{ $reminder->subject }}</p>
                                    <p class="text-xs text-slate-500 break-words">{{ $reminder->tenant?->full_name }} · {{ $reminder->channel === 'telegram' ? 'Telegram' : 'Email' }}: {{ $reminder->recipient }}</p>
                                    @if($reminder->error)<p class="text-xs text-rose-600 break-words mt-0.5">{{ $reminder->error }}</p>@endif
                                </div>
                                <p class="text-xs text-slate-400 whitespace-nowrap tabular-nums shrink-0">{{ $reminder->created_at->timezone(\App\Services\Manage\ReminderService::BUSINESS_TIMEZONE)->format('d/m H:i') }}</p>
                            </div>
                        @endforeach
                    </div>

                    <div class="hidden lg:block overflow-x-auto">
                        <table class="data-table">
                            <thead>
                                <tr>
                                    <th class="data-th">Thời gian</th>
                                    <th class="data-th">Loại</th>
                                    <th class="data-th">Nội dung</th>
                                    <th class="data-th">Người nhận</th>
                                    <th class="data-th">Kênh</th>
                                    <th class="data-th">Kết quả</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                @foreach($reminders as $reminder)
                                    @php $type = \App\Enums\Reminder\ReminderType::tryFrom($reminder->type); @endphp
                                    <tr class="hover:bg-slate-50/70">
                                        <td class="data-td text-xs text-slate-500 tabular-nums whitespace-nowrap">{{ $reminder->created_at->timezone(\App\Services\Manage\ReminderService::BUSINESS_TIMEZONE)->format('d/m/Y H:i') }}</td>
                                        <td class="data-td">@if($type)<span class="badge {{ $type->color() }}">{{ $type->label() }}</span>@endif</td>
                                        <td class="data-td">
                                            <p class="font-medium text-slate-900 break-words">{{ $reminder->subject }}</p>
                                            @if($reminder->error)<p class="text-xs text-rose-600 break-words mt-0.5">{{ $reminder->error }}</p>@endif
                                        </td>
                                        <td class="data-td">
                                            <p class="font-medium text-slate-800 break-words">{{ $reminder->tenant?->full_name ?? '-' }}</p>
                                            <p class="text-xs text-slate-500 break-all">{{ $reminder->recipient }}</p>
                                        </td>
                                        <td class="data-td text-slate-600">{{ $reminder->channel === 'telegram' ? 'Telegram' : 'Email' }}</td>
                                        <td class="data-td">
                                            <span class="badge {{ $reminder->status === 'sent' ? 'bg-emerald-50 text-emerald-700 ring-emerald-600/20' : 'bg-rose-50 text-rose-700 ring-rose-600/20' }}">{{ $reminder->status === 'sent' ? 'Đã gửi' : 'Lỗi' }}</span>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>

            @if($reminders->hasPages())
                <div>{{ $reminders->links() }}</div>
            @endif
        </div>
    </x-ui.settings-layout>
@endsection
