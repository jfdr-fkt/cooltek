/*
 * Cooltek front-end behaviour, written in plain JavaScript (no frameworks or CDNs)
 * so the site can run under a strict Content Security Policy.
 *
 * Every page works without JavaScript; these scripts only make forms easier to use.
 * The server validates everything again.
 */

/* Lets the layouts preload the self-hosted font with Vite::asset() (the file stays in our own domain). */
import.meta.glob('../fonts/*.woff2');

const COOKIE_NOTICE_KEY = 'cooltek_cookie_notice_v1';

/*
 * Messages this script writes, in the page's language: the layouts put the translations in
 * <script type="application/json" id="cooltek-text"> (App\Support\ScriptText lists the English
 * originals). English pages have none, so the text below is shown as written. :name is filled from vars.
 */
const TEXT = (() => {
    try {
        return JSON.parse(document.getElementById('cooltek-text')?.textContent || '{}');
    } catch {
        return {};
    }
})();
const t = (text, vars = {}) => (TEXT[text] ?? text).replace(/:([a-z]+)/g, (match, name) => (name in vars ? String(vars[name]) : match));

/* The decelerating curve of the CSS (--ease-soft), for movements started from here. */
const EASE_SOFT = 'cubic-bezier(0.22, 1, 0.36, 1)';

/* "Reduce motion" in the phone's settings: things change at once, nothing moves. */
const calm = () => window.matchMedia('(prefers-reduced-motion: reduce)').matches;

/* Calm motion (initMotionCheck): this phone drops frames, so the bigger movements are left out. */
const calmMotion = () => document.documentElement.classList.contains('calm-motion');

/*
 * Shows or hides a block of the form (a hint, an extra field). One that appears after a tap eases in;
 * on page load (smooth = false) it simply rises in with the rest of the page.
 */
const setShown = (element, shown, smooth = true) => {
    if (!element || element.hidden === !shown) return;
    element.hidden = !shown;
    if (shown && smooth && !calm()) {
        element.animate([{ opacity: 0, transform: 'translateY(6px)' }, { opacity: 1, transform: 'none' }], { duration: 240, easing: EASE_SOFT });
    }
};

function initCookieNotice() {
    const notice = document.getElementById('cookie-notice');
    if (!notice) return;

    let dismissed = false;
    try {
        dismissed = window.localStorage.getItem(COOKIE_NOTICE_KEY) === 'ok';
    } catch {
        // Storage blocked: show the notice every time; nothing else breaks.
    }

    if (!dismissed) notice.hidden = false;

    notice.querySelector('[data-dismiss]')?.addEventListener('click', () => {
        try {
            window.localStorage.setItem(COOKIE_NOTICE_KEY, 'ok');
        } catch {
            /* ignore */
        }
        if (calm()) {
            notice.hidden = true;
            return;
        }
        // It slips away downwards, the way it came in.
        const away = notice.animate([{ opacity: 0, transform: 'translateY(12px)' }], { duration: 200, easing: 'ease-in', fill: 'forwards' });
        away.finished.then(() => {
            notice.hidden = true;
            away.cancel();
        });
    });
}

/* Language button (partials/language-switch): closes on a tap outside it, or Escape, like other menus. */
function initLanguageMenu() {
    const menus = [...document.querySelectorAll('[data-lang-menu]')];
    if (!menus.length) return;
    document.addEventListener('click', (event) => {
        menus.forEach((menu) => {
            if (menu.open && !menu.contains(event.target)) menu.open = false;
        });
    });
    document.addEventListener('keydown', (event) => {
        if (event.key !== 'Escape') return;
        menus.filter((menu) => menu.open).forEach((menu) => {
            menu.open = false;
            menu.querySelector('summary')?.focus();
        });
    });
}

/*
 * "Not sure what you need?" on the booking page (components/service-helper). The suggestion's
 * button ticks that service in the list, as the person's own tap would, then closes the helper
 * and shows the ticked service. The home page links to /book#not-sure, which opens it.
 */
function initServiceHelper() {
    const helper = document.querySelector('[data-service-helper]');
    if (!helper) return;
    if (location.hash === '#not-sure') helper.open = true;
    helper.addEventListener('click', (event) => {
        const button = event.target.closest('[data-helper-pick]');
        const box = button && document.getElementById('service-' + button.dataset.helperPick);
        if (!box) return;
        if (!box.checked) {
            box.checked = true;
            box.dispatchEvent(new Event('change', { bubbles: true }));
        }
        helper.open = false;
        box.focus({ preventScroll: true, focusVisible: true });
        box.nextElementSibling?.scrollIntoView({ block: 'center', behavior: calm() ? 'instant' : 'smooth' });
    });
}

/*
 * "Pin my house on the map" (components/location-pin). The map and its library are fetched the first
 * time it is opened (pin-map.js), so the booking page stays as light as before for everyone else.
 */
function initPinPickers() {
    document.querySelectorAll('[data-pin-picker]').forEach((picker) => {
        const button = picker.querySelector('[data-pin-open]');
        const label = picker.querySelector('[data-pin-open-label]');
        const panel = picker.querySelector('[data-pin-panel]');
        let map = null;

        button.addEventListener('click', () => {
            const opening = panel.hidden;
            panel.hidden = !opening;
            button.setAttribute('aria-expanded', String(opening));
            label.textContent = opening ? picker.dataset.textClose : picker.dataset.pinned === '1' ? picker.dataset.textChange : picker.dataset.textOpen;
            if (!opening) return;

            if (map) {
                // The panel was hidden, so the map measures itself again.
                map.then((loaded) => loaded?.invalidateSize());
                return;
            }
            map = import('./pin-map.js')
                .then(({ createPinMap }) => createPinMap(picker))
                .catch(() => {
                    picker.querySelector('[data-pin-status]').textContent = picker.dataset.textFailed;
                    map = null;
                    return null;
                });
        });
    });
}

const THEME_KEY = 'cooltek_theme';

/*
 * Light/dark switch in the header. Until the person taps it, the page follows the phone's own
 * setting (partials/js-flag applies it before the page is drawn). A tap saves the choice in this
 * browser only (localStorage: no cookie, never sent to the server).
 */
