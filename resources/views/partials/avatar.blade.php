{{--
    Avatar chữ cái đầu đơn sắc, cùng kiểu với window.avatarHtml() ở layouts/partials/scripts.

    @param string|null $name
    @param string $size  class kích thước + cỡ chữ, mặc định 'w-10 h-10 text-sm'
--}}
@php
    $words = preg_split('/\s+/u', trim((string) ($name ?? '')), -1, PREG_SPLIT_NO_EMPTY);
    $initials = $words ? mb_strtoupper(mb_substr($words[0], 0, 1).(count($words) > 1 ? mb_substr(end($words), 0, 1) : '')) : '?';
@endphp
<span class="inline-flex items-center justify-center shrink-0 rounded-full font-semibold bg-slate-100 text-slate-700 ring-1 ring-inset ring-slate-200/80 {{ $size ?? 'w-10 h-10 text-sm' }}" aria-hidden="true">{{ $initials }}</span>
