@verbatim
<script>
    (function () {
        const CALENDAR_ICON = '<svg class="w-4 h-4 text-slate-400 shrink-0 transition-colors" data-month-icon viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect width="18" height="18" x="3" y="4" rx="2"/><path d="M16 2v4"/><path d="M8 2v4"/><path d="M3 10h18"/></svg>';
        const PREV_ICON = '<svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m15 18-6-6 6-6"/></svg>';
        const NEXT_ICON = '<svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m9 18 6-6-6-6"/></svg>';
        const LAYOUT_CLASS = /^(?:(?:sm|md|lg|xl|2xl):)?(?:w-|min-w-|max-w-|flex-|shrink|grow|basis-|col-span-|order-|self-|m[trblxy]?-)/;
        const VIEWPORT_GAP = 8;
        const MONTHS_VN = ['Tháng 1', 'Tháng 2', 'Tháng 3', 'Tháng 4', 'Tháng 5', 'Tháng 6', 'Tháng 7', 'Tháng 8', 'Tháng 9', 'Tháng 10', 'Tháng 11', 'Tháng 12'];
        const inputValueDescriptor = Object.getOwnPropertyDescriptor(HTMLInputElement.prototype, 'value');

        // Chuẩn hóa locale tiếng Việt cho flatpickr: tuần bắt đầu từ Thứ 2 (T2 -> CN), nhãn Tháng 1..12 gọn gàng
        if (typeof flatpickr !== 'undefined') {
            const vnLocale = {
                ...(flatpickr.l10ns.vn || {}),
                weekdays: {
                    shorthand: ['CN', 'T2', 'T3', 'T4', 'T5', 'T6', 'T7'],
                    longhand: ['Chủ nhật', 'Thứ hai', 'Thứ ba', 'Thứ tư', 'Thứ năm', 'Thứ sáu', 'Thứ bảy']
                },
                months: {
                    shorthand: ['Th1', 'Th2', 'Th3', 'Th4', 'Th5', 'Th6', 'Th7', 'Th8', 'Th9', 'Th10', 'Th11', 'Th12'],
                    longhand: MONTHS_VN
                },
                firstDayOfWeek: 1,
                rangeSeparator: ' đến '
            };
            flatpickr.l10ns.vn = vnLocale;
            flatpickr.localize(vnLocale);
        }

        function pad2(n) {
            return String(n).padStart(2, '0');
        }

        function todayIso() {
            const d = new Date();
            return d.getFullYear() + '-' + pad2(d.getMonth() + 1) + '-' + pad2(d.getDate());
        }

        function currentMonthIso() {
            const d = new Date();
            return d.getFullYear() + '-' + pad2(d.getMonth() + 1);
        }

        function formatMonthLabel(val) {
            const match = /^(\d{4})-(\d{2})$/.exec(String(val || '').trim());
            if (!match) return '';
            return 'Tháng ' + parseInt(match[2], 10) + '/' + match[1];
        }

        function parseMonth(val) {
            const match = /^(\d{4})-(\d{2})$/.exec(String(val || '').trim());
            if (!match) return null;
            return { year: parseInt(match[1], 10), month: parseInt(match[2], 10) };
        }

        function compareMonth(y, m, boundStr) {
            const b = parseMonth(boundStr);
            if (!b) return null;
            return (y * 12 + m) - (b.year * 12 + b.month);
        }

        // ============================================================
        // 1. LỊCH CHỌN THÁNG / KỲ TIẾNG VIỆT (nâng cấp <input type="month">)
        // ============================================================
        let openMonthState = null;

        function closeMonthPicker(refocus = false) {
            if (!openMonthState) return;
            const { popover, trigger } = openMonthState;
            popover.remove();
            trigger.setAttribute('aria-expanded', 'false');
            trigger.querySelector('[data-month-icon]')?.classList.remove('text-teal-700');
            openMonthState = null;
            if (refocus) trigger.focus({ preventScroll: true });
        }

        function enhanceMonth(input) {
            if (input.dataset.monthEnhanced || input.hasAttribute('data-native')) return;
            input.dataset.monthEnhanced = '1';

            const isCentered = input.classList.contains('text-center');
            const layoutClasses = [...input.classList].filter(c => LAYOUT_CLASS.test(c) && c !== 'w-full');
            input.classList.remove(...layoutClasses);

            const wrapper = document.createElement('div');
            wrapper.className = 'relative min-w-0 ' + (layoutClasses.some(c => /^w-/.test(c)) ? '' : 'w-full ') + layoutClasses.join(' ');
            input.parentNode.insertBefore(wrapper, input);
            wrapper.appendChild(input);

            input.classList.add('absolute', 'inset-0', 'h-full', 'opacity-0', 'pointer-events-none');
            input.tabIndex = -1;
            input.setAttribute('aria-hidden', 'true');

            const trigger = document.createElement('button');
            trigger.type = 'button';
            trigger.className = 'form-input flex items-center justify-between gap-2 tabular-nums ' + (isCentered ? 'text-center' : 'text-left');
            trigger.setAttribute('aria-haspopup', 'dialog');
            trigger.setAttribute('aria-expanded', 'false');
            if (input.getAttribute('aria-label')) trigger.setAttribute('aria-label', input.getAttribute('aria-label'));
            trigger.innerHTML = '<span class="min-w-0 flex-1 whitespace-nowrap font-medium" data-month-text></span>' + CALENDAR_ICON;
            wrapper.appendChild(trigger);

            const refresh = () => {
                const textEl = trigger.querySelector('[data-month-text]');
                const label = formatMonthLabel(inputValueDescriptor.get.call(input));
                textEl.textContent = label || 'Chọn tháng';
                textEl.classList.toggle('text-slate-400', !label);
                textEl.classList.toggle('text-slate-900', !!label);
                trigger.disabled = input.disabled;
            };

            Object.defineProperty(input, 'value', {
                configurable: true,
                get() { return inputValueDescriptor.get.call(this); },
                set(v) { inputValueDescriptor.set.call(this, v); refresh(); }
            });
            input.addEventListener('change', refresh);
            input.addEventListener('focus', () => trigger.focus({ preventScroll: true }));
            input.form?.addEventListener('reset', () => setTimeout(refresh));
            new MutationObserver(refresh).observe(input, { attributes: true, attributeFilter: ['disabled', 'min', 'max'] });

            const selectValue = (nextVal) => {
                const prevVal = inputValueDescriptor.get.call(input);
                closeMonthPicker(true);
                if (prevVal === nextVal) return;
                inputValueDescriptor.set.call(input, nextVal);
                refresh();
                input.dispatchEvent(new Event('change', { bubbles: true }));
            };

            const open = () => {
                if (input.disabled) return;
                if (openMonthState && openMonthState.trigger === trigger) return closeMonthPicker(true);
                closeMonthPicker();

                const now = new Date();
                const curYear = now.getFullYear();
                const curMonth = now.getMonth() + 1;
                const selected = parseMonth(inputValueDescriptor.get.call(input));
                const minParsed = parseMonth(input.min);
                const maxParsed = parseMonth(input.max);
                let viewYear = selected ? selected.year : (maxParsed && maxParsed.year < curYear ? maxParsed.year : curYear);

                const popover = document.createElement('div');
                popover.setAttribute('role', 'dialog');
                popover.setAttribute('aria-label', 'Chọn tháng và năm');
                popover.className = 'mp-popover';

                const viewportW = document.documentElement.clientWidth || window.innerWidth;
                const popW = Math.min(276, viewportW - VIEWPORT_GAP * 2);
                popover.style.width = popW + 'px';

                const canClear = !input.required && !input.hasAttribute('onchange');

                const render = () => {
                    const prevDisabled = !!(minParsed && viewYear <= minParsed.year);
                    const nextDisabled = !!(maxParsed && viewYear >= maxParsed.year);
                    const thisMonthAllowed = (!input.min || compareMonth(curYear, curMonth, input.min) >= 0)
                        && (!input.max || compareMonth(curYear, curMonth, input.max) <= 0);
                    const hasVal = !!inputValueDescriptor.get.call(input);

                    let gridHtml = '';
                    for (let m = 1; m <= 12; m++) {
                        const isSelected = !!(selected && selected.year === viewYear && selected.month === m);
                        const isCurrent = (curYear === viewYear && curMonth === m);
                        const belowMin = input.min ? compareMonth(viewYear, m, input.min) < 0 : false;
                        const aboveMax = input.max ? compareMonth(viewYear, m, input.max) > 0 : false;
                        const disabled = belowMin || aboveMax;

                        const stateClass = isSelected ? ' is-selected' : (isCurrent ? ' is-current' : '');
                        gridHtml += '<button type="button" data-pick-month="' + m + '" ' + (disabled ? 'disabled' : '') + ' class="mp-cell' + stateClass + '">Tháng ' + m + '</button>';
                    }

                    popover.innerHTML =
                        '<div class="mp-header">' +
                            '<button type="button" data-year-step="-1" ' + (prevDisabled ? 'disabled' : '') + ' aria-label="Năm trước" class="mp-nav">' + PREV_ICON + '</button>' +
                            '<span class="mp-year">Năm ' + viewYear + '</span>' +
                            '<button type="button" data-year-step="1" ' + (nextDisabled ? 'disabled' : '') + ' aria-label="Năm sau" class="mp-nav">' + NEXT_ICON + '</button>' +
                        '</div>' +
                        '<div class="mp-grid">' + gridHtml + '</div>' +
                        '<div class="mp-footer">' +
                            (canClear && hasVal
                                ? '<button type="button" data-month-clear class="mp-btn-clear">Xóa</button>'
                                : '') +
                            (thisMonthAllowed
                                ? '<button type="button" data-month-today class="mp-btn-today">Tháng này</button>'
                                : '<button type="button" data-month-close class="mp-btn-clear" style="margin-left:auto">Đóng</button>') +
                        '</div>';

                    popover.querySelectorAll('[data-year-step]').forEach(btn => {
                        btn.addEventListener('click', () => {
                            viewYear += parseInt(btn.dataset.yearStep, 10);
                            render();
                        });
                    });
                    popover.querySelectorAll('[data-pick-month]').forEach(btn => {
                        btn.addEventListener('click', () => {
                            selectValue(viewYear + '-' + pad2(parseInt(btn.dataset.pickMonth, 10)));
                        });
                    });
                    popover.querySelector('[data-month-today]')?.addEventListener('click', () => selectValue(currentMonthIso()));
                    popover.querySelector('[data-month-clear]')?.addEventListener('click', () => selectValue(''));
                    popover.querySelector('[data-month-close]')?.addEventListener('click', () => closeMonthPicker(true));
                };

                render();
                document.body.appendChild(popover);

                const rect = trigger.getBoundingClientRect();
                const popH = popover.offsetHeight;
                const viewportH = window.innerHeight;
                const left = Math.min(Math.max(rect.left + (rect.width - popW) / 2, VIEWPORT_GAP), viewportW - popW - VIEWPORT_GAP);
                const spaceBelow = viewportH - rect.bottom - VIEWPORT_GAP;
                const spaceAbove = rect.top - VIEWPORT_GAP;
                const openUp = spaceBelow < popH && spaceAbove > spaceBelow;

                popover.style.left = Math.round(left) + 'px';
                if (openUp) {
                    popover.style.bottom = Math.round(viewportH - rect.top + 6) + 'px';
                } else {
                    popover.style.top = Math.round(rect.bottom + 6) + 'px';
                }

                trigger.setAttribute('aria-expanded', 'true');
                trigger.querySelector('[data-month-icon]')?.classList.add('text-teal-700');
                openMonthState = { popover, trigger };
            };

            trigger.addEventListener('click', open);
            refresh();
        }

        document.addEventListener('mousedown', (e) => {
            if (openMonthState && !openMonthState.popover.contains(e.target) && !openMonthState.trigger.contains(e.target)) {
                closeMonthPicker();
            }
        });
        document.addEventListener('keydown', (e) => {
            if (e.key === 'Escape' && openMonthState) {
                e.stopPropagation();
                closeMonthPicker(true);
            }
        });
        document.addEventListener('scroll', (e) => {
            if (openMonthState && !openMonthState.popover.contains(e.target)) closeMonthPicker();
        }, true);
        window.addEventListener('resize', () => closeMonthPicker());

        // ============================================================
        // 2. LỊCH CHỌN NGÀY TIẾNG VIỆT (tự động nâng cấp <input type="date">)
        // ============================================================
        function appendDateFooter(instance, input) {
            const cal = instance.calendarContainer;
            if (!cal || cal.querySelector('.fp-footer')) return;

            const footer = document.createElement('div');
            footer.className = 'fp-footer';

            const clearBtn = document.createElement('button');
            clearBtn.type = 'button';
            clearBtn.className = 'fp-footer-clear';
            clearBtn.textContent = 'Xóa';
            clearBtn.addEventListener('click', () => {
                instance.clear(true);
                instance.close();
            });

            const todayBtn = document.createElement('button');
            todayBtn.type = 'button';
            todayBtn.className = 'fp-footer-today';
            todayBtn.textContent = 'Hôm nay';
            todayBtn.addEventListener('click', () => {
                const today = todayIso();
                if ((input.min && today < input.min) || (input.max && today > input.max)) return;
                instance.setDate(today, true, 'Y-m-d');
                instance.close();
            });

            const today = todayIso();
            const todayAllowed = (!input.min || today >= input.min) && (!input.max || today <= input.max);
            if (!todayAllowed) todayBtn.classList.add('hidden');
            if (input.required) clearBtn.classList.add('hidden');

            footer.appendChild(clearBtn);
            footer.appendChild(todayBtn);
            cal.appendChild(footer);
        }

        function enhanceDate(input) {
            if (typeof flatpickr === 'undefined' || input.dataset.dateEnhanced || input.hasAttribute('data-native') || input._flatpickr) return;
            input.dataset.dateEnhanced = '1';

            const isCdDate = input.classList.contains('cd-date');
            const initialValue = inputValueDescriptor.get.call(input);
            const altClasses = isCdDate ? input.className : (input.className + ' fp-date-alt tabular-nums');

            const fp = flatpickr(input, {
                dateFormat: 'Y-m-d',
                altInput: true,
                altFormat: 'd/m/Y',
                altInputClass: altClasses,
                allowInput: true,
                disableMobile: true,
                locale: 'vn',
                monthSelectorType: 'dropdown',
                minDate: input.min || undefined,
                maxDate: input.max || undefined,
                defaultDate: initialValue || undefined,
                prevArrow: PREV_ICON,
                nextArrow: NEXT_ICON,
                onReady: function (selectedDates, dateStr, instance) {
                    if (instance.altInput) {
                        instance.altInput.placeholder = input.getAttribute('placeholder') || 'dd/mm/yyyy';
                        if (input.getAttribute('aria-label')) instance.altInput.setAttribute('aria-label', input.getAttribute('aria-label'));
                        if (input.disabled) instance.altInput.disabled = true;
                        if (input.required) instance.altInput.required = true;
                        instance.altInput.autocomplete = 'off';
                    }
                    appendDateFooter(instance, input);
                }
            });

            // Đồng bộ khi JS bên ngoài gán trực tiếp input.value = 'YYYY-MM-DD' (vd: mở drawer sửa cư dân)
            let syncing = false;
            Object.defineProperty(input, 'value', {
                configurable: true,
                get() { return inputValueDescriptor.get.call(this); },
                set(v) {
                    const nextVal = String(v ?? '');
                    inputValueDescriptor.set.call(this, nextVal);
                    if (syncing) return;
                    const currentFp = fp.selectedDates[0] ? fp.formatDate(fp.selectedDates[0], 'Y-m-d') : '';
                    if (currentFp === nextVal) return;
                    syncing = true;
                    try {
                        if (nextVal) fp.setDate(nextVal, false, 'Y-m-d');
                        else fp.clear(false);
                    } finally {
                        syncing = false;
                    }
                }
            });

            input.addEventListener('focus', () => fp.altInput?.focus());
            new MutationObserver(() => {
                if (fp.altInput) fp.altInput.disabled = input.disabled;
                if (input.min) fp.set('minDate', input.min);
                if (input.max) fp.set('maxDate', input.max);
            }).observe(input, { attributes: true, attributeFilter: ['disabled', 'min', 'max'] });
        }

        window.enhanceDatePickers = function (root = document) {
            root.querySelectorAll('input[type="month"]').forEach(enhanceMonth);
            root.querySelectorAll('input[type="date"]').forEach(enhanceDate);
        };

        // Cập nhật lại helper initDatepicker để đồng bộ với giao diện lịch Việt Nam
        window.initDatepicker = function (selector, customConfig = {}) {
            if (typeof flatpickr === 'undefined' || !document.querySelector(selector)) return null;
            return flatpickr(selector, {
                dateFormat: 'Y-m-d',
                altInput: true,
                altFormat: 'd/m/Y',
                allowInput: true,
                disableMobile: true,
                locale: 'vn',
                monthSelectorType: 'dropdown',
                prevArrow: PREV_ICON,
                nextArrow: NEXT_ICON,
                ...customConfig
            });
        };

        window.enhanceDatePickers();
    })();
</script>
@endverbatim
