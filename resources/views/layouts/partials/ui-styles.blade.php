{{-- Class dùng chung cho phần tử "lá" (input, label, nút, thẻ, badge), Tailwind CDN tự biên dịch @apply.
     KHÔNG dùng các class này cho phần tử mà JS chọn theo class (overlay modal/drawer giữ utility gốc
     vì global-esc + closeActiveModal tìm theo `.fixed.inset-0.z-50`). --}}
<style>
    body { font-family: 'Inter', sans-serif; }
    /* Đóng/mở mượt cho submenu sidebar (grid 0fr → 1fr, giống cms-manager) */
    .smooth-collapse { display: grid; grid-template-rows: 0fr; opacity: 0; visibility: hidden; transition: grid-template-rows .3s ease-in-out, opacity .3s ease-in-out; }
    .smooth-collapse.is-open { grid-template-rows: 1fr; opacity: 1; visibility: visible; }
    .smooth-collapse-inner { overflow: hidden; }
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
                   active:scale-[0.98] disabled:opacity-60 disabled:cursor-not-allowed whitespace-nowrap;
        }
        .btn-primary { @apply bg-indigo-600 text-white hover:bg-indigo-700; }
        .btn-dark { @apply bg-slate-900 text-white hover:bg-slate-700; }
        .btn-secondary { @apply bg-slate-100 text-slate-700 hover:bg-slate-200; }
        .btn-outline { @apply bg-white border border-slate-300 text-slate-700 hover:bg-slate-50; }
        .btn-soft { @apply bg-indigo-50 text-indigo-700 hover:bg-indigo-100; }
        .btn-success { @apply bg-emerald-600 text-white hover:bg-emerald-700; }
        .btn-warning-soft { @apply bg-amber-50 text-amber-700 hover:bg-amber-100; }
        .btn-danger-soft { @apply bg-rose-50 text-rose-600 hover:bg-rose-100; }
        .btn-icon { @apply inline-flex items-center justify-center w-11 h-11 shrink-0 rounded-lg transition-colors; }

        .card { @apply bg-white rounded-xl border border-slate-200; }
        .section-label { @apply text-xs font-semibold text-slate-500; }
        .badge { @apply inline-flex items-center gap-1 whitespace-nowrap px-2 py-0.5 rounded-md text-xs font-semibold ring-1 ring-inset; }

        .stat-value { @apply text-xl font-bold text-slate-900 tabular-nums break-words; }
        .tab { @apply inline-flex items-center gap-2 min-h-[44px] px-3 sm:px-4 text-sm font-semibold whitespace-nowrap border-b-2 -mb-px transition-colors; }
        .tab-idle { @apply border-transparent text-slate-500 hover:text-slate-800; }
        .tab-active { @apply border-indigo-600 text-indigo-700; }
    }
</style>
