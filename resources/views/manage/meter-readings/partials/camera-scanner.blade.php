{{--
    Màn hình quét chỉ số bằng camera: chọn phòng + Điện/Nước, khung hình trực tiếp có box vẽ đè,
    tự dừng khi hai khung liên tiếp ra cùng một số hợp lệ, người dùng xác nhận/sửa rồi lưu ngay tại đây.
    Hai cách nhận diện: gửi khung lên máy chủ (service Python) hoặc chạy model ngay trên trình duyệt.

    @param bool $recognitionEnabled có service nhận dạng (chế độ Máy chủ)
    @param bool $onDeviceEnabled có đủ file model (chế độ Trên máy)
    @param int $modelVersion thời điểm sửa model, gắn vào URL để bỏ cache cũ khi train lại
    @param string $period
--}}
<div id="meter-scanner" role="dialog" aria-modal="true" aria-labelledby="meter-scanner-title"
     data-close-fn="closeMeterScanner"
     data-server="{{ $recognitionEnabled ? '1' : '0' }}"
     data-on-device="{{ $onDeviceEnabled ? '1' : '0' }}"
     data-period="{{ $period }}"
     data-model-counter="{{ route('manage.meter-readings.model', ['stage' => 'counter', 'v' => $modelVersion]) }}"
     data-model-digits="{{ route('manage.meter-readings.model', ['stage' => 'digits', 'v' => $modelVersion]) }}"
     data-wasm-path="{{ asset('vendor/onnxruntime-web') }}/"
     class="hidden fixed inset-0 z-50 bg-slate-950 flex flex-col text-white">

    {{-- Thanh trên: đóng, phòng, loại đồng hồ, chế độ nhận diện --}}
    <div class="shrink-0 px-3 pt-[max(0.5rem,env(safe-area-inset-top))] pb-2 space-y-2 bg-slate-950/90">
        <div class="flex items-center gap-2">
            <button type="button" onclick="window.closeMeterScanner()" aria-label="Đóng máy quét"
                    class="inline-flex items-center justify-center w-11 h-11 rounded-xl bg-white/10 hover:bg-white/20 shrink-0">
                <i data-lucide="x" class="w-5 h-5"></i>
            </button>
            <h2 id="meter-scanner-title" class="sr-only">Quét chỉ số bằng camera</h2>
            <label for="scanner-room" class="sr-only">Phòng</label>
            <select id="scanner-room" data-native class="flex-1 min-w-0 h-11 rounded-xl bg-white/10 border border-white/15 px-3 text-base font-semibold text-white outline-none focus:border-teal-400 [&>option]:text-slate-900"></select>
        </div>
        <div class="flex items-center gap-2">
            <div class="grid grid-cols-2 gap-1 p-1 rounded-xl bg-white/10 flex-1" role="group" aria-label="Loại đồng hồ">
                <button type="button" data-scanner-type="electric" aria-pressed="false"
                        class="inline-flex items-center justify-center gap-1.5 h-11 rounded-lg text-sm font-semibold text-white/70 aria-pressed:bg-white aria-pressed:text-slate-900 disabled:opacity-30 disabled:cursor-not-allowed">
                    <i data-lucide="zap" class="w-4 h-4"></i> Điện
                </button>
                <button type="button" data-scanner-type="water" aria-pressed="false"
                        class="inline-flex items-center justify-center gap-1.5 h-11 rounded-lg text-sm font-semibold text-white/70 aria-pressed:bg-white aria-pressed:text-slate-900 disabled:opacity-30 disabled:cursor-not-allowed">
                    <i data-lucide="droplet" class="w-4 h-4"></i> Nước
                </button>
            </div>
            <div class="grid grid-cols-2 gap-1 p-1 rounded-xl bg-white/10 shrink-0" role="group" aria-label="Nơi chạy nhận diện">
                <button type="button" data-scanner-mode="server" aria-pressed="false" title="Gửi khung hình lên máy chủ để đọc"
                        class="inline-flex items-center justify-center gap-1 h-11 px-2.5 rounded-lg text-xs font-semibold text-white/70 aria-pressed:bg-teal-600 aria-pressed:text-white disabled:opacity-30 disabled:cursor-not-allowed">
                    <i data-lucide="server" class="w-3.5 h-3.5"></i> Máy chủ
                </button>
                <button type="button" data-scanner-mode="device" aria-pressed="false" title="Tải model về và đọc ngay trên máy này"
                        class="inline-flex items-center justify-center gap-1 h-11 px-2.5 rounded-lg text-xs font-semibold text-white/70 aria-pressed:bg-teal-600 aria-pressed:text-white disabled:opacity-30 disabled:cursor-not-allowed">
                    <i data-lucide="cpu" class="w-3.5 h-3.5"></i> Trên máy
                </button>
            </div>
        </div>
    </div>

    {{-- Khung hình trực tiếp + box nhận diện vẽ đè --}}
    <div id="scanner-stage" class="relative flex-1 min-h-0 overflow-hidden bg-black">
        <video id="scanner-video" playsinline muted autoplay class="absolute inset-0 w-full h-full object-cover"></video>
        <img id="scanner-frozen" alt="Khung hình đã chụp" class="hidden absolute inset-0 w-full h-full object-cover">
        <canvas id="scanner-overlay" class="absolute inset-0 w-full h-full pointer-events-none"></canvas>
        <div aria-hidden="true" class="absolute left-1/2 top-1/2 -translate-x-1/2 -translate-y-1/2 w-[60%] max-w-md h-20 sm:h-24 rounded-xl border-2 border-dashed border-white/50 pointer-events-none"></div>
        <p id="scanner-status" role="status" aria-live="polite"
           class="absolute left-3 right-3 top-3 mx-auto max-w-md text-center text-sm rounded-xl px-3 py-2 bg-black/60 backdrop-blur break-words">
            Đưa ô số của đồng hồ vào khung
        </p>
    </div>

    {{-- Bảng xác nhận: số đọc được, kỳ trước, tiêu thụ, lưu --}}
    <div class="shrink-0 bg-white text-slate-900 rounded-t-2xl -mt-3 relative px-4 pt-3 pb-[max(0.75rem,env(safe-area-inset-bottom))] space-y-2.5">
        <div class="flex items-baseline justify-between gap-3 min-w-0">
            <p id="scanner-target" class="text-sm font-semibold text-slate-700 break-words min-w-0">-</p>
            <p class="text-xs text-slate-500 tabular-nums whitespace-nowrap">Kỳ trước <b id="scanner-previous" class="text-slate-700">-</b></p>
        </div>

        <div class="flex items-center gap-2">
            <label for="scanner-reading" class="sr-only">Chỉ số mới</label>
            <input id="scanner-reading" type="number" inputmode="decimal" step="any" min="0" placeholder="Đang đọc..."
                   class="flex-1 min-w-0 h-14 rounded-xl border border-slate-200 px-3 text-3xl font-bold tabular-nums text-slate-900 placeholder:text-slate-300 placeholder:text-xl placeholder:font-normal outline-none focus:border-teal-600 focus:ring-2 focus:ring-teal-500/15">
            <span id="scanner-unit" class="text-sm text-slate-500 shrink-0">kWh</span>
        </div>
        <p id="scanner-consumption" class="text-xs text-slate-500 tabular-nums min-h-[1rem]"></p>
        <div id="scanner-warnings" class="hidden text-xs rounded-lg px-2.5 py-1.5 bg-amber-50 border border-amber-200 text-amber-800 break-words space-y-0.5"></div>

        <div data-scanner-live class="grid grid-cols-[1fr_auto] gap-2">
            <button type="button" onclick="window.freezeMeterScanner()" class="btn btn-dark min-h-[48px] min-w-0">
                <i data-lucide="aperture" class="w-4 h-4 shrink-0"></i> Chụp để nhập tay
            </button>
            {{-- Đọc từ ảnh có sẵn: máy không có camera, bị từ chối quyền camera, hoặc demo bằng ảnh mẫu --}}
            <label class="btn btn-outline min-h-[48px] cursor-pointer has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-teal-400">
                <i data-lucide="image-up" class="w-4 h-4 shrink-0"></i> Chọn ảnh
                <input type="file" id="scanner-file" accept="image/jpeg,image/png,image/webp" class="sr-only">
            </label>
        </div>
        <div data-scanner-frozen class="hidden grid grid-cols-2 gap-2">
            <button type="button" onclick="window.resumeMeterScanner()" class="btn btn-outline min-h-[48px]">
                <i data-lucide="rotate-ccw" class="w-4 h-4"></i> Quét lại
            </button>
            <button type="button" id="scanner-save" onclick="window.saveMeterScanner(this)" class="btn btn-primary min-h-[48px]">
                <i data-lucide="check" class="w-4 h-4"></i> Đúng, lưu &amp; tiếp
            </button>
        </div>
    </div>
</div>