function initThemeToggle() {
    const buttons = [...document.querySelectorAll('[data-theme-toggle]')];
    if (!buttons.length) return;

    const root = document.documentElement;
    const meta = document.querySelector('meta[name="theme-color"]');
    const phoneIsDark = window.matchMedia('(prefers-color-scheme: dark)');

    const saved = () => {
        try {
            return window.localStorage.getItem(THEME_KEY);
        } catch {
            return null;
        }
    };
    const wantsDark = () => {
        const choice = saved();
        return choice === 'dark' || (choice !== 'light' && phoneIsDark.matches);
    };

    const apply = (dark) => {
        if (root.classList.contains('dark') !== dark) {
            // Every colour changes in the same frame, so no button or border fades in behind the rest
            // (.theme-instant in app.css turns transitions off while the new colours are worked out).
            root.classList.add('theme-instant');
            root.classList.toggle('dark', dark);
            void root.offsetWidth;
            root.classList.remove('theme-instant');
        }
        if (meta?.dataset.dark) meta.content = dark ? meta.dataset.dark : meta.dataset.light;
        buttons.forEach((button) => button.setAttribute('aria-pressed', String(dark)));
    };

    // The latest choice. Quick taps count even before the page has caught up with the one before.
    let wanted = root.classList.contains('dark');
    let running = null;

    /*
     * The new colours spread out in a circle from the switch (drawn by the CSS, see theme-circle in
     * app.css). Instant instead with "reduce motion", or for a tap while a circle is still spreading
     * (quick taps never queue up page snapshots).
     */
    const switchTo = (button) => {
        const interrupted = running !== null;
        running?.skipTransition();

        if (calm() || calmMotion() || interrupted || typeof document.startViewTransition !== 'function') {
            apply(wanted);
            return;
        }

        // In percentages of the screen, not px: see theme-circle in app.css. A circle's radius in % is
        // measured against the screen's diagonal divided by √2.
        const box = button.getBoundingClientRect();
        const width = window.innerWidth;
        const height = window.innerHeight;
        const x = box.left + box.width / 2;
        const y = box.top + box.height / 2;
        const radius = Math.hypot(Math.max(x, width - x), Math.max(y, height - y));
        const percent = (value, of) => `${((value / of) * 100).toFixed(2)}%`;

        root.style.setProperty('--switch-x', percent(x, width));
        root.style.setProperty('--switch-y', percent(y, height));
        root.style.setProperty('--switch-r', percent(radius + 1, Math.hypot(width, height) / Math.SQRT2));
        root.classList.add('theme-switching');
        const transition = document.startViewTransition(() => apply(wanted));
        running = transition;
        // A quick tap cuts the circle short; that is expected, not an error.
        transition.ready.catch(() => {});
        const done = () => {
            if (running !== transition) return;
            running = null;
            root.classList.remove('theme-switching');
        };
        transition.finished.then(done, done);
    };

    /*
     * While the circle is drawn the browser shows a still picture of the page, so a tap lands on
     * the page itself instead of the switch. A tap inside the switch's box is passed on to it.
     */
    document.addEventListener(
        'click',
        (event) => {
            if (!running || event.target !== root) return;
            const tapped = buttons.find((button) => {
                const box = button.getBoundingClientRect();
                return event.clientX >= box.left && event.clientX <= box.right && event.clientY >= box.top && event.clientY <= box.bottom;
            });
            if (tapped) {
                event.stopPropagation();
                tapped.click();
            }
        },
        true,
    );

    buttons.forEach((button) => {
        button.addEventListener('click', () => {
            wanted = !wanted;
            try {
                window.localStorage.setItem(THEME_KEY, wanted ? 'dark' : 'light');
            } catch {
                /* Storage blocked: the switch still works on this page. */
            }
            switchTo(button);
        });
    });

    // Keep in step with the phone's setting (until a choice is made), other tabs, and the Back button.
    const follow = () => {
        wanted = wantsDark();
        apply(wanted);
    };
    phoneIsDark.addEventListener('change', follow);
    window.addEventListener('storage', (event) => {
        if (event.key === THEME_KEY) follow();
    });
    window.addEventListener('pageshow', (event) => {
        if (event.persisted) follow();
    });

    apply(wanted);
}

/*
 * Booking wizard: shows one step at a time (What → When → Your details).
 * Without JavaScript all steps are shown as one form.
 */
function initWizard() {
    const form = document.querySelector('[data-wizard]');
    if (!form) return;

    const steps = [...form.querySelectorAll('[data-step]')];
    const bar = document.querySelector('[data-progress]');
    const counter = document.querySelector('[data-step-counter]');
    let current = 0;
    let switching = false;

    const show = (index, focus = true) => {
        const target = Math.max(0, Math.min(index, steps.length - 1));
        if (switching) return;

        const swap = () => {
            // The CSS slides the new step in from the side it comes from.
            form.dataset.animate = target < current ? 'back' : 'forward';
            current = target;
            steps.forEach((step, i) => step.classList.toggle('is-active', i === current));

            if (bar) bar.style.width = `${((current + 1) / steps.length) * 100}%`;
            if (counter) counter.textContent = t('Step :step of :total', { step: current + 1, total: steps.length });

            fillSummary();

            if (focus) {
                const heading = steps[current].querySelector('h2');
                heading?.focus({ preventScroll: true });
                window.scrollTo({ top: 0, behavior: calm() ? 'auto' : 'smooth' });
            }
        };

        if (!focus || target === current || calm()) {
            swap();
            return;
        }

        // The step on screen first slips out towards the side it is leaving by.
        switching = true;
        const away = steps[current].animate([{ opacity: 0, transform: `translateX(${target < current ? 16 : -16}px)` }], {
            duration: 140,
            easing: 'cubic-bezier(0.4, 0, 1, 1)',
            fill: 'forwards',
        });
        const done = () => {
            swap();
            away.cancel();
            switching = false;
        };
        away.finished.then(done, done);
    };

    /* Native validation of the fields in the visible step only. */
    const stepIsValid = (step) => {
        const fields = [...step.querySelectorAll('input, select, textarea')].filter((f) => !f.disabled && f.type !== 'hidden');
        for (const field of fields) {
            if (!field.checkValidity()) {
                field.reportValidity();
                return false;
            }
        }
        return true;
    };

    /* Same words as Booking::servicesLabel() in PHP. */
    const fillSummary = () => {
        const services = [...form.querySelectorAll('input[name="services[]"]:checked')];
        const area = form.querySelector('input[name="area_id"]:checked');
        const day = form.querySelector('input[name="preferred_date"]:checked');
        const units = (service) => {
            const count = Number(form.querySelector(`[name="units[${service.value}]"]`)?.value || 1);
            return `${count} ${count === 1 ? 'unit' : 'units'}`;
        };

        const set = (key, value) => {
            form.querySelectorAll(`[data-summary="${key}"]`).forEach((el) => {
                el.textContent = value;
            });
        };

        set(
            'services',
            services.length === 1
                ? `${services[0].dataset.name} · ${units(services[0])}`
                : services.map((service) => `${service.dataset.name} ${units(service)}`).join(' + '),
        );
        set('area', area ? area.dataset.name : '');
        set('day', day ? day.dataset.long : '');
    };

    form.addEventListener('click', (event) => {
        const next = event.target.closest('[data-next]');
        const back = event.target.closest('[data-back]');
        const jump = event.target.closest('[data-goto]');

        if (next) {
            event.preventDefault();
            if (stepIsValid(steps[current])) show(current + 1);
        } else if (back) {
            event.preventDefault();
            show(current - 1);
        } else if (jump) {
            event.preventDefault();
            show(Number(jump.dataset.goto));
        }
    });

    // After a server-side error, open the first step that has a problem.
    const firstWithError = steps.findIndex((step) => step.querySelector('.field-error, [aria-invalid="true"]'));
    show(firstWithError === -1 ? 0 : firstWithError, false);
    // The first step is already in place when the page opens; only later changes slide.
    delete form.dataset.animate;
}

/* Same words as DayLevel::shortLabel() in PHP. Customers see no word on a normal day, only on days that need a warning. */
const SHORT_LEVELS = { open: '', full: t('Full'), closed: t('Closed') };

/* From least to most limiting, as DayLevel::worst() in PHP. */
const LEVEL_ORDER = ['open', 'full', 'closed'];

/*
 * The services of one visit, each with its own number of units (x-service-picker). The units of a
 * ticked service are switched on, those of the others off (so they are not sent), and at least one
 * service must be ticked.
 */
function initServicePickers() {
    document.querySelectorAll('[data-service-picker]').forEach((picker) => {
        const boxes = [...picker.querySelectorAll('input[name="services[]"]')];

        const syncUnits = (box, smooth) => {
            const row = picker.querySelector(`[data-units-for="${box.value}"]`);
            if (!row) return;
            row.querySelectorAll('input, button').forEach((control) => {
                control.disabled = !box.checked;
            });
            if (box.checked && smooth && !calm()) {
                row.animate([{ opacity: 0, transform: 'translateY(-4px)' }, { opacity: 1, transform: 'none' }], { duration: 220, easing: EASE_SOFT });
            }
        };

        const requireOne = () => {
            boxes[0]?.setCustomValidity(boxes.some((box) => box.checked) ? '' : t('Pick at least one service.'));
        };

        picker.addEventListener('change', (event) => {
            if (!boxes.includes(event.target)) return;
            syncUnits(event.target, true);
            requireOne();
        });

        boxes.forEach((box) => syncUnits(box, false));
        requireOne();
    });
}

/*
 * Booking page: each day is as limited as the most limited service ticked, and days that are not
 * available are hidden (with nothing ticked yet, only days no service takes). The server draws the
 * same on load and checks the day again on send. Coverage is checked as you go.
 */
