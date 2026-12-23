/**
 * Bảng chốt chỉ số điện nước & thu tiền theo kỳ:
 * - Nhập nhanh chỉ số, cảnh báo bất thường so với trung bình, AI đọc số từ ảnh (YOLO)
 * - Chế độ "Đi ghi số từng phòng" (Field-Walk Mode) tối ưu cầm 1 tay trên điện thoại
 * - Xem nhanh phiếu thu + mã VietQR + đối soát SePay & ghi nhận thanh toán
 */
(function () {
    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
    const sepaySyncBtn = document.getElementById('sepay-sync-btn');
    if (sepaySyncBtn) {
        sepaySyncBtn.addEventListener('click', async () => {
            if (sepaySyncBtn.disabled) return;
            const icon = sepaySyncBtn.querySelector('svg');
            sepaySyncBtn.disabled = true;
            icon?.classList.add('animate-spin');
            try {
                const response = await fetch(sepaySyncBtn.dataset.url, {
                    method: 'POST',
                    headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': csrfToken }
                });
                const result = await response.json();
                if (typeof Swal !== 'undefined') {
                    Swal.fire({
                        toast: true,
                        position: 'top-end',
                        icon: result.status ? (result.matched > 0 ? 'success' : 'info') : 'error',
                        title: result.message || 'Đã kiểm tra giao dịch SePay.',
                        showConfirmButton: false,
                        timer: 2600,
                        customClass: { popup: 'rounded-xl' }
                    });
                }
                if (result.status && result.matched > 0) {
                    setTimeout(() => window.location.reload(), 900);
                }
            } catch (e) {
                if (typeof Swal !== 'undefined') {
                    Swal.fire({ toast: true, position: 'top-end', icon: 'error', title: 'Lỗi kết nối, vui lòng thử lại.', showConfirmButton: false, timer: 2400, customClass: { popup: 'rounded-xl' } });
                }
            } finally {
                sepaySyncBtn.disabled = false;
                icon?.classList.remove('animate-spin');
            }
        });
    }

    const form = document.getElementById('sheet-form');
    if (!form) return;

    const HIGH_FACTOR = 2;
    const LOW_FACTOR = 0.5;
    const period = form.querySelector('[name="period"]').value;
    const storeUrl = form.action;
    const sepayMode = form.dataset.sepayMode; // webhook | api | off

    const sheetCard = document.getElementById('sheet-card');
    const rooms = Array.from(form.querySelectorAll('[data-room]'));
    const meters = Array.from(form.querySelectorAll('[data-meter]'));
    const saveBar = document.getElementById('save-bar');
    const dirtyCountEl = document.getElementById('dirty-count');
    const dirtyRoomsEl = document.getElementById('dirty-rooms-count');
    const paidRoomsEl = document.getElementById('paid-rooms-count');
    const progressPercentEl = document.getElementById('progress-percent');
    const progressBarEl = document.getElementById('progress-bar');
    const summaryPaidEl = document.getElementById('summary-paid');
    const summaryRemainingEl = document.getElementById('summary-remaining');

    const chips = Array.from(document.querySelectorAll('[data-filter]'));
    const searchInput = document.getElementById('room-search');
    const propertySelect = document.getElementById('property-filter');
    const noMatch = document.getElementById('no-match');

    // Chế độ đi ghi số từng phòng (Field-Walk Mode)
    const walkToggleBtn = document.getElementById('field-walk-toggle');
    const walkBar = document.getElementById('field-walk-bar');
    const walkPositionEl = document.getElementById('field-walk-position');
    const walkPrevBtn = document.getElementById('field-walk-prev');
    const walkNextBtn = document.getElementById('field-walk-next');
    const walkSaveNextBtn = document.getElementById('field-walk-save-next');

    let fieldWalkMode = false;
    let walkIndex = 0;
    let currentFilter = 'all';
    let saving = false;
    let modalVerifyTimer = null;

    const num = (v) => (v === '' || v === null || v === undefined ? null : parseFloat(v));
    const round3 = (v) => Math.round(v * 1000) / 1000;
    const esc = (v) => window.escapeHtml(v);

    const getInvoice = (roomEl) => {
        try { return JSON.parse(roomEl.dataset.invoice || 'null'); } catch (e) { return null; }
    };
    const setInvoice = (roomEl, inv) => {
        roomEl.dataset.invoice = JSON.stringify(inv || null);
    };

    const isDirty = (box) => {
        const input = box.querySelector('[data-reading-input]');
        const file = box.querySelector('[data-image-input]');
        const value = num(input.value);
        if (value === null) return false;
        const original = num(box.dataset.original);
        return original === null || value !== original || file.files.length > 0;
    };

    const hintOf = (box, diff) => {
        const average = num(box.dataset.average);
        if (diff < 0) return ['rose', 'Nhỏ hơn kỳ trước. Nếu đã thay đồng hồ, khai báo ở trang phòng.'];
        if (average === null || average <= 0) return null;
        if (diff > average * HIGH_FACTOR) return ['amber', 'Cao bất thường so với trung bình ' + average + '.'];
        if (diff < average * LOW_FACTOR) return ['amber', 'Thấp bất thường so với trung bình ' + average + '.'];
        return null;
    };

    const toast = (icon, title) => {
        if (typeof Swal !== 'undefined') {
            Swal.fire({ toast: true, position: 'top-end', icon, title, showConfirmButton: false, timer: 2400, customClass: { popup: 'rounded-xl' } });
        }
    };

    const stageOf = (roomEl) => {
        const inv = getInvoice(roomEl);
        if (inv && inv.status === 'paid') return 'paid';
        if (inv && inv.status === 'issued') return 'unpaid';
        return 'reading';
    };

    const renderRoomBilling = (roomEl) => {
        const roomMeters = Array.from(roomEl.querySelectorAll('[data-meter]'));
        const dirty = roomMeters.some(isDirty);
        const inv = getInvoice(roomEl);
        const stage = stageOf(roomEl);
        const hasDoc = roomEl.dataset.hasDoc === '1';
        const roomId = roomEl.dataset.roomId;
        const roomUrl = roomEl.dataset.roomUrl;

        roomEl.dataset.stage = stage;
        roomEl.classList.toggle('bg-teal-50/40', dirty);

        const mobileBadge = roomEl.querySelector('[data-mobile-badge]');
        if (mobileBadge) {
            if (dirty) mobileBadge.innerHTML = '<span class="badge bg-teal-50 text-teal-800 ring-teal-600/20">Chưa lưu</span>';
            else if (stage === 'paid') mobileBadge.innerHTML = '<span class="badge bg-emerald-50 text-emerald-700 ring-emerald-600/20"><i data-lucide="check" class="w-3 h-3"></i>Đã thu</span>';
            else if (stage === 'unpaid') mobileBadge.innerHTML = '<span class="badge bg-amber-50 text-amber-800 ring-amber-600/20">Chờ thu</span>';
            else if (!hasDoc) mobileBadge.innerHTML = '<span class="badge bg-amber-50 text-amber-800 ring-amber-600/20">Chưa duyệt HĐ</span>';
            else mobileBadge.innerHTML = '<span class="badge bg-slate-100 text-slate-600 ring-slate-500/15">Chưa chốt số</span>';
        }

        const slot = roomEl.querySelector('[data-billing-slot]');
        if (dirty) {
            const label = inv ? 'Lưu cập nhật' : (hasDoc ? 'Lưu & tạo QR' : 'Lưu chỉ số');
            slot.innerHTML = `
                <div class="flex items-center lg:justify-end gap-1.5">
                    <button type="button" onclick="window.resetRoom(this)" title="Hoàn tác" class="btn btn-outline btn-sm lg:w-9 lg:px-0 flex-1 lg:flex-none">
                        <i data-lucide="rotate-ccw" class="w-3.5 h-3.5"></i><span class="lg:hidden">Hoàn tác</span>
                    </button>
                    <button type="button" onclick="window.saveRoom(this)" class="btn btn-primary btn-sm flex-1 lg:flex-none">
                        <i data-lucide="check" class="w-3.5 h-3.5"></i> ${label}
                    </button>
                </div>`;
            return;
        }

        if (stage === 'paid' && inv) {
            slot.innerHTML = `
                <div class="flex items-center justify-between lg:justify-end gap-3">
                    <div class="lg:text-right">
                        <p class="text-sm font-semibold text-slate-900 tabular-nums">${window.formatVnd(inv.total)}</p>
                        <p class="text-[11px] font-medium text-emerald-600">Đã thu đủ</p>
                    </div>
                    <button type="button" onclick="window.openInvoiceModal(${roomId})" class="btn btn-outline btn-sm">Chi tiết</button>
                </div>`;
            return;
        }

        if (stage === 'unpaid' && inv) {
            const partialNote = inv.paid_amount > 0
                ? `<p class="text-[11px] text-slate-500 tabular-nums">Còn / ${window.formatVnd(inv.total)}</p>`
                : `<p class="text-[11px] text-slate-400">Hạn ${esc(inv.due_date)}</p>`;
            const actionButtons = sepayMode !== 'off'
                ? `<button type="button" onclick="window.openInvoiceModal(${roomId})" class="btn btn-primary btn-sm px-3" title="Xem mã QR và thu tiền">
                        <i data-lucide="qr-code" class="w-3.5 h-3.5"></i> ${sepayMode === 'api' ? 'QR &amp; Xác nhận' : 'QR &amp; Thu tiền'}
                   </button>`
                : `<button type="button" onclick="window.openInvoiceModal(${roomId})" class="btn btn-outline btn-sm px-2.5" title="Xem mã QR và chi tiết">
                        <i data-lucide="qr-code" class="w-3.5 h-3.5"></i> QR
                   </button>
                   <button type="button" onclick="window.confirmQuickPay(${roomId})" class="btn btn-success btn-sm px-2.5">
                        <i data-lucide="check" class="w-3.5 h-3.5"></i> Đã thu
                   </button>`;
            slot.innerHTML = `
                <div class="flex items-center justify-between lg:justify-end gap-3">
                    <div class="lg:text-right min-w-0">
                        <p class="text-sm font-bold text-slate-900 tabular-nums whitespace-nowrap">${window.formatVnd(inv.remaining)}</p>
                        ${partialNote}
                    </div>
                    <div class="flex items-center gap-1.5 shrink-0">${actionButtons}</div>
                </div>`;
            return;
        }

        if (!hasDoc) {
            slot.innerHTML = `
                <div class="flex items-center justify-between lg:justify-end gap-2">
                    <span class="hidden lg:inline-flex badge bg-amber-50 text-amber-800 ring-amber-600/20">Chưa duyệt HĐ</span>
                    <span class="text-xs text-slate-500 lg:hidden">Cần duyệt hợp đồng để tạo QR</span>
                    <a href="${roomUrl}" class="btn btn-outline btn-sm">Mở phòng</a>
                </div>`;
            return;
        }

        if (inv && inv.status === 'draft') {
            slot.innerHTML = `
                <div class="flex items-center justify-between lg:justify-end gap-3">
                    <div class="lg:text-right">
                        <p class="text-sm font-semibold text-slate-900 tabular-nums">${window.formatVnd(inv.total)}</p>
                        <p class="text-[11px] text-slate-400">Bản nháp cũ</p>
                    </div>
                    <button type="button" onclick="window.issueOldDraft(${roomId}, this)" class="btn btn-soft btn-sm">
                        <i data-lucide="qr-code" class="w-3.5 h-3.5"></i> Tạo QR
                    </button>
                </div>`;
            return;
        }

        const allSaved = roomMeters.every((box) => num(box.dataset.original) !== null);
        if (allSaved && roomEl.dataset.generateUrl) {
            slot.innerHTML = `
                <div class="flex items-center justify-between lg:justify-end gap-2">
                    <span class="text-xs text-slate-400 lg:hidden">Đã đủ chỉ số</span>
                    <button type="button" onclick="window.generateRoomInvoice(${roomId}, this)" class="btn btn-soft btn-sm">
                        <i data-lucide="qr-code" class="w-3.5 h-3.5"></i> Tạo phiếu &amp; QR
                    </button>
                </div>`;
            return;
        }

        slot.innerHTML = `
            <div class="flex items-center justify-between lg:justify-end">
                <span class="text-xs text-slate-400">Chờ nhập đủ số</span>
            </div>`;
    };

    const updateSummary = () => {
        const totalRooms = rooms.length;
        const counts = { all: totalRooms, reading: 0, unpaid: 0, paid: 0 };
        let paidSum = 0;
        let remainingSum = 0;
        let dirtyMeters = 0;
        let dirtyRooms = 0;

        rooms.forEach((roomEl) => {
            const stage = roomEl.dataset.stage || 'reading';
            counts[stage] = (counts[stage] || 0) + 1;

            const inv = getInvoice(roomEl);
            if (inv) {
                paidSum += Number(inv.paid_amount || 0);
                remainingSum += Number(inv.remaining || 0);
            }

            const roomDirty = Array.from(roomEl.querySelectorAll('[data-meter]')).filter(isDirty).length;
            if (roomDirty > 0) {
                dirtyMeters += roomDirty;
                dirtyRooms++;
            }
        });

        const pct = totalRooms > 0 ? Math.round(counts.paid / totalRooms * 100) : 0;
        const allPaid = totalRooms > 0 && counts.paid === totalRooms;

        if (paidRoomsEl) {
            paidRoomsEl.textContent = counts.paid;
            paidRoomsEl.className = (allPaid ? 'text-emerald-600' : 'text-teal-700') + ' tabular-nums';
        }
        if (progressPercentEl) {
            progressPercentEl.textContent = pct + '%';
            progressPercentEl.className = 'text-xs font-semibold tabular-nums ' + (allPaid ? 'text-emerald-600' : 'text-slate-500');
        }
        if (progressBarEl) {
            progressBarEl.style.width = pct + '%';
            progressBarEl.className = 'h-full rounded-full transition-all duration-300 ' + (allPaid ? 'bg-emerald-500' : 'bg-teal-600');
        }
        if (summaryPaidEl) summaryPaidEl.textContent = window.formatVnd(paidSum);
        if (summaryRemainingEl) {
            summaryRemainingEl.textContent = window.formatVnd(remainingSum);
            summaryRemainingEl.className = 'text-sm sm:text-base font-bold tabular-nums whitespace-nowrap ' + (remainingSum > 0 ? 'text-rose-600' : 'text-slate-400');
        }

        document.querySelectorAll('[data-filter-count]').forEach((el) => {
            el.textContent = counts[el.dataset.filterCount] ?? 0;
        });

        dirtyCountEl.textContent = dirtyMeters;
        if (dirtyRoomsEl) dirtyRoomsEl.textContent = dirtyRooms;
        saveBar.classList.toggle('hidden', dirtyMeters === 0 || fieldWalkMode);
        saveBar.classList.toggle('flex', dirtyMeters > 0 && !fieldWalkMode);
    };

    const refreshMeter = (box) => {
        const input = box.querySelector('[data-reading-input]');
        const group = box.querySelector('[data-input-group]');
        const out = box.querySelector('[data-consumption]');
        const hint = box.querySelector('[data-hint]');
        const value = num(input.value);
        const unit = box.dataset.unit;

        if (value === null) {
            out.textContent = '-';
            out.className = 'text-xs font-medium tabular-nums text-slate-300';
            hint.classList.add('hidden');
        } else {
            const diff = round3(value - parseFloat(box.dataset.previous));
            out.textContent = (diff >= 0 ? '+' : '') + diff + ' ' + unit;
            const warning = hintOf(box, diff);
            const tone = diff < 0 ? 'text-rose-600' : (warning ? 'text-amber-600' : 'text-slate-700');
            out.className = 'text-xs font-semibold tabular-nums ' + tone;

            hint.classList.toggle('hidden', !warning);
            if (warning) {
                hint.className = 'text-xs rounded-md px-2 py-1 break-words ' + (warning[0] === 'rose' ? 'bg-rose-50 text-rose-700' : 'bg-amber-50 text-amber-800');
                hint.textContent = warning[1];
            }
        }

        const dirty = isDirty(box);
        const hasErr = !box.querySelector('[data-error]').classList.contains('hidden');
        if (group && !hasErr) {
            group.classList.toggle('border-teal-500', dirty);
            group.classList.toggle('border-slate-200', !dirty);
        }

        renderRoomBilling(box.closest('[data-room]'));
        updateSummary();
        if (typeof lucide !== 'undefined') lucide.createIcons();
    };

    const setThumb = (box, url) => {
        const btn = box.querySelector('[data-thumb-btn]');
        const img = box.querySelector('[data-thumb-img]');
        if (url) {
            img.src = url;
            btn.classList.remove('hidden');
        } else {
            img.removeAttribute('src');
            btn.classList.add('hidden');
        }
    };

    const showMeterError = (box, message) => {
        const err = box.querySelector('[data-error]');
        const group = box.querySelector('[data-input-group]');
        err.textContent = message || '';
        err.classList.toggle('hidden', !message);
        if (group) {
            group.classList.toggle('border-rose-400', !!message);
            if (message) group.classList.remove('border-slate-200', 'border-teal-500');
        }
    };

    const saveBoxes = async (targetBoxes, triggerBtn = null) => {
        const dirtyBoxes = targetBoxes.filter(isDirty);
        if (dirtyBoxes.length === 0 || saving) return true;

        saving = true;
        if (triggerBtn) {
            triggerBtn.disabled = true;
            triggerBtn.classList.add('opacity-70');
        }

        const body = new FormData();
        body.append('_token', csrfToken);
        body.append('period', period);
        dirtyBoxes.forEach((box) => {
            const id = box.dataset.meterId;
            const input = box.querySelector('[data-reading-input]');
            const file = box.querySelector('[data-image-input]');
            const suggested = box.querySelector('[data-suggested-input]');
            body.append(`readings[${id}][value]`, input.value);
            if (suggested && suggested.value !== '') body.append(`readings[${id}][suggested]`, suggested.value);
            if (file && file.files.length > 0) body.append(`readings[${id}][image]`, file.files[0]);
            showMeterError(box, '');
        });

        let ok = false;
        try {
            const response = await fetch(storeUrl, {
                method: 'POST',
                body,
                headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': csrfToken }
            });
            const result = await response.json();

            const savedReadings = result.readings || {};
            const syncedInvoices = result.invoices || {};
            const errors = result.errors || {};

            Object.entries(syncedInvoices).forEach(([roomId, inv]) => {
                const roomEl = document.getElementById('room-' + roomId);
                if (roomEl) setInvoice(roomEl, inv);
            });

            dirtyBoxes.forEach((box) => {
                const id = box.dataset.meterId;
                if (savedReadings[id]) {
                    const data = savedReadings[id];
                    box.dataset.original = data.reading;
                    box.querySelector('[data-reading-input]').value = data.reading;
                    const file = box.querySelector('[data-image-input]');
                    if (file) file.value = '';
                    const photoBtn = box.querySelector('[data-photo-button]');
                    photoBtn.classList.remove('bg-emerald-50', 'text-emerald-700');
                    if (data.image_url) {
                        box.dataset.savedImage = data.image_url;
                        setThumb(box, data.image_url);
                    }
                    const recStatus = box.querySelector('[data-recognize-status]');
                    if (recStatus) recStatus.classList.add('hidden');
                    showMeterError(box, '');
                } else if (errors[id]) {
                    showMeterError(box, errors[id]);
                }
                refreshMeter(box);
            });

            if (Object.keys(errors).length > 0) {
                toast('warning', result.saved > 0 ? `Đã lưu ${result.saved} chỉ số, còn dòng lỗi.` : (result.message || 'Có chỉ số chưa hợp lệ.'));
            } else if (result.status) {
                ok = true;
                toast('success', result.message || 'Đã lưu và cập nhật phiếu thu.');
            } else {
                toast('error', result.message || 'Không lưu được chỉ số.');
            }
            applyFilter();
        } catch (e) {
            toast('error', 'Lỗi kết nối, vui lòng thử lại.');
        } finally {
            saving = false;
            if (triggerBtn) {
                triggerBtn.disabled = false;
                triggerBtn.classList.remove('opacity-70');
            }
        }

        return ok;
    };

    // Máy quét camera (meter-camera.js) lưu qua đúng hàm này để giữ ảnh, số gợi ý và đồng bộ phiếu thu
    window.meterSheet = { saveBoxes };

    const resetBox = (box) => {
        const orig = box.dataset.original ?? '';
        box.querySelector('[data-reading-input]').value = orig;
        const file = box.querySelector('[data-image-input]');
        if (file) file.value = '';
        const photoBtn = box.querySelector('[data-photo-button]');
        photoBtn.classList.remove('bg-emerald-50', 'text-emerald-700');
        setThumb(box, box.dataset.savedImage || '');
        const recStatus = box.querySelector('[data-recognize-status]');
        if (recStatus) recStatus.classList.add('hidden');
        showMeterError(box, '');
        refreshMeter(box);
    };

    const submitPayment = async (roomId, amount = null, note = '') => {
        const roomEl = document.getElementById('room-' + roomId);
        const inv = getInvoice(roomEl);
        if (!inv) return false;

        const payload = {};
        if (amount !== null) payload.amount = amount;
        if (note) payload.note = note;

        try {
            const response = await fetch(inv.pay_url, {
                method: 'POST',
                headers: { 'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrfToken },
                body: JSON.stringify(payload)
            });
            const result = await response.json();
            if (!result.status) {
                toast('error', result.message || 'Không xác nhận được thanh toán.');
                return false;
            }

            Object.assign(inv, result.invoice);
            setInvoice(roomEl, inv);

            roomEl.querySelectorAll('[data-meter] [data-reading-input]').forEach((el) => { el.disabled = true; });
            roomEl.querySelectorAll('[data-meter] [data-image-input]').forEach((el) => { el.disabled = true; });

            renderRoomBilling(roomEl);
            updateSummary();
            applyFilter();
            if (typeof lucide !== 'undefined') lucide.createIcons();
            toast('success', result.message || 'Đã xác nhận thu tiền.');
            return true;
        } catch (e) {
            toast('error', 'Lỗi kết nối, vui lòng thử lại.');
            return false;
        }
    };

    window.confirmQuickPay = function (roomId) {
        const roomEl = document.getElementById('room-' + roomId);
        const inv = getInvoice(roomEl);
        if (!inv) return;

        window.swalConfirm.fire({
            icon: 'question',
            iconColor: '#059669',
            title: 'Xác nhận đã thu tiền?',
            html: `<p class="text-sm text-slate-600">Phòng <b>${esc(roomEl.dataset.roomName)}</b>: <b class="text-slate-900">${window.formatVnd(inv.remaining)}</b></p>`,
            showCancelButton: true,
            confirmButtonText: 'Đã nhận đủ',
            cancelButtonText: 'Hủy'
        }).then((r) => {
            if (r.isConfirmed) submitPayment(roomId);
        });
    };

    window.generateRoomInvoice = async function (roomId, btn) {
        const roomEl = document.getElementById('room-' + roomId);
        const url = roomEl?.dataset.generateUrl;
        if (!url) return;
        btn.disabled = true;
        try {
            const res = await fetch(url, {
                method: 'POST',
                headers: { 'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrfToken },
                body: JSON.stringify({ period })
            });
            const result = await res.json();
            if (!result.status || !result.invoice) {
                toast('error', result.message || 'Không tạo được phiếu thu.');
                btn.disabled = false;
                return;
            }
            setInvoice(roomEl, result.invoice);
            renderRoomBilling(roomEl);
            updateSummary();
            applyFilter();
            if (typeof lucide !== 'undefined') lucide.createIcons();
            toast('success', result.message || 'Đã tạo phiếu thu và mã QR.');
            window.openInvoiceModal(roomId);
        } catch (e) {
            toast('error', 'Lỗi kết nối, vui lòng thử lại.');
            btn.disabled = false;
        }
    };

    window.issueOldDraft = async function (roomId, btn) {
        const roomEl = document.getElementById('room-' + roomId);
        const inv = getInvoice(roomEl);
        if (!inv || !inv.issue_url) return;
        btn.disabled = true;
        try {
            const res = await fetch(inv.issue_url, {
                method: 'POST',
                headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': csrfToken }
            });
            const result = await res.json();
            if (!result.status || !result.invoice) {
                toast('error', result.message || 'Không tạo được QR.');
                btn.disabled = false;
                return;
            }
            setInvoice(roomEl, result.invoice);
            renderRoomBilling(roomEl);
            updateSummary();
            applyFilter();
            if (typeof lucide !== 'undefined') lucide.createIcons();
            toast('success', 'Đã tạo mã QR.');
            window.openInvoiceModal(roomId);
        } catch (e) {
            toast('error', 'Lỗi kết nối, vui lòng thử lại.');
            btn.disabled = false;
        }
    };

    window.openInvoiceModal = async function (roomId) {
        const roomEl = document.getElementById('room-' + roomId);
        const inv = getInvoice(roomEl);
        if (!inv) return;

        if (modalVerifyTimer) {
            clearInterval(modalVerifyTimer);
            modalVerifyTimer = null;
        }

        const titleEl = document.getElementById('qr-modal-title');
        const subEl = document.getElementById('qr-modal-sub');
        const bodyEl = document.getElementById('qr-modal-body');

        titleEl.textContent = `Phòng ${roomEl.dataset.roomName} · ${inv.code}`;
        subEl.textContent = 'Đang tải chi tiết...';
        bodyEl.innerHTML = '<div class="space-y-3 py-4"><div class="h-32 rounded-xl skeleton"></div><div class="h-24 rounded-xl skeleton"></div></div>';
        window.openOverlay('qr-modal');

        try {
            const res = await fetch(inv.show_url, { headers: { 'Accept': 'application/json' } });
            const data = await res.json();
            subEl.textContent = `${data.property_name}${data.owner_name ? ' · ' + data.owner_name : ''} · Kỳ ${data.period_label} · Hạn ${data.due_date}`;

            const itemsHtml = data.items.map((item) => `
                <div class="py-2 first:pt-0 flex items-start justify-between gap-3">
                    <div class="min-w-0 flex-1">
                        <p class="text-sm font-medium text-slate-900 break-words">${esc(item.description)}</p>
                        <p class="text-xs text-slate-500 break-words">${item.quantity}${item.unit ? ' ' + esc(item.unit) : ''} × ${window.formatVnd(item.unit_price)}${item.detail ? ' · ' + esc(item.detail) : ''}</p>
                    </div>
                    <p class="text-sm font-semibold text-slate-900 tabular-nums whitespace-nowrap">${window.formatVnd(item.amount)}</p>
                </div>`).join('');

            const qrBlock = data.remaining > 0
                ? (data.qr
                    ? `<div class="rounded-xl border border-slate-200 p-4 space-y-3 text-center">
                            <img src="${data.qr.image}" alt="QR thanh toán" class="mx-auto w-48 h-48 rounded-lg border border-slate-100">
                            <dl class="divide-y divide-slate-100 text-xs text-left">
                                <div class="flex justify-between gap-2 py-1.5"><dt class="text-slate-500">${data.qr.account_type === 'wallet' ? 'Ví' : 'Ngân hàng'}</dt><dd class="font-semibold text-slate-900 text-right">${esc(data.qr.bank_name)}</dd></div>
                                <div class="flex items-center justify-between gap-2 py-1"><dt class="text-slate-500 shrink-0">Số TK</dt><dd class="flex items-center gap-1 min-w-0"><b class="text-slate-900 tabular-nums break-all">${esc(data.qr.account_number)}</b><button type="button" onclick="window.copyText(${JSON.stringify(data.qr.account_number)})" aria-label="Sao chép số tài khoản" class="btn-icon shrink-0 text-slate-400 hover:text-teal-700 hover:bg-teal-50"><i data-lucide="copy" class="w-3.5 h-3.5"></i></button></dd></div>
                                <div class="flex justify-between gap-2 py-2"><dt class="text-slate-500 shrink-0">Chủ TK</dt><dd class="font-semibold text-slate-900 text-right break-words min-w-0">${esc(data.qr.account_name)}</dd></div>
                                <div class="flex items-center justify-between gap-2 py-1"><dt class="text-slate-500 shrink-0">Nội dung</dt><dd class="flex items-center gap-1 min-w-0"><b class="text-slate-900 break-all">${esc(data.qr.content)}</b><button type="button" onclick="window.copyText(${JSON.stringify(data.qr.content)})" aria-label="Sao chép nội dung" class="btn-icon shrink-0 text-slate-400 hover:text-teal-700 hover:bg-teal-50"><i data-lucide="copy" class="w-3.5 h-3.5"></i></button></dd></div>
                            </dl>
                       </div>`
                    : `<a href="${data.payment_account_url}" class="block rounded-xl border border-amber-200 bg-amber-50 p-4 text-center text-sm font-medium text-amber-900 hover:bg-amber-100/70">Chưa cài tài khoản nhận tiền. Bấm để cài QR.</a>`)
                : `<div class="rounded-xl border border-emerald-200 bg-emerald-50 p-5 text-center space-y-1">
                        <i data-lucide="circle-check" class="w-8 h-8 text-emerald-600 mx-auto"></i>
                        <p class="text-sm font-bold text-emerald-900">Đã thu đủ ${window.formatVnd(data.total)}</p>
                   </div>`;

            const primaryAction = data.sepay_mode === 'webhook'
                ? '<p class="rounded-lg border border-teal-200/80 bg-teal-50/70 px-3 py-2 text-xs leading-relaxed text-teal-900 break-words">Khách chuyển khoản đúng nội dung thì phiếu thu tự cập nhật khi tiền về.</p>'
                : data.sepay_mode === 'api'
                ? `<button type="button" id="modal-verify-sepay" class="btn btn-primary w-full">
                        <i data-lucide="check-circle-2" class="w-4 h-4"></i>
                        <span id="modal-verify-text">Xác nhận đã chuyển khoản</span>
                   </button>
                   <div id="modal-verify-status" class="hidden rounded-lg border px-3 py-2 text-xs leading-relaxed break-words"></div>`
                : `<button type="button" id="modal-pay-full" class="btn btn-success w-full">
                        <i data-lucide="check" class="w-4 h-4"></i> Xác nhận đã thu đủ (${window.formatVnd(data.remaining)})
                   </button>`;

            const manualSummary = data.sepay_mode !== 'off' ? 'Ghi nhận tiền mặt hoặc thu thủ công' : 'Thu một phần / ghi chú';

            const payActionBlock = data.remaining > 0 ? `
                <div class="space-y-2.5 pt-3 border-t border-slate-100">
                    ${primaryAction}
                    <details class="rounded-lg border border-slate-200 px-3 py-1">
                        <summary class="min-h-[40px] flex items-center text-xs font-semibold text-slate-600 cursor-pointer">${manualSummary}</summary>
                        <div class="pb-2 space-y-2.5">
                            <input type="number" id="modal-partial-amount" min="1" max="${data.remaining}" value="${data.remaining}" class="form-input tabular-nums" placeholder="Số tiền thu">
                            <input type="text" id="modal-partial-note" maxlength="500" class="form-input" placeholder="Ghi chú (không bắt buộc)">
                            <button type="button" id="modal-pay-partial" class="btn btn-outline btn-sm w-full">Lưu khoản thu thủ công</button>
                        </div>
                    </details>
                </div>` : '';

            bodyEl.innerHTML = `
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 items-start">
                    <div class="space-y-3">
                        ${qrBlock}
                        <div class="grid grid-cols-2 gap-2">
                            <a href="${data.pdf_url}" class="btn btn-outline btn-sm"><i data-lucide="file-down" class="w-3.5 h-3.5"></i> Tải PDF</a>
                            <a href="${data.show_url}" class="btn btn-outline btn-sm"><i data-lucide="pencil" class="w-3.5 h-3.5"></i> ${data.paid_amount === 0 ? 'Sửa / Phát sinh' : 'Xem chi tiết'}</a>
                        </div>
                    </div>
                    <div class="space-y-3">
                        <div class="divide-y divide-slate-100">${itemsHtml}</div>
                        <div class="pt-2.5 border-t border-slate-200 space-y-1 text-sm">
                            <div class="flex justify-between"><span class="text-slate-500">Tổng cộng</span><b class="text-slate-900 tabular-nums">${window.formatVnd(data.total)}</b></div>
                            ${data.paid_amount > 0 ? `<div class="flex justify-between"><span class="text-slate-500">Đã thu</span><b class="text-emerald-700 tabular-nums">${window.formatVnd(data.paid_amount)}</b></div>` : ''}
                            ${data.remaining > 0 ? `<div class="flex justify-between"><span class="text-slate-600 font-semibold">Còn phải thu</span><b class="text-rose-600 tabular-nums">${window.formatVnd(data.remaining)}</b></div>` : ''}
                        </div>
                        ${payActionBlock}
                    </div>
                </div>`;

            if (typeof lucide !== 'undefined') lucide.createIcons();

            const verifyBtn = document.getElementById('modal-verify-sepay');
            const verifyText = document.getElementById('modal-verify-text');
            const verifyStatus = document.getElementById('modal-verify-status');
            if (verifyBtn && verifyText && verifyStatus) {
                let checkedOnce = (data.verify_cooldown || 0) > 0;
                const setStatus = (tone, msg) => {
                    const styles = {
                        success: 'bg-emerald-50 border-emerald-200 text-emerald-800 font-medium',
                        warning: 'bg-amber-50 border-amber-200 text-amber-900',
                        error: 'bg-rose-50 border-rose-200 text-rose-700',
                        info: 'bg-slate-50 border-slate-200 text-slate-600'
                    };
                    verifyStatus.className = 'rounded-lg border px-3 py-2 text-xs leading-relaxed break-words ' + (styles[tone] || styles.info);
                    verifyStatus.textContent = msg;
                    verifyStatus.classList.remove('hidden');
                };
                const runCooldown = (seconds) => {
                    if (modalVerifyTimer) { clearInterval(modalVerifyTimer); modalVerifyTimer = null; }
                    let left = Math.max(0, parseInt(seconds, 10) || 0);
                    const label = checkedOnce ? 'Xác nhận lại' : 'Xác nhận đã chuyển khoản';
                    if (left <= 0) { verifyBtn.disabled = false; verifyText.textContent = label; return; }
                    verifyBtn.disabled = true;
                    verifyText.textContent = `${label} (${left}s)`;
                    modalVerifyTimer = setInterval(() => {
                        left--;
                        if (left <= 0) {
                            clearInterval(modalVerifyTimer);
                            modalVerifyTimer = null;
                            verifyBtn.disabled = false;
                            verifyText.textContent = label;
                        } else {
                            verifyText.textContent = `${label} (${left}s)`;
                        }
                    }, 1000);
                };

                if ((data.verify_cooldown || 0) > 0) runCooldown(data.verify_cooldown);

                verifyBtn.addEventListener('click', async () => {
                    if (verifyBtn.disabled) return;
                    verifyBtn.disabled = true;
                    verifyText.textContent = 'Đang kiểm tra giao dịch...';
                    setStatus('info', 'Đang đối chiếu giao dịch chuyển khoản từ SePay...');

                    try {
                        const vRes = await fetch(data.verify_url, {
                            method: 'POST',
                            headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': csrfToken }
                        });
                        const vData = await vRes.json();
                        checkedOnce = true;

                        if (vData.invoice) {
                            const updated = { ...getInvoice(roomEl), ...vData.invoice };
                            setInvoice(roomEl, updated);
                            if (updated.paid_amount > 0) {
                                roomEl.querySelectorAll('[data-meter]').forEach((box) => {
                                    const inp = box.querySelector('[data-reading-input]');
                                    if (inp) inp.disabled = true;
                                });
                            }
                            renderRoomBilling(roomEl);
                            updateSummary();
                            applyFilter();
                            if (typeof lucide !== 'undefined') lucide.createIcons();
                        }

                        if (vData.paid) {
                            setStatus('success', vData.message || 'Đã nhận đủ tiền chuyển khoản.');
                            verifyText.textContent = 'Đã thanh toán đủ';
                            toast('success', 'Đã nhận đủ tiền, phiếu thu cập nhật sang Đã thu đủ.');
                            setTimeout(() => window.closeOverlay('qr-modal'), 900);
                            return;
                        }

                        if (vData.matched > 0) {
                            setStatus('success', vData.message);
                            toast('success', vData.message);
                            runCooldown(vData.cooldown || 5);
                            setTimeout(() => window.openInvoiceModal(roomId), 1200);
                            return;
                        }

                        setStatus(vRes.status >= 500 ? 'error' : 'warning', vData.message || 'Chưa tìm thấy giao dịch, vui lòng thử lại sau vài giây.');
                        runCooldown(vData.cooldown || 5);
                    } catch (e) {
                        checkedOnce = true;
                        setStatus('error', 'Lỗi kết nối, vui lòng bấm xác nhận lại.');
                        runCooldown(5);
                    }
                });
            }

            document.getElementById('modal-pay-full')?.addEventListener('click', async (e) => {
                e.currentTarget.disabled = true;
                if (await submitPayment(roomId)) window.closeOverlay('qr-modal');
                else e.currentTarget.disabled = false;
            });

            document.getElementById('modal-pay-partial')?.addEventListener('click', async (e) => {
                const amt = parseInt(document.getElementById('modal-partial-amount').value, 10);
                const note = document.getElementById('modal-partial-note').value.trim();
                if (!amt || amt < 1) { toast('error', 'Nhập số tiền hợp lệ.'); return; }
                e.currentTarget.disabled = true;
                if (await submitPayment(roomId, amt, note)) window.closeOverlay('qr-modal');
                else e.currentTarget.disabled = false;
            });
        } catch (e) {
            bodyEl.innerHTML = '<p class="text-sm text-rose-600 text-center py-6">Không tải được thông tin phiếu thu.</p>';
        }
    };

    window.saveRoom = function (btn) {
        const roomEl = btn.closest('[data-room]');
        saveBoxes(Array.from(roomEl.querySelectorAll('[data-meter]')), btn);
    };

    window.resetRoom = function (btn) {
        const roomEl = btn.closest('[data-room]');
        roomEl.querySelectorAll('[data-meter]').forEach(resetBox);
    };

    window.resetAllDirty = function () {
        meters.filter(isDirty).forEach(resetBox);
    };

    window.openPhotoLightbox = function (url, caption) {
        if (!url) return;
        if (typeof window.openImageViewer === 'function') {
            window.openImageViewer(url, caption || 'Ảnh đồng hồ');
        }
    };

    window.openMeterPhoto = function (btn) {
        const box = btn.closest('[data-meter]');
        const img = btn.querySelector('[data-thumb-img]');
        if (img && img.src) window.openPhotoLightbox(img.src, box.dataset.caption);
    };

    // Chế độ đi ghi số từng phòng (Field-Walk Mode)
    function getFilteredRooms() {
        const keyword = searchInput.value.trim().toLowerCase();
        const property = propertySelect ? propertySelect.value : '';
        return rooms.filter((roomEl) => (currentFilter === 'all' || roomEl.dataset.stage === currentFilter)
            && (keyword === '' || roomEl.dataset.search.includes(keyword))
            && (property === '' || roomEl.closest('[data-property]').dataset.property === property));
    }

    window.toggleFieldWalkMode = function () {
        fieldWalkMode = !fieldWalkMode;
        walkIndex = 0;
        if (walkToggleBtn) {
            walkToggleBtn.classList.toggle('btn-primary', fieldWalkMode);
            walkToggleBtn.classList.toggle('btn-outline', !fieldWalkMode);
        }
        walkBar?.classList.toggle('hidden', !fieldWalkMode);
        applyFilter();
        updateSummary();
    };

    window.stepFieldWalk = function (delta) {
        const list = getFilteredRooms();
        if (!list.length) return;
        walkIndex = Math.max(0, Math.min(list.length - 1, walkIndex + delta));
        applyFilter();
        list[walkIndex]?.scrollIntoView({ behavior: 'smooth', block: 'start' });
    };

    window.saveAndNextFieldWalk = async function () {
        const list = getFilteredRooms();
        const currentRoom = list[walkIndex];
        if (!currentRoom) return;
        const roomMeters = Array.from(currentRoom.querySelectorAll('[data-meter]'));
        const ok = await saveBoxes(roomMeters, walkSaveNextBtn);
        if (ok && walkIndex < list.length - 1) {
            walkIndex++;
            applyFilter();
        }
    };

    meters.forEach((box) => {
        const input = box.querySelector('[data-reading-input]');
        const fileInput = box.querySelector('[data-image-input]');

        input.addEventListener('input', () => {
            showMeterError(box, '');
            refreshMeter(box);
        });

        input.addEventListener('keydown', (event) => {
            if (event.key !== 'Enter') return;
            event.preventDefault();
            const visible = Array.from(form.querySelectorAll('[data-reading-input]')).filter((el) => el.offsetParent !== null && !el.disabled);
            const next = visible[visible.indexOf(input) + 1];
            if (next) { next.focus(); next.select(); } else { input.blur(); }
        });

        fileInput.addEventListener('change', () => {
            const picked = fileInput.files.length > 0;
            const photoBtn = box.querySelector('[data-photo-button]');
            photoBtn.classList.toggle('bg-emerald-50', picked);
            photoBtn.classList.toggle('text-emerald-700', picked);
            setThumb(box, picked ? URL.createObjectURL(fileInput.files[0]) : (box.dataset.savedImage || ''));
            refreshMeter(box);
        });

        refreshMeter(box);
    });

    rooms.forEach(renderRoomBilling);
    updateSummary();
    if (typeof lucide !== 'undefined') lucide.createIcons();

    form.addEventListener('submit', (event) => {
        event.preventDefault();
        saveBoxes(meters, document.getElementById('save-all-btn'));
    });

    document.addEventListener('keydown', (event) => {
        if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 's') {
            if (meters.some(isDirty)) {
                event.preventDefault();
                saveBoxes(meters, document.getElementById('save-all-btn'));
            }
        }
    });

    window.addEventListener('beforeunload', (event) => {
        if (saving || !meters.some(isDirty)) return;
        event.preventDefault();
        event.returnValue = '';
    });

    const applyFilter = () => {
        const matched = getFilteredRooms();
        if (walkIndex >= matched.length) walkIndex = Math.max(0, matched.length - 1);

        const activeRoom = fieldWalkMode ? matched[walkIndex] : null;
        rooms.forEach((roomEl) => {
            const visible = fieldWalkMode ? roomEl === activeRoom : matched.includes(roomEl);
            roomEl.classList.toggle('hidden', !visible);
        });

        form.querySelectorAll('[data-property]').forEach((section) => {
            section.classList.toggle('hidden', !section.querySelector('[data-room]:not(.hidden)'));
        });

        sheetCard?.classList.toggle('hidden', matched.length === 0);
        noMatch.classList.toggle('hidden', matched.length > 0);

        if (fieldWalkMode && walkBar) {
            walkBar.classList.toggle('hidden', matched.length === 0);
            if (walkPositionEl && matched.length > 0) {
                walkPositionEl.textContent = `Phòng ${matched[walkIndex].dataset.roomName} (${walkIndex + 1}/${matched.length})`;
            }
            if (walkPrevBtn) walkPrevBtn.disabled = walkIndex <= 0;
            if (walkNextBtn) walkNextBtn.disabled = walkIndex >= matched.length - 1;
        }

        chips.forEach((chip) => {
            const active = chip.dataset.filter === currentFilter;
            chip.setAttribute('aria-pressed', active);
            chip.classList.toggle('chip-active', active);
            chip.classList.toggle('chip-idle', !active);
        });
    };

    chips.forEach((chip) => chip.addEventListener('click', () => { currentFilter = chip.dataset.filter; walkIndex = 0; applyFilter(); }));
    searchInput.addEventListener('input', () => { walkIndex = 0; applyFilter(); });
    if (propertySelect) propertySelect.addEventListener('change', () => { walkIndex = 0; applyFilter(); });
    applyFilter();

    const firstError = form.querySelector('[data-error]:not(.hidden)');
    if (firstError) firstError.closest('[data-room]')?.scrollIntoView({ block: 'center' });

    meters.filter((box) => box.dataset.recognizeUrl).forEach((box) => {
        const fileInput = box.querySelector('[data-image-input]');
        const input = box.querySelector('[data-reading-input]');
        const suggested = box.querySelector('[data-suggested-input]');
        const status = box.querySelector('[data-recognize-status]');

        const showStatus = (tone, lines) => {
            status.className = 'text-xs rounded-lg px-2.5 py-1.5 break-words space-y-0.5 ' + tone;
            status.replaceChildren(...lines.map((text) => {
                const p = document.createElement('p');
                p.textContent = text;
                return p;
            }));
        };

        fileInput.addEventListener('change', async () => {
            if (!fileInput.files.length) return;
            suggested.value = '';
            showStatus('bg-slate-100 text-slate-600', ['AI đang đọc chỉ số từ ảnh...']);

            const body = new FormData();
            body.append('image', fileInput.files[0]);
            body.append('period', box.dataset.period);

            try {
                const response = await fetch(box.dataset.recognizeUrl, {
                    method: 'POST',
                    body,
                    headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': csrfToken }
                });
                const result = await response.json();
                if (!result.status) {
                    showStatus('bg-rose-50 border border-rose-200 text-rose-700', [result.message]);
                    return;
                }
                input.value = result.reading;
                suggested.value = result.reading;
                refreshMeter(box);
                const warned = (result.warnings || []).length > 0;
                showStatus(
                    warned ? 'bg-amber-50 border border-amber-200 text-amber-800' : 'bg-emerald-50 border border-emerald-200 text-emerald-800',
                    [result.message].concat(result.warnings || [])
                );
            } catch (e) {
                showStatus('bg-rose-50 border border-rose-200 text-rose-700', ['Không đọc được ảnh, hãy nhập tay.']);
            }
        });
    });
})();
