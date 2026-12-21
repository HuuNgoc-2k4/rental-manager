@verbatim
<script>
    (function () {
        const CHEVRON = '<svg class="w-4 h-4 text-slate-400 shrink-0 transition-transform" data-select-chevron viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m6 9 6 6 6-6"/></svg>';
        const CHECK = '<svg class="w-4 h-4 text-teal-700 shrink-0 ml-auto" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6 9 17l-5-5"/></svg>';
        // Class về kích thước và vị trí chuyển từ select sang khung bọc để khung bọc chiếm đúng chỗ của select cũ
        const LAYOUT_CLASS = /^(?:(?:sm|md|lg|xl|2xl):)?(?:w-|min-w-|max-w-|flex-|shrink|grow|basis-|col-span-|order-|self-|m[trblxy]?-)/;
        const SEARCH_THRESHOLD = 8;
        const MENU_MAX_HEIGHT = 256;
        const VIEWPORT_GAP = 8;

        const valueDescriptor = Object.getOwnPropertyDescriptor(HTMLSelectElement.prototype, 'value');
        const normalize = (text) => String(text).normalize('NFD').replace(/[̀-ͯ]/g, '').replace(/đ/gi, 'd').toLowerCase();
        let current = null;

        /** Đóng menu đang mở (nếu có). */
        function closeMenu(refocus = false) {
            if (!current) return;
            const { menu, trigger } = current;
            menu.remove();
            trigger.setAttribute('aria-expanded', 'false');
            trigger.querySelector('[data-select-chevron]').classList.remove('rotate-180');
            current = null;
            if (refocus) trigger.focus({ preventScroll: true });
        }

        /** Dựng một ô chọn cho `select`. */
        function enhance(select) {
            if (select.multiple || select.dataset.enhanced || select.hasAttribute('data-native') || select.classList.contains('flatpickr-monthDropdown-months')) return;
            select.dataset.enhanced = '1';

            const layoutClasses = [...select.classList].filter(c => LAYOUT_CLASS.test(c) && c !== 'w-full');
            select.classList.remove(...layoutClasses);

            const wrapper = document.createElement('div');
            wrapper.className = 'relative min-w-0 ' + (layoutClasses.some(c => /^w-/.test(c)) ? '' : 'w-full ') + layoutClasses.join(' ');
            select.parentNode.insertBefore(wrapper, select);
            wrapper.appendChild(select);

            // Select gốc phủ lên khung bọc nhưng trong suốt, để trình duyệt vẫn hiện được lời nhắc "required"
            select.classList.add('absolute', 'inset-0', 'h-full', 'opacity-0', 'pointer-events-none');
            select.tabIndex = -1;
            select.setAttribute('aria-hidden', 'true');

            const keepSingleLine = select.classList.contains('whitespace-nowrap');
            const trigger = document.createElement('button');
            trigger.type = 'button';
            trigger.className = 'form-input flex items-center justify-between gap-1.5 text-left' + (select.classList.contains('tabular-nums') ? ' tabular-nums' : '');
            trigger.setAttribute('aria-haspopup', 'listbox');
            trigger.setAttribute('aria-expanded', 'false');
            if (select.getAttribute('aria-label')) trigger.setAttribute('aria-label', select.getAttribute('aria-label'));
            if (select.id) trigger.dataset.selectFor = select.id;
            trigger.innerHTML = '<span class="min-w-0 flex-1 ' + (keepSingleLine ? 'whitespace-nowrap' : 'break-words') + '" data-select-text></span>' + CHEVRON;
            wrapper.appendChild(trigger);

            const refresh = () => {
                const option = select.options[select.selectedIndex];
                const isPlaceholder = !select.value && select.required;
                const text = trigger.querySelector('[data-select-text]');
                text.textContent = option ? option.textContent.trim() : '';
                text.classList.toggle('text-slate-400', isPlaceholder);
                trigger.disabled = select.disabled;
            };

            Object.defineProperty(select, 'value', {
                configurable: true,
                get() { return valueDescriptor.get.call(this); },
                set(v) { valueDescriptor.set.call(this, v); refresh(); }
            });
            select.addEventListener('change', refresh);
            select.addEventListener('focus', () => trigger.focus({ preventScroll: true }));
            select.form?.addEventListener('reset', () => setTimeout(refresh));
            new MutationObserver(refresh).observe(select, { childList: true, subtree: true, attributes: true, attributeFilter: ['disabled', 'selected'] });

            const choose = (value) => {
                closeMenu(true);
                if (select.value === value) return;
                valueDescriptor.set.call(select, value);
                refresh();
                select.dispatchEvent(new Event('change', { bubbles: true }));
            };

            const open = () => {
                if (current && current.trigger === trigger) return closeMenu(true);
                closeMenu();

                const menu = document.createElement('div');
                menu.className = 'fixed z-[300] flex flex-col bg-white border border-slate-200 rounded-xl shadow-lg overflow-hidden';
                const items = [];
                let list;
                const options = [...select.querySelectorAll('option')];

                if (options.length > SEARCH_THRESHOLD) {
                    const searchBox = document.createElement('div');
                    searchBox.className = 'p-2 border-b border-slate-100';
                    searchBox.innerHTML = '<input type="search" placeholder="Tìm..." autocomplete="off" class="form-input min-h-[40px]">';
                    menu.appendChild(searchBox);
                    searchBox.firstChild.addEventListener('input', (e) => {
                        const keyword = normalize(e.target.value);
                        items.forEach(item => item.classList.toggle('hidden', !!keyword && !normalize(item.textContent).includes(keyword)));
                    });
                }

                list = document.createElement('div');
                list.setAttribute('role', 'listbox');
                list.className = 'overflow-y-auto py-1';
                [...select.children].forEach(node => {
                    const group = node.tagName === 'OPTGROUP' ? node : null;
                    if (group) {
                        const header = document.createElement('div');
                        header.className = 'px-4 pt-2 pb-1 text-xs font-semibold text-slate-400';
                        header.textContent = group.label;
                        list.appendChild(header);
                    }
                    (group ? [...group.children] : [node]).forEach(option => {
                        const isSelected = option.value === select.value;
                        const item = document.createElement('button');
                        item.type = 'button';
                        item.setAttribute('role', 'option');
                        item.setAttribute('aria-selected', isSelected ? 'true' : 'false');
                        item.disabled = option.disabled;
                        item.className = 'flex items-center gap-2 w-full min-h-[44px] px-4 py-2 text-sm text-left break-words transition-colors disabled:opacity-40 disabled:cursor-not-allowed '
                            + (isSelected ? 'text-teal-800 font-semibold bg-teal-50' : (option.value === '' ? 'text-slate-500 hover:bg-slate-50' : 'text-slate-700 hover:bg-slate-50'));
                        item.innerHTML = '<span class="min-w-0 flex-1"></span>' + (isSelected ? CHECK : '');
                        item.firstChild.textContent = option.textContent.trim();
                        item.addEventListener('click', () => choose(option.value));
                        list.appendChild(item);
                        items.push(item);
                    });
                });
                menu.appendChild(list);
                document.body.appendChild(menu);

                // Đặt menu ngay dưới ô chọn, không đủ chỗ thì mở lên trên
                const rect = trigger.getBoundingClientRect();
                const width = Math.max(rect.width, 160);
                const left = Math.min(Math.max(rect.left, VIEWPORT_GAP), window.innerWidth - width - VIEWPORT_GAP);
                const spaceBelow = window.innerHeight - rect.bottom - VIEWPORT_GAP;
                const spaceAbove = rect.top - VIEWPORT_GAP;
                const openUp = spaceBelow < Math.min(menu.offsetHeight, 180) && spaceAbove > spaceBelow;
                const maxHeight = Math.min(MENU_MAX_HEIGHT, openUp ? spaceAbove : spaceBelow);
                list.style.maxHeight = Math.max(maxHeight - (menu.firstChild === list ? 0 : 57), 120) + 'px';
                menu.style.width = width + 'px';
                menu.style.left = left + 'px';
                if (openUp) {
                    menu.style.bottom = (window.innerHeight - rect.top + 4) + 'px';
                } else {
                    menu.style.top = (rect.bottom + 4) + 'px';
                }

                trigger.setAttribute('aria-expanded', 'true');
                trigger.querySelector('[data-select-chevron]').classList.add('rotate-180');
                current = { menu, trigger };

                const selectedItem = items.find(item => item.getAttribute('aria-selected') === 'true');
                const searchInput = menu.querySelector('input');
                if (searchInput) {
                    searchInput.focus({ preventScroll: true });
                } else {
                    (selectedItem || items.find(item => !item.disabled))?.focus({ preventScroll: true });
                }
                selectedItem?.scrollIntoView({ block: 'nearest' });

                menu.addEventListener('keydown', (e) => {
                    const visible = items.filter(item => !item.disabled && !item.classList.contains('hidden'));
                    const index = visible.indexOf(document.activeElement);
                    if (e.key === 'Escape') {
                        e.stopPropagation();
                        closeMenu(true);
                    } else if (e.key === 'Tab') {
                        closeMenu();
                    } else if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
                        e.preventDefault();
                        const next = e.key === 'ArrowDown' ? index + 1 : index - 1;
                        visible[(next + visible.length) % visible.length]?.focus({ preventScroll: true });
                    }
                });
            };

            trigger.addEventListener('click', open);
            trigger.addEventListener('keydown', (e) => {
                if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
                    e.preventDefault();
                    open();
                }
            });
            refresh();
        }

        // Bấm ra ngoài, cuộn trang hoặc đổi cỡ màn hình thì đóng menu (menu dùng vị trí cố định nên không đi theo ô chọn)
        document.addEventListener('mousedown', (e) => {
            if (current && !current.menu.contains(e.target) && !current.trigger.contains(e.target)) closeMenu();
        });
        document.addEventListener('scroll', (e) => {
            if (current && !current.menu.contains(e.target)) closeMenu();
        }, true);
        window.addEventListener('resize', () => closeMenu());

        window.enhanceSelects = function (root = document) {
            root.querySelectorAll('select').forEach(enhance);
        };
        window.enhanceSelects();
    })();
</script>
@endverbatim