function initDayPicker() {
    const dataEl = document.getElementById('availability-data');
    const form = document.getElementById('booking-form');
    if (!dataEl || !form) return;

    // { serviceId: { date: level } }
    const levels = Object.fromEntries(
        Object.entries(JSON.parse(dataEl.textContent || '{}')).map(([id, days]) => [id, Object.fromEntries(days.map((day) => [day.date, day.level]))]),
    );
    const status = document.getElementById('day-status');
    const areaHint = document.getElementById('area-hint');
    const areas = [...form.querySelectorAll('input[name="area_id"]')];

    const picked = () => [...form.querySelectorAll('input[name="services[]"]:checked')];

    const describeDay = (smooth = true) => {
        if (!status) return;
        const day = form.querySelector('input[name="preferred_date"]:checked');
        if (!day) {
            setShown(status, false);
            return;
        }
        const level = day.nextElementSibling?.dataset.level;
        const messages = {
            open: t('We call or text to set the time'),
            full: t('Full: you will be put on the waiting list'),
            closed: t('Not available'),
        };
        status.textContent = `${day.dataset.long} · ${messages[level] || ''}`;
        status.dataset.level = level || '';
        setShown(status, true, smooth);
    };

    /* Outside the serviced towns only installation is done (the server checks the same). */
    const checkArea = (smooth = true) => {
        const area = form.querySelector('input[name="area_id"]:checked');
        const outsideServicing = Boolean(area && area.dataset.servicing === '0');
        const wantsServicing = picked().some((service) => service.dataset.install !== '1');
        const problem = outsideServicing && wantsServicing;

        areas.forEach((input) => input.setCustomValidity(''));
        if (problem) area.setCustomValidity(t('Outside our towns we only do installation. Untick cleaning and repair, or pick your town.'));
        setShown(areaHint, problem, smooth);
    };

    const grid = form.querySelector('[data-day-grid]');
    const noDays = form.querySelector('[data-no-days]');
    const allServices = Object.values(levels);

    const levelOn = (date) => {
        const chosen = picked().map((service) => levels[service.value] || {});
        if (chosen.length === 0) {
            return allServices.length > 0 && allServices.every((days) => days[date] === 'closed') ? 'closed' : 'open';
        }
        return chosen.reduce((worst, days) => {
            const own = days[date] || 'open';
            return LEVEL_ORDER.indexOf(own) > LEVEL_ORDER.indexOf(worst) ? own : worst;
        }, 'open');
    };

    const applyServices = (smooth = true) => {
        let anyOpen = false;

        form.querySelectorAll('input[name="preferred_date"]').forEach((input) => {
            const label = input.nextElementSibling;
            if (!label) return;

            const level = levelOn(input.value);
            label.dataset.level = level;
            const levelText = label.querySelector('.day-level');
            if (levelText) levelText.textContent = SHORT_LEVELS[level] ?? '';

            const closed = level === 'closed';
            input.disabled = closed;
            if (closed && input.checked) input.checked = false;
            input.parentElement.hidden = closed;
            anyOpen ||= !closed;
        });

        // A month's name shows only above days that are shown.
        let month = null;
        let monthHasDays = false;
        for (const child of grid?.children || []) {
            if (child.hasAttribute('data-month')) {
                if (month) month.hidden = !monthHasDays;
                month = child;
                monthHasDays = false;
            } else if (!child.hidden) {
                monthHasDays = true;
            }
        }
        if (month) month.hidden = !monthHasDays;
        if (noDays) noDays.hidden = anyOpen;

        describeDay(smooth);
        checkArea(smooth);
    };

    form.addEventListener('change', (event) => {
        if (event.target.name === 'services[]') applyServices();
        if (event.target.name === 'preferred_date') describeDay();
        if (event.target.name === 'area_id') checkArea();
    });

    applyServices(false);
}

/*
 * Barangay of the chosen town (x-barangay-select): every town's list comes with the page and only
 * the chosen town's is kept in the box, so the address cannot point to another town. A place
 * without a list ("Other location") hides the box and asks for the full address (x-address-field).
 */
function initBarangayPickers() {
    document.querySelectorAll('select[data-barangays]').forEach((select) => {
        const form = select.form;
        if (!form) return;

        const field = select.closest('[data-barangay-field]');
        const place = field?.querySelector('[data-place]');
        const placeholder = select.querySelector('option[value=""]');
        const lists = Object.fromEntries([...select.querySelectorAll('optgroup')].map((group) => [group.dataset.area, [...group.children]]));
        const addressLabel = form.querySelector('[data-address-label]');
        const address = form.querySelector('[data-address]');

        const chosenArea = () => form.querySelector('input[name="area_id"]:checked') || form.querySelector('select[name="area_id"]')?.selectedOptions[0] || null;

        const apply = (smooth = true) => {
            const area = chosenArea();
            const id = area?.value || '';
            const list = lists[id];
            const typedInFull = id !== '' && !list;
            const keep = select.value;

            select.replaceChildren(...[placeholder, ...(list || [])].filter(Boolean));
            select.value = list?.some((option) => option.value === keep) ? keep : '';
            select.disabled = !list;
            select.required = Boolean(list);
            if (place) place.textContent = area?.dataset.locality || t('your town');
            setShown(field, !typedInFull, smooth);

            const words = typedInFull ? 'full' : 'town';
            if (addressLabel?.dataset[words]) addressLabel.textContent = addressLabel.dataset[words];
            if (address?.dataset[words]) address.placeholder = address.dataset[words];
        };

        form.addEventListener('change', (event) => {
            if (event.target.name === 'area_id') apply();
        });

        apply(false);
    });
}

/* - / + buttons next to a number input: <div data-stepper> <button data-step-by="-1"> <input> <button data-step-by="1"> */
function initSteppers() {
    document.querySelectorAll('[data-stepper]').forEach((wrapper) => {
        const input = wrapper.querySelector('input[type="number"]');
        if (!input) return;

        wrapper.querySelectorAll('[data-step-by]').forEach((button) => {
            button.addEventListener('click', () => {
                const min = Number(input.min || 1);
                const max = Number(input.max || 99);
                const value = Number(input.value || min) + Number(button.dataset.stepBy);
                input.value = String(Math.max(min, Math.min(max, value)));
                input.dispatchEvent(new Event('change', { bubbles: true }));
            });
        });
    });
}

/* "Print" buttons (the flyer page): <button data-print>. Inside the staff app, the app prints. */
function initPrintButtons() {
    document.querySelectorAll('[data-print]').forEach((button) => {
        button.addEventListener('click', () => (staffApp ? askApp('print', { title: document.title }) : window.print()));
    });
}

/* Ask before important actions: <form data-confirm="..."> or <button data-confirm="..."> */
function initConfirmForms() {
    document.addEventListener('submit', (event) => {
        const message = event.submitter?.dataset.confirm || event.target.dataset.confirm;
        if (message && !window.confirm(message)) event.preventDefault();
    });
}

/*
 * After a form is sent, its button shows a spinner and further taps are ignored, so a slow
 * connection cannot send the same booking twice. The button is not disabled, because a
 * disabled button would leave its own name and value out of the request.
 */
function initSubmitFeedback() {
    const reset = (form) => {
        delete form.dataset.sending;
        form.querySelectorAll('[data-loading]').forEach((button) => {
            delete button.dataset.loading;
            button.removeAttribute('aria-busy');
        });
    };

    document.addEventListener('submit', (event) => {
        const form = event.target;
        if (event.defaultPrevented || form.method === 'dialog') return;

        if (form.dataset.sending) {
            event.preventDefault();
            return;
        }
        form.dataset.sending = '1';

        const button = event.submitter ?? form.querySelector('[type="submit"]');
        if (button?.classList.contains('btn')) {
            button.dataset.loading = '';
            button.setAttribute('aria-busy', 'true');
        }
    });

    // Coming back with the Back button can show the page from memory, spinner and all.
    window.addEventListener('pageshow', (event) => {
        if (event.persisted) document.querySelectorAll('form[data-sending]').forEach(reset);
    });
}

