/**
 * Quản lý Sơ đồ Nhà & Phòng:
 * - Chuyển đổi chế độ xem Sơ đồ lưới (Grid) và Bảng (Table), lưu localStorage
 * - Lọc theo Khu trọ (Property Switcher), trạng thái, cờ "Cần chú ý" và từ khóa tìm nhanh
 * - Quick-Inspect Drawer: tải dữ liệu phòng nhanh qua JSON mà không rời sơ đồ
 */
(function () {
    const VIEW_KEY = 'rm.rooms.view';
    const state = { status: '', property: '', keyword: '', attention: false, view: 'grid' };

    const normalizeText = (text) => String(text || '').normalize('NFD').replace(/[\u0300-\u036f]/g, '').replace(/đ/gi, 'd').toLowerCase().trim();

    function applyViewMode(mode) {
        state.view = mode === 'table' ? 'table' : 'grid';
        try { localStorage.setItem(VIEW_KEY, state.view); } catch (e) {}

        const gridWrap = document.getElementById('rooms-grid-view');
        const tableWrap = document.getElementById('rooms-table-view');
        if (gridWrap) gridWrap.classList.toggle('hidden', state.view !== 'grid');
        if (tableWrap) tableWrap.classList.toggle('hidden', state.view !== 'table');

        document.querySelectorAll('[data-view-mode]').forEach((btn) => {
            const active = btn.dataset.viewMode === state.view;
            btn.classList.toggle('is-active', active);
            btn.setAttribute('aria-pressed', active ? 'true' : 'false');
        });
    }

    window.setRoomViewMode = applyViewMode;

    window.filterRooms = function (change = {}) {
        Object.assign(state, change);
        const keyword = normalizeText(state.keyword);

        // Cập nhật Property Switcher pills
        document.querySelectorAll('[data-property-tab]').forEach((tab) => {
            const active = tab.dataset.propertyTab === String(state.property);
            tab.classList.toggle('chip-active', active);
            tab.classList.toggle('chip-idle', !active);
        });

        // Cập nhật Chip trạng thái & Cần chú ý
        document.querySelectorAll('.room-filter').forEach((chip) => {
            const isAttentionChip = chip.dataset.roomFilter === '__attention__';
            const active = isAttentionChip
                ? state.attention
                : (!state.attention && chip.dataset.roomFilter === state.status);
            chip.classList.toggle('chip-active', active);
            chip.classList.toggle('chip-idle', !active);
        });

        let visibleGrid = 0;
        document.querySelectorAll('[data-room-item]').forEach((el) => {
            const matchProp = !state.property || el.dataset.propertyId === String(state.property);
            const matchStatus = state.attention
                ? el.dataset.attention === '1'
                : (!state.status || el.dataset.roomStatus === state.status);
            const matchKeyword = !keyword || (el.dataset.search || '').includes(keyword);
            const show = matchProp && matchStatus && matchKeyword;
            el.classList.toggle('hidden', !show);
            if (show && el.dataset.roomItem === 'card') visibleGrid++;
        });

        // Ẩn tiêu đề khu trọ trong Grid nếu khu đó không còn phòng nào khớp bộ lọc
        document.querySelectorAll('[data-property-section]').forEach((sec) => {
            const anyVisible = sec.querySelector('[data-room-item="card"]:not(.hidden)') !== null;
            sec.classList.toggle('hidden', !anyVisible);
        });

        document.getElementById('room-filter-empty')?.classList.toggle('hidden', visibleGrid > 0);
    };

    window.openRoomQuickInspect = async function (url, roomName) {
        const titleEl = document.getElementById('quick-room-title');
        const subEl = document.getElementById('quick-room-sub');
        const bodyEl = document.getElementById('quick-room-body');
        const detailBtn = document.getElementById('quick-room-detail-btn');

        if (titleEl) titleEl.textContent = 'Phòng ' + roomName;
        if (subEl) subEl.textContent = 'Đang tải thông tin...';
        if (detailBtn) detailBtn.href = url;
        if (bodyEl) {
            bodyEl.innerHTML = `<div class="p-5 space-y-3">
                <div class="h-16 rounded-xl skeleton"></div>
                <div class="h-24 rounded-xl skeleton"></div>
                <div class="h-20 rounded-xl skeleton"></div>
            </div>`;
        }
        window.openOverlay('room-quick-drawer');

        try {
            const res = await fetch(url, { headers: { 'Accept': 'application/json' } });
            if (!res.ok) throw new Error('HTTP ' + res.status);
            const d = await res.json();

            if (titleEl) titleEl.textContent = 'Phòng ' + d.name;
            if (subEl) subEl.textContent = [d.property, d.room_type, d.area].filter(Boolean).join(' · ');

            const esc = window.escapeHtml;
            const debtTone = d.debt > 0 ? (d.overdue_days > 0 ? 'text-rose-600' : 'text-amber-700') : 'text-emerald-700';
            const debtSub = d.debt > 0 ? (d.overdue_days > 0 ? `Quá hạn ${d.overdue_days} ngày` : 'Chưa đến hạn') : 'Đã thu đủ';

            const contractHtml = d.contract
                ? `<div class="rounded-xl border border-slate-200/80 p-4 space-y-3">
                        <div class="flex items-center justify-between gap-2">
                            <p class="text-xs font-semibold text-slate-500">Hộ đang thuê</p>
                            <span class="badge ${d.status_color || ''}">${esc(d.status_label)}</span>
                        </div>
                        <div class="flex items-center gap-3">
                            ${window.avatarHtml(d.contract.owner_name || '?', 'w-10 h-10 text-xs')}
                            <div class="min-w-0 flex-1">
                                <p class="text-sm font-semibold text-slate-900 break-words">${esc(d.contract.owner_name || 'Chưa rõ chủ hộ')}</p>
                                <p class="text-xs text-slate-500 tabular-nums">${esc(d.contract.owner_phone || 'Chưa có SĐT')} · ${d.contract.resident_count} người</p>
                            </div>
                            ${d.contract.owner_phone ? `<a href="tel:${esc(d.contract.owner_phone)}" class="btn-icon btn-outline" aria-label="Gọi điện"><i data-lucide="phone" class="w-4 h-4"></i></a>` : ''}
                        </div>
                        <div class="grid grid-cols-2 gap-2 pt-2 border-t border-slate-100 text-xs">
                            <div><span class="text-slate-400 block">Vào ở</span><b class="text-slate-800 tabular-nums">${esc(d.contract.start_date)}</b></div>
                            <div><span class="text-slate-400 block">Hết hạn</span><b class="text-slate-800 tabular-nums">${esc(d.contract.end_date || 'Không thời hạn')}</b></div>
                        </div>
                        ${d.contract.document_url
                            ? `<a href="${d.contract.document_url}" class="flex items-center justify-between gap-2 rounded-lg bg-slate-50 px-3 py-2 text-xs hover:bg-teal-50/70 transition-colors">
                                    <span class="font-medium text-slate-700">HĐ ${esc(d.contract.document_code)}</span>
                                    <span class="badge ${d.contract.document_status_color || ''}">${esc(d.contract.document_status_label || '')}</span>
                               </a>`
                            : `<p class="text-xs font-medium text-amber-800 rounded-lg bg-amber-50 px-3 py-2">Chưa lập văn bản hợp đồng</p>`}
                   </div>`
                : `<div class="rounded-xl border border-slate-200/80 p-4 flex items-center justify-between gap-3">
                        <div>
                            <p class="text-sm font-semibold text-slate-900">Phòng đang ${esc(d.status_label || '').toLowerCase()}</p>
                            <p class="text-xs text-slate-500 mt-0.5">Giá niêm yết ${window.formatVnd(d.rent)}/tháng</p>
                        </div>
                        <span class="badge ${d.status_color || ''}">${esc(d.status_label)}</span>
                   </div>`;

            const metersHtml = (d.meters || []).map((m) => {
                const isElec = m.type === 'electric';
                return `<div class="rounded-lg bg-slate-50 border border-slate-100 p-3 flex items-center justify-between gap-2">
                    <span class="inline-flex items-center gap-1.5 text-xs font-medium text-slate-600">
                        <i data-lucide="${isElec ? 'zap' : 'droplet'}" class="w-3.5 h-3.5 ${isElec ? 'text-amber-500' : 'text-sky-500'}"></i>
                        ${isElec ? 'Điện' : 'Nước'}
                    </span>
                    <span class="text-sm font-bold text-slate-900 tabular-nums">${m.latest}</span>
                </div>`;
            }).join('');

            bodyEl.innerHTML = `<div class="p-5 space-y-4">
                <div class="grid grid-cols-2 gap-3">
                    <div class="rounded-xl bg-slate-50 border border-slate-100 p-3.5">
                        <p class="text-xs text-slate-500">Giá thuê</p>
                        <p class="text-base font-bold text-slate-900 tabular-nums mt-0.5">${window.formatVnd(d.rent)}</p>
                    </div>
                    <div class="rounded-xl bg-slate-50 border border-slate-100 p-3.5">
                        <p class="text-xs text-slate-500">Công nợ</p>
                        <p class="text-base font-bold tabular-nums mt-0.5 ${debtTone}">${d.debt > 0 ? window.formatVnd(d.debt) : 'Không nợ'}</p>
                        <p class="text-[11px] text-slate-500 mt-0.5">${debtSub}</p>
                    </div>
                </div>
                ${contractHtml}
                ${d.latest_invoice ? `<a href="${d.latest_invoice.url}" class="flex items-center justify-between gap-3 rounded-xl border border-slate-200/80 p-3.5 hover:border-teal-300 transition-colors">
                    <div class="min-w-0">
                        <p class="text-xs text-slate-500">Phiếu thu gần nhất</p>
                        <p class="text-sm font-semibold text-slate-900 mt-0.5">Kỳ ${esc(d.latest_invoice.period)} · ${window.formatVnd(d.latest_invoice.total)}</p>
                    </div>
                    <i data-lucide="chevron-right" class="w-4 h-4 text-slate-400 shrink-0"></i>
                </a>` : ''}
                ${metersHtml ? `<div><p class="text-xs font-semibold text-slate-500 mb-2">Chỉ số đồng hồ mới nhất</p><div class="grid grid-cols-2 gap-2.5">${metersHtml}</div></div>` : ''}
                <div class="grid grid-cols-2 gap-2 pt-1">
                    <a href="${d.meter_url}" class="btn btn-outline btn-sm"><i data-lucide="gauge" class="w-3.5 h-3.5"></i> Chốt chỉ số</a>
                    <a href="${d.detail_url}" class="btn btn-soft btn-sm"><i data-lucide="arrow-up-right" class="w-3.5 h-3.5"></i> Chi tiết phòng</a>
                </div>
            </div>`;
            if (typeof lucide !== 'undefined') lucide.createIcons();
        } catch (err) {
            if (bodyEl) bodyEl.innerHTML = '<p class="p-6 text-center text-sm text-rose-600">Không tải được thông tin phòng.</p>';
        }
    };

    // Khởi tạo chế độ xem & bộ lọc từ URL hash (#property-ID)
    let savedView = 'grid';
    try { savedView = localStorage.getItem(VIEW_KEY) || 'grid'; } catch (e) {}
    applyViewMode(savedView);

    const hashProp = location.hash.match(/^#property-(\d+)$/);
    const initialProp = hashProp && document.querySelector(`[data-property-tab="${hashProp[1]}"]`) ? hashProp[1] : '';
    window.filterRooms({ property: initialProp });
})();
