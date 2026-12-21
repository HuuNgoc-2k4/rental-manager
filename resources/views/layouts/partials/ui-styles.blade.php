{{-- Hệ thống thiết kế thống nhất: Deep Teal (#0F766E) trên nền trung tính mát (#F6F7F9).
     Tailwind Play JIT tự host biên dịch @apply. KHÔNG dùng các class này cho phần tử JS chọn theo class
     (overlay modal giữ utility `.fixed.inset-0.z-50` cho global-esc và closeActiveModal). --}}
<style>
    :root {
        --surface-canvas: #f6f7f9;
        --surface-card: #ffffff;
        --surface-subtle: #f8fafc;
        --border-subtle: #e2e8f0;
        --brand-primary: #0f766e;
        --brand-primary-hover: #115e59;
        --brand-soft: #f0fdfa;
        --brand-ring: #ccfbf1;
    }

    body {
        font-family: 'Inter', sans-serif;
        background-color: var(--surface-canvas);
        color: #1e293b;
        -webkit-font-smoothing: antialiased;
    }

    /* Đóng mở mượt cho khối gập */
    .smooth-collapse { display: grid; grid-template-rows: 0fr; opacity: 0; visibility: hidden; transition: grid-template-rows .25s ease-in-out, opacity .25s ease-in-out; }
    .smooth-collapse.is-open { grid-template-rows: 1fr; opacity: 1; visibility: visible; }
    .smooth-collapse-inner { overflow: hidden; }

    /* Thu gọn Sidebar trên desktop (icon rail 72px) */
    @media (min-width: 768px) {
        #app-sidebar { width: 15rem; transition: width .22s cubic-bezier(.4, 0, .2, 1), transform .3s ease-in-out; }
        #app-sidebar.is-collapsed { width: 4.5rem; }
        #app-sidebar.is-collapsed .sidebar-label,
        #app-sidebar.is-collapsed .sidebar-group-label,
        #app-sidebar.is-collapsed .sidebar-brand-text,
        #app-sidebar.is-collapsed .sidebar-badge-full { display: none; }
        #app-sidebar.is-collapsed .sidebar-badge-dot { display: block; top: 0.375rem; right: 0.375rem; }
        #app-sidebar.is-collapsed .sidebar-brand-wrap { justify-content: center; padding-left: 0; padding-right: 0; }
        #app-sidebar.is-collapsed .sidebar-brand-link { justify-content: center; gap: 0; }
        #app-sidebar.is-collapsed .sidebar-nav { padding-left: 0.5rem; padding-right: 0.5rem; row-gap: 0.5rem; }
        #app-sidebar.is-collapsed .sidebar-group { padding-top: 0.5rem; border-top: 1px solid #f1f5f9; }
        #app-sidebar.is-collapsed .sidebar-group:first-child { padding-top: 0; border-top: 0; }
        #app-sidebar.is-collapsed .sidebar-nav-link { width: 2.75rem; height: 2.75rem; min-height: 2.75rem; margin-left: auto; margin-right: auto; padding: 0; justify-content: center; gap: 0; }
        #app-sidebar.is-collapsed .sidebar-collapse-icon { transform: rotate(180deg); }
    }

    /* Select gốc (dự phòng khi JS chưa chạy hoặc select có data-native) */
    select.form-input {
        appearance: none;
        -webkit-appearance: none;
        padding-right: 2.5rem;
        background-repeat: no-repeat;
        background-position: right .875rem center;
        background-size: 1rem;
        background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24' fill='none' stroke='%2394a3b8' stroke-width='2' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpath d='m6 9 6 6 6-6'/%3E%3C/svg%3E");
    }

    /* Checkbox và radio dùng chung: ô vuông bo nhẹ, tích trắng trên nền Teal */
    .form-check {
        appearance: none;
        -webkit-appearance: none;
        flex-shrink: 0;
        width: 1.25rem;
        height: 1.25rem;
        margin: 0;
        border: 1.5px solid #cbd5e1;
        border-radius: .375rem;
        background-color: #fff;
        background-repeat: no-repeat;
        background-position: center;
        background-size: 100% 100%;
        cursor: pointer;
        transition: background-color .15s, border-color .15s, box-shadow .15s;
    }
    .form-check:hover { border-color: #14b8a6; }
    .form-check:focus-visible { outline: none; box-shadow: 0 0 0 3px var(--brand-ring); border-color: var(--brand-primary); }
    .form-check:disabled { opacity: .5; cursor: not-allowed; }
    .form-check:checked {
        background-color: var(--brand-primary);
        border-color: var(--brand-primary);
        background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 20 20' fill='none' stroke='white' stroke-width='2.5' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpath d='m5 10.5 3.5 3.5L15 7'/%3E%3C/svg%3E");
    }
    .form-check[type="radio"] { border-radius: 9999px; }
    .form-check[type="radio"]:checked {
        background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 20 20'%3E%3Ccircle cx='10' cy='10' r='3.5' fill='white'/%3E%3C/svg%3E");
    }

    /* Ô chọn ngày flatpickr gắn biểu tượng lịch đồng bộ với select và month picker */
    .fp-date-alt {
        padding-right: 2.5rem;
        background-repeat: no-repeat;
        background-position: right .875rem center;
        background-size: 1rem;
        background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24' fill='none' stroke='%2394a3b8' stroke-width='2' stroke-linecap='round' stroke-linejoin='round'%3E%3Crect width='18' height='18' x='3' y='4' rx='2'/%3E%3Cpath d='M16 2v4'/%3E%3Cpath d='M8 2v4'/%3E%3Cpath d='M3 10h18'/%3E%3C/svg%3E");
    }

    /* Lịch flatpickr đồng bộ màu Deep Teal và chuẩn lịch Việt Nam (T2 -> CN) */
    .flatpickr-calendar {
        width: 304px !important;
        max-width: calc(100vw - 1rem);
        padding: .5rem;
        border: 1px solid #e2e8f0;
        border-radius: 1rem;
        box-shadow: 0 16px 36px -8px rgb(15 23 42 / .16);
        font-family: inherit;
        background: #fff;
        z-index: 300 !important;
    }
    .flatpickr-calendar:before, .flatpickr-calendar:after { display: none; }
    .flatpickr-months { align-items: center; padding-bottom: .35rem; margin-bottom: .25rem; border-bottom: 1px solid #f1f5f9; }
    .flatpickr-months .flatpickr-month { height: 36px; color: #0f172a; overflow: visible; }
    .flatpickr-months .flatpickr-prev-month,
    .flatpickr-months .flatpickr-next-month {
        position: static;
        flex-shrink: 0;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        width: 32px;
        height: 32px;
        padding: 0;
        border-radius: .5rem;
        color: #475569;
        transition: background-color .15s, color .15s;
    }
    .flatpickr-months .flatpickr-prev-month:hover,
    .flatpickr-months .flatpickr-next-month:hover { background: #f0fdfa; color: #0f766e; }
    .flatpickr-months .flatpickr-prev-month svg,
    .flatpickr-months .flatpickr-next-month svg,
    .flatpickr-months .flatpickr-prev-month svg path,
    .flatpickr-months .flatpickr-next-month svg path { width: 16px; height: 16px; fill: none !important; stroke: currentColor; }
    .flatpickr-months .flatpickr-prev-month:hover svg,
    .flatpickr-months .flatpickr-next-month:hover svg { fill: none !important; stroke: #0f766e; }
    .flatpickr-current-month {
        position: static;
        left: auto;
        width: 100%;
        height: 36px;
        display: flex;
        align-items: center;
        justify-content: center;
        gap: .25rem;
        padding: 0;
        font-size: .875rem;
        font-weight: 700;
        color: #0f172a;
    }
    .flatpickr-current-month .flatpickr-monthDropdown-months {
        appearance: none;
        -webkit-appearance: none;
        padding: .25rem .45rem;
        border-radius: .5rem;
        font-weight: 700;
        font-size: .875rem;
        color: #0f172a;
        background: transparent;
        cursor: pointer;
    }
    .flatpickr-current-month .flatpickr-monthDropdown-months:hover { background: #f1f5f9; }
    .flatpickr-current-month .numInputWrapper { width: 4.1rem; border-radius: .5rem; }
    .flatpickr-current-month .numInputWrapper:hover { background: #f1f5f9; }
    .flatpickr-current-month input.cur-year { font-weight: 700; font-size: .875rem; color: #0f172a; font-variant-numeric: tabular-nums; padding: .2rem .25rem; }
    .flatpickr-innerContainer, .flatpickr-rContainer, .flatpickr-days, .dayContainer { width: 100% !important; min-width: 100% !important; max-width: 100% !important; }
    .flatpickr-weekdays { height: 28px; margin-bottom: .15rem; }
    span.flatpickr-weekday { font-size: .7rem; font-weight: 600; color: #64748b; }
    span.flatpickr-weekday:last-child { color: #e11d48; }
    .flatpickr-day {
        max-width: calc(100% / 7);
        height: 36px;
        line-height: 34px;
        border-radius: .5rem;
        font-size: .8125rem;
        font-weight: 500;
        color: #1e293b;
        font-variant-numeric: tabular-nums;
    }
    .flatpickr-day:hover, .flatpickr-day:focus { background: #f0fdfa; border-color: #f0fdfa; color: #0f766e; }
    .flatpickr-day.today { border-color: #0f766e; background: #f0fdfa; color: #0f766e; font-weight: 700; }
    .flatpickr-day.today:hover { background: #0f766e; border-color: #0f766e; color: #fff; }
    .flatpickr-day.selected, .flatpickr-day.selected:hover { background: #0f766e; border-color: #0f766e; color: #fff; font-weight: 600; }
    .flatpickr-day.flatpickr-disabled, .flatpickr-day.prevMonthDay, .flatpickr-day.nextMonthDay { color: #cbd5e1; }
    .fp-footer {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: .5rem;
        margin-top: .45rem;
        padding-top: .45rem;
        border-top: 1px solid #f1f5f9;
    }
    .fp-footer-clear {
        padding: .25rem .5rem;
        border-radius: .375rem;
        font-size: .75rem;
        font-weight: 500;
        color: #64748b;
        cursor: pointer;
    }
    .fp-footer-clear:hover { background: #fff1f2; color: #e11d48; }
    .fp-footer-today {
        margin-left: auto;
        padding: .25rem .6rem;
        border-radius: .375rem;
        font-size: .75rem;
        font-weight: 600;
        color: #0f766e;
        cursor: pointer;
    }
    .fp-footer-today:hover { background: #f0fdfa; color: #115e59; }

    /* Popover chọn tháng tiếng Việt (CSS tĩnh để đo kích thước & căn vị trí chính xác ngay lần mở đầu) */
    .mp-popover {
        position: fixed;
        z-index: 300;
        box-sizing: border-box;
        background: #fff;
        border: 1px solid #e2e8f0;
        border-radius: 1rem;
        box-shadow: 0 16px 36px -8px rgb(15 23 42 / .16);
        padding: .75rem;
        user-select: none;
        font-family: inherit;
    }
    .mp-header {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: .5rem;
        padding-bottom: .55rem;
        margin-bottom: .55rem;
        border-bottom: 1px solid #f1f5f9;
    }
    .mp-nav {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        width: 32px;
        height: 32px;
        border-radius: .5rem;
        color: #475569;
        cursor: pointer;
        transition: background-color .15s, color .15s;
    }
    .mp-nav:hover:not(:disabled) { background: #f0fdfa; color: #0f766e; }
    .mp-nav:disabled { opacity: .3; cursor: not-allowed; }
    .mp-year { font-size: .875rem; font-weight: 700; color: #0f172a; font-variant-numeric: tabular-nums; }
    .mp-grid { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: .375rem; }
    .mp-cell {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        min-height: 38px;
        padding: 0 .25rem;
        border-radius: .5rem;
        font-size: .75rem;
        font-weight: 600;
        font-variant-numeric: tabular-nums;
        color: #334155;
        border: 1px solid transparent;
        cursor: pointer;
        transition: background-color .15s, color .15s, border-color .15s;
    }
    .mp-cell:hover:not(:disabled) { background: #f0fdfa; color: #0f766e; }
    .mp-cell.is-current { border-color: rgba(15, 118, 110, .45); background: #f0fdfa; color: #0f766e; }
    .mp-cell.is-selected { background: #0f766e; border-color: #0f766e; color: #fff; box-shadow: 0 1px 2px rgba(15, 118, 110, .25); }
    .mp-cell.is-selected:hover { background: #115e59; color: #fff; }
    .mp-cell:disabled { color: #cbd5e1; cursor: not-allowed; }
    .mp-footer {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: .5rem;
        margin-top: .6rem;
        padding-top: .5rem;
        border-top: 1px solid #f1f5f9;
    }
    .mp-btn-clear { padding: .25rem .5rem; border-radius: .375rem; font-size: .75rem; font-weight: 500; color: #64748b; cursor: pointer; }
    .mp-btn-clear:hover { background: #fff1f2; color: #e11d48; }
    .mp-btn-today { margin-left: auto; padding: .25rem .6rem; border-radius: .375rem; font-size: .75rem; font-weight: 600; color: #0f766e; cursor: pointer; }
    .mp-btn-today:hover { background: #f0fdfa; color: #115e59; }

    /* Thanh cuộn mỏng tinh tế trên desktop */
    .thin-scroll::-webkit-scrollbar { width: 6px; height: 6px; }
    .thin-scroll::-webkit-scrollbar-track { background: transparent; }
    .thin-scroll::-webkit-scrollbar-thumb { background: #cbd5e1; border-radius: 9999px; }
    .thin-scroll::-webkit-scrollbar-thumb:hover { background: #94a3b8; }

    /* Hiệu ứng skeleton khi tải AJAX */
    @keyframes ui-shimmer {
        0% { background-position: -200% 0; }
        100% { background-position: 200% 0; }
    }
    .skeleton {
        background: linear-gradient(90deg, #f1f5f9 25%, #e2e8f0 50%, #f1f5f9 75%);
        background-size: 200% 100%;
        animation: ui-shimmer 1.4s ease-in-out infinite;
    }
</style>
<style type="text/tailwindcss">
    @layer components {
        .form-label { @apply block text-xs font-medium text-slate-600 mb-1.5; }
        .form-input {
            @apply w-full min-h-[44px] sm:min-h-[38px] px-3 py-2 bg-white border border-slate-200/90 rounded-lg text-sm text-slate-900
                   placeholder:text-slate-400 hover:border-slate-300 focus:ring-2 focus:ring-teal-500/15 focus:border-teal-600
                   outline-none transition-colors disabled:bg-slate-50 disabled:text-slate-500 disabled:cursor-not-allowed;
        }
        .form-file {
            @apply w-full text-xs text-slate-500 file:mr-3 file:min-h-[40px] file:px-3.5 file:rounded-lg file:border-0
                   file:bg-slate-100 file:text-slate-700 file:font-medium hover:file:bg-slate-200 file:cursor-pointer;
        }

        /* Hệ nút 4 mức ngữ nghĩa: chính (Teal), phụ (trắng/xám), xác nhận (xanh lá), nguy hiểm (đỏ) */
        .btn {
            @apply inline-flex items-center justify-center gap-1.5 min-h-[44px] sm:min-h-[38px] px-3.5 rounded-lg text-sm font-medium transition-all duration-150
                   active:scale-[0.98] disabled:opacity-50 disabled:cursor-not-allowed whitespace-nowrap
                   outline-none focus-visible:ring-2 focus-visible:ring-teal-500/40 focus-visible:ring-offset-1;
        }
        .btn-sm { @apply min-h-[44px] sm:min-h-[32px] px-3 text-xs font-semibold; }
        .btn-primary { @apply bg-teal-700 text-white hover:bg-teal-800 shadow-[0_1px_2px_rgba(15,118,110,0.22)]; }
        .btn-dark { @apply bg-slate-900 text-white hover:bg-slate-800; }
        .btn-secondary { @apply bg-slate-100 text-slate-700 hover:bg-slate-200/80; }
        .btn-outline { @apply bg-white border border-slate-200 text-slate-700 hover:bg-slate-50 hover:border-slate-300; }
        .btn-soft { @apply bg-teal-50 text-teal-800 hover:bg-teal-100/80; }
        .btn-success { @apply bg-emerald-600 text-white hover:bg-emerald-700 focus-visible:ring-emerald-300; }
        .btn-warning-soft { @apply bg-amber-50 text-amber-800 hover:bg-amber-100/80; }
        .btn-danger { @apply bg-rose-600 text-white hover:bg-rose-700 focus-visible:ring-rose-300; }
        .btn-danger-soft { @apply bg-rose-50 text-rose-600 hover:bg-rose-100/80; }
        .btn-ghost { @apply text-slate-600 hover:bg-slate-100 hover:text-slate-900; }
        .btn-icon { @apply inline-flex items-center justify-center w-11 h-11 sm:w-9 sm:h-9 shrink-0 rounded-lg transition-colors outline-none focus-visible:ring-2 focus-visible:ring-teal-500/40; }

        /* Bề mặt phân tầng */
        .card { @apply bg-white rounded-xl border border-slate-200/85 shadow-[0_1px_2px_rgba(15,23,42,0.03)]; }
        .card-subtle { @apply bg-slate-50/90 rounded-xl border border-slate-200/75; }
        .card-header { @apply px-3.5 sm:px-4 py-3 border-b border-slate-100 flex items-center justify-between gap-3; }
        .card-link { @apply inline-flex items-center gap-1 min-h-[44px] sm:min-h-[32px] px-2 -my-1.5 -mr-2 rounded-lg text-xs font-semibold text-teal-700 hover:text-teal-800 hover:bg-teal-50/70 transition-colors whitespace-nowrap shrink-0; }

        .section-title { @apply text-[15px] font-semibold text-slate-900 tracking-tight; }
        .section-label { @apply text-xs font-medium text-slate-500; }
        .badge { @apply inline-flex items-center gap-1 whitespace-nowrap px-2 py-0.5 rounded-md text-[11px] font-semibold ring-1 ring-inset; }

        .hero-metric { @apply text-base sm:text-2xl xl:text-[26px] font-bold text-slate-900 tabular-nums tracking-tight leading-tight whitespace-nowrap; }
        .stat-value { @apply text-[15px] sm:text-xl font-bold text-slate-900 tabular-nums tracking-tight leading-tight whitespace-nowrap; }

        .tab { @apply inline-flex items-center gap-1.5 sm:gap-2 min-h-[44px] px-2.5 sm:px-4 text-xs sm:text-sm font-medium whitespace-nowrap border-b-2 -mb-px transition-colors outline-none focus-visible:bg-slate-50; }
        .tab-idle { @apply border-transparent text-slate-500 hover:text-slate-900; }
        .tab-active { @apply border-teal-700 text-teal-800 font-semibold; }

        /* Bảng dữ liệu chuẩn cho desktop */
        .data-table { @apply w-full text-sm text-left border-collapse; }
        .data-th { @apply py-2.5 px-3 text-xs font-medium text-slate-500 bg-slate-50/90 border-b border-slate-200/80 whitespace-nowrap; }
        .data-th:first-child { @apply pl-4; }
        .data-th:last-child { @apply pr-4; }
        .data-td { @apply py-3 px-3 align-middle; }
        .data-td:first-child { @apply pl-4; }
        .data-td:last-child { @apply pr-4; }

        /* Chip lọc dạng pill gọn gàng */
        .chip { @apply inline-flex items-center gap-1.5 min-h-[44px] sm:min-h-[34px] px-3 sm:px-3.5 rounded-full border text-xs sm:text-sm font-medium whitespace-nowrap transition-all duration-150; }
        .chip-active { @apply bg-teal-700 text-white border-teal-700 shadow-[0_1px_2px_rgba(15,118,110,0.2)]; }
        .chip-idle { @apply bg-white text-slate-600 border-slate-200/90 hover:bg-slate-50 hover:border-slate-300 hover:text-slate-900; }

        /* Segmented switch (chuyển Grid / Table, hoặc sub-tabs) */
        .segmented { @apply inline-flex items-center p-1 rounded-lg bg-slate-100/90 border border-slate-200/70 gap-0.5; }
        .segmented-item { @apply inline-flex items-center justify-center gap-1.5 min-h-[36px] sm:min-h-[30px] px-2.5 rounded-md text-xs font-medium text-slate-600 transition-all whitespace-nowrap; }
        .segmented-item.is-active { @apply bg-white text-slate-900 font-semibold shadow-sm; }
    }
</style>