/* Show/hide password: <button data-toggle-password="password"> */
function initPasswordToggles() {
    document.querySelectorAll('[data-toggle-password]').forEach((button) => {
        const input = document.getElementById(button.dataset.togglePassword);
        if (!input) return;
        button.addEventListener('click', () => {
            const show = input.type === 'password';
            input.type = show ? 'text' : 'password';
            button.textContent = show ? t('Hide') : t('Show');
            button.setAttribute('aria-pressed', String(show));
        });
    });
}

/* Job report: show the GCash reference only for GCash, and new-unit fields only for a new unit. */
function initJobReport() {
    const form = document.getElementById('job-report-form');
    if (!form) return;

    const gcashField = document.getElementById('gcash-field');
    const newUnitFields = document.getElementById('new-unit-fields');
    const price = document.getElementById('assessed_price');
    const paid = document.getElementById('amount_paid');

    const update = (smooth = true) => {
        const method = form.querySelector('input[name="payment_method"]:checked')?.value;
        setShown(gcashField, method === 'gcash', smooth);

        const unit = form.querySelector('input[name="unit_id"]:checked');
        setShown(newUnitFields, !(unit && unit.value !== ''), smooth);
    };

    // Most customers pay the full price: copy it into "Amount paid" until the technician changes it.
    if (price && paid) {
        let paidTouched = paid.value !== '';
        paid.addEventListener('input', () => {
            paidTouched = true;
        });
        price.addEventListener('input', () => {
            if (!paidTouched) paid.value = price.value;
        });
    }

    form.addEventListener('change', () => update());
    update(false);
}

/* Copy a value to the clipboard: <button data-copy="CT-4F9K2Q"> */
/* A short tick on phones that can vibrate (Android); everywhere else it does nothing. */
function buzz(ms = 8) {
    try {
        if (navigator.vibrate) navigator.vibrate(ms);
    } catch {
        /* not allowed here */
    }
}

/* Light ticks when something is picked: a service, a town, a day, a crew member, a +/- step. */
function initHaptics() {
    document.addEventListener('change', (event) => {
        if (event.target instanceof HTMLInputElement && ['radio', 'checkbox'].includes(event.target.type)) buzz(6);
    });
    document.addEventListener('click', (event) => {
        if (event.target instanceof Element && event.target.closest('[data-step-by]')) buzz(6);
    });
}

/*
 * Hold to confirm (<form data-hold="Cancel this booking?">): for actions that cannot be undone, the
 * button must be pressed and held while a fill sweeps across it (0.9 s); letting go early does
 * nothing. A quick mouse click only says to hold. A quick tap on a touch screen, and Enter or Space
 * on a keyboard, ask the question as a dialog instead, so a phone never depends on the hold alone.
 */
const HOLD_MS = 900;

function initHoldButtons() {
    document.querySelectorAll('form[data-hold]').forEach((form) => {
        const buttons = [...form.querySelectorAll('button[type="submit"], button:not([type])')];
        if (!buttons.length) return;

        const hint = document.createElement('p');
        hint.className = 'hold-hint';
        hint.setAttribute('aria-live', 'polite');
        buttons.at(-1).insertAdjacentElement('afterend', hint);

        buttons.forEach((button) => {
            let timer = 0;
            let pointer = '';
            let held = false;
            button.classList.add('hold-btn');
            button.setAttribute('aria-description', `${form.dataset.hold} Press and hold to confirm.`);

            const stop = () => {
                window.clearTimeout(timer);
                button.classList.remove('is-holding');
            };

            button.addEventListener('pointerdown', (event) => {
                if (event.button !== 0 || form.dataset.sending) return;
                pointer = event.pointerType;
                held = false;
                hint.textContent = t('Keep holding…');
                button.classList.add('is-holding');
                timer = window.setTimeout(() => {
                    button.classList.remove('is-holding');
                    hint.textContent = '';
                    held = true;
                    buzz(18);
                    form.requestSubmit(button);
                }, HOLD_MS);
            });
            ['pointerup', 'pointerleave', 'pointercancel'].forEach((type) => button.addEventListener(type, () => {
                if (button.classList.contains('is-holding') && pointer !== 'touch') hint.textContent = t('Hold the button until it fills to confirm.');
                if (pointer === 'touch') hint.textContent = '';
                stop();
            }));
            // A long press on a phone would otherwise open the text menu.
            button.addEventListener('contextmenu', (event) => event.preventDefault());

            button.addEventListener('click', (event) => {
                // The hold already sent the form: the click that follows the finger lifting does nothing.
                if (held || form.dataset.sending) {
                    held = false;
                    event.preventDefault();
                    return;
                }
                // A mouse click never submits by itself: only a full hold does (requestSubmit above).
                if (event.detail > 0 && pointer !== 'touch') {
                    event.preventDefault();
                    return;
                }
                // A tap on a touch screen, or Enter or Space on the keyboard: ask instead.
                if (!window.confirm(form.dataset.hold)) event.preventDefault();
            });
        });
    });
}

/*
 * Loud alarm. A phone notification plays the phone's usual tone, easy to miss on a job site, so when
 * a job alarm arrives while a Cooltek page is open (the service worker passes it on), the page also
 * sounds a two-tone siren for up to a minute, until Open or Silence is tapped. Made with Web Audio:
 * no sound file to download.
 */
let siren = null;

function startSiren(seconds = 60) {
    if (siren) return;
    const Context = window.AudioContext || window.webkitAudioContext;
    if (!Context) return;
    const context = new Context();
    context.resume?.();
    const volume = context.createGain();
    volume.gain.value = 0.0001;
    volume.connect(context.destination);
    const tone = context.createOscillator();
    tone.type = 'square';
    tone.connect(volume);
    const start = context.currentTime + 0.05;
    for (let i = 0; i < seconds * 2; i++) {
        const at = start + i * 0.5;
        tone.frequency.setValueAtTime(i % 2 ? 660 : 880, at);
        volume.gain.setValueAtTime(0.22, at);
        volume.gain.setValueAtTime(0.0001, at + 0.38);
    }
    tone.start(start);
    tone.stop(start + seconds);
    const stop = () => {
        try {
            tone.stop();
        } catch {
            /* already stopped */
        }
        context.close();
        siren = null;
    };
    tone.onended = () => {
        if (siren) stop();
    };
    siren = { stop };
    buzz(600);
}

function stopSiren() {
    siren?.stop();
    document.querySelector('.alarm-toast')?.remove();
}

/* The banner pinned to the top of the screen while the siren sounds. Text is set with textContent. */
function showAlarmToast({ title, body, url }) {
    document.querySelector('.alarm-toast')?.remove();
    const toast = document.createElement('div');
    toast.className = 'alarm-toast';
    toast.setAttribute('role', 'alert');
    const text = document.createElement('div');
    text.className = 'min-w-0 flex-1';
    const heading = document.createElement('p');
    heading.className = 'font-semibold';
    heading.textContent = title;
    const detail = document.createElement('p');
    detail.className = 'text-sm';
    detail.textContent = body;
    text.append(heading, detail);
    const open = document.createElement('a');
    open.className = 'btn btn-primary btn-sm';
    open.href = url;
    open.textContent = t('View');
    open.addEventListener('click', stopSiren);
    const silence = document.createElement('button');
    silence.type = 'button';
    silence.className = 'btn btn-secondary btn-sm';
    silence.textContent = t('Silence');
    silence.addEventListener('click', stopSiren);
    toast.append(text, open, silence);
    document.body.append(toast);
}

function initAlarmListener() {
    if ('serviceWorker' in navigator) {
        navigator.serviceWorker.addEventListener('message', (event) => {
            if (event.data?.type !== 'cooltek-alarm') return;
            showAlarmToast(event.data);
            startSiren();
        });
    }
    // "Play the alarm sound" on the alarms page: a three-second sample.
    document.querySelectorAll('[data-siren-test]').forEach((button) => {
        button.addEventListener('click', () => (siren ? stopSiren() : startSiren(3)));
    });
}

