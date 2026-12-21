/**
 * Pipeline nhận diện chỉ số chạy ngay trên trình duyệt (onnxruntime-web), bản port 1-1 của
 * meter-reader/app/yolo.py + pipeline.py. Trả JSON đúng định dạng `/read-meter` của service Python
 * để giao diện camera và luật từ chối bên Laravel dùng chung cho cả hai chế độ.
 * Đổi hằng số hoặc logic ở một bên thì sửa cả bên kia.
 *
 * Phần hàm thuần (decode, nms, cropRect, buildResult...) không đụng DOM để chạy được trong Node khi so khớp với Python.
 */
(function () {
    const PAD_COLOR = 114;
    const COUNTER_MIN_CONFIDENCE = 0.5;
    const COUNTER_NMS_IOU = 0.5;
    const COUNTER_CROP_PADDING = 0.05;
    const DIGIT_MIN_CONFIDENCE = 0.25;
    const DIGIT_NMS_IOU = 0.45;
    const MAX_ROW_DEVIATION = 0.25;
    const MAX_NEIGHBOUR_IOU = 0.3;
    const DEFAULT_SIZES = { counter: 640, digits: 320 };

    /** Tỉ lệ co và phần đệm khi đặt ảnh w x h vào khung vuông size (giống letterbox của ultralytics). */
    function letterboxInfo(width, height, size) {
        const scale = Math.min(size / width, size / height);
        const newW = Math.max(1, Math.round(width * scale));
        const newH = Math.max(1, Math.round(height * scale));
        return { scale, padX: Math.trunc((size - newW) / 2), padY: Math.trunc((size - newH) / 2), newW, newH };
    }

    function iou(a, b) {
        const ix = Math.max(0, Math.min(a[2], b[2]) - Math.max(a[0], b[0]));
        const iy = Math.max(0, Math.min(a[3], b[3]) - Math.max(a[1], b[1]));
        const inter = ix * iy;
        const union = (a[2] - a[0]) * (a[3] - a[1]) + (b[2] - b[0]) * (b[3] - b[1]) - inter;
        return union > 0 ? inter / union : 0;
    }

    /** Giữ box điểm cao nhất, loại box trùng. Chữ số dùng classAgnostic để một vị trí chỉ ra một số. */
    function nms(detections, iouThreshold, classAgnostic) {
        const kept = [];
        detections.slice().sort((a, b) => b.confidence - a.confidence).forEach((det) => {
            const clash = kept.some((k) => (classAgnostic || k.classId === det.classId) && iou(k.box, det.box) > iouThreshold);
            if (!clash) kept.push(det);
        });
        return kept;
    }

    /** Đầu ra detect YOLOv8 ONNX (1, 4+nc, N), box xywh theo ảnh đã letterbox. Trả box theo toạ độ ảnh gốc, chưa NMS. */
    function decode(data, dims, lb, width, height, confThreshold) {
        const channels = dims[1];
        const count = dims[2];
        const result = [];
        for (let i = 0; i < count; i++) {
            let classId = 0;
            let confidence = data[4 * count + i];
            for (let c = 1; c < channels - 4; c++) {
                const score = data[(4 + c) * count + i];
                if (score > confidence) { confidence = score; classId = c; }
            }
            if (confidence < confThreshold) continue;

            const cx = data[i], cy = data[count + i], w = data[2 * count + i], h = data[3 * count + i];
            const box = [
                Math.max(0, (cx - w / 2 - lb.padX) / lb.scale),
                Math.max(0, (cy - h / 2 - lb.padY) / lb.scale),
                Math.min(width, (cx + w / 2 - lb.padX) / lb.scale),
                Math.min(height, (cy + h / 2 - lb.padY) / lb.scale)
            ];
            if (box[2] > box[0] && box[3] > box[1]) result.push({ box, confidence, classId });
        }
        return result;
    }

    /** Vùng cắt quanh ô số, nới 5% mỗi phía để không mất chữ số sát mép. */
    function cropRect(counter, width, height) {
        const [x1, y1, x2, y2] = counter.box;
        const padX = (x2 - x1) * COUNTER_CROP_PADDING;
        const padY = (y2 - y1) * COUNTER_CROP_PADDING;
        return {
            left: Math.max(0, Math.trunc(x1 - padX)),
            top: Math.max(0, Math.trunc(y1 - padY)),
            right: Math.min(width, Math.trunc(x2 + padX) + 1),
            bottom: Math.min(height, Math.trunc(y2 + padY) + 1)
        };
    }

    function median(values) {
        const sorted = values.slice().sort((a, b) => a - b);
        const mid = Math.floor(sorted.length / 2);
        return sorted.length % 2 ? sorted[mid] : (sorted[mid - 1] + sorted[mid]) / 2;
    }

    function std(values) {
        const mean = values.reduce((s, v) => s + v, 0) / values.length;
        return Math.sqrt(values.reduce((s, v) => s + (v - mean) ** 2, 0) / values.length);
    }

    function geometryReject(digits) {
        if (!digits.length) return 'no_digits';
        const heights = digits.map((d) => d.box[3] - d.box[1]);
        const centersY = digits.map((d) => (d.box[1] + d.box[3]) / 2);
        if (digits.length > 1 && std(centersY) > MAX_ROW_DEVIATION * median(heights)) return 'misaligned_digits';
        for (let i = 0; i + 1 < digits.length; i++) {
            if (iou(digits[i].box, digits[i + 1].box) > MAX_NEIGHBOUR_IOU) return 'overlapping_digits';
        }
        return null;
    }

    const round = (value, places) => Math.round(value * 10 ** places) / 10 ** places;
    const roundedBox = (box, offsetX = 0, offsetY = 0) => [
        round(box[0] + offsetX, 1), round(box[1] + offsetY, 1), round(box[2] + offsetX, 1), round(box[3] + offsetY, 1)
    ];
    const boxJson = (det) => ({ confidence: round(det.confidence, 4), box: roundedBox(det.box) });

    /** Từ danh sách ô số và chữ số (toạ độ trong vùng cắt) dựng JSON giống MeterReader.read của Python. */
    function buildResult(counters, digits, offset) {
        if (!counters.length) return { reading: null, reject_reason: 'no_counter', counter: null, digits: [] };
        if (counters.length > 1) return { reading: null, reject_reason: 'multiple_counters', counter: boxJson(counters[0]), digits: [] };

        const sorted = digits.slice().sort((a, b) => (a.box[0] + a.box[2]) / 2 - (b.box[0] + b.box[2]) / 2);
        const reason = geometryReject(sorted);
        return {
            reading: reason ? null : sorted.map((d) => String(d.classId)).join(''),
            reject_reason: reason,
            counter: boxJson(counters[0]),
            digits: sorted.map((d) => ({ digit: d.classId, confidence: round(d.confidence, 4), box: roundedBox(d.box, offset.left, offset.top) }))
        };
    }

    /* ---------- Phần chạy trong trình duyệt ---------- */

    let canvas = null;

    /** Vẽ vùng (sx, sy, sw, sh) của source vào khung vuông size nền xám, trả tensor NCHW float32 [0, 1]. */
    function letterboxTensor(source, sx, sy, sw, sh, size) {
        const lb = letterboxInfo(sw, sh, size);
        canvas = canvas || document.createElement('canvas');
        canvas.width = size;
        canvas.height = size;
        const ctx = canvas.getContext('2d', { willReadFrequently: true });
        ctx.fillStyle = `rgb(${PAD_COLOR}, ${PAD_COLOR}, ${PAD_COLOR})`;
        ctx.fillRect(0, 0, size, size);
        ctx.imageSmoothingQuality = 'high'; // gần với BILINEAR của Pillow bên service hơn mức mặc định
        ctx.drawImage(source, sx, sy, sw, sh, lb.padX, lb.padY, lb.newW, lb.newH);

        const pixels = ctx.getImageData(0, 0, size, size).data;
        const plane = size * size;
        const data = new Float32Array(3 * plane);
        for (let i = 0; i < plane; i++) {
            data[i] = pixels[i * 4] / 255;
            data[plane + i] = pixels[i * 4 + 1] / 255;
            data[2 * plane + i] = pixels[i * 4 + 2] / 255;
        }
        return { tensor: new window.ort.Tensor('float32', data, [1, 3, size, size]), lb };
    }

    async function detect(model, source, rect, conf, iouThreshold) {
        const { tensor, lb } = letterboxTensor(source, rect.left, rect.top, rect.right - rect.left, rect.bottom - rect.top, model.size);
        const outputs = await model.session.run({ [model.inputName]: tensor });
        const output = outputs[model.session.outputNames[0]];
        return nms(decode(output.data, output.dims, lb, rect.right - rect.left, rect.bottom - rect.top, conf), iouThreshold, true);
    }

    /** Tải một model ONNX (trình duyệt cache theo header của route), báo tiến độ theo byte. */
    async function loadModel(stage, url, onProgress) {
        const response = await fetch(url, { credentials: 'same-origin' });
        if (!response.ok) throw new Error(`model ${stage}: HTTP ${response.status}`);

        const total = Number(response.headers.get('Content-Length')) || 0;
        const reader = response.body.getReader();
        const chunks = [];
        let loaded = 0;
        for (;;) {
            const { done, value } = await reader.read();
            if (done) break;
            chunks.push(value);
            loaded += value.length;
            if (onProgress) onProgress(stage, loaded, total);
        }
        const bytes = new Uint8Array(loaded);
        let offset = 0;
        chunks.forEach((chunk) => { bytes.set(chunk, offset); offset += chunk.length; });

        const session = await window.ort.InferenceSession.create(bytes, { executionProviders: ['wasm'] });
        const shape = session.inputMetadata?.[0]?.shape;
        const size = Number.isInteger(shape?.[2]) ? shape[2] : DEFAULT_SIZES[stage];
        return { session, inputName: session.inputNames[0], size };
    }

    /**
     * @param {{counter: string, digits: string}} urls
     * @param {string} wasmPath thư mục chứa ort-wasm-simd-threaded.module.js và .wasm (có dấu / cuối)
     */
    async function loadModels(urls, wasmPath, onProgress) {
        // Bản đa luồng cần header COOP/COEP mà app không gửi, nên chạy 1 luồng
        window.ort.env.wasm.numThreads = 1;
        // Glue để đuôi .js chứ không .mjs: nhiều server (nginx cũ, Cloudflare) trả .mjs là octet-stream, Safari chặn import
        window.ort.env.wasm.wasmPaths = { mjs: wasmPath + 'ort-wasm-simd-threaded.module.js', wasm: wasmPath + 'ort-wasm-simd-threaded.wasm' };
        const counter = await loadModel('counter', urls.counter, onProgress);
        const digits = await loadModel('digits', urls.digits, onProgress);
        return { counter, digits };
    }

    /** Đọc một khung hình (canvas/video/ảnh có kích thước width x height). */
    async function read(source, width, height, models) {
        const counters = await detect(models.counter, source, { left: 0, top: 0, right: width, bottom: height }, COUNTER_MIN_CONFIDENCE, COUNTER_NMS_IOU);
        if (counters.length !== 1) return buildResult(counters, [], { left: 0, top: 0 });

        const crop = cropRect(counters[0], width, height);
        const digits = await detect(models.digits, source, crop, DIGIT_MIN_CONFIDENCE, DIGIT_NMS_IOU);
        return buildResult(counters, digits, crop);
    }

    const MeterVision = {
        COUNTER_MIN_CONFIDENCE, COUNTER_NMS_IOU, DIGIT_MIN_CONFIDENCE, DIGIT_NMS_IOU,
        letterboxInfo, iou, nms, decode, cropRect, geometryReject, buildResult, loadModels, read
    };

    if (typeof module === 'object' && module.exports) {
        module.exports = MeterVision;
    } else {
        window.MeterVision = MeterVision;
    }
})();
