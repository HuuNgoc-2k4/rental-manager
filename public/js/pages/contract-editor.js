/**
 * Trình soạn thảo văn bản hợp đồng trực tiếp (inline contentEditable):
 * - Đánh lại STT và chỉ số mảng khi thêm/xóa dòng
 * - Đếm các ô trống cần điền và nhảy tới ô trống kế tiếp từ Sticky Toolbar
 * - Cảnh báo khi rời trang nếu có thay đổi chưa lưu
 */
(function () {
    const form = document.getElementById('document-form');
    if (!form) return;

    const numberTypes = ['int', 'day', 'money'];
    const dirtyBadge = document.getElementById('doc-dirty-badge');
    const missingCountEl = document.getElementById('doc-missing-count');
    const jumpEmptyBtn = document.getElementById('doc-jump-empty-btn');
    let dirty = false;

    function enableTyping(root) {
        root.querySelectorAll('[data-name]:not(input)').forEach(function (el) {
            try { el.contentEditable = 'plaintext-only'; } catch (e) { el.contentEditable = 'true'; }
            if (el.contentEditable !== 'plaintext-only') el.contentEditable = 'true';
        });
    }

    function renumber() {
        document.querySelectorAll('[data-rows]').forEach(function (body) {
            body.querySelectorAll('[data-row]').forEach(function (row, index) {
                const stt = row.querySelector('[data-stt]');
                if (stt) stt.textContent = index + 1 + Number(stt.dataset.offset || 0);
                row.querySelectorAll('[data-name]').forEach(function (el) {
                    el.dataset.name = el.dataset.name.replace(/\[(\d+|\*)\]/, '[' + index + ']');
                });
            });
        });
    }

    function getEmptyFields() {
        return Array.from(form.querySelectorAll('[data-name]')).filter(function (el) {
            if (el.closest('[data-rows]')) return false;
            const val = (el.tagName === 'INPUT' ? el.value : el.textContent).trim();
            return val === '';
        });
    }

    function updateToolbarStats() {
        const empty = getEmptyFields();
        if (missingCountEl) missingCountEl.textContent = String(empty.length);
        if (jumpEmptyBtn) jumpEmptyBtn.classList.toggle('hidden', empty.length === 0);
        if (dirtyBadge) dirtyBadge.classList.toggle('hidden', !dirty);
    }

    function formatMoney(el) {
        const digits = el.textContent.replace(/\D/g, '');
        el.textContent = digits === '' ? '' : Number(digits).toLocaleString('vi-VN');
    }

    if (jumpEmptyBtn) {
        jumpEmptyBtn.addEventListener('click', function () {
            const empty = getEmptyFields();
            if (!empty.length) return;
            empty[0].scrollIntoView({ behavior: 'smooth', block: 'center' });
            setTimeout(() => empty[0].focus(), 200);
        });
    }

    form.addEventListener('keydown', function (event) {
        const el = event.target;
        if (event.key === 'Enter' && el.dataset && el.dataset.name && el.dataset.type !== 'multiline' && el.tagName !== 'INPUT') {
            event.preventDefault();
        }
    });

    form.addEventListener('input', function (event) {
        const el = event.target;
        dirty = true;
        if (el.dataset && el.dataset.type) {
            let text = el.textContent;
            if (numberTypes.includes(el.dataset.type)) text = text.replace(/\D/g, '');
            else if (el.dataset.type === 'area') text = text.replace(/[^\d.,]/g, '');
            if (text !== el.textContent) {
                el.textContent = text;
                const range = document.createRange();
                range.selectNodeContents(el);
                range.collapse(false);
                const selection = window.getSelection();
                selection.removeAllRanges();
                selection.addRange(range);
            }
            if (el.textContent === '') el.innerHTML = '';
        }
        updateToolbarStats();
    });

    form.addEventListener('change', function () {
        dirty = true;
        updateToolbarStats();
    });

    form.addEventListener('paste', function (event) {
        if (!event.target.dataset || !event.target.dataset.name || event.target.tagName === 'INPUT') return;
        event.preventDefault();
        const text = (event.clipboardData || window.clipboardData).getData('text');
        document.execCommand('insertText', false, event.target.dataset.type === 'multiline' ? text : text.replace(/\s+/g, ' '));
    });

    form.addEventListener('focusin', function (event) {
        const el = event.target;
        if (el.dataset && el.dataset.type === 'money') el.textContent = el.textContent.replace(/\D/g, '');
    });

    form.addEventListener('focusout', function (event) {
        const el = event.target;
        if (el.dataset && el.dataset.type === 'money') formatMoney(el);
    });

    form.addEventListener('click', function (event) {
        const add = event.target.closest('[data-add-row]');
        if (add) {
            const type = add.dataset.addRow;
            const body = document.querySelector('[data-rows="' + type + '"]');
            body.insertAdjacentHTML('beforeend', document.getElementById('cd-' + type + '-template').innerHTML);
            enableTyping(body.lastElementChild);
            renumber();
            dirty = true;
            updateToolbarStats();
            const first = body.lastElementChild.querySelector('[data-name]');
            if (first) first.focus();
            return;
        }
        const remove = event.target.closest('[data-remove-row]');
        if (remove) {
            remove.closest('[data-row]').remove();
            renumber();
            dirty = true;
            updateToolbarStats();
        }
    });

    window.addEventListener('beforeunload', function (event) {
        if (dirty) {
            event.preventDefault();
            event.returnValue = '';
        }
    });

    form.addEventListener('submit', function () {
        dirty = false;
        document.querySelectorAll('[data-rows] [data-row]').forEach(function (row) {
            const blank = Array.from(row.querySelectorAll('[data-name]')).every(function (el) {
                return (el.tagName === 'INPUT' ? el.value : el.textContent).trim() === '';
            });
            if (blank) row.remove();
        });
        renumber();
        form.querySelectorAll('input[data-generated]').forEach(function (el) { el.remove(); });

        form.querySelectorAll('[data-name]').forEach(function (el) {
            if (el.tagName === 'INPUT') {
                el.name = el.dataset.name;
                return;
            }
            let value = (el.dataset.type === 'multiline' ? el.innerText : el.textContent).trim();
            if (numberTypes.includes(el.dataset.type)) value = value.replace(/\D/g, '');
            else if (el.dataset.type === 'area') value = value.replace(',', '.');
            const hidden = document.createElement('input');
            hidden.type = 'hidden';
            hidden.name = el.dataset.name;
            hidden.value = value;
            hidden.dataset.generated = '1';
            form.appendChild(hidden);
        });
        window.showGlobalLoading();
    });

    enableTyping(form);
    renumber();
    updateToolbarStats();
})();