/*
 * The site offers no app: the shop hands its staff the Cooltek Staff app directly. The browser's
 * own "Install" banner is held back too; its menu can still add Cooltek to the Home Screen.
 */
function holdBackInstallBanner() {
    window.addEventListener('beforeinstallprompt', (event) => event.preventDefault());
}

/*
 * The Cooltek Staff Android app (android/ in this project): pages opened inside it get
 * window.CooltekStaffApp, a message channel the app offers only to this site's own pages (it checks
 * the origin of every frame). Through it a page reads the app's push token and alarm settings,
 * opens the phone's settings screens, and prints. Each message is JSON: { id, cmd, ...details };
 * the app answers with the same id.
 */
const staffApp = window.CooltekStaffApp ?? null;
const appReplies = new Map();
let appMessageId = 0;

function askApp(cmd, details = {}) {
    if (!staffApp) return Promise.resolve(null);
    return new Promise((resolve) => {
        const id = ++appMessageId;
        appReplies.set(id, resolve);
        staffApp.postMessage(JSON.stringify({ id, cmd, ...details }));
        setTimeout(() => appReplies.delete(id) && resolve(null), 4000);
    });
}

/* The first 16 hex digits of a SHA-256, to compare with the server's (StaffApp::tokenFingerprint). */
async function fingerprint(text) {
    if (!window.crypto?.subtle) return '';
    const digest = await crypto.subtle.digest('SHA-256', new TextEncoder().encode(text));
    return [...new Uint8Array(digest)].map((byte) => byte.toString(16).padStart(2, '0')).join('').slice(0, 16);
}

/* Hands the app's push token to the server when the server does not have this one yet. */
async function registerAppToken(tries = 0) {
    const save = document.body.dataset.appRegister;
    if (!save) return;
    const status = await askApp('status');
    if (!status?.token) {
        // The app gets its token from Google a few seconds after the first start.
        if (tries < 10) setTimeout(() => registerAppToken(tries + 1), 3000);
        return;
    }
    if (document.body.dataset.appToken && document.body.dataset.appToken === (await fingerprint(status.token))) return;
    const response = await fetch(save, {
        method: 'POST',
        credentials: 'same-origin',
        headers: {
            'Content-Type': 'application/json',
            Accept: 'application/json',
            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content ?? '',
        },
        body: JSON.stringify({ token: status.token }),
    }).catch(() => null);
    if (!response?.ok) return;
    document.body.dataset.appToken = (await response.json()).fingerprint ?? '';
    document.dispatchEvent(new Event('cooltek:app-registered'));
}

/*
 * What a job alarm needs the phone to allow (StaffApp::ALARM_NEEDS on the server). The app reports
 * "autostart" as null on phones without such a setting, so only false counts as missing.
 */
const ALARM_NEEDS = ['notifications', 'fullScreen', 'background', 'autostart'];
const alarmNeedsLeft = (status) => ALARM_NEEDS.filter((need) => status[need] === false);
const CHECK_IN_KEY = 'cooltek_check_in';

/*
 * Tells the server what this phone allows (the admin's Staff page shows whose alarms will ring) and
 * gets back this person's coming job alarms. The app keeps them as backups: when the server's alarm
 * has not come by then (the phone held Cooltek back, or the server was asleep), the phone rings by
 * itself. Sent when something changed, else at most once a minute.
 */
async function checkInWithApp(status) {
    const url = document.body.dataset.appCheckIn;
    if (!url || !status) return;
    const report = {
        notifications: Boolean(status.notifications),
        fullScreen: Boolean(status.fullScreen),
        background: Boolean(status.background),
        autostart: typeof status.autostart === 'boolean' ? status.autostart : null,
        version: typeof status.version === 'string' ? status.version : null,
        backups: Number.isInteger(status.backups) ? status.backups : 0,
    };
    const said = JSON.stringify(report);
    try {
        const [at, before] = JSON.parse(window.sessionStorage.getItem(CHECK_IN_KEY) ?? '[0, ""]');
        if (before === said && Date.now() - at < 60_000) return;
        window.sessionStorage.setItem(CHECK_IN_KEY, JSON.stringify([Date.now(), said]));
    } catch {
        // No storage (private mode): check in on every page.
    }
    const response = await fetch(url, {
        method: 'POST',
        credentials: 'same-origin',
        headers: {
            'Content-Type': 'application/json',
            Accept: 'application/json',
            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content ?? '',
        },
        body: said,
    }).catch(() => null);
    if (!response?.ok) return;
    const { alarms } = await response.json();
    if (!Array.isArray(alarms)) return;
    const reply = await askApp('schedule', { alarms });
    if (reply) document.dispatchEvent(new CustomEvent('cooltek:app-backups', { detail: reply.backups ?? 0 }));
}

/*
 * Every staff page inside the app: checks in (above), and while the phone still blocks something an
 * alarm needs, shows the banner that leads to the alarm page ([data-app-setup]). The first time that
 * happens, it opens the alarm page by itself: the setup a new phone needs.
 */
function initAppCheckIn() {
    if (document.querySelector('[data-app-signed-out]')) {
        // Logged out: the alarms and jobs this phone kept are someone else's now.
        askApp('signedOut');
        return;
    }
    if (!document.body.dataset.appCheckIn) return;
    const banner = document.querySelector('[data-app-setup]');
    let first = true;
    const run = async () => {
        const status = await askApp('status');
        if (!status) return;
        checkInWithApp(status);
        const left = alarmNeedsLeft(status).length;
        if (banner) {
            banner.querySelector('[data-app-setup-left]').textContent = left === 1 ? t('One setting left.') : t(':count settings left.', { count: left });
            banner.hidden = left === 0;
        }
        if (first && banner && left > 0) {
            try {
                if (!window.localStorage.getItem('cooltek_alarm_setup')) {
                    window.localStorage.setItem('cooltek_alarm_setup', '1');
                    window.location.assign(banner.href);
                }
            } catch {
                // No storage: the banner is enough.
            }
        }
        first = false;
    };
    document.addEventListener('visibilitychange', () => document.visibilityState === 'visible' && run());
    document.addEventListener('cooltek:app-registered', run);
    document.addEventListener('cooltek:app-changed', run);
    run();
}

/*
 * The alarm page inside the app ([data-app-alarms]): a tick or an "Allow" button for each thing the
 * phone must allow, checked again when the person comes back from the phone's settings. Auto-start
 * cannot be read from the phone: the person opens that screen, then taps "It's on".
 */
function initAppAlarmSettings() {
    const box = document.querySelector('[data-app-alarms]');
    if (!box) return;
    const backups = box.querySelector('[data-app-backups]');
    const showBackups = (count) => {
        backups.textContent = count === 1
            ? t('This phone also keeps your next job alarm, so it rings even when the internet is slow.')
            : t('This phone also keeps your next :count job alarms, so they ring even when the internet is slow.', { count });
        backups.hidden = !(count > 0);
    };
    const refresh = async () => {
        const status = await askApp('status');
        if (!status) return;
        const connected = Boolean(status.token) && Boolean(document.body.dataset.appToken);
        box.querySelectorAll('[data-app-check]').forEach((row) => {
            const check = row.dataset.appCheck;
            const ok = check === 'token' ? connected : status[check] === true;
            // Only on phones whose maker adds an Auto-start switch.
            if (check === 'autostart') {
                row.hidden = typeof status.autostart !== 'boolean';
                row.querySelector('[data-app-autostart-help]').hidden = ok;
            }
            row.querySelector('[data-app-ok]').hidden = !ok;
            row.querySelector('[data-app-wait]')?.toggleAttribute('hidden', ok);
            row.querySelector('[data-app-open]')?.toggleAttribute('hidden', ok);
        });
        showBackups(status.backups);
        const allSet = document.querySelector('[data-app-all-set]');
        if (allSet) allSet.hidden = !connected || alarmNeedsLeft(status).length > 0 || !status.notifications;
        const sound = document.querySelector('[data-app-sound]');
        if (sound && status.sound) {
            sound.textContent = `: ${status.sound}`;
            sound.hidden = false;
        }
    };
    box.addEventListener('click', async (event) => {
        const button = event.target instanceof Element ? event.target.closest('[data-app-confirm]') : null;
        if (!button) return;
        await askApp('confirm', { what: button.dataset.appConfirm });
        refresh();
        document.dispatchEvent(new Event('cooltek:app-changed'));
    });
    document.addEventListener('visibilitychange', () => document.visibilityState === 'visible' && refresh());
    document.addEventListener('cooltek:app-registered', refresh);
    document.addEventListener('cooltek:app-backups', (event) => showBackups(event.detail));
    refresh();
}

