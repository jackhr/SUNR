/*
 * Sun Reef Rentals: the whole site's script. Plain JavaScript, no libraries.
 *   - DatePicker: the pick-up/return date and time pickers (phones get their own built-in picker)
 *   - Dialog:     the pop-up messages ("Incomplete form", "Sending request...")
 *   - the booking flow on /reservation, which keeps the reservation on the server through POST /api/reservation
 *   - the home page search, the contact form, the FAQ, the mobile menu
 */

const STATE = {
    pickUpFP: null,
    returnFP: null,
    emailRegEx: /^(([^<>()[\]\\.,;:\s@\"]+(\.[^<>()[\]\\.,;:\s@\"]+)*)|(\".+\"))@((\[[0-9]{1,3}\.[0-9]{1,3}\.[0-9]{1,3}\.[0-9]{1,3}\])|(([a-zA-Z\-0-9]+\.)+[a-zA-Z]{2,}))$/
};

// ---------------------------------------------------------------------------------------------------------
// Small DOM helpers

const $ = (selector, root = document) => root.querySelector(selector);
const $$ = (selector, root = document) => Array.from(root.querySelectorAll(selector));
const on = (selector, event, handler) => $$(selector).forEach((el) => el.addEventListener(event, handler));

/** Escape text for use inside HTML built in this file. */
function esc(value) {
    return String(value ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
}

function isHidden(el) {
    return el.classList.contains('is-hidden') || getComputedStyle(el).display === 'none';
}

function show(el) {
    el.classList.remove('is-hidden');
    el.style.display = '';
    if (getComputedStyle(el).display === 'none') el.style.display = 'block';
}

function hide(el) {
    el.style.display = 'none';
}

/** Slide an element open or closed (like the old jQuery slideToggle, 400 ms). */
function slideToggle(el, duration = 400) {
    const opening = isHidden(el);
    if (opening) show(el);
    const full = el.scrollHeight;
    el.style.overflow = 'hidden';
    el.style.height = (opening ? 0 : full) + 'px';
    el.getBoundingClientRect(); // start the transition from here
    el.style.transition = `height ${duration}ms ease`;
    el.style.height = (opening ? full : 0) + 'px';
    clearTimeout(el._slideTimer);
    el._slideTimer = setTimeout(() => {
        el.style.transition = el.style.height = el.style.overflow = '';
        if (!opening) hide(el);
    }, duration);
}

async function postJSON(url, data) {
    const response = await fetch(url, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify(data)
    });
    return response.json();
}

const reservationApi = (data) => postJSON('/api/reservation', data);

// ---------------------------------------------------------------------------------------------------------
// Dialog: a small pop-up. Dialog.fire({ icon, title, text, loading, timer, showCancelButton, ... })
// resolves to { isConfirmed } when it closes. A new dialog replaces the one on screen.

const Dialog = {
    current: null,

    fire({ icon = '', title = '', text = '', loading = false, timer = 0, showCancelButton = false,
        confirmButtonText = 'OK', cancelButtonText = 'Cancel' } = {}) {
        this.close(false);
        return new Promise((resolve) => {
            const backdrop = document.createElement('div');
            backdrop.className = 'dialog-backdrop';
            backdrop.innerHTML = `
                <div class="dialog-popup" role="dialog" aria-modal="true" aria-labelledby="dialog-title">
                    ${icon ? `<div class="dialog-icon dialog-icon-${esc(icon)}" aria-hidden="true"></div>` : ''}
                    ${title ? `<h2 class="dialog-title" id="dialog-title">${esc(title)}</h2>` : ''}
                    ${text ? `<div class="dialog-text">${esc(text)}</div>` : ''}
                    <div class="dialog-actions">
                        ${loading ? '<div class="dialog-loader" aria-label="Loading"></div>' : `
                        <button type="button" class="dialog-confirm">${esc(confirmButtonText)}</button>
                        ${showCancelButton ? `<button type="button" class="dialog-cancel">${esc(cancelButtonText)}</button>` : ''}`}
                    </div>
                </div>`;
            document.body.appendChild(backdrop);
            document.body.classList.add('dialog-open');
            requestAnimationFrame(() => backdrop.classList.add('is-shown'));

            const dialog = { backdrop, resolve, timer: null, onKey: null };
            this.current = dialog;
            dialog.onKey = (event) => { if (event.key === 'Escape' && !loading) this.close(false); };
            document.addEventListener('keydown', dialog.onKey);
            backdrop.addEventListener('click', (event) => {
                if (event.target === backdrop && !loading) this.close(false);
            });
            $('.dialog-confirm', backdrop)?.addEventListener('click', () => this.close(true));
            $('.dialog-cancel', backdrop)?.addEventListener('click', () => this.close(false));
            $('.dialog-confirm', backdrop)?.focus();
            if (timer) dialog.timer = setTimeout(() => this.close(false), timer);
        });
    },

    close(isConfirmed) {
        const dialog = this.current;
        if (!dialog) return;
        this.current = null;
        clearTimeout(dialog.timer);
        document.removeEventListener('keydown', dialog.onKey);
        document.body.classList.remove('dialog-open');
        dialog.backdrop.remove();
        dialog.resolve({ isConfirmed });
    }
};

// ---------------------------------------------------------------------------------------------------------
// DatePicker: replaces a text input with a date + time picker (dates from today on).
//   picker.selectedDates[0]  the chosen Date
//   picker.input.value       "2026-12-24 14:30"            (sent to the server)
//   picker.altInput.value    "December 24, 2026 02:30 PM"  (shown to the visitor)

const MONTHS = ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'];
const WEEKDAYS = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'];
const pad = (n) => String(n).padStart(2, '0');
const isPhone = /Android|webOS|iPhone|iPad|iPod|BlackBerry|IEMobile|Opera Mini/i.test(navigator.userAgent);

class DatePicker {
    constructor(input) {
        this.input = input;
        this.selectedDates = [];
        this.minDate = new Date();
        this.minDate.setHours(0, 0, 0, 0);
        this.hour = 12;
        this.minute = 0;

        // The visible input; the original becomes a hidden field holding "Y-m-d H:i".
        this.altInput = document.createElement('input');
        this.altInput.className = input.className + ' form-control input';
        this.altInput.placeholder = input.placeholder;
        this.altInput.type = 'text';
        this.altInput.readOnly = true;
        input.type = 'hidden';
        input.after(this.altInput);

        const initial = this.parse(input.value);
        if (initial) this.setDate(initial);

        if (isPhone) {
            // Phones: use the phone's own date and time picker.
            this.altInput.type = 'hidden';
            this.mobileInput = document.createElement('input');
            this.mobileInput.type = 'datetime-local';
            this.mobileInput.className = input.className + ' flatpickr-mobile';
            this.mobileInput.min = this.minDate.getFullYear() + '-' + pad(this.minDate.getMonth() + 1) + '-' + pad(this.minDate.getDate()) + 'T00:00';
            this.mobileInput.step = '300';
            if (initial) this.mobileInput.value = this.input.value.replace(' ', 'T');
            input.after(this.mobileInput);
            this.mobileInput.addEventListener('change', () => {
                const date = this.mobileInput.value ? new Date(this.mobileInput.value) : null;
                if (date && !isNaN(date)) this.setDate(date);
            });
            return;
        }

        this.view = new Date((initial || new Date()).getFullYear(), (initial || new Date()).getMonth(), 1);
        this.altInput.addEventListener('click', () => this.open());
        this.altInput.addEventListener('focus', () => this.open());
        this.altInput.addEventListener('keydown', (event) => {
            if (event.key === 'Escape') this.close();
            if (event.key === 'Enter' || event.key === ' ') { event.preventDefault(); this.open(); }
        });
        document.addEventListener('mousedown', (event) => {
            if (this.calendar && !this.calendar.contains(event.target) && event.target !== this.altInput) this.close();
        });
        window.addEventListener('resize', () => this.position());
    }

    parse(value) {
        const m = /^(\d{4})-(\d{2})-(\d{2}) (\d{2}):(\d{2})$/.exec(value || '');
        return m ? new Date(+m[1], +m[2] - 1, +m[3], +m[4], +m[5]) : null;
    }

    setDate(date) {
        this.selectedDates = [date];
        this.hour = date.getHours();
        this.minute = date.getMinutes();
        const h12 = this.hour % 12 || 12;
        this.input.value = `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())} ${pad(this.hour)}:${pad(this.minute)}`;
        this.altInput.value = `${MONTHS[date.getMonth()]} ${date.getDate()}, ${date.getFullYear()} ${pad(h12)}:${pad(this.minute)} ${this.hour < 12 ? 'AM' : 'PM'}`;
        this.altInput.dispatchEvent(new Event('change', { bubbles: true }));
    }

    open() {
        if (!this.calendar) {
            this.calendar = document.createElement('div');
            this.calendar.className = 'datepicker';
            this.calendar.addEventListener('mousedown', (event) => {
                if (event.target.tagName !== 'INPUT') event.preventDefault(); // keep focus in the field
            });
            document.body.appendChild(this.calendar);
        }
        this.render();
        this.calendar.classList.add('is-open');
        this.position();
    }

    close() {
        this.calendar?.classList.remove('is-open');
    }

    position() {
        if (!this.calendar?.classList.contains('is-open')) return;
        const box = this.altInput.getBoundingClientRect();
        this.calendar.style.top = (box.bottom + window.scrollY + 2) + 'px';
        this.calendar.style.left = Math.max(4, Math.min(box.left + window.scrollX, document.documentElement.clientWidth - this.calendar.offsetWidth - 4)) + 'px';
    }

    render() {
        const year = this.view.getFullYear();
        const month = this.view.getMonth();
        const selected = this.selectedDates[0];
        const today = new Date();
        const sameDay = (a, b) => a && b && a.getFullYear() === b.getFullYear() && a.getMonth() === b.getMonth() && a.getDate() === b.getDate();
        const canGoBack = new Date(year, month, 1) > this.minDate;

        let days = '';
        const first = new Date(year, month, 1 - new Date(year, month, 1).getDay());
        for (let i = 0; i < 42; i++) {
            const day = new Date(first.getFullYear(), first.getMonth(), first.getDate() + i);
            const classes = ['datepicker-day'];
            if (day.getMonth() !== month) classes.push(day < this.view ? 'is-prev' : 'is-next');
            if (day < this.minDate) classes.push('is-disabled');
            if (sameDay(day, today)) classes.push('is-today');
            if (sameDay(day, selected)) classes.push('is-selected');
            days += `<span class="${classes.join(' ')}" data-date="${day.getFullYear()}-${day.getMonth()}-${day.getDate()}" aria-label="${MONTHS[day.getMonth()]} ${day.getDate()}, ${day.getFullYear()}">${day.getDate()}</span>`;
        }

        const h12 = this.hour % 12 || 12;
        this.calendar.innerHTML = `
            <div class="datepicker-month">
                <span class="datepicker-prev${canGoBack ? '' : ' is-disabled'}" aria-label="Previous month"><svg viewBox="0 0 17 17"><path d="M5.207 8.471l7.146 7.147-0.707 0.707-7.853-7.854 7.854-7.853 0.707 0.707-7.147 7.146z"></path></svg></span>
                <span class="datepicker-title">${MONTHS[month]} <span>${year}</span></span>
                <span class="datepicker-next" aria-label="Next month"><svg viewBox="0 0 17 17"><path d="M13.207 8.472l-7.854 7.854-0.707-0.707 7.146-7.146-7.146-7.148 0.707-0.707 7.854 7.854z"></path></svg></span>
            </div>
            <div class="datepicker-weekdays">${WEEKDAYS.map((d) => `<span>${d}</span>`).join('')}</div>
            <div class="datepicker-days">${days}</div>
            <div class="datepicker-time">
                <input class="datepicker-hour" type="number" min="1" max="12" step="1" value="${pad(h12)}" aria-label="Hour">
                <span class="datepicker-separator">:</span>
                <input class="datepicker-minute" type="number" min="0" max="59" step="5" value="${pad(this.minute)}" aria-label="Minute">
                <span class="datepicker-ampm" title="Click to toggle">${this.hour < 12 ? 'AM' : 'PM'}</span>
            </div>`;

        $('.datepicker-prev', this.calendar).addEventListener('click', () => {
            if (!canGoBack) return;
            this.view = new Date(year, month - 1, 1);
            this.render();
        });
        $('.datepicker-next', this.calendar).addEventListener('click', () => {
            this.view = new Date(year, month + 1, 1);
            this.render();
        });
        $$('.datepicker-day:not(.is-disabled)', this.calendar).forEach((el) => el.addEventListener('click', () => {
            const [y, m, d] = el.dataset.date.split('-').map(Number);
            this.setDate(new Date(y, m, d, this.hour, this.minute));
            this.view = new Date(y, m, 1);
            this.render();
        }));

        const hourInput = $('.datepicker-hour', this.calendar);
        const minuteInput = $('.datepicker-minute', this.calendar);
        const applyTime = () => {
            let h = Math.min(12, Math.max(1, parseInt(hourInput.value, 10) || 12));
            const pm = this.hour >= 12;
            this.hour = (h % 12) + (pm ? 12 : 0);
            this.minute = Math.min(59, Math.max(0, parseInt(minuteInput.value, 10) || 0));
            hourInput.value = pad(h);
            minuteInput.value = pad(this.minute);
            this.applyTimeToSelection();
        };
        hourInput.addEventListener('change', applyTime);
        minuteInput.addEventListener('change', applyTime);
        $('.datepicker-ampm', this.calendar).addEventListener('click', (event) => {
            this.hour = (this.hour + 12) % 24;
            event.currentTarget.textContent = this.hour < 12 ? 'AM' : 'PM';
            this.applyTimeToSelection();
        });
    }

    applyTimeToSelection() {
        const date = this.selectedDates[0];
        if (date) this.setDate(new Date(date.getFullYear(), date.getMonth(), date.getDate(), this.hour, this.minute));
    }
}

// ---------------------------------------------------------------------------------------------------------
// Prices and the summary box (the same rules as app/data/reservations.php)

function makePriceString(rate, days = 1, currency = 'USD') {
    if (!rate) rate = 0;
    if (currency !== 'USD' && currency !== 'EC') currency = 'USD';
    return `$${currency}${parseInt(rate) * days}`;
}

function getAddOnCostForTotalDays(addOn, days = 1, vehicle = undefined) {
    let newCost = Number(addOn.cost);
    if (addOn.name === 'Collision Insurance') {
        newCost = vehicle ? Number(vehicle.insurance) * days : 0;
    }
    return newCost;
}

function getAddOnsSubTotal(reservation) {
    let subTotal = 0;
    if (reservation.add_ons) {
        // The server works out the rental days; use its figure so the totals always match.
        const days = reservation.vehicle && reservation.itinerary ? Number(reservation.itinerary.days) || 1 : 1;
        for (const id in reservation.add_ons) {
            subTotal += getAddOnCostForTotalDays(reservation.add_ons[id], days, reservation.vehicle);
        }
    }
    return subTotal;
}

function dayPrice(reservation) {
    return Number(reservation.discount ? reservation.discount.price_USD : reservation.vehicle.base_price_USD);
}

/** The "Rate" table in every summary box. */
function renderRate(priceDay, days, discounted) {
    const rate = makePriceString(priceDay);
    const subtotal = makePriceString(priceDay, days);
    let rateHTML = esc(rate);
    if (discounted) rateHTML += `<div class="discount-tool-tip">i<div><span>Fixed price:</span><span><b>2</b> days or more: <b>${esc(rate)}</b></span></div></div>`;
    const html = `
        <h6>Rate</h6>
        <table>
            <thead>
                <tr>
                    <th>Day(s)</th>
                    <th>Rate</th>
                    <th>Subtotal</th>
                </tr>
            </thead>
            <tbody>
                <tr>
                    <td>${esc(days)}</td>
                    <td>${rateHTML}</td>
                    <td>${esc(subtotal)}</td>
                </tr>
                <tr>
                    <td colspan="2">Rental Subtotal</td>
                    <td>${esc(subtotal)}</td>
                </tr>
            </tbody>
        </table>`;
    $$('#reservation-summary div.rate.summary').forEach((el) => { el.innerHTML = html; });
}

/** The "Add-ons" table in every summary box. Returns the add-ons' total. */
function renderAddOns(reservation, days) {
    const total = getAddOnsSubTotal(reservation);
    let rows = '';
    for (const id in reservation.add_ons || {}) {
        const addOn = reservation.add_ons[id];
        let rate = addOn.cost;
        let line = `1 x ${addOn.name}`;
        if (addOn.fixed_price !== '1' && addOn.fixed_price !== 1) line += ` for ${days || 1} day(s)`;
        if (addOn.name === 'Collision Insurance') rate = reservation.vehicle ? reservation.vehicle.insurance : 0;
        rows += `
            <tr data-id="${esc(addOn.id)}">
                <td>${esc(line)}</td>
                <td>${esc(makePriceString(rate))}</td>
                <td>${esc(makePriceString(getAddOnCostForTotalDays(addOn, days, reservation.vehicle)))}</td>
            </tr>`;
    }
    const html = rows ? `
        <h6>Add-ons</h6>
        <table>
            <thead>
                <tr>
                    <th>Name</th>
                    <th>Rate</th>
                    <th>Subtotal</th>
                </tr>
            </thead>
            <tbody>
                ${rows}
                <tr>
                    <td>Add-ons Subtotal</td>
                    <td></td>
                    <td>${esc(makePriceString(total))}</td>
                </tr>
            </tbody>
        </table>` : `
        <h6>Add-ons</h6>
        <div><span>--</span><span>--</span><span>--</span></div>`;
    $$('#reservation-summary div.add-ons.summary').forEach((el) => { el.innerHTML = html; });
    return total;
}

function renderTotal(amount) {
    $$('#reservation-summary .estimated-total span:last-child').forEach((el) => { el.textContent = makePriceString(amount); });
}

function goToAddOns() {
    $$('.booking-flow-section').forEach(hide);
    show($('#vehicle-add-ons'));
}

// ---------------------------------------------------------------------------------------------------------
// Form checks

function handleInvalidFormData(data, section) {
    let text;
    let elements = [];
    const field = (selector) => $$(selector);

    if (section === 'itinerary') {
        if (data.pickUpLocation === 'Choose Office' || !data.pickUpLocation) {
            text = 'Please select a pick up location.';
            elements = field('.custom-select.pick-up');
        } else if (!data.pickUpDate.date) {
            text = 'Please select a pick up date.';
            elements = field('#pick-up-flatpickr + input');
        } else if (!isWithinBusinessHours(data.pickUpDate.date)) {
            text = 'Pick up time must be between 8am and 6pm.';
            elements = field('#pick-up-flatpickr + input');
        } else if (!data.returnToSameLocation.checked && (data.returnLocation === 'Choose Office' || !data.returnLocation)) {
            text = 'Please select a return location.';
            elements = field('.custom-select.return');
        } else if (!data.returnDate.date) {
            text = 'Please select a return date.';
            elements = field('#return-flatpickr + input');
        } else if (!isWithinBusinessHours(data.returnDate.date)) {
            text = 'Return time must be between 8am and 6pm.';
            elements = field('#return-flatpickr + input');
        } else if (pickUpDateIsSameAsReturnDate(data)) {
            text = 'You cannot pick up and return the car on the same day.';
            elements = field('#pick-up-flatpickr + input, #return-flatpickr + input');
        } else if (pickUpDateIsAfterReturnDate(data)) {
            text = 'You have to return the car at least one day after pick up.';
            elements = field('#pick-up-flatpickr + input, #return-flatpickr + input');
        }
    } else if (section === 'final_details') {
        const input = (name) => field(`#final-details-form input[name="${name}"]`);
        if (data['first-name'] === '') {
            text = 'Please enter your first name.'; elements = input('first-name');
        } else if (data['last-name'] === '') {
            text = 'Please enter your last name.'; elements = input('last-name');
        } else if (data['country-region'] === '') {
            text = 'Please enter your country or region.'; elements = input('country-region');
        } else if (data.street === '') {
            text = 'Please enter your street address.'; elements = input('street');
        } else if (data['town-city'] === '') {
            text = 'Please enter your town or city.'; elements = input('town-city');
        } else if (data.phone === '') {
            text = 'Please enter your phone number.'; elements = input('phone');
        } else if (data.email === '') {
            text = 'Please enter your email address.'; elements = input('email');
        } else if (!STATE.emailRegEx.test(data.email)) {
            text = 'Please enter a valid email address.'; elements = input('email');
        }
    } else if (section === 'contact') {
        if (data.name === '') {
            text = 'Please enter your name.'; elements = field('#contact-form-section input[name="name"]');
        } else if (data.email === '') {
            text = 'Please enter your email address.'; elements = field('#contact-form-section input[name="email"]');
        } else if (!STATE.emailRegEx.test(data.email)) {
            text = 'Please enter a valid email address.'; elements = field('#contact-form-section input[name="email"]');
        } else if (data.message === '') {
            text = 'Please enter your message.'; elements = field('#contact-form-section textarea[name="message"]');
        }
    }

    if (text) {
        Dialog.fire({ text, title: 'Incomplete form', icon: 'warning', confirmButtonText: 'Ok' });
        elements.forEach((el) => el.classList.add('form-error'));
    }
    return !text;
}

function isWithinBusinessHours(date) {
    date = (typeof date === 'string') ? new Date(date) : date;
    const hour = date?.getHours?.();
    return hour >= 8 && hour <= 18;
}

function pickUpDateIsSameAsReturnDate(data) {
    const pickUpDay = getDayFromDate(data.pickUpDate.altValue);
    const returnDay = getDayFromDate(data.returnDate.altValue);
    return pickUpDay === returnDay && (data.pickUpDate.ts + 86400000 > data.returnDate.ts); // could be same day but different month
}

function pickUpDateIsAfterReturnDate(data) {
    return data.pickUpDate.ts > data.returnDate.ts;
}

function getDayFromDate(dateStr) {
    // dateStr = "April 24, 2024 10:00 AM"
    if (!dateStr) return;
    return Number(dateStr.split(',')[0].split(' ')[1]);
}

/** The itinerary form (home page or step 1), as the server expects it. */
function readItinerary(root) {
    const returnToSameLocation = $('#return-to-same-location').checked;
    const pickUpLocation = $(`${root} .pick-up .custom-select-options span.selected`)?.textContent ?? '';
    const date = (picker) => ({
        date: picker.selectedDates[0] ? picker.selectedDates[0].toISOString() : '',
        ts: picker.selectedDates[0]?.getTime?.(),
        value: picker.input.value,
        altValue: picker.altInput.value
    });
    return {
        action: 'itinerary',
        pickUpLocation,
        returnLocation: returnToSameLocation ? pickUpLocation : ($(`${root} .return .custom-select-options span.selected`)?.textContent ?? ''),
        returnToSameLocation: { checked: returnToSameLocation, value: returnToSameLocation ? 'on' : 'off' },
        pickUpDate: date(STATE.pickUpFP),
        returnDate: date(STATE.returnFP),
        step: 2
    };
}

// ---------------------------------------------------------------------------------------------------------
// Page behaviour

document.addEventListener('DOMContentLoaded', () => {
    const pickUpInput = $('#pick-up-flatpickr');
    const returnInput = $('#return-flatpickr');
    if (pickUpInput) STATE.pickUpFP = new DatePicker(pickUpInput);
    if (returnInput) STATE.returnFP = new DatePicker(returnInput);

    // "Return to the same location" checkbox
    on('.checkbox-container', 'click', function () {
        const checkbox = $('input', this);
        checkbox.checked = !checkbox.checked;
        const onReservationPage = document.body.id === 'reservation-page';
        $$('.custom-select.return').forEach((select) => slideToggle(onReservationPage ? select.parentElement : select));
    });

    // Pick-up / return office drop-downs
    on('.custom-select', 'click', function () {
        $$('.custom-select').forEach((el) => el.classList.remove('active'));
        this.classList.add('active');
        document.documentElement.classList.add('viewing-custom-select-options');
    });
    on('.custom-select-options span', 'click', function (event) {
        event.stopPropagation();
        document.documentElement.classList.remove('viewing-custom-select-options');
        $$('span', this.parentElement).forEach((el) => el.classList.remove('selected'));
        this.classList.add('selected');
        $$('.custom-select.active > span').forEach((el) => { el.textContent = this.textContent; });
        $$('.custom-select').forEach((el) => el.classList.remove('active'));
    });

    on('body .overlay', 'click', () => {
        document.documentElement.classList.remove('viewing-custom-select-options', 'viewing-hamburger-menu');
    });

    // Home page: "Find a Vehicle" → /reservation with the itinerary
    on('#intro-section form', 'submit', (event) => {
        event.preventDefault();
        $$('.form-input').forEach((el) => el.classList.remove('form-error'));

        const data = readItinerary('#intro-section');
        if (!handleInvalidFormData(data, 'itinerary')) return;

        const params = new URLSearchParams();
        params.set('itinerary[pickUpLocation]', data.pickUpLocation);
        params.set('itinerary[returnLocation]', data.returnLocation);
        params.set('itinerary[returnToSameLocation][checked]', data.returnToSameLocation.checked ? '1' : '0');
        params.set('itinerary[returnToSameLocation][value]', data.returnToSameLocation.value);
        for (const which of ['pickUpDate', 'returnDate']) {
            for (const key of ['date', 'ts', 'value', 'altValue']) params.set(`itinerary[${which}][${key}]`, data[which][key]);
        }
        params.set('step', '2');
        location.href = '/reservation?' + params.toString();
    });

    // FAQ
    on('.faq', 'click', function () {
        this.classList.toggle('open');
        slideToggle($('.faq-answer', this));
    });

    // Booking steps 1 · 2 · 3
    on('.reservation-step', 'click', async function () {
        if (this.classList.contains('active')) return;
        const step = Number(this.dataset.step);
        $$('.reservation-step').forEach((el) => el.classList.remove('active'));
        this.classList.add('active');
        const goToFirstStep = () => {
            $$('.booking-flow-section').forEach(hide);
            const section = $(`section[data-step="${step}"]`);
            if (section) show(section);
        };
        if (step === 2) {
            const reservation = await reservationApi({ action: 'get_reservation' });
            if (reservation.vehicle) return goToAddOns();
        }
        goToFirstStep();
    });

    // Step 2: choose a vehicle
    on('.vehicle-container .continue-btn', 'click', async function () {
        const vehicleContainer = this.closest('.vehicle-container');
        const name = $('.vehicle-name', vehicleContainer).textContent;
        const imgSrc = $(':scope > img', vehicleContainer).getAttribute('src');
        const reservation = await reservationApi({ action: 'vehicle', id: vehicleContainer.dataset.vehicleId });

        await Dialog.fire({ title: `Choosing ${name} (${reservation.vehicle.type})...`, timer: 1500, loading: true });

        $$('.vehicle-container').forEach((el) => el.classList.remove('active'));
        vehicleContainer.classList.add('active');
        $('.continue-btn', vehicleContainer).textContent = 'CONTINUE';

        const insuranceStr = `$${reservation.vehicle.insurance}/day`;
        $$('.reservation-step.vehicle-add-on .body > div:first-child h6, #reservation-summary > h5').forEach((el) => { el.textContent = name; });
        $$('.reservation-step.vehicle-add-on .body > div:first-child p, #reservation-summary > h6').forEach((el) => {
            el.textContent = `${reservation.vehicle.type} - USD${insuranceStr} Insurance`;
        });
        $$('.add-on-container[data-add-on-name="Collision Insurance"] h2').forEach((el) => { el.textContent = `Collision Insurance - ${insuranceStr}`; });
        $$('#reservation-summary div.car.summary').forEach((el) => { el.innerHTML = `<img src="${esc(imgSrc)}" alt="${esc(name)}">`; });

        const priceDay = dayPrice(reservation);
        const days = reservation.itinerary ? reservation.itinerary.days : 1;
        renderRate(priceDay, days, !!reservation.discount);
        const addOnsTotal = getAddOnsSubTotal(reservation);
        if (reservation.add_ons) renderAddOns(reservation, reservation.itinerary?.days);
        renderTotal(addOnsTotal + parseInt(priceDay) * days);
        goToAddOns();
    });

    on('.more-add-on-info', 'click', function () {
        const container = this.closest('.add-on-container');
        container.classList.toggle('viewing-info');
        slideToggle($(':scope > p', container));
    });

    // Step 2: add or remove an add-on
    on('.add-on-btn', 'click', async function () {
        const button = this;
        const added = button.classList.contains('added');
        const reservation = await reservationApi({
            action: added ? 'remove_add_on' : 'add_add_on',
            id: button.closest('.add-on-container').dataset.id
        });

        const days = reservation.itinerary ? reservation.itinerary.days : 1;
        const addOnsTotal = renderAddOns(reservation, days);
        let spans = '';
        let count = 0;
        for (const id in reservation.add_ons || {}) {
            const addOn = reservation.add_ons[id];
            spans += `${count++ > 0 ? ', ' : ''}<span data-id="${esc(addOn.id)}">${esc(addOn.abbr)}</span>`;
        }
        $$('.reservation-step.vehicle-add-on .body > div:last-child p').forEach((el) => { el.innerHTML = spans || '--'; });
        if (reservation.vehicle) renderTotal(addOnsTotal + parseInt(dayPrice(reservation)) * days);

        if (added) {
            button.classList.remove('added');
            button.classList.add('show-removed');
            setTimeout(() => button.classList.remove('show-removed'), 1000);
        } else {
            button.classList.add('added', 'show-added');
            setTimeout(() => button.classList.remove('show-added'), 1000);
        }
    });

    on('.change-car-btn, .car.summary > div', 'click', () => {
        $$('.reservation-step').forEach((el) => el.classList.remove('active'));
        $('.reservation-step.vehicle-add-on')?.classList.add('active');
        $$('.booking-flow-section').forEach(hide);
        show($('#vehicle-selection-section'));
    });

    on('#vehicle-add-ons .continue-btn:not(.change-car-btn)', 'click', () => {
        $(".reservation-step[data-step='3'] .header")?.click();
    });

    // Step 1: save the itinerary and move on
    on('#itinerary-section .continue-btn:not(.change-car-btn)', 'click', async () => {
        $$('.form-input').forEach((el) => el.classList.remove('form-error'));
        const data = readItinerary('.reservation-flow-container');
        if (!handleInvalidFormData(data, 'itinerary')) return;

        const reservation = await reservationApi(data);
        $$('.reservation-step.itinerary .body > div:first-child p').forEach((el) => { el.textContent = `${data.pickUpLocation} - ${data.pickUpDate.altValue}`; });
        $$('.reservation-step.itinerary .body > div:last-child p').forEach((el) => { el.textContent = `${data.returnLocation} - ${data.returnDate.altValue}`; });

        await Dialog.fire({ title: 'Setting Itinerary...', timer: 1000, loading: true });
        $('.reservation-step.vehicle-add-on .header')?.click();

        if (reservation.vehicle) {
            const priceDay = dayPrice(reservation);
            const days = reservation.itinerary.days;
            renderRate(priceDay, days, !!reservation.discount);
            const addOnsTotal = getAddOnsSubTotal(reservation);
            if (reservation.add_ons) renderAddOns(reservation, days);
            renderTotal(addOnsTotal + parseInt(priceDay) * days);
            goToAddOns();
        }
    });

    on('.form-input', 'focus', function () { this.classList.remove('form-error'); });
    ['change', 'input', 'click'].forEach((type) => on('.form-input', type, function () { this.classList.remove('form-error'); }));

    on('.reset-data', 'click', async () => {
        const response = await Dialog.fire({
            icon: 'warning',
            title: 'Are you sure you want to reset the form?',
            showCancelButton: true,
            confirmButtonText: 'Yes',
            cancelButtonText: 'No'
        });
        if (response.isConfirmed) {
            await reservationApi({ action: 'reset_reservation' });
            location.href = '/reservation';
        }
    });

    on('#hamburger-button', 'click', () => document.documentElement.classList.add('viewing-hamburger-menu'));
    on('#close-hamburger', 'click', () => document.documentElement.classList.remove('viewing-hamburger-menu'));

    // Step 3: send the booking request
    on('#final-details-form .continue-btn', 'click', async () => {
        const value = (name) => $(`#final-details-form input[name="${name}"]`).value;
        const data = {
            'hotel': value('hotel'),
            'first-name': value('first-name'),
            'last-name': value('last-name'),
            'driver-license': value('driver-license'),
            'country-region': value('country-region'),
            'street': value('street'),
            'town-city': value('town-city'),
            'state-county': value('state-county'),
            'phone': value('phone'),
            'email': value('email'),
            'h826r2whj4fi_cjz8jxs2zuwahhhk6': ''
        };
        if (!handleInvalidFormData(data, 'final_details')) return;

        const reservation = await reservationApi({ action: 'get_reservation' });
        if (!reservation.itinerary) {
            Dialog.fire({ icon: 'warning', title: 'Incomplete Booking', text: 'Please complete the itinerary section of the booking before submitting.' });
            return $('.reservation-step.itinerary').click();
        }
        if (!reservation.vehicle) {
            Dialog.fire({ icon: 'warning', title: 'Incomplete Booking', text: 'Please complete the vehicle selection section of the booking before submitting.' });
            return $('.reservation-step.vehicle-add-on').click();
        }

        Dialog.fire({ title: 'Sending request...', loading: true });
        let result;
        try {
            result = await postJSON('/api/reservation/send', data);
        } catch (e) {
            result = { success: false, message: 'Sorry, something went wrong. Please try again or call us.' };
        }
        if (result.success) {
            location.href = '/confirmation?key=' + encodeURIComponent(result.data.key);
        } else {
            Dialog.fire({ title: 'Error', text: result.message, icon: 'error', confirmButtonText: 'Ok' });
        }
    });

    // Contact form
    on('#contact-form-section form', 'submit', async (event) => {
        event.preventDefault();
        const data = {
            'name': $('#contact-form-section input[name="name"]').value,
            'email': $('#contact-form-section input[name="email"]').value,
            'message': $('#contact-form-section textarea[name="message"]').value,
            'h826r2whj4fi_cjz8jxs2zuwahhhk6': ''
        };
        if (!handleInvalidFormData(data, 'contact')) return;

        Dialog.fire({ title: 'Submitting form...', loading: true });
        let result;
        try {
            result = await postJSON('/api/contact', data);
        } catch (e) {
            result = { success: false, message: 'Sorry, the message could not be sent. Please call or email us instead.' };
        }
        Dialog.fire(result.success
            ? { title: 'Success', text: 'Your message has been sent successfully.', icon: 'success' }
            : { title: 'Error', text: result.message, icon: 'error' });
    });
});
