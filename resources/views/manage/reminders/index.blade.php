@extends('layouts.app')

@php
    $types = \App\Enums\Reminder\ReminderType::cases();
@endphp

@section('title', 'Nhắc tự động')
@section('subtitle', 'Email nhắc chủ hộ khi phiếu thu sắp đến hạn, quá hạn hoặc hợp đồng sắp hết hạn.')

@section('page_actions')
    <form id="reminder-run-form" method="POST" action="{{ route('manage.reminders.run') }}" class="flex-1 sm:flex-none">
        @csrf
        <button type="button" class="btn btn-primary w-full" onclick="window.confirmSubmit('reminder-run-form', {title: 'Quét và gửi nhắc ngay?', html: 'Chỉ gửi những nhắc đến hạn mà chưa gửi. Nhắc đã gửi sẽ không gửi lại.', confirmText: 'Gửi ngay'})">
            <i data-lucide="send" class="w-4 h-4"></i> Quét & gửi ngay
        </button>
    </form>
@endsection

@section('content')
    <div class="space-y-5">
        <div class="card p-4 sm:p-5 space-y-2">
            <div class="flex items-center gap-2"><i data-lucide="calendar-clock" class="w-4 h-4 text-indigo-500"></i><p class="section-label">Quy tắc</p></div>
            <ul class="text-sm font-medium text-slate-600 space-y-1 list-disc pl-5">
                <li>Mỗi ngày 8h sáng (giờ Việt Nam) hệ thống tự quét và gửi email, Telegram (nếu có) cho <b>chủ hộ</b>.</li>
                <li>Phiếu thu: nhắc 1 lần khi còn {{ \App\Services\Manage\ReminderService::DUE_SOON_DAYS }} ngày đến hạn; quá hạn thì nhắc lại mỗi {{ \App\Services\Manage\ReminderService::OVERDUE_REPEAT_DAYS }} ngày đến khi thu đủ.</li>
                <li>Hợp đồng: nhắc khi còn {{ implode(' và ', \App\Services\Manage\ReminderService::EXPIRING_DAYS) }} ngày là hết hạn.</li>
                <li>Chủ hộ chưa có email hoặc Chat ID Telegram thì bị bỏ qua — bổ sung ở mục Thành viên. Telegram cần đặt TELEGRAM_BOT_TOKEN trong .env.</li>
            </ul>
        </div>

        <form method="GET" action="{{ route('manage.reminders.index') }}" class="card p-4 sm:p-5 grid grid-cols-2 gap-2 sm:flex sm:gap-3">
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

        <div class="space-y-2">
            @forelse($reminders as $reminder)
                @php $type = \App\Enums\Reminder\ReminderType::tryFrom($reminder->type); @endphp
                <div class="card p-4 flex items-start gap-3">
                    <div class="min-w-0 flex-1">
                        <div class="flex items-center gap-2 flex-wrap">
                            @if($type)<span class="badge {{ $type->color() }}">{{ $type->label() }}</span>@endif
                            <span class="badge {{ $reminder->status === 'sent' ? 'bg-emerald-50 text-emerald-700 ring-emerald-600/20' : 'bg-rose-50 text-rose-700 ring-rose-600/20' }}">{{ $reminder->status === 'sent' ? 'Đã gửi' : 'Lỗi' }}</span>
                        </div>
                        <p class="text-sm font-bold text-slate-800 mt-1.5 break-words">{{ $reminder->subject }}</p>
                        <p class="text-xs font-semibold text-slate-500 break-words">{{ $reminder->tenant?->full_name }} · {{ $reminder->channel === 'telegram' ? 'Telegram' : 'Email' }}: {{ $reminder->recipient }}</p>
                        @if($reminder->error)<p class="text-xs font-semibold text-rose-600 break-words">{{ $reminder->error }}</p>@endif
                    </div>
                    <p class="text-xs font-semibold text-slate-400 whitespace-nowrap shrink-0">{{ $reminder->created_at->timezone(\App\Services\Manage\ReminderService::BUSINESS_TIMEZONE)->format('d/m H:i') }}</p>
                </div>
            @empty
                <div class="card">@include('partials.empty-state', ['icon' => 'bell-ring', 'title' => 'Chưa có nhắc nào', 'text' => 'Nhắc sẽ hiện ở đây sau lần quét đầu tiên.'])</div>
            @endforelse
        </div>

        @if($reminders->hasPages())
            <div>{{ $reminders->links() }}</div>
        @endif
    </div>
@endsection