function initStaffApp() {
    if (!staffApp) return;
    staffApp.onmessage = (event) => {
        let reply;
        try {
            reply = JSON.parse(event.data);
        } catch {
            return;
        }
        appReplies.get(reply.id)?.(reply);
        appReplies.delete(reply.id);
    };
    // <button data-app-open="notifications|fullScreen|background|sound">: the phone's own settings screen
    // (for "sound", its sound picker).
    document.addEventListener('click', (event) => {
        const button = event.target instanceof Element ? event.target.closest('[data-app-open]') : null;
        if (button) askApp('open', { what: button.dataset.appOpen });
    });
    registerAppToken();
    initAppCheckIn();
    initAppAlarmSettings();
}

/* Installable app and job alarms: the service worker (public/sw.js), registered once the page has loaded. */
function initServiceWorker() {
    if (!('serviceWorker' in navigator) || !window.isSecureContext) return;
    // The staff app has its own offline screen and alarms. A service worker there would load pages
    // without the app's user agent, so the server could not tell the app's pages apart.
    if (staffApp) {
        navigator.serviceWorker.getRegistrations().then((all) => all.forEach((registration) => registration.unregister())).catch(() => {});
        return;
    }
    window.addEventListener('load', () => {
        navigator.serviceWorker.register('/sw.js').catch(() => {});
    });
}

/* Web Push wants the server's public key as bytes; it is given as URL-safe base64. */
function keyBytes(base64) {
    const padded = (base64 + '='.repeat((4 - (base64.length % 4)) % 4)).replace(/-/g, '+').replace(/_/g, '/');
    return Uint8Array.from(atob(padded), (c) => c.charCodeAt(0));
}

/*
 * "Job alarms on this phone" ([data-push]): asks the browser for permission, subscribes this phone
 * with the server's key and saves the subscription. The page then reloads to show the test button.
 */
function initPushControls() {
    const box = document.querySelector('[data-push]');
    if (!box) return;
    const status = box.querySelector('[data-push-status]');
    const button = box.querySelector('[data-push-on]');
    const say = (text) => {
        status.textContent = text;
    };
    const iphone = /iPhone|iPad|iPod/.test(navigator.userAgent);
    const installed = window.matchMedia('(display-mode: standalone)').matches || navigator.standalone === true;

    if (!('serviceWorker' in navigator) || !('PushManager' in window) || !('Notification' in window)) {
        button.hidden = true;
        say(iphone && !installed
            ? t('On an iPhone, tap Share, then Add to Home Screen. Open Cooltek Staff from there to turn on alarms.')
            : t('This browser cannot receive alarms. Use Chrome on Android, or Cooltek Staff from an iPhone Home Screen.'));
        return;
    }
    if (Notification.permission === 'denied') {
        say(t('Notifications are blocked for this site. Allow them in the browser settings, then come back.'));
    }

    button.addEventListener('click', async () => {
        button.disabled = true;
        try {
            const permission = await Notification.requestPermission();
            if (permission !== 'granted') {
                say(t('Alarms need permission to show notifications. Tap the button again and choose Allow.'));
                return;
            }
            const registration = await navigator.serviceWorker.register('/sw.js');
            await navigator.serviceWorker.ready;
            const old = await registration.pushManager.getSubscription();
            if (old) await old.unsubscribe();
            const subscription = await registration.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: keyBytes(box.dataset.key) });
            const response = await fetch(box.dataset.save, {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content ?? '',
                },
                body: JSON.stringify(subscription.toJSON()),
            });
            if (!response.ok) throw new Error((await response.json().catch(() => ({}))).message || t('The server did not save this phone.'));
            window.location.reload();
        } catch (error) {
            say(t('Alarms could not be turned on: :reason', { reason: error.message }));
        } finally {
            button.disabled = false;
        }
    });
}

function initCopyButtons() {
    document.querySelectorAll('[data-copy]').forEach((button) => {
        // Copying needs a secure (https) page; without it the button would do nothing.
        if (!navigator.clipboard) {
            button.hidden = true;
            return;
        }
        const label = button.querySelector('[data-copy-label]') || button;
        button.addEventListener('click', async () => {
            try {
                await navigator.clipboard.writeText(button.dataset.copy);
                const original = label.textContent;
                label.textContent = t('Copied!');
                setTimeout(() => {
                    label.textContent = original;
                }, 2000);
            } catch {
                /* ignore */
            }
        });
    });
}

/*
 * "Save as picture" (request received): draws the booking on a canvas and downloads it as a PNG, so
 * the code is kept even without a screenshot. The details come with the page as JSON (no inline
 * script), and only what the page shows goes in: never the customer's name, number or address.
 */
function initSavePictures() {
    document.querySelectorAll('[data-save-picture]').forEach((button) => {
        const source = document.getElementById(button.dataset.savePicture);
        if (!source || typeof HTMLCanvasElement.prototype.toBlob !== 'function') {
            button.hidden = true;
            return;
        }
        const card = JSON.parse(source.textContent || '{}');
        const label = button.querySelector('[data-save-label]') || button;
        const original = label.textContent;

        button.addEventListener('click', async () => {
            button.disabled = true;
            try {
                const picture = await drawBookingPicture(card);
                const url = URL.createObjectURL(picture);
                const link = document.createElement('a');
                link.href = url;
                link.download = card.file;
                document.body.append(link);
                link.click();
                link.remove();
                window.setTimeout(() => URL.revokeObjectURL(url), 10000);
                label.textContent = t('Saved');
            } catch {
                label.textContent = t('Could not save. Take a screenshot.');
            } finally {
                button.disabled = false;
                window.setTimeout(() => {
                    label.textContent = original;
                }, 2500);
            }
        });
    });
}

