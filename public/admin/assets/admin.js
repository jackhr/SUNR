// Sun Reef Rentals admin: small helpers, no libraries.
//
// Forms are sent in the background: the server answers exactly as for a normal submit (it redirects to the
// page to show, with a message), and that page's content is swapped in without a reload. The message appears
// as a toast. Anything unexpected falls back to a normal page load, so every form still works without this.
// A form with data-reload (log in) is always submitted normally.

(() => {
    'use strict';

    const $ = (selector, root = document) => root.querySelector(selector);
    const $$ = (selector, root = document) => [...root.querySelectorAll(selector)];

    // ---------------------------------------------------------------------------------------------------
    // Toasts

    function toastBox() {
        let box = $('.toasts');
        if (!box) {
            box = document.createElement('div');
            box.className = 'toasts';
            box.setAttribute('role', 'status');
            box.setAttribute('aria-live', 'polite');
            document.body.append(box);
        }
        return box;
    }

    function dismiss(el) {
        el.classList.add('is-leaving');
        setTimeout(() => el.remove(), 300);
    }

    /** Shows an existing .flash element (or a new message) as a toast. Errors stay until clicked. */
    function toast(flashOrText, type = 'ok') {
        let el = flashOrText;
        if (typeof flashOrText === 'string') {
            el = document.createElement('p');
            el.className = 'flash flash-' + type;
            el.textContent = flashOrText;
        }
        toastBox().append(el);
        el.title = 'Click to close';
        el.addEventListener('click', () => dismiss(el));
        if (!el.classList.contains('flash-error')) {
            setTimeout(() => el.isConnected && dismiss(el), 4000);
        }
    }

    // ---------------------------------------------------------------------------------------------------
    // Background form submits

    let busy = false;
    let swapped = false;   // set once a background submit has changed the address bar

    async function submitInBackground(form, submitter) {
        if (busy) return;
        const data = new FormData(form);
        if (submitter && submitter.name) data.append(submitter.name, submitter.value);
        form.setAttribute('aria-busy', 'true');
        if (submitter) submitter.disabled = true;
        await loadInBackground(form.action, { method: 'POST', body: data }, false);
        form.removeAttribute('aria-busy');
        if (submitter && submitter.isConnected) submitter.disabled = false;
    }

    /**
     * Fetches an admin page (a form's answer, or a link such as a sortable column heading) and swaps its content
     * in. keepScroll: stay where you are even when the address changes (sorting); otherwise a new address
     * starts at the top.
     */
    async function loadInBackground(url, options, keepScroll) {
        if (busy) return;
        busy = true;
        const scroll = window.scrollY;
        const focusKey = document.activeElement?.closest('[data-id]')?.dataset.id;

        try {
            const response = await fetch(url, { ...options, credentials: 'same-origin' });
            const type = response.headers.get('Content-Type') || '';
            if (!response.ok) {
                // Session ended, form expired, upload too large…: the server explains in plain text.
                toast(type.includes('text/plain') ? (await response.text()) : 'That did not save (error ' + response.status + '). Please reload the page and try again.', 'error');
                return;
            }
            const html = await response.text();
            const doc = new DOMParser().parseFromString(html, 'text/html');
            const main = $('.admin-main', doc);
            if (!main || !type.includes('text/html')) {
                window.location.href = response.url;   // not an admin page: let the browser handle it
                return;
            }

            const sameUrl = response.url === window.location.href;
            if (!sameUrl) {
                history.pushState({ adminSwap: true }, '', response.url);
                swapped = true;
            }
            document.title = doc.title;
            const header = $('.admin-header', doc);
            if (header) $('.admin-header').replaceWith(document.adoptNode(header));
            const flashes = $$('.flash', main).map((el) => el.remove() || el);
            $('.admin-main').replaceWith(document.adoptNode(main));
            init(document);
            flashes.forEach((el) => toast(el));
            window.scrollTo(0, sameUrl || keepScroll ? scroll : 0);
            if (focusKey) $(`[data-id="${CSS.escape(focusKey)}"] .drag-handle`)?.focus({ preventScroll: true });
        } catch (error) {
            toast('Could not reach the server. Check your connection and try again.', 'error');
        } finally {
            busy = false;
        }
    }

    // Links marked data-swap (column headings that sort a long list on the server) load without a reload.
    document.addEventListener('click', (event) => {
        const link = event.target.closest('a[data-swap]');
        if (!link || event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
        if (!window.fetch || !window.DOMParser || new URL(link.href).origin !== window.location.origin) return;
        event.preventDefault();
        loadInBackground(link.href, { method: 'GET' }, true);
    });

    document.addEventListener('submit', (event) => {
        const form = event.target;
        if (!(form instanceof HTMLFormElement) || event.defaultPrevented) return;
        if (form.dataset.confirm && !window.confirm(form.dataset.confirm)) {
            event.preventDefault();
            return;
        }
        const background = (form.method || '').toLowerCase() === 'post'
            && !form.hasAttribute('data-reload')
            && !form.target
            && form.closest('.admin-main')
            && new URL(form.action, window.location.href).origin === window.location.origin
            && window.fetch && window.DOMParser;
        if (!background) return;
        event.preventDefault();
        submitInBackground(form, event.submitter);
    });

    // A page swapped in by a background submit has its own address; going back to it reloads it properly.
    window.addEventListener('popstate', () => { if (swapped) window.location.reload(); });


    // ---------------------------------------------------------------------------------------------------
    // Vehicles page: sort the list by its headings (remembered in this browser), and, in home page order, drag the home page
    // vehicles (★) into order: by the handle with mouse, pen or touch, or arrow keys on the handle. Each new
    // order is posted through the hidden [data-lineup-form], which saves in the background.

    const SORT_KEY = 'sunr-admin-vehicles-sort';
    const DEFAULT_DIR = { home: 'asc', name: 'asc', price: 'asc', insurance: 'asc', bookings: 'desc', status: 'asc' };

    function readSort() {
        try {
            const saved = JSON.parse(localStorage.getItem(SORT_KEY) || 'null');
            if (saved && DEFAULT_DIR[saved.key] && (saved.dir === 'asc' || saved.dir === 'desc')) return saved;
        } catch (e) { /* private mode or a bad value: use the default */ }
        return { key: 'home', dir: 'asc' };
    }

    function initVehicles(root) {
        const page = $('[data-vehicles-page]', root);
        const box = page && $('[data-vehicles]', page);
        if (!box) return;
        const form = $('[data-lineup-form]', page);
        const grid = box.dataset.layout === 'grid';
        const items = () => [...box.children];
        const lineup = () => items().filter((el) => el.classList.contains('is-lineup'));
        // Tiles always show the home page order; the list sorts by its column headings (remembered).
        let sort = grid ? { key: 'home', dir: 'asc' } : readSort();

        const byName = (a, b) => a.dataset.name.localeCompare(b.dataset.name) || a.dataset.id - b.dataset.id;
        const homeRank = (el) => (el.dataset.home === '' ? 1e6 : +el.dataset.home);
        // The column being sorted; the direction applies to it only, and ties always go by name, A to Z.
        const compare = {
            // Home page order first, then the other bookable vehicles, then hidden ones.
            home: (a, b) => homeRank(a) - homeRank(b) || b.dataset.showing - a.dataset.showing,
            name: byName,
            price: (a, b) => a.dataset.price - b.dataset.price,
            insurance: (a, b) => a.dataset.insurance - b.dataset.insurance,
            bookings: (a, b) => a.dataset.bookings - b.dataset.bookings,
            status: (a, b) => b.dataset.showing - a.dataset.showing,   // Bookable first
        };

        // Light up "Low → high" / "High → low" when the home page is already in that price order, however it got
        // there (equal prices in any order count).
        function markPriceOrder() {
            const prices = lineup().map((el) => +el.dataset.price);
            const inOrder = (dir) => prices.every((p, i) => i === 0 || (dir === 'asc' ? prices[i - 1] <= p : prices[i - 1] >= p));
            $$('[data-price-dir]', page).forEach((button) => {
                const match = prices.length > 1 && inOrder(button.dataset.priceDir);
                button.classList.toggle('current', match);
                button.setAttribute('aria-pressed', match ? 'true' : 'false');
            });
        }

        function apply() {
            const sign = sort.dir === 'desc' ? -1 : 1;
            items().sort((a, b) => sign * compare[sort.key](a, b) || byName(a, b)).forEach((el) => box.append(el));
            page.classList.toggle('is-home-sort', sort.key === 'home');
            page.classList.toggle('no-lineup', lineup().length === 0);
            markPriceOrder();
            $$('[data-sort]', page).forEach((button) => {
                const on = button.dataset.sort === sort.key;
                button.classList.toggle('current', on);
                button.setAttribute('aria-pressed', on ? 'true' : 'false');
                if (on && sort.key !== 'home') button.dataset.dir = sort.dir;
                else delete button.dataset.dir;
            });
            $$('th[data-sort-th]', page).forEach((th) => {
                const on = th.dataset.sortTh === sort.key;
                th.setAttribute('aria-sort', !on ? 'none' : sort.dir === 'desc' ? 'descending' : 'ascending');
            });
        }

        const bar = $('[data-sort-bar]', page);
        if (bar) bar.hidden = false;
        page.addEventListener('click', (event) => {
            const button = event.target.closest('[data-sort]');
            if (!button) return;
            const key = button.dataset.sort;
            sort = key === sort.key && key !== 'home'
                ? { key, dir: sort.dir === 'asc' ? 'desc' : 'asc' }
                : { key, dir: DEFAULT_DIR[key] };
            try { localStorage.setItem(SORT_KEY, JSON.stringify(sort)); } catch (e) { /* not remembered: fine */ }
            apply();
        });
        apply();

        // ---- Dragging the home page order (only while sorted by Home page) ----

        const renumber = () => {
            lineup().forEach((el, i) => {
                el.dataset.home = String(i + 1);
                const pos = $('.star-pos', el);
                if (pos) pos.textContent = i + 1;
            });
            markPriceOrder();
        };

        let saveTimer = null;
        const save = (before) => {
            if (!form || lineup().map((el) => el.dataset.id).join() === before.join()) return;
            clearTimeout(saveTimer);
            saveTimer = setTimeout(() => {
                $$('input[name="order[]"]', form).forEach((input) => input.parentNode.removeChild(input));
                lineup().forEach((el) => {
                    const input = document.createElement('input');
                    input.type = 'hidden';
                    input.name = 'order[]';
                    input.value = el.dataset.id;
                    form.append(input);
                });
                box.classList.add('is-saving');
                form.requestSubmit();
            }, 400);
        };

        // Is the pointer before this vehicle? Rows compare heights only; tiles read like text (rows top to
        // bottom, then left to right within a row).
        const isBefore = (e, el) => {
            const r = el.getBoundingClientRect();
            if (!grid) return e.clientY < r.top + r.height / 2;
            if (e.clientY < r.top) return true;
            if (e.clientY > r.bottom) return false;
            return e.clientX < r.left + r.width / 2;
        };

        box.addEventListener('pointerdown', (event) => {
            const handle = event.target.closest('.drag-handle');
            if (!handle || event.button !== 0 || sort.key !== 'home') return;
            const item = handle.closest('.is-lineup');
            if (!item) return;
            const before = lineup().map((el) => el.dataset.id);
            event.preventDefault();
            // Listen on the window, not the handle: moving the item in the page cancels any pointer capture.
            item.classList.add('is-dragging');
            document.body.classList.add('is-dragging');

            const move = (e) => {
                if (e.pointerId !== event.pointerId) return;
                const others = lineup().filter((el) => el !== item);
                const next = others.find((el) => isBefore(e, el));
                if (next) {
                    if (item.nextElementSibling !== next) box.insertBefore(item, next);
                } else {
                    const last = others[others.length - 1];
                    if (last && last.nextElementSibling !== item) last.after(item);
                }
                renumber();
            };
            const end = (e) => {
                if (e.pointerId !== event.pointerId) return;
                window.removeEventListener('pointermove', move);
                window.removeEventListener('pointerup', end);
                window.removeEventListener('pointercancel', end);
                item.classList.remove('is-dragging');
                document.body.classList.remove('is-dragging');
                save(before);
            };
            window.addEventListener('pointermove', move);
            window.addEventListener('pointerup', end);
            window.addEventListener('pointercancel', end);
        });

        box.addEventListener('keydown', (event) => {
            const handle = event.target.closest('.drag-handle');
            const keys = grid ? ['ArrowUp', 'ArrowLeft', 'ArrowDown', 'ArrowRight'] : ['ArrowUp', 'ArrowDown'];
            if (!handle || !keys.includes(event.key) || sort.key !== 'home') return;
            event.preventDefault();
            const item = handle.closest('.is-lineup');
            const list = lineup();
            const at = list.indexOf(item);
            const to = event.key === 'ArrowUp' || event.key === 'ArrowLeft' ? at - 1 : at + 1;
            if (at < 0 || to < 0 || to >= list.length) return;
            const before = list.map((el) => el.dataset.id);
            if (to < at) list[to].before(item); else list[to].after(item);
            renumber();
            handle.focus();
            save(before);
        });
    }

    // ---------------------------------------------------------------------------------------------------
    // Short tables (table[data-sort-table="<name>"]) sort in the browser by their column headings
    // (.th-sort[data-col], optional data-type="number" and data-first="desc"). A cell's data-sort-value is used
    // when given, otherwise its text. Ties keep the server's order. The choice is remembered in this browser.

    function initSortTables(root) {
        $$('table[data-sort-table]', root).forEach((table) => {
            const body = table.tBodies[0];
            if (!body) return;
            const storeKey = 'sunr-admin-sort-' + table.dataset.sortTable;
            const rows = [...body.rows];
            rows.forEach((row, i) => { row.dataset.serverOrder = String(i); });
            const value = (row, col) => {
                const cell = row.cells[col];
                return cell ? (cell.dataset.sortValue ?? cell.textContent.trim()) : '';
            };
            let sort = null;
            try { sort = JSON.parse(localStorage.getItem(storeKey) || 'null'); } catch (e) { sort = null; }

            const apply = () => {
                const button = sort && $(`.th-sort[data-col="${Number(sort.col)}"]`, table);
                if (!button) sort = null;
                const number = button?.dataset.type === 'number';
                const sign = sort?.dir === 'desc' ? -1 : 1;
                [...body.rows].sort((a, b) => {
                    if (sort) {
                        const x = value(a, sort.col);
                        const y = value(b, sort.col);
                        const d = number ? (parseFloat(x) || 0) - (parseFloat(y) || 0)
                            : x.localeCompare(y, undefined, { numeric: true, sensitivity: 'base' });
                        if (d) return sign * d;
                    }
                    return a.dataset.serverOrder - b.dataset.serverOrder;
                }).forEach((row) => body.append(row));
                $$('.th-sort[data-col]', table).forEach((b) => {
                    const on = sort && b === button;
                    b.classList.toggle('current', !!on);
                    if (on) b.dataset.dir = sort.dir; else delete b.dataset.dir;
                    b.closest('th')?.setAttribute('aria-sort', on ? (sort.dir === 'desc' ? 'descending' : 'ascending') : 'none');
                });
            };

            table.addEventListener('click', (event) => {
                const button = event.target.closest('.th-sort[data-col]');
                if (!button) return;
                const col = Number(button.dataset.col);
                sort = sort && sort.col === col
                    ? { col, dir: sort.dir === 'asc' ? 'desc' : 'asc' }
                    : { col, dir: button.dataset.first === 'desc' ? 'desc' : 'asc' };
                try { localStorage.setItem(storeKey, JSON.stringify(sort)); } catch (e) { /* not remembered: fine */ }
                apply();
            });
            apply();
        });
    }

    // ---------------------------------------------------------------------------------------------------
    // Vehicle photo: show the chosen file in place of the current photo before saving.

    function initPhotoPreview(root) {
        $$('img[data-preview-for]', root).forEach((img) => {
            const input = document.getElementById(img.dataset.previewFor);
            if (!input) return;
            input.addEventListener('change', () => {
                const file = input.files[0];
                if (!file || !file.type.startsWith('image/')) return;
                const reader = new FileReader();
                reader.onload = () => { img.src = reader.result; };
                reader.readAsDataURL(file);
                const label = input.closest('label');
                if (label && label.firstChild) label.firstChild.textContent = file.name + ' ';
            });
        });
    }

    function init(root) {
        initVehicles(root);
        initSortTables(root);
        initPhotoPreview(root);
    }

    document.addEventListener('DOMContentLoaded', () => init(document));
})();
