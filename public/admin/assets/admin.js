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
        busy = true;
        const data = new FormData(form);
        if (submitter && submitter.name) data.append(submitter.name, submitter.value);
        form.setAttribute('aria-busy', 'true');
        if (submitter) submitter.disabled = true;
        const scroll = window.scrollY;
        const focusKey = document.activeElement?.closest('[data-id]')?.dataset.id;

        try {
            const response = await fetch(form.action, { method: 'POST', body: data, credentials: 'same-origin' });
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
            window.scrollTo(0, sameUrl ? scroll : 0);
            if (focusKey) $(`[data-id="${CSS.escape(focusKey)}"] .drag-handle`)?.focus({ preventScroll: true });
        } catch (error) {
            toast('Could not reach the server. Check your connection and try again.', 'error');
        } finally {
            busy = false;
            form.removeAttribute('aria-busy');
            if (submitter && submitter.isConnected) submitter.disabled = false;
        }
    }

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
    // Home page lineup: drag by the handle (mouse, pen or touch), or arrow keys on the handle. Each change
    // posts the new order through the hidden #lineup-order form, which saves in the background.

    function initLineup(root) {
        const list = $('[data-lineup]', root);
        const form = $('[data-lineup-form]', root);
        if (!list || !form) return;

        const items = () => $$('.lineup-item', list);
        const order = () => items().map((li) => li.dataset.id);
        const renumber = () => items().forEach((li, i) => { $('.lineup-pos', li).textContent = i + 1; });

        let saveTimer = null;
        const save = (before) => {
            if (order().join() === before.join()) return;
            clearTimeout(saveTimer);
            saveTimer = setTimeout(() => {
                $$('input[name="order[]"]', form).forEach((input) => input.remove());
                order().forEach((id) => {
                    const input = document.createElement('input');
                    input.type = 'hidden';
                    input.name = 'order[]';
                    input.value = id;
                    form.append(input);
                });
                list.classList.add('is-saving');
                form.requestSubmit();
            }, 400);
        };

        list.addEventListener('pointerdown', (event) => {
            const handle = event.target.closest('.drag-handle');
            if (!handle || event.button !== 0) return;
            const item = handle.closest('.lineup-item');
            const before = order();
            event.preventDefault();
            // Listen on the window, not the handle: moving the row in the page cancels any pointer capture.
            item.classList.add('is-dragging');
            document.body.classList.add('is-dragging');

            const move = (e) => {
                if (e.pointerId !== event.pointerId) return;
                // Put the dragged item before the first other item whose middle is below the pointer.
                const others = items().filter((li) => li !== item);
                const next = others.find((li) => {
                    const box = li.getBoundingClientRect();
                    return e.clientY < box.top + box.height / 2;
                });
                if (next) {
                    if (item.nextElementSibling !== next) list.insertBefore(item, next);
                } else if (list.lastElementChild !== item) {
                    list.append(item);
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

        list.addEventListener('keydown', (event) => {
            const handle = event.target.closest('.drag-handle');
            if (!handle || (event.key !== 'ArrowUp' && event.key !== 'ArrowDown')) return;
            event.preventDefault();
            const item = handle.closest('.lineup-item');
            const before = order();
            if (event.key === 'ArrowUp' && item.previousElementSibling) list.insertBefore(item, item.previousElementSibling);
            if (event.key === 'ArrowDown' && item.nextElementSibling) list.insertBefore(item.nextElementSibling, item);
            renumber();
            handle.focus();
            save(before);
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
        initLineup(root);
        initPhotoPreview(root);
    }

    document.addEventListener('DOMContentLoaded', () => init(document));
})();