/* The picture itself: always light (it is kept like a receipt), 1080 px wide, as tall as it needs. */
async function drawBookingPicture(card) {
    await document.fonts?.ready;
    const width = 1080;
    const pad = 84;
    const sans = getComputedStyle(document.body).fontFamily;
    const mono = getComputedStyle(document.querySelector('.font-mono') || document.body).fontFamily;
    const canvas = document.createElement('canvas');
    const ctx = canvas.getContext('2d');

    /* Splits text into lines that fit the width, at spaces. */
    const wrap = (text, maxWidth) => {
        const lines = [];
        let line = '';
        for (const word of String(text).split(' ')) {
            const next = line ? `${line} ${word}` : word;
            if (line && ctx.measureText(next).width > maxWidth) {
                lines.push(line);
                line = word;
            } else {
                line = next;
            }
        }
        return line ? [...lines, line] : lines;
    };

    /* Lays the picture out; draws only on the second pass, once the height is known. */
    const layout = (draw) => {
        let y = pad;
        const text = (value, { size, weight = 400, color = '#0f1b2d', family = sans, align = 'left', x = pad, maxWidth = width - pad * 2, gap = 1.35, spacing = '0px' }) => {
            ctx.font = `${weight} ${size}px ${family}`;
            ctx.letterSpacing = spacing;
            for (const line of wrap(value, maxWidth)) {
                if (draw) {
                    ctx.fillStyle = color;
                    ctx.textAlign = align;
                    ctx.fillText(line, align === 'center' ? width / 2 : x, y + size);
                }
                y += size * gap;
            }
            ctx.letterSpacing = '0px';
        };

        // Header: the brand on a navy band.
        if (draw) {
            ctx.fillStyle = '#1b3b64';
            ctx.fillRect(0, 0, width, 200);
        }
        y = 46;
        text('Cooltek', { size: 52, weight: 600, color: '#ffffff' });
        text(card.shop, { size: 28, color: '#d7e7f7' });
        y = 200 + 64;

        text(card.title, { size: 34, weight: 600 });
        y += 24;

        // The code, big, on a tinted panel.
        const panelTop = y;
        if (draw) {
            ctx.fillStyle = '#eef5fc';
            ctx.beginPath();
            ctx.roundRect(pad, panelTop, width - pad * 2, 220, 32);
            ctx.fill();
        }
        y += 40;
        text(t('Your booking code'), { size: 30, color: '#475569', align: 'center' });
        y += 6;
        text(card.code, { size: 96, weight: 600, color: '#1b3b64', family: mono, align: 'center', spacing: '8px', gap: 1.1 });
        y = panelTop + 220 + 48;

        text(card.message, { size: 30, color: '#334155' });
        y += 28;

        // The details, label above value, with a hairline between them.
        for (const [name, values] of card.rows) {
            if (draw) {
                ctx.fillStyle = '#e3e8ef';
                ctx.fillRect(pad, y, width - pad * 2, 2);
            }
            y += 26;
            text(name, { size: 26, color: '#64748b' });
            y += 4;
            values.forEach((value) => text(value, { size: 34, weight: 600 }));
            y += 18;
        }
        if (draw) {
            ctx.fillStyle = '#e3e8ef';
            ctx.fillRect(pad, y, width - pad * 2, 2);
        }
        y += 40;

        text(card.track, { size: 28, color: '#334155' });
        if (card.phone) text(card.phone, { size: 28, color: '#334155' });
        y += 16;
        text(t('Saved :when', { when: new Date().toLocaleString([], { dateStyle: 'medium', timeStyle: 'short' }) }), { size: 24, color: '#64748b' });

        return y + pad;
    };

    canvas.width = width;
    canvas.height = Math.ceil(layout(false));
    ctx.fillStyle = '#ffffff';
    ctx.fillRect(0, 0, canvas.width, canvas.height);
    layout(true);

    return new Promise((resolve, reject) => canvas.toBlob((blob) => (blob ? resolve(blob) : reject(new Error('No picture'))), 'image/png'));
}

/* Home page: open a gallery photo bigger. Without JavaScript the link opens the photo itself. */
function initLightbox() {
    const dialog = document.getElementById('lightbox');
    if (!dialog || typeof dialog.showModal !== 'function') return;

    const image = dialog.querySelector('img');
    const caption = dialog.querySelector('[data-lightbox-caption]');

    document.querySelectorAll('a[data-lightbox]').forEach((link) => {
        link.addEventListener('click', (event) => {
            event.preventDefault();
            const thumb = link.querySelector('img');
            image.src = link.href;
            image.alt = thumb?.alt || '';
            if (caption) {
                caption.textContent = link.dataset.caption || '';
                caption.hidden = !link.dataset.caption;
            }
            dialog.showModal();
        });
    });

    // Tap outside the photo to close.
    dialog.addEventListener('click', (event) => {
        if (event.target === dialog) dialog.close();
    });
}

/* Top banner video: honour "reduce motion" and offer a pause button (moving content longer than 5 s). */
function initBackgroundVideo() {
    const video = document.querySelector('video[data-background-video]');
    if (!video) return;

    const toggle = document.querySelector('[data-video-toggle]');
    const label = toggle?.querySelector('[data-video-toggle-label]');

    const update = () => {
        if (label) label.textContent = video.paused ? t('Play video') : t('Pause video');
    };

    if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
        video.removeAttribute('autoplay');
        video.pause();
    }

    if (toggle) {
        toggle.hidden = false;
        toggle.addEventListener('click', () => {
            if (video.paused) video.play().catch(() => {});
            else video.pause();
        });
    }

    video.addEventListener('play', update);
    video.addEventListener('pause', update);
    update();
}

/*
 * A video trimmed on the Photos & videos page keeps its whole file; only the chosen part plays
 * (data-clip-start / data-clip-end, in seconds). A looping banner video loops within that part.
 */
function initVideoClips() {
    document.querySelectorAll('video[data-clip-start], video[data-clip-end]').forEach((video) => {
        const start = Number(video.dataset.clipStart) || 0;
        const end = Number(video.dataset.clipEnd) || Infinity;

        video.addEventListener('loadedmetadata', () => {
            if (start) video.currentTime = start;
        });
        video.addEventListener('play', () => {
            if (video.currentTime < start - 0.25 || video.currentTime >= end) video.currentTime = start;
        });
        video.addEventListener('timeupdate', () => {
            if (video.currentTime < start - 0.25) {
                video.currentTime = start;
            } else if (video.currentTime >= end) {
                video.currentTime = start;
                if (!video.loop) video.pause();
            }
        });
    });
}

/* Photos & videos page: picking a file uploads it, several at once in "Our work" (media-upload.js, loaded only there). */
function initMediaUploads() {
    const forms = document.querySelectorAll('form[data-media-upload]');
    if (forms.length === 0) return;
    import('./media-upload.js').then(({ attachUploader }) => forms.forEach(attachUploader)).catch(() => {});
}

/* Folded lists (details[data-remember]) stay open in this tab after opening, so saving or moving an item lower down doesn't fold it again. */
function initRememberedFolds() {
    document.querySelectorAll('details[data-remember]').forEach((fold) => {
        const key = `cooltek_open_${fold.dataset.remember}`;
        try {
            if (window.sessionStorage.getItem(key) === '1') fold.open = true;
        } catch {
            /* Storage blocked: it starts folded. */
        }
        fold.addEventListener('toggle', () => {
            try {
                window.sessionStorage.setItem(key, fold.open ? '1' : '0');
            } catch {
                /* Storage blocked. */
            }
        });
    });
}

/* A plain tap on a link to another page of this site: not a new tab, a download or a jump within this page. */
const isPageLink = (event, link) =>
    event.button === 0 &&
    !event.metaKey &&
    !event.ctrlKey &&
    !event.shiftKey &&
    !event.altKey &&
    !link.hasAttribute('download') &&
    (!link.target || link.target === '_self') &&
    link.origin === window.location.origin &&
    !(link.hash && link.pathname === window.location.pathname && link.search === window.location.search);

/* Remembered for this tab only (sessionStorage), for the next page's first frame: see partials/js-flag. */
const rememberForNextPage = (key, value) => {
    try {
        if (value === null) window.sessionStorage.removeItem(key);
        else window.sessionStorage.setItem(key, value);
    } catch {
        /* Storage blocked: pages simply always rise in. */
    }
};

/*
 * Moving between pages. The browser keeps this page on screen until the next one is ready; meanwhile
 * its content steps back ([data-leaving] in the CSS) and the next page's content rises in (.page).
 * Opening the same page again (another day, list or page number) steps back only the lists
 * (.stagger), the part that will change. A thin bar at the top appears if the next page takes a
 * moment. Sending a form keeps the page as it is: the button's spinner and that bar are enough.
 */
