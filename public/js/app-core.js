/**
 * Hạ tầng JS dùng chung cho toàn ứng dụng:
 * - Thu gọn sidebar trên desktop (lưu localStorage)
 * - Hộp tìm nhanh toàn hệ thống (Ctrl+K / Cmd+K)
 * - Popover trung tâm việc cần xử lý (Action Center)
 * - Lightbox xem ảnh phóng to kèm xoay 90 độ (CCCD, ảnh đồng hồ)
 * - Helper dựng biểu đồ Chart.js đồng bộ giao diện Deep Teal
 */
(function () {
    const SIDEBAR_KEY = 'rm.sidebar.collapsed';

    // 1. Sidebar thu gọn trên desktop
    const sidebar = document.getElementById('app-sidebar');
    if (sidebar && window.localStorage) {
        if (localStorage.getItem(SIDEBAR_KEY) === '1') {
            sidebar.classList.add('is-collapsed');
        }
    }

    window.toggleSidebarCollapse = function () {
        const el = document.getElementById('app-sidebar');
        if (!el) return;
        const collapsed = el.classList.toggle('is-collapsed');
        try { localStorage.setItem(SIDEBAR_KEY, collapsed ? '1' : '0'); } catch (e) {}
    };

    // 2. Popover trung tâm việc cần xử lý (Action Center)
    window.toggleActionCenter = function (open = null) {
        const panel = document.getElementById('action-center-panel');
        if (!panel) return;
        const shouldOpen = open === null ? panel.classList.contains('hidden') : !!open;
        panel.classList.toggle('hidden', !shouldOpen);
        if (shouldOpen && typeof window.toggleUserMenu === 'function') {
            window.toggleUserMenu(false);
        }
    };

    document.addEventListener('click', function (e) {
        const wrap = document.getElementById('action-center-wrap');
        if (wrap && !wrap.contains(e.target)) {
            window.toggleActionCenter(false);
        }
    });

    // 3. Global Command Palette (Ctrl+K / Cmd+K)
    let searchTimer = null;
    let searchController = null;
    let activeResultIndex = -1;

    window.openCommandSearch = function () {
        const modal = document.getElementById('command-search-modal');
        if (!modal) return;
        window.openOverlay('command-search-modal');
        const input = document.getElementById('command-search-input');
        if (input) {
            setTimeout(() => {
                input.focus();
                input.select();
            }, 60);
        }
    };

    function renderSearchResults(data, query) {
        const container = document.getElementById('command-search-results');
        if (!container) return;

        const groups = [
            { key: 'rooms', label: 'Phòng trọ', icon: 'door-open' },
            { key: 'tenants', label: 'Cư dân', icon: 'user' },
            { key: 'invoices', label: 'Phiếu thu', icon: 'receipt-text' }
        ];

        const total = groups.reduce((acc, g) => acc + ((data[g.key] || []).length), 0);
        if (total === 0) {
            container.innerHTML = `<div class="py-10 px-4 text-center">
                <p class="text-sm font-medium text-slate-600">Không tìm thấy kết quả cho "${window.escapeHtml(query)}"</p>
                <p class="text-xs text-slate-400 mt-1">Thử tìm theo tên phòng, tên khách thuê, số điện thoại hoặc mã phiếu thu.</p>
            </div>`;
            activeResultIndex = -1;
            return;
        }

        let html = '';
        groups.forEach((group) => {
            const items = data[group.key] || [];
            if (!items.length) return;
            html += `<div class="px-3 pt-2.5 pb-1 text-[11px] font-semibold text-slate-400">${group.label}</div>`;
            items.forEach((item) => {
                html += `<a href="${item.url}" data-search-item class="flex items-center gap-3 px-3 py-2.5 mx-1.5 rounded-lg hover:bg-teal-50/70 focus:bg-teal-50/80 outline-none transition-colors group">
                    <span class="w-8 h-8 rounded-lg bg-slate-100 group-hover:bg-teal-100/70 text-slate-500 group-hover:text-teal-700 flex items-center justify-center shrink-0">
                        <i data-lucide="${group.icon}" class="w-4 h-4"></i>
                    </span>
                    <span class="min-w-0 flex-1">
                        <span class="block text-sm font-semibold text-slate-900 group-hover:text-teal-800 break-words">${window.escapeHtml(item.title)}</span>
                        ${item.subtitle ? `<span class="block text-xs text-slate-500 break-words">${window.escapeHtml(item.subtitle)}</span>` : ''}
                    </span>
                    ${item.badge ? `<span class="badge ${item.badge_class || 'bg-slate-100 text-slate-600 ring-slate-500/15'} shrink-0">${window.escapeHtml(item.badge)}</span>` : ''}
                </a>`;
            });
        });

        container.innerHTML = `<div class="py-1.5">${html}</div>`;
        activeResultIndex = -1;
        if (typeof lucide !== 'undefined') lucide.createIcons();
    }

    const searchInput = document.getElementById('command-search-input');
    if (searchInput) {
        const searchUrl = searchInput.dataset.url;
        const defaultHint = document.getElementById('command-search-results')?.innerHTML || '';

        searchInput.addEventListener('input', function () {
            const q = this.value.trim();
            clearTimeout(searchTimer);
            if (searchController) searchController.abort();

            const container = document.getElementById('command-search-results');
            if (q.length < 1) {
                if (container) container.innerHTML = defaultHint;
                if (typeof lucide !== 'undefined') lucide.createIcons();
                return;
            }

            if (container) {
                container.innerHTML = '<div class="p-4 space-y-2.5"><div class="h-11 rounded-lg skeleton"></div><div class="h-11 rounded-lg skeleton"></div><div class="h-11 rounded-lg skeleton"></div></div>';
            }

            searchTimer = setTimeout(async () => {
                if (!searchUrl) return;
                searchController = new AbortController();
                try {
                    const res = await fetch(searchUrl + '?q=' + encodeURIComponent(q), {
                        headers: { 'Accept': 'application/json' },
                        signal: searchController.signal
                    });
                    if (!res.ok) throw new Error('HTTP ' + res.status);
                    const json = await res.json();
                    renderSearchResults(json, q);
                } catch (err) {
                    if (err.name === 'AbortError') return;
                    if (container) {
                        container.innerHTML = '<p class="py-8 text-center text-sm text-rose-600">Không tải được kết quả tìm kiếm.</p>';
                    }
                }
            }, 180);
        });

        searchInput.addEventListener('keydown', function (e) {
            const items = Array.from(document.querySelectorAll('#command-search-results [data-search-item]'));
            if (!items.length) return;
            if (e.key === 'ArrowDown') {
                e.preventDefault();
                activeResultIndex = (activeResultIndex + 1) % items.length;
                items[activeResultIndex].focus();
            } else if (e.key === 'ArrowUp') {
                e.preventDefault();
                activeResultIndex = (activeResultIndex - 1 + items.length) % items.length;
                items[activeResultIndex].focus();
            } else if (e.key === 'Enter' && items[0]) {
                e.preventDefault();
                window.location.href = items[0].href;
            }
        });

        document.getElementById('command-search-results')?.addEventListener('keydown', function (e) {
            const items = Array.from(this.querySelectorAll('[data-search-item]'));
            if (!items.length) return;
            if (e.key === 'ArrowDown') {
                e.preventDefault();
                activeResultIndex = (activeResultIndex + 1) % items.length;
                items[activeResultIndex].focus();
            } else if (e.key === 'ArrowUp') {
                e.preventDefault();
                if (activeResultIndex <= 0) {
                    activeResultIndex = -1;
                    searchInput.focus();
                } else {
                    activeResultIndex--;
                    items[activeResultIndex].focus();
                }
            }
        });
    }

    document.addEventListener('keydown', function (e) {
        if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'k') {
            if (document.getElementById('command-search-modal')) {
                e.preventDefault();
                window.openCommandSearch();
            }
        }
    });

    // 4. Universal Lightbox phóng to & xoay ảnh 90 độ (ảnh CCCD, ảnh đồng hồ)
    let lightboxAngle = 0;
    let lightboxZoom = false;

    function applyLightboxTransform() {
        const img = document.getElementById('global-lightbox-img');
        if (!img) return;
        const scale = lightboxZoom ? 1.65 : 1;
        img.style.transform = `rotate(${lightboxAngle}deg) scale(${scale})`;
    }

    window.openImageViewer = function (url, caption = 'Xem ảnh') {
        const img = document.getElementById('global-lightbox-img');
        const cap = document.getElementById('global-lightbox-caption');
        const openLink = document.getElementById('global-lightbox-open');
        if (!img) return;
        lightboxAngle = 0;
        lightboxZoom = false;
        img.src = url;
        applyLightboxTransform();
        if (cap) cap.textContent = caption;
        if (openLink) openLink.href = url;
        window.openOverlay('global-image-lightbox');
    };

    window.rotateImageViewer = function (delta = 90) {
        lightboxAngle = (lightboxAngle + delta) % 360;
        applyLightboxTransform();
    };

    window.toggleImageViewerZoom = function () {
        lightboxZoom = !lightboxZoom;
        applyLightboxTransform();
    };

    // 5. Helper định dạng rút gọn VND cho biểu đồ Chart.js
    window.shortVnd = function (amount) {
        const v = Number(amount || 0);
        if (Math.abs(v) >= 1000000) {
            return (v / 1000000).toFixed(v % 1000000 === 0 ? 0 : 1).replace('.', ',') + 'tr';
        }
        if (Math.abs(v) >= 1000) {
            return Math.round(v / 1000) + 'k';
        }
        return String(Math.round(v));
    };

    if (typeof Chart !== 'undefined') {
        Chart.defaults.font.family = "'Inter', sans-serif";
        Chart.defaults.font.size = 11;
        Chart.defaults.color = '#64748b';
    }
})();
