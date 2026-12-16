@extends('layouts.app')

@php
    $types = \App\Enums\Reminder\ReminderType::cases();
@endphp

@section('title', 'Cài đặt')

@section('content')
    @include('partials.settings-tabs')

    <div class="space-y-4">
        <div class="card p-4 flex flex-col sm:flex-row sm:items-center gap-3">
            <div class="flex-1 min-w-0 text-sm text-slate-600 space-y-1">
                <p>Mỗi ngày 8h sáng hệ thống tự gửi email và Telegram cho chủ hộ.</p>
                <p class="text-xs text-slate-500">Phiếu thu: nhắc trước hạn {{ \App\Services\Manage\ReminderService::DUE_SOON_DAYS }} ngày, quá hạn thì nhắc lại mỗi {{ \App\Services\Manage\ReminderService::OVERDUE_REPEAT_DAYS }} ngày. Hợp đồng: nhắc khi còn {{ implode(' và ', \App\Services\Manage\ReminderService::EXPIRING_DAYS) }} ngày. Chủ hộ chưa có email hoặc Chat ID Telegram sẽ bị bỏ qua.</p>
            </div>
            <form id="reminder-run-form" method="POST" action="{{ route('manage.reminders.run') }}">
                @csrf
                <button type="button" class="btn btn-primary w-full sm:w-auto" onclick="window.confirmSubmit('reminder-run-form', {title: 'Quét và gửi nhắc ngay?', html: 'Chỉ gửi những nhắc đến hạn mà chưa gửi.', confirmText: 'Gửi ngay'})">
                    <i data-lucide="send" class="w-4 h-4"></i> Gửi ngay
                </button>
            </form>
        </div>

        <form method="GET" action="{{ route('manage.reminders.index') }}" class="grid grid-cols-2 gap-2 sm:flex">
            <select name="type" onchange="this.form.submit()" class="form-input sm:w-56" aria-label="Loại nhắc">
                <option value="">Mọi loại</option>
                @foreach($types as $type)<option value="{{ $type->value }}" @selected($filters['type'] === $type->value)>{{ $type->label() }}</option>@endforeach
            </select>
            <select name="status" onchange="this.form.submit()" class="form-input sm:w-44" aria-label="Kết quả">
                <option value="">Mọi kết quả</option>
                <option value="sent" @selected($filters['status'] === 'sent')>Đã gửi</option>
                <option value="failed" @selected($filters['status'] === 'failed')>Lỗi</option>
            </select>
        </form>

        <div class="card divide-y divide-slate-100 overflow-hidden">
            @forelse($reminders as $reminder)
                @php $type = \App\Enums\Reminder\ReminderType::tryFrom($reminder->type); @endphp
                <div class="px-4 py-3 flex items-start gap-3">
                    <div class="min-w-0 flex-1">
                        <div class="flex items-center gap-2 flex-wrap">
                            @if($type)<span class="badge {{ $type->color() }}">{{ $type->label() }}</span>@endif
                            <span class="badge {{ $reminder->status === 'sent' ? 'bg-emerald-50 text-emerald-700 ring-emerald-600/20' : 'bg-rose-50 text-rose-700 ring-rose-600/20' }}">{{ $reminder->status === 'sent' ? 'Đã gửi' : 'Lỗi' }}</span>
                        </div>
                        <p class="text-sm font-semibold text-slate-800 mt-1 break-words">{{ $reminder->subject }}</p>
                        <p class="text-xs text-slate-500 break-words">{{ $reminder->tenant?->full_name }} · {{ $reminder->channel === 'telegram' ? 'Telegram' : 'Email' }}: {{ $reminder->recipient }}</p>
                        @if($reminder->error)<p class="text-xs text-rose-600 break-words">{{ $reminder->error }}</p>@endif
                    </div>
                    <p class="text-xs text-slate-400 whitespace-nowrap shrink-0">{{ $reminder->created_at->timezone(\App\Services\Manage\ReminderService::BUSINESS_TIMEZONE)->format('d/m H:i') }}</p>
                </div>
            @empty
                @include('partials.empty-state', ['icon' => 'bell-ring', 'title' => 'Chưa có nhắc nào'])
            @endforelse
        </div>

        @if($reminders->hasPages())
            <div>{{ $reminders->links() }}</div>
        @endif
    </div>
@endsection
