{{-- Class dùng chung cho phần tử "lá" (input, label, nút, thẻ, badge), Tailwind CDN tự biên dịch @apply.
     KHÔNG dùng các class này cho phần tử mà JS chọn theo class (overlay modal/drawer giữ utility gốc
     vì global-esc + closeActiveModal tìm theo `.fixed.inset-0.z-50`). --}}
<style>
    body { font-family: 'Inter', sans-serif; }
    /* Đóng/mở mượt cho submenu sidebar (grid 0fr → 1fr, giống cms-manager) */
    .smooth-collapse { display: grid; grid-template-rows: 0fr; opacity: 0; visibility: hidden; transition: grid-template-rows .3s ease-in-out, opacity .3s ease-in-out; }
    .smooth-collapse.is-open { grid-template-rows: 1fr; opacity: 1; visibility: visible; }
    .smooth-collapse-inner { overflow: hidden; }

    /* Select gốc (dự phòng khi JS chưa chạy hoặc select có data-native): bỏ mũi tên hệ điều hành, vẽ mũi tên chung */
    select.form-input {
        appearance: none;
        -webkit-appearance: none;
        padding-right: 2.5rem;
        background-repeat: no-repeat;
        background-position: right .875rem center;
        background-size: 1rem;
        background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24' fill='none' stroke='%2394a3b8' stroke-width='2' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpath d='m6 9 6 6 6-6'/%3E%3C/svg%3E");
    }

    /* Checkbox và radio dùng chung: ô vuông bo nhẹ, tích trắng trên nền indigo */
    .form-check {
        appearance: none;
        -webkit-appearance: none;
        flex-shrink: 0;
        width: 1.25rem;
        height: 1.25rem;
        margin: 0;
        border: 1px solid #cbd5e1;
        border-radius: .375rem;
        background-color: #fff;
        background-repeat: no-repeat;
        background-position: center;
        background-size: 100% 100%;
        cursor: pointer;
        transition: background-color .15s, border-color .15s, box-shadow .15s;
    }
    .form-check:hover { border-color: #818cf8; }
    .form-check:focus-visible { outline: none; box-shadow: 0 0 0 3px #e0e7ff; border-color: #6366f1; }
    .form-check:disabled { opacity: .5; cursor: not-allowed; }
    .form-check:checked {
        background-color: #4f46e5;
        border-color: #4f46e5;
        background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 20 20' fill='none' stroke='white' stroke-width='2.5' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpath d='m5 10.5 3.5 3.5L15 7'/%3E%3C/svg%3E");
    }
    .form-check[type="radio"] { border-radius: 9999px; }
    .form-check[type="radio"]:checked {
        background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 20 20'%3E%3Ccircle cx='10' cy='10' r='3.5' fill='white'/%3E%3C/svg%3E");
    }

    /* Lịch flatpickr: cùng màu và độ bo với phần còn lại */
    .flatpickr-calendar { border: 1px solid #e2e8f0; border-radius: .75rem; box-shadow: 0 10px 25px -5px rgb(15 23 42 / .12); font-family: inherit; }
    .flatpickr-calendar:before, .flatpickr-calendar:after { display: none; }
    .flatpickr-months .flatpickr-month, span.flatpickr-weekday { color: #475569; }
    .flatpickr-current-month { font-size: 100%; font-weight: 600; }
    .flatpickr-day { border-radius: .5rem; font-weight: 500; }
    .flatpickr-day:hover { background: #eef2ff; border-color: #eef2ff; }
    .flatpickr-day.today { border-color: #4f46e5; }
    .flatpickr-day.today:hover { background: #4f46e5; border-color: #4f46e5; color: #fff; }
    .flatpickr-day.selected, .flatpickr-day.selected:hover { background: #4f46e5; border-color: #4f46e5; color: #fff; }
    .flatpickr-day.flatpickr-disabled, .flatpickr-day.prevMonthDay, .flatpickr-day.nextMonthDay { color: #cbd5e1; }
</style>
<style type="text/tailwindcss">
    @layer components {
        .form-label { @apply block text-xs font-semibold text-slate-600 mb-1.5; }
        .form-input {
            @apply w-full min-h-[44px] px-3.5 py-2 bg-white border border-slate-300 rounded-lg text-sm text-slate-800
                   placeholder:text-slate-400 focus:ring-2 focus:ring-indigo-100 focus:border-indigo-500
                   outline-none transition-colors disabled:bg-slate-50 disabled:text-slate-500 disabled:cursor-not-allowed;
        }
        .form-file {
            @apply w-full text-xs text-slate-500 file:mr-3 file:min-h-[40px] file:px-4 file:rounded-lg file:border-0
                   file:bg-slate-100 file:text-slate-700 file:font-semibold hover:file:bg-slate-200 file:cursor-pointer;
        }

        .btn {
            @apply inline-flex items-center justify-center gap-2 min-h-[44px] px-4 rounded-lg text-sm font-semibold transition-colors
                   active:scale-[0.98] disabled:opacity-60 disabled:cursor-not-allowed whitespace-nowrap
                   outline-none focus-visible:ring-2 focus-visible:ring-indigo-300 focus-visible:ring-offset-1;
        }
        .btn-primary { @apply bg-indigo-600 text-white hover:bg-indigo-700; }
        .btn-dark { @apply bg-slate-900 text-white hover:bg-slate-700; }
        .btn-secondary { @apply bg-slate-100 text-slate-700 hover:bg-slate-200; }
        .btn-outline { @apply bg-white border border-slate-300 text-slate-700 hover:bg-slate-50; }
        .btn-soft { @apply bg-indigo-50 text-indigo-700 hover:bg-indigo-100; }
        .btn-success { @apply bg-emerald-600 text-white hover:bg-emerald-700; }
        .btn-warning-soft { @apply bg-amber-50 text-amber-700 hover:bg-amber-100; }
        .btn-danger { @apply bg-rose-600 text-white hover:bg-rose-700 focus-visible:ring-rose-300; }
        .btn-danger-soft { @apply bg-rose-50 text-rose-600 hover:bg-rose-100; }
        .btn-icon { @apply inline-flex items-center justify-center w-11 h-11 shrink-0 rounded-lg transition-colors outline-none focus-visible:ring-2 focus-visible:ring-indigo-300; }

        .card { @apply bg-white rounded-xl border border-slate-200; }
        .section-label { @apply text-xs font-semibold text-slate-500; }
        .badge { @apply inline-flex items-center gap-1 whitespace-nowrap px-2 py-0.5 rounded-md text-xs font-semibold ring-1 ring-inset; }

        .stat-value { @apply text-xl font-bold text-slate-900 tabular-nums break-words; }
        .tab { @apply inline-flex items-center gap-2 min-h-[44px] px-3 sm:px-4 text-sm font-semibold whitespace-nowrap border-b-2 -mb-px transition-colors outline-none focus-visible:bg-slate-50; }
        .tab-idle { @apply border-transparent text-slate-500 hover:text-slate-800; }
        .tab-active { @apply border-indigo-600 text-indigo-700; }
    }
</style>
