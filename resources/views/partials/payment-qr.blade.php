{{--
    Mã QR thanh toán của phiếu thu (dùng chung admin và cổng hộ thuê).
    Chưa có Webhook (MODE_API): hiện nút xác nhận chuyển khoản kéo API SePay (giới hạn 5 giây/lần).
    Đã có Webhook (MODE_WEBHOOK): không có nút, chỉ báo phiếu thu tự cập nhật khi tiền về.

    @param array{image: string, bank_name: string, account_type: string, account_number: string, account_name: string, amount: int, content: string} $qr
    @param string|null $verifyUrl
    @param string $sepayMode
    @param int $verifyCooldown
    @param string $verifyLabel
    @param string|null $statusUrl Có thì trang tự hỏi số tiền đã thu và tải lại khi thay đổi
    @param int $paidAmount Số tiền đã thu đang hiển thị trên trang
--}}
@php
    $vnd = fn ($amount) => number_format((int) $amount, 0, ',', '.').' đ';
    $rows = [
        ['label' => $qr['account_type'] === 'wallet' ? 'SĐT ví' : 'Số tài khoản', 'value' => $qr['account_number'], 'copy' => $qr['account_number']],
        ['label' => 'Chủ tài khoản', 'value' => $qr['account_name'], 'copy' => null],
        ['label' => 'Số tiền', 'value' => $vnd($qr['amount']), 'copy' => (string) $qr['amount']],
        ['label' => 'Nội dung', 'value' => $qr['content'], 'copy' => $qr['content']]
    ];
    $verifyUrl = $verifyUrl ?? null;
    $statusUrl = $statusUrl ?? null;
    $sepayMode = $sepayMode ?? \App\Services\Manage\SepayService::MODE_OFF;
    $showVerify = $verifyUrl && $sepayMode === \App\Services\Manage\SepayService::MODE_API;
    $verifyCooldown = (int) ($verifyCooldown ?? 0);
    $verifyLabel = $verifyLabel ?? 'Xác nhận đã chuyển khoản';
@endphp
<div class="card p-4 sm:p-5 space-y-3" @if($showVerify) data-sepay-box @endif>
    <p class="text-sm font-semibold text-slate-900">Quét mã thanh toán</p>
    <img src="{{ $qr['image'] }}" alt="Mã QR thanh toán {{ $vnd($qr['amount']) }}" class="mx-auto w-full max-w-[200px] rounded-lg border border-slate-200">
    <dl class="divide-y divide-slate-100 text-xs">
        <div class="flex justify-between gap-3 py-2 text-slate-500"><dt>{{ $qr['account_type'] === 'wallet' ? 'Ví' : 'Ngân hàng' }}</dt><dd class="font-semibold text-slate-900 text-right break-words min-w-0">{{ $qr['bank_name'] }}</dd></div>
        @foreach($rows as $row)
            <div class="flex items-center justify-between gap-2 py-1 text-slate-500 min-h-[38px]">
                <dt class="shrink-0">{{ $row['label'] }}</dt>
                <dd class="flex items-center gap-1 min-w-0">
                    <span class="font-semibold text-slate-900 text-right break-words min-w-0 tabular-nums">{{ $row['value'] }}</span>
                    @if($row['copy'])
                        <button type="button" onclick="window.copyText(@js($row['copy']))" aria-label="Sao chép {{ $row['label'] }}" class="btn-icon shrink-0 text-slate-400 hover:text-teal-700 hover:bg-teal-50"><i data-lucide="copy" class="w-3.5 h-3.5"></i></button>
                    @endif
                </dd>
            </div>
        @endforeach
    </dl>

    @if($showVerify)
        <div class="pt-3 border-t border-slate-100 space-y-2.5">
            <button type="button"
                    data-sepay-verify
                    data-url="{{ $verifyUrl }}"
                    data-cooldown="{{ $verifyCooldown }}"
                    data-default-label="{{ $verifyLabel }}"
                    data-retry-label="Xác nhận lại"
                    class="btn btn-primary w-full">
                <i data-lucide="check-circle-2" class="w-4 h-4"></i>
                <span data-sepay-btn-text>{{ $verifyLabel }}</span>
            </button>
            <div data-sepay-status class="hidden rounded-lg border px-3 py-2 text-xs leading-relaxed break-words"></div>
        </div>
    @elseif($sepayMode === \App\Services\Manage\SepayService::MODE_WEBHOOK)
        <p class="rounded-lg border border-teal-200/80 bg-teal-50/70 px-3 py-2 text-xs leading-relaxed text-teal-900 break-words">Chuyển khoản đúng nội dung, phiếu thu tự cập nhật khi tiền về. {{ $statusUrl ? 'Bạn không cần tải lại trang.' : 'Tải lại trang để xem kết quả.' }}</p>
    @endif
</div>