function initPageTransitions() {
    const root = document.documentElement;
    let giveBack = 0;

    const reset = () => {
        delete root.dataset.leaving;
        window.clearTimeout(giveBack);
    };

    const leave = (mode) => {
        if (!root.querySelector(':scope > .nav-progress')) {
            const bar = document.createElement('div');
            bar.className = 'nav-progress';
            bar.setAttribute('aria-hidden', 'true');
            // Outside <body>, like the extras, so nothing on the page can move or hide it.
            root.appendChild(bar);
        }
        root.dataset.leaving = mode;
        // Whatever the next page turns out to be, its content rises in fully.
        if (mode === 'page') rememberForNextPage('cooltek_enter', 'page');
        // A load that was stopped or failed gives the page back.
        window.clearTimeout(giveBack);
        giveBack = window.setTimeout(reset, 10000);
    };

    const modeFor = (url) => (url.pathname === window.location.pathname ? 'same' : 'page');

    document.addEventListener('click', (event) => {
        const link = event.target instanceof Element ? event.target.closest('a[href]') : null;
        if (!link) return;
        // Decided after every other handler, as some keep the tap for themselves (the photo viewer).
        window.setTimeout(() => {
            if (!event.defaultPrevented && isPageLink(event, link)) leave(modeFor(new URL(link.href)));
        });
    });

    document.addEventListener('submit', (event) => {
        const form = event.target;
        window.setTimeout(() => {
            if (event.defaultPrevented || form.method === 'dialog' || (form.target && form.target !== '_self')) return;
            leave(form.method === 'get' ? modeFor(new URL(form.action, window.location.href)) : 'send');
        });
    });

    // Back on this page from the browser's memory (Back button): as it was before the tap.
    window.addEventListener('pageshow', (event) => {
        if (!event.persisted) return;
        reset();
        rememberForNextPage('cooltek_path', window.location.pathname);
        rememberForNextPage('cooltek_enter', null);
        if (root.dataset.tab) rememberForNextPage('cooltek_tab', root.dataset.tab);
    });
}

/*
 * Calm motion for weak phones. The first few times a page opens on a phone, the frames drawn while its
 * content rises in are timed. A phone that keeps dropping frames (the shop's low-end Android phones)
 * gets calm motion from then on: pages open without the rise-in and the scroll reveals, and the light/
 * dark switch changes at once, while taps, tabs and switches keep their small, cheap feedback (app.css,
 * .calm-motion). A phone that keeps up keeps everything. The verdict stays in this browser
 * (localStorage, read by partials/js-flag before the first frame) and is never sent anywhere.
 */
const MOTION_KEY = 'cooltek_motion';
const MOTION_RUNS = 4; // Page openings timed before deciding...
const MOTION_SLOW_RUNS = 2; // ...and how many of them must drop frames for calm motion.
const MOTION_WINDOW_MS = 700; // The rise-in lasts about 640 ms (app.css).

function initMotionCheck() {
    const root = document.documentElement;
    if (calm() || root.classList.contains('same-page') || document.visibilityState !== 'visible') return;

    let record;
    try {
        record = JSON.parse(window.localStorage.getItem(MOTION_KEY) || 'null') ?? { runs: 0, slow: 0 };
    } catch {
        return;
    }
    if (record.mode) return;

    const frames = [];
    let previous = 0;
    const started = performance.now();

    const judge = () => {
        // The first frames draw the page itself; the rest show whether the movement keeps up.
        const moving = frames.slice(2);
        const frame = Math.max(6, Math.min(...moving));
        const total = moving.reduce((sum, length) => sum + length, 0);
        const late = moving.filter((length) => length > frame * 1.7).reduce((sum, length) => sum + length, 0);

        record.runs += 1;
        if (moving.length < 5 || late / total > 0.3) record.slow += 1;
        if (record.runs >= MOTION_RUNS) record.mode = record.slow >= MOTION_SLOW_RUNS ? 'calm' : 'full';
        try {
            window.localStorage.setItem(MOTION_KEY, JSON.stringify(record));
        } catch {
            /* Storage blocked: the full motion stays. */
        }
        if (record.mode === 'calm') root.classList.add('calm-motion');
    };

    const tick = (now) => {
        if (previous) frames.push(now - previous);
        previous = now;
        if (now - started < MOTION_WINDOW_MS) window.requestAnimationFrame(tick);
        // Hidden part-way (another app, screen off): this opening tells nothing.
        else if (document.visibilityState === 'visible') judge();
    };
    window.requestAnimationFrame(tick);
}

/*
 * Tabs and day strips that open another page ([data-current-group]): the tapped item is marked at
 * once, so the tap is answered before the next page arrives. In a "slide" group the highlight glides
 * over from wherever it is (also when tapped again mid-way), and the next page carries the glide on
 * from the same point (data-slide, partials/js-flag), so it never jumps when the page changes.
 */
const SLIDE_MS = 340; // Also in the CSS (tab-slide) and partials/js-flag.
const SLIDE_EASE = 'cubic-bezier(0.32, 0.72, 0, 1)';

function initCurrentGroups() {
    const groups = [...document.querySelectorAll('[data-current-group]')];
    if (!groups.length) return;

    const root = document.documentElement;
    const canSlide = typeof KeyframeEffect === 'function' && 'pseudoElement' in KeyframeEffect.prototype;
    const highlight = (item) => item.querySelector('[data-highlight]') ?? item;
    const running = new WeakMap();
    const marked = groups.map((group) => {
        const item = group.querySelector('[aria-current]');
        return item ? { item, value: item.getAttribute('aria-current') } : null;
    });

    /* Where the highlight is drawn right now: its place plus any glide still under way. */
    const drawnLeft = (item) => {
        const box = highlight(item);
        const shift = getComputedStyle(box, '::before').transform;
        return box.getBoundingClientRect().left + (shift && shift !== 'none' ? new DOMMatrixReadOnly(shift).m41 : 0);
    };

    // The glide the last page started (CSS tab-slide) is over: the next tap starts its own.
    root.addEventListener('animationend', (event) => {
        if (event.animationName === 'tab-slide') delete root.dataset.slide;
    });

    groups.forEach((group) => {
        group.addEventListener('click', (event) => {
            const link = event.target instanceof Element ? event.target.closest('a[href]') : null;
            const from = group.querySelector('[aria-current]');
            if (!link || !from || link === from || event.defaultPrevented || !isPageLink(event, link)) return;

            const slide = group.dataset.currentGroup === 'slide' && canSlide && !calm();
            const startLeft = slide ? drawnLeft(from) : 0;

            running.get(from)?.cancel();
            delete root.dataset.slide;
            link.setAttribute('aria-current', from.getAttribute('aria-current'));
            from.removeAttribute('aria-current');
            if (link.dataset.tab) rememberForNextPage('cooltek_tab', link.dataset.tab);
            if (!slide) return;

            // The highlight glides over whole, so it must not also grow in on the new item (pill-in).
            root.classList.add('tab-same');
            const shift = startLeft - highlight(link).getBoundingClientRect().left;
            running.set(
                link,
                highlight(link).animate({ transform: [`translateX(${shift}px)`, 'none'] }, { duration: SLIDE_MS, easing: SLIDE_EASE, pseudoElement: '::before' }),
            );
            rememberForNextPage(
                'cooltek_slide',
                JSON.stringify({ group: link.classList.contains('bottom-nav-item') ? 'tabs' : 'seg', shift: Math.round(shift), at: Date.now() }),
            );
        });
    });

    // Back on this page from the browser's memory: the highlight returns to this page's item.
    window.addEventListener('pageshow', (event) => {
        if (!event.persisted) return;
        delete root.dataset.slide;
        rememberForNextPage('cooltek_slide', null);
        groups.forEach((group, index) => {
            group.querySelectorAll('[aria-current]').forEach((item) => {
                running.get(item)?.cancel();
                item.removeAttribute('aria-current');
            });
            if (marked[index]) marked[index].item.setAttribute('aria-current', marked[index].value);
        });
    });
}

document.addEventListener('DOMContentLoaded', () => {
    initMotionCheck();
    initPageTransitions();
    initCurrentGroups();
    initThemeToggle();
    initLanguageMenu();
    initCookieNotice();
    initLightbox();
    initBackgroundVideo();
    initVideoClips();
    initMediaUploads();
    initRememberedFolds();
    initSteppers();
    initPrintButtons();
    initServicePickers();
    initServiceHelper();
    initPinPickers();
    initBarangayPickers();
    initDayPicker();
    initWizard();
    initConfirmForms();
    initSubmitFeedback();
    initPasswordToggles();
    initJobReport();
    initCopyButtons();
    initSavePictures();
    initServiceWorker();
    initPushControls();
    initHoldButtons();
    initHaptics();
    initAlarmListener();
    holdBackInstallBanner();
    initStaffApp();
});
