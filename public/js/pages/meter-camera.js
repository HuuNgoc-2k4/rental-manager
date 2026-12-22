/**
 * Quét chỉ số bằng camera (partials/camera-scanner). Lấy khung hình liên tục, nhận diện ở máy chủ hoặc ngay
 * trên trình duyệt (MeterVision), Laravel áp luật từ chối cho cả hai. Hai khung liên tiếp cùng một số hợp lệ
 * thì tự dừng chờ xác nhận. Lưu bằng hàm lưu của bảng chốt số (meter-sheet.js) để giữ ảnh bằng chứng,
 * số gợi ý và cập nhật phiếu thu như khi nhập tay.
 */
(function () {
    const root = document.getElementById('meter-scanner');
    const form = document.getElementById('sheet-form');
    if (!root || !form) return;

    const MAX_FRAME_SIDE = 1280; // khớp MAX_SIDE lúc train, tầng chữ số cắt từ khung này nên không hạ thấp hơn
    const JPEG_QUALITY = 0.85;
    const STABLE_FRAMES = 2;
    const SCAN_GAP_MS = 150;
    const MODE_KEY = 'meterScannerMode';
    const UNITS = { electric: 'kWh', water: 'm³' };
    const LABELS = { electric: 'Điện', water: 'Nước' };

    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
    const video = document.getElementById('scanner-video');
    const frozenImg = document.getElementById('scanner-frozen');
    const overlay = document.getElementById('scanner-overlay');
    const statusEl = document.getElementById('scanner-status');
    const roomSelect = document.getElementById('scanner-room');
    const readingInput = document.getElementById('scanner-reading');
    const targetEl = document.getElementById('scanner-target');
    const previousEl = document.getElementById('scanner-previous');
    const unitEl = document.getElementById('scanner-unit');
    const consumptionEl = document.getElementById('scanner-consumption');
    const warningsEl = document.getElementById('scanner-warnings');
    const liveBar = root.querySelector('[data-scanner-live]');
    const frozenBar = root.querySelector('[data-scanner-frozen]');
    const typeButtons = Array.from(root.querySelectorAll('[data-scanner-type]'));
    const modeButtons = Array.from(root.querySelectorAll('[data-scanner-mode]'));
    const frame = document.createElement('canvas');

    const canServer = root.dataset.server === '1';
    const canDevice = root.dataset.onDevice === '1' && typeof window.MeterVision !== 'undefined' && typeof window.ort !== 'undefined';

    let mode = localStorage.getItem(MODE_KEY) === 'device' && canDevice ? 'device' : (canServer ? 'server' : 'device');
    let models = null;
    let modelsLoading = null;
    let stream = null;
    let isOpen = false;
    let frozen = false;
    let busy = false;
    let timer = null;
    let current = null;
    let streak = { reading: null, count: 0 };
    let lastResult = null;
    let frozenBlob = null;
    let frozenUrl = null;
    let cameraBroken = false;

    /** Mọi đồng hồ còn sửa được (khoá rồi thì không có [data-meter]), đồng hồ cũ đã thay đứng sau đồng hồ mới. */
    const roomsWithMeters = () => Array.from(form.querySelectorAll('[data-room]'))
        .map((roomEl) => ({ roomEl, meters: Array.from(roomEl.querySelectorAll('[data-meter]')) }))
        .filter((r) => r.meters.length > 0);

    const meterOf = (roomEl, type) => {
        const list = Array.from(roomEl.querySelectorAll(`[data-meter][data-meter-type="${type}"]`));
        return list.find((m) => !m.dataset.replaced) || list[0] || null;
    };

    const allMeters = () => roomsWithMeters().flatMap((r) => ['electric', 'water'].map((t) => meterOf(r.roomEl, t)).filter(Boolean));

    const num = (value) => (value === '' || value === null || value === undefined || isNaN(Number(value)) ? null : Number(value));

    const setStatus = (text, tone = 'bg-black/60') => {
        statusEl.className = `absolute left-3 right-3 top-3 mx-auto max-w-md text-center text-sm rounded-xl px-3 py-2 backdrop-blur break-words ${tone}`;
        statusEl.textContent = text;
    };

    const setWarnings = (lines) => {
        warningsEl.replaceChildren(...lines.map((text) => {
            const p = document.createElement('p');
            p.textContent = text;
            return p;
        }));
        warningsEl.classList.toggle('hidden', lines.length === 0);
    };

    const updateConsumption = () => {
        if (!current) return;
        const value = num(readingInput.value);
        const previous = num(current.dataset.previous);
        if (value === null || previous === null) {
            consumptionEl.textContent = '';
            return;
        }
        const used = Math.round((value - previous) * 1000) / 1000;
        consumptionEl.textContent = used < 0 ? `Nhỏ hơn kỳ trước ${Math.abs(used)} ${current.dataset.unit}` : `Tiêu thụ ${used} ${current.dataset.unit}`;
        consumptionEl.className = `text-xs tabular-nums min-h-[1rem] ${used < 0 ? 'text-rose-600 font-semibold' : 'text-slate-500'}`;
    };

    /* ---------- Chọn phòng / loại đồng hồ / chế độ ---------- */

    /** Mỗi phòng kèm tình trạng chốt số của loại đồng hồ đang quét; đồng hồ bị khoá thì chỉ hiện tên phòng. */
    const fillRooms = (type) => {
        roomSelect.replaceChildren(...roomsWithMeters().map(({ roomEl }) => {
            const option = document.createElement('option');
            option.value = roomEl.dataset.roomId;
            const box = meterOf(roomEl, type);
            const state = box ? ` · ${box.dataset.original ? '✓ Đã' : 'Chưa'} chốt ${LABELS[type].toLowerCase()}` : '';
            option.textContent = `Phòng ${roomEl.dataset.roomName}${state}`;
            return option;
        }));
    };

    const selectMeter = (box) => {
        current = box;
        const roomEl = box.closest('[data-room]');
        fillRooms(box.dataset.meterType); // dựng lại mỗi lần chọn để cập nhật ngay sau khi lưu
        roomSelect.value = roomEl.dataset.roomId;
        typeButtons.forEach((btn) => {
            btn.disabled = !meterOf(roomEl, btn.dataset.scannerType);
            btn.setAttribute('aria-pressed', btn.dataset.scannerType === box.dataset.meterType ? 'true' : 'false');
        });
        targetEl.textContent = `Phòng ${roomEl.dataset.roomName} · ${LABELS[box.dataset.meterType]}${box.dataset.replaced ? ' (đồng hồ cũ)' : ''}`;
        previousEl.textContent = box.dataset.previous || '-';
        unitEl.textContent = UNITS[box.dataset.meterType] || '';
        resume();
    };

    const setMode = async (next) => {
        mode = next;
        localStorage.setItem(MODE_KEY, next);
        modeButtons.forEach((btn) => btn.setAttribute('aria-pressed', btn.dataset.scannerMode === mode ? 'true' : 'false'));
        streak = { reading: null, count: 0 };
        if (mode === 'device') await ensureModels();
    };

    /** Tải 2 model một lần cho cả phiên (trình duyệt còn cache theo header của route). */
    const ensureModels = () => {
        if (models) return Promise.resolve(models);
        if (!modelsLoading) {
            const totals = {};
            modelsLoading = window.MeterVision.loadModels(
                { counter: root.dataset.modelCounter, digits: root.dataset.modelDigits },
                root.dataset.wasmPath,
                (stage, loaded, total) => {
                    totals[stage] = { loaded, total };
                    const sum = Object.values(totals).reduce((s, t) => s + t.loaded, 0);
                    setStatus(`Đang tải model về máy (${(sum / 1048576).toFixed(0)} MB)...`);
                }
            ).then((loaded) => {
                models = loaded;
                setStatus('Đưa ô số của đồng hồ vào khung');
                return models;
            }).catch((error) => {
                console.error('Meter scanner: không tải được model', error);
                modelsLoading = null;
                setStatus('Không tải được model, chuyển về nhận diện ở máy chủ.', 'bg-rose-600/90');
                if (canServer) setMode('server');
                return null;
            });
        }
        return modelsLoading;
    };

    /* ---------- Camera và vòng quét ---------- */

    const startCamera = async () => {
        if (!navigator.mediaDevices?.getUserMedia) {
            setStatus('Trình duyệt chỉ cho mở camera trên HTTPS hoặc localhost. Bấm Chọn ảnh để đọc từ ảnh có sẵn.', 'bg-rose-600/90');
            return false;
        }
        try {
            const opened = await navigator.mediaDevices.getUserMedia({
                video: { facingMode: { ideal: 'environment' }, width: { ideal: 1920 }, height: { ideal: 1080 } },
                audio: false
            });
            // Người dùng đóng máy quét khi trình duyệt còn đang hỏi quyền: tắt ngay để đèn camera không sáng mãi
            if (!isOpen) {
                opened.getTracks().forEach((track) => track.stop());
                return false;
            }
            stream = opened;
            video.srcObject = stream;
            await video.play();
            return isOpen;
        } catch (e) {
            cameraBroken = true;
            setStatus('Không mở được camera. Bấm Chọn ảnh để đọc từ ảnh có sẵn.', 'bg-rose-600/90');
            return false;
        }
    };

    const stopCamera = () => {
        if (stream) stream.getTracks().forEach((track) => track.stop());
        stream = null;
        video.srcObject = null;
    };

    /** Chép khung hình hiện tại vào canvas, cạnh dài tối đa MAX_FRAME_SIDE. */
    const grabFrame = () => {
        drawToFrame(video, video.videoWidth, video.videoHeight);
    };

    /** Vẽ nguồn (video hoặc ảnh) vào khung, cạnh dài tối đa MAX_FRAME_SIDE. */
    const drawToFrame = (source, width, height) => {
        const scale = Math.min(1, MAX_FRAME_SIDE / Math.max(width, height));
        frame.width = Math.round(width * scale);
        frame.height = Math.round(height * scale);
        const ctx = frame.getContext('2d');
        ctx.imageSmoothingQuality = 'high';
        ctx.drawImage(source, 0, 0, frame.width, frame.height);
    };

    const frameBlob = () => new Promise((resolve) => frame.toBlob(resolve, 'image/jpeg', JPEG_QUALITY));

    const postJson = async (url, body, isForm) => {
        const response = await fetch(url, {
            method: 'POST',
            body: isForm ? body : JSON.stringify(body),
            headers: Object.assign({ 'Accept': 'application/json', 'X-CSRF-TOKEN': csrfToken }, isForm ? {} : { 'Content-Type': 'application/json' })
        });
        return response.json();
    };

    /** Một lượt nhận diện, trả JSON chung {status, message, reading, warnings, detected, boxes}. */
    const recognizeFrame = async () => {
        const period = root.dataset.period;
        if (mode === 'device') {
            if (!models) return null;
            const raw = await window.MeterVision.read(frame, frame.width, frame.height, models);
            return postJson(current.dataset.interpretUrl, Object.assign({ period }, raw), false);
        }
        const body = new FormData();
        body.append('image', await frameBlob(), 'frame.jpg');
        body.append('period', period);
        return postJson(current.dataset.recognizeUrl, body, true);
    };

    const scanOnce = async () => {
        if (!video.videoWidth || !current) return;
        const target = current;
        grabFrame();
        const result = await recognizeFrame();
        if (!result || !isOpen || frozen || target !== current) return;

        lastResult = result;
        drawBoxes(result);
        if (!result.status) {
            streak = { reading: null, count: 0 };
            setStatus(result.detected ? `${result.message} (đang thấy ${result.detected})` : result.message);
            return;
        }

        streak = streak.reading === result.reading ? { reading: result.reading, count: streak.count + 1 } : { reading: result.reading, count: 1 };
        setStatus(`Đọc được ${result.reading}, giữ yên máy...`, 'bg-teal-700/90');
        if (streak.count >= STABLE_FRAMES) await freeze(result);
    };

    const loop = async () => {
        if (!isOpen) return;
        if (!frozen && !busy && (mode === 'server' || models)) {
            busy = true;
            try {
                await scanOnce();
            } catch (e) {
                setStatus('Lỗi kết nối khi nhận diện, đang thử lại...', 'bg-rose-600/90');
            } finally {
                busy = false;
            }
        }
        timer = setTimeout(loop, SCAN_GAP_MS);
    };

    /* ---------- Box vẽ đè ---------- */

    /** Ánh xạ toạ độ khung gửi đi sang toạ độ hiển thị (video/ảnh dùng object-cover). */
    const drawBoxes = (result) => {
        const rect = overlay.getBoundingClientRect();
        const ratio = window.devicePixelRatio || 1;
        overlay.width = Math.round(rect.width * ratio);
        overlay.height = Math.round(rect.height * ratio);
        const ctx = overlay.getContext('2d');
        ctx.setTransform(ratio, 0, 0, ratio, 0, 0);
        ctx.clearRect(0, 0, rect.width, rect.height);
        if (!result || !result.boxes || !frame.width) return;

        const scale = Math.max(rect.width / frame.width, rect.height / frame.height);
        const offsetX = (rect.width - frame.width * scale) / 2;
        const offsetY = (rect.height - frame.height * scale) / 2;
        const toScreen = (box) => [box[0] * scale + offsetX, box[1] * scale + offsetY, (box[2] - box[0]) * scale, (box[3] - box[1]) * scale];

        if (result.boxes.counter) {
            ctx.strokeStyle = result.status ? '#34d399' : '#fbbf24';
            ctx.lineWidth = 3;
            ctx.strokeRect(...toScreen(result.boxes.counter));
        }
        const digits = (result.detected || '').split('');
        ctx.font = 'bold 14px Inter, sans-serif';
        result.boxes.digits.forEach((box, i) => {
            const [x, y, w, h] = toScreen(box);
            ctx.strokeStyle = '#f43f5e';
            ctx.lineWidth = 2;
            ctx.strokeRect(x, y, w, h);
            if (digits[i] !== undefined) {
                ctx.fillStyle = '#f43f5e';
                ctx.fillRect(x, y - 18, 14, 18);
                ctx.fillStyle = '#fff';
                ctx.fillText(digits[i], x + 3, y - 4);
            }
        });
    };

    /* ---------- Dừng, xác nhận, lưu ---------- */

    const freeze = async (result) => {
        frozen = true;
        frozenBlob = await frameBlob();
        if (frozenUrl) URL.revokeObjectURL(frozenUrl);
        frozenUrl = URL.createObjectURL(frozenBlob);
        frozenImg.src = frozenUrl;
        frozenImg.classList.remove('hidden');
        liveBar.classList.add('hidden');
        frozenBar.classList.remove('hidden');

        const accepted = result && result.status ? result.reading : null;
        readingInput.dataset.suggested = accepted || '';
        readingInput.value = accepted || '';
        readingInput.placeholder = 'Nhập số trên đồng hồ';
        setWarnings(accepted ? (result.warnings || []) : []);
        updateConsumption();
        if (accepted) {
            setStatus(`Đọc được ${accepted}. Đối chiếu với đồng hồ rồi bấm Lưu.`, 'bg-teal-700/90');
        } else {
            setStatus(result && result.detected ? `Model thấy ${result.detected} nhưng chưa chắc chắn, hãy nhập tay.` : 'Hãy nhập số trên đồng hồ.');
            readingInput.focus();
        }
    };

    const resume = () => {
        frozen = false;
        frozenBlob = null;
        frozenImg.classList.add('hidden');
        liveBar.classList.remove('hidden');
        frozenBar.classList.add('hidden');
        readingInput.value = '';
        readingInput.dataset.suggested = '';
        readingInput.placeholder = 'Đang đọc...';
        streak = { reading: null, count: 0 };
        lastResult = null;
        setWarnings([]);
        updateConsumption();
        drawBoxes(null);
        setStatus(mode === 'device' && !models ? 'Đang chuẩn bị model...' : 'Đưa ô số của đồng hồ vào khung');
    };

    const nextMeter = () => {
        const list = allMeters();
        const index = list.indexOf(current);
        return list.slice(index + 1).find((box) => box.querySelector('[data-reading-input]').value === '') || list[index + 1] || null;
    };

    window.freezeMeterScanner = async function () {
        if (frozen || !video.videoWidth) return;
        grabFrame();
        await freeze(lastResult);
        drawBoxes(lastResult);
    };

    window.resumeMeterScanner = resume;

    window.saveMeterScanner = async function (btn) {
        const value = readingInput.value.trim();
        if (num(value) === null) {
            setStatus('Hãy nhập chỉ số trước khi lưu.', 'bg-rose-600/90');
            readingInput.focus();
            return;
        }

        const box = current;
        box.querySelector('[data-reading-input]').value = value;
        const suggested = box.querySelector('[data-suggested-input]');
        if (suggested) suggested.value = readingInput.dataset.suggested || '';
        if (frozenBlob) {
            // Gán thẳng file cho ô ảnh, không bắn sự kiện change để khỏi gọi nhận diện lần nữa
            const transfer = new DataTransfer();
            transfer.items.add(new File([frozenBlob], `meter-${box.dataset.meterId}.jpg`, { type: 'image/jpeg' }));
            box.querySelector('[data-image-input]').files = transfer.files;
        }

        const ok = await window.meterSheet.saveBoxes([box], btn);
        if (!ok) {
            const error = box.querySelector('[data-error]');
            setStatus(error && error.textContent ? error.textContent : 'Chưa lưu được, kiểm tra lại số.', 'bg-rose-600/90');
            return;
        }

        const next = nextMeter();
        if (next) {
            selectMeter(next);
        } else {
            window.closeMeterScanner();
            if (typeof Swal !== 'undefined') Swal.fire({ toast: true, position: 'top-end', icon: 'success', title: 'Đã quét hết đồng hồ của kỳ này.', showConfirmButton: false, timer: 2400 });
        }
    };

    window.openMeterScanner = async function (startBox) {
        const list = allMeters();
        if (!list.length) return;

        isOpen = true;
        root.classList.remove('hidden');
        document.body.classList.add('overflow-hidden');
        modeButtons.forEach((btn) => { btn.disabled = btn.dataset.scannerMode === 'device' ? !canDevice : !canServer; });
        selectMeter(startBox || list.find((box) => box.querySelector('[data-reading-input]').value === '') || list[0]);
        if (typeof lucide !== 'undefined') lucide.createIcons();

        setMode(mode); // không chờ tải model, vòng quét tự đợi đến khi có
        if (await startCamera()) loop();
    };

    window.closeMeterScanner = function () {
        isOpen = false;
        clearTimeout(timer);
        stopCamera();
        if (frozenUrl) URL.revokeObjectURL(frozenUrl);
        frozenUrl = null;
        root.classList.add('hidden');
        document.body.classList.remove('overflow-hidden');
    };

    roomSelect.addEventListener('change', () => {
        const roomEl = document.getElementById('room-' + roomSelect.value);
        const type = current ? current.dataset.meterType : 'electric';
        const box = meterOf(roomEl, type) || roomEl.querySelector('[data-meter]');
        if (box) selectMeter(box);
    });

    typeButtons.forEach((btn) => btn.addEventListener('click', () => {
        const box = meterOf(current.closest('[data-room]'), btn.dataset.scannerType);
        if (box) selectMeter(box);
    }));

    modeButtons.forEach((btn) => btn.addEventListener('click', () => { if (!btn.disabled) { setMode(btn.dataset.scannerMode); resume(); } }));
    // Chọn ảnh có sẵn: đọc một lần rồi dừng ở bước xác nhận như khi quét
    document.getElementById('scanner-file').addEventListener('change', async (event) => {
        const file = event.target.files[0];
        event.target.value = '';
        if (!file || !current) return;
        frozen = true; // chặn vòng quét camera ghi đè khung trong lúc đọc ảnh
        let bitmap;
        try {
            bitmap = await createImageBitmap(file, { imageOrientation: 'from-image' });
        } catch (e) {
            frozen = false;
            setStatus('Không mở được ảnh này, hãy chọn ảnh JPG hoặc PNG.', 'bg-rose-600/90');
            return;
        }
        drawToFrame(bitmap, bitmap.width, bitmap.height);
        bitmap.close();
        if (mode === 'device') await ensureModels();
        setStatus('AI đang đọc ảnh...');
        let result = null;
        try {
            result = await recognizeFrame();
        } catch (e) {
            setStatus('Lỗi kết nối khi nhận diện, hãy nhập tay.', 'bg-rose-600/90');
        }
        lastResult = result;
        await freeze(result);
        drawBoxes(result);
    });

    readingInput.addEventListener('input', updateConsumption);
    readingInput.addEventListener('keydown', (event) => {
        if (event.key === 'Enter' && frozen) {
            event.preventDefault();
            window.saveMeterScanner(document.getElementById('scanner-save'));
        }
    });
    window.addEventListener('resize', () => { if (isOpen) drawBoxes(lastResult); });

    // Nút máy ảnh ở từng ô mở máy quét trực tiếp khi trình duyệt cho dùng camera, không thì vẫn chụp ảnh như cũ
    if (window.isSecureContext && navigator.mediaDevices?.getUserMedia && (canServer || canDevice)) {
        form.querySelectorAll('[data-meter] [data-photo-button]').forEach((label) => label.addEventListener('click', (event) => {
            if (cameraBroken) return; // camera đã hỏng trong phiên này: để nút chụp ảnh như cũ
            event.preventDefault();
            window.openMeterScanner(label.closest('[data-meter]'));
        }));
    }
})();