@if($statusUrl)
    @push('scripts')
        <script>
            (() => {
                const POLL_INTERVAL_MS = 2000;
                const POLL_TIMEOUT_MS = 10000;
                const shownPaidAmount = {{ (int) ($paidAmount ?? 0) }};
                let checking = false;

                const checkPaidAmount = async () => {
                    // Đang ở app ngân hàng hoặc tab khác thì nghỉ, quay lại trang sẽ kiểm tra ngay (visibilitychange).
                    if (checking || document.hidden) return;
                    checking = true;
                    try {
                        const data = await window.apiRequest(@js($statusUrl), { timeoutMs: POLL_TIMEOUT_MS });
                        if (data.paid_amount !== shownPaidAmount) {
                            clearInterval(timer);
                            window.location.reload();
                        }
                    } catch (e) {
                        // Mất mạng hoặc máy chủ lỗi thì lần sau thử lại, hết phiên hoặc phiếu đã hủy thì dừng.
                        if (e.status > 0 && e.status < 500) clearInterval(timer);
                    } finally {
                        checking = false;
                    }
                };

                const timer = setInterval(checkPaidAmount, POLL_INTERVAL_MS);
                document.addEventListener('visibilitychange', checkPaidAmount);
            })();
        </script>
    @endpush
@endif

@if($showVerify)
@once
    @push('scripts')
        <script>
            window.initSepayVerifyButton = function (btn, statusEl, options) {
                if (!btn || btn.dataset.sepayBound === '1') return () => {};
                btn.dataset.sepayBound = '1';

                const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
                const textEl = btn.querySelector('[data-sepay-btn-text]') || btn;
                const defaultLabel = btn.dataset.defaultLabel || 'Xác nhận đã chuyển khoản';
                const retryLabel = btn.dataset.retryLabel || 'Xác nhận lại';
                let hasCheckedOnce = false;
                let timer = null;
                let pending = false;

                const clearTimer = () => {
                    if (timer) {
                        clearInterval(timer);
                        timer = null;
                    }
                };

                const showStatus = (tone, message) => {
                    if (!statusEl) return;
                    const styles = {
                        success: 'bg-emerald-50 border-emerald-200 text-emerald-800 font-medium',
                        warning: 'bg-amber-50 border-amber-200 text-amber-900',
                        error: 'bg-rose-50 border-rose-200 text-rose-700',
                        info: 'bg-slate-50 border-slate-200 text-slate-600'
                    };
                    statusEl.className = 'rounded-lg border px-3 py-2 text-xs leading-relaxed break-words ' + (styles[tone] || styles.info);
                    statusEl.textContent = message;
                    statusEl.classList.remove('hidden');
                };

                const startCooldown = (seconds) => {
                    clearTimer();
                    let remaining = Math.max(0, parseInt(seconds, 10) || 0);
                    const baseLabel = hasCheckedOnce ? retryLabel : defaultLabel;
                    if (remaining <= 0) {
                        btn.disabled = false;
                        textEl.textContent = baseLabel;
                        return;
                    }
                    btn.disabled = true;
                    textEl.textContent = `${baseLabel} (${remaining}s)`;
                    timer = setInterval(() => {
                        remaining--;
                        if (remaining <= 0) {
                            clearTimer();
                            btn.disabled = false;
                            textEl.textContent = baseLabel;
                        } else {
                            textEl.textContent = `${baseLabel} (${remaining}s)`;
                        }
                    }, 1000);
                };

                const initialCooldown = parseInt(btn.dataset.cooldown || '0', 10);
                if (initialCooldown > 0) {
                    hasCheckedOnce = true;
                    startCooldown(initialCooldown);
                }

                btn.addEventListener('click', async () => {
                    if (pending || btn.disabled) return;
                    pending = true;
                    btn.disabled = true;
                    textEl.textContent = 'Đang kiểm tra giao dịch...';
                    showStatus('info', 'Đang đối chiếu giao dịch chuyển khoản từ SePay...');

                    try {
                        const res = await fetch(btn.dataset.url, {
                            method: 'POST',
                            headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': csrfToken }
                        });
                        const data = await res.json();
                        hasCheckedOnce = true;

                        if (data.paid) {
                            showStatus('success', data.message || 'Đã nhận đủ tiền chuyển khoản.');
                            textEl.textContent = 'Đã thanh toán đủ';
                            if (typeof options?.onPaid === 'function') {
                                options.onPaid(data);
                            } else {
                                setTimeout(() => window.location.reload(), 1000);
                            }
                            return;
                        }

                        if (data.matched > 0) {
                            showStatus('success', data.message);
                            if (typeof options?.onPartial === 'function') {
                                options.onPartial(data);
                            } else {
                                setTimeout(() => window.location.reload(), 1400);
                            }
                            startCooldown(data.cooldown || 5);
                            return;
                        }

                        showStatus(res.status >= 500 ? 'error' : 'warning', data.message || 'Chưa tìm thấy giao dịch, vui lòng thử lại sau vài giây.');
                        startCooldown(data.cooldown || 5);
                    } catch (e) {
                        hasCheckedOnce = true;
                        showStatus('error', 'Lỗi kết nối, vui lòng bấm xác nhận lại.');
                        startCooldown(5);
                    } finally {
                        pending = false;
                    }
                });

                return clearTimer;
            };

            document.querySelectorAll('[data-sepay-box]').forEach((box) => {
                window.initSepayVerifyButton(box.querySelector('[data-sepay-verify]'), box.querySelector('[data-sepay-status]'));
            });
        </script>
    @endpush
@endonce
@endif
