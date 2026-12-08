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
        notice.hidden = true;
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
        root.classList.toggle('dark', dark);
        if (meta?.dataset.dark) meta.content = dark ? meta.dataset.dark : meta.dataset.light;
        buttons.forEach((button) => button.setAttribute('aria-pressed', String(dark)));
    };

    let running = null;
    let lastSwitch = -Infinity;

    /*
     * The new colours spread out in a circle from the switch. Instant instead with "reduce motion",
     * or when the switch is tapped again within a second (no new page snapshot for every tap).
     */
    const switchTo = (dark, button) => {
        const now = performance.now();
        const repeated = now - lastSwitch < 1000;
        lastSwitch = now;
        running?.skipTransition();

        const calm = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        if (calm || repeated || typeof document.startViewTransition !== 'function') {
            apply(dark);
            return;
        }

        const box = button.getBoundingClientRect();
        const x = box.left + box.width / 2;
        const y = box.top + box.height / 2;
        const radius = Math.hypot(Math.max(x, window.innerWidth - x), Math.max(y, window.innerHeight - y));

        root.classList.add('theme-switching');
        const transition = document.startViewTransition(() => apply(dark));
        running = transition;
        transition.ready
            .then(() => {
                root.animate(
                    { clipPath: [`circle(0px at ${x}px ${y}px)`, `circle(${radius}px at ${x}px ${y}px)`] },
                    { duration: 450, easing: 'cubic-bezier(0.22, 1, 0.36, 1)', pseudoElement: '::view-transition-new(root)' },
                );
            })
            .catch(() => {});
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
        button.hidden = false;
        button.addEventListener('click', () => {
            const dark = !root.classList.contains('dark');
            try {
                window.localStorage.setItem(THEME_KEY, dark ? 'dark' : 'light');
            } catch {
                /* Storage blocked: the switch still works on this page. */
            }
            switchTo(dark, button);
        });
    });

    // Keep in step with the phone's setting (until a choice is made), other tabs, and the Back button.
    phoneIsDark.addEventListener('change', () => apply(wantsDark()));
    window.addEventListener('storage', (event) => {
        if (event.key === THEME_KEY) apply(wantsDark());
    });
    window.addEventListener('pageshow', (event) => {
        if (event.persisted) apply(wantsDark());
    });

    apply(root.classList.contains('dark'));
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

    form.querySelectorAll('[data-next], [data-back]').forEach((button) => {
        button.hidden = false;
    });
    document.querySelectorAll('[data-wizard-only]').forEach((el) => {
        el.hidden = false;
    });

    const show = (index, focus = true) => {
        const target = Math.max(0, Math.min(index, steps.length - 1));
        // The CSS slides the new step in from the side it comes from.
        form.dataset.animate = target < current ? 'back' : 'forward';
        current = target;
        steps.forEach((step, i) => step.classList.toggle('is-active', i === current));

        if (bar) bar.style.width = `${((current + 1) / steps.length) * 100}%`;
        if (counter) counter.textContent = `Step ${current + 1} of ${steps.length}`;

        fillSummary();

        if (focus) {
            const heading = steps[current].querySelector('h2');
            heading?.focus({ preventScroll: true });
            window.scrollTo({ top: 0, behavior: 'smooth' });
        }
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

    const fillSummary = () => {
        const service = form.querySelector('input[name="service_type_id"]:checked');
        const area = form.querySelector('input[name="area_id"]:checked');
        const day = form.querySelector('input[name="preferred_date"]:checked');
        const units = form.querySelector('#units_count');

        const set = (key, value) => {
            form.querySelectorAll(`[data-summary="${key}"]`).forEach((el) => {
                el.textContent = value;
            });
        };

        set('service', service ? service.dataset.name : '');
        set('units', units ? `${units.value} ${units.value === '1' ? 'unit' : 'units'}` : '');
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
const SHORT_LEVELS = { open: '', busy: 'Busy', full: 'Full', closed: 'Closed' };

/* Booking page: recolor the day picker when the service changes, and check coverage. */
function initDayPicker() {
    const dataEl = document.getElementById('availability-data');
    const form = document.getElementById('booking-form');
    if (!dataEl || !form) return;

    const calendar = JSON.parse(dataEl.textContent || '{}');
    const status = document.getElementById('day-status');
    const unitsLabel = document.getElementById('units-label');
    const areaHint = document.getElementById('area-hint');

    const selectedService = () => form.querySelector('input[name="service_type_id"]:checked');

    const describeDay = () => {
        if (!status) return;
        const day = form.querySelector('input[name="preferred_date"]:checked');
        if (!day) {
            status.hidden = true;
            return;
        }
        const level = day.nextElementSibling?.dataset.level;
        const messages = {
            open: 'We call or text to set the time',
            busy: 'Getting busy, you can still book',
            full: 'Full: you will be put on the waiting list',
            closed: 'Closed',
        };
        status.textContent = `${day.dataset.long} · ${messages[level] || ''}`;
        status.dataset.level = level || '';
        status.hidden = false;
    };

    const checkArea = () => {
        if (!areaHint) return;
        const service = selectedService();
        const area = form.querySelector('input[name="area_id"]:checked');
        const outsideServicing = area && area.dataset.servicing === '0';
        const isInstall = service && service.dataset.install === '1';
        areaHint.hidden = !(outsideServicing && !isInstall);
    };

    const applyService = () => {
        const service = selectedService();
        if (!service) return;

        if (unitsLabel && service.dataset.unitsLabel) unitsLabel.textContent = service.dataset.unitsLabel;

        const days = calendar[service.value] || [];
        const byDate = Object.fromEntries(days.map((d) => [d.date, d]));

        form.querySelectorAll('input[name="preferred_date"]').forEach((input) => {
            const info = byDate[input.value];
            const label = input.nextElementSibling;
            if (!info || !label) return;

            label.dataset.level = info.level;
            const levelText = label.querySelector('.day-level');
            if (levelText) levelText.textContent = SHORT_LEVELS[info.level] ?? info.label;

            const closed = info.level === 'closed';
            input.disabled = closed;
            if (closed && input.checked) input.checked = false;
        });

        describeDay();
        checkArea();
    };

    form.addEventListener('change', (event) => {
        if (event.target.name === 'service_type_id') applyService();
        if (event.target.name === 'preferred_date') describeDay();
        if (event.target.name === 'area_id') checkArea();
    });

    applyService();
}

/* - / + buttons next to a number input: <div data-stepper> <button data-step-by="-1"> <input> <button data-step-by="1"> */
function initSteppers() {
    document.querySelectorAll('[data-stepper]').forEach((wrapper) => {
        const input = wrapper.querySelector('input[type="number"]');
        if (!input) return;

        wrapper.querySelectorAll('[data-step-by]').forEach((button) => {
            button.hidden = false;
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
        button.hidden = false;
        button.addEventListener('click', () => {
            const show = input.type === 'password';
            input.type = show ? 'text' : 'password';
            button.textContent = show ? 'Hide' : 'Show';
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

    const update = () => {
        const method = form.querySelector('input[name="payment_method"]:checked')?.value;
        if (gcashField) gcashField.hidden = method !== 'gcash';

        const unit = form.querySelector('input[name="unit_id"]:checked');
        if (newUnitFields) newUnitFields.hidden = Boolean(unit && unit.value !== '');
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

    form.addEventListener('change', update);
    update();
}

/* Copy a value to the clipboard: <button data-copy="CT-4F9K2Q"> */
function initCopyButtons() {
    document.querySelectorAll('[data-copy]').forEach((button) => {
        if (!navigator.clipboard) return;
        button.hidden = false;
        const label = button.querySelector('[data-copy-label]') || button;
        button.addEventListener('click', async () => {
            try {
                await navigator.clipboard.writeText(button.dataset.copy);
                const original = label.textContent;
                label.textContent = 'Copied!';
                setTimeout(() => {
                    label.textContent = original;
                }, 2000);
            } catch {
                /* ignore */
            }
        });
    });
}

/* Home page: open a gallery photo bigger. Without JavaScript the link opens the photo itself. */
function initLightbox() {
    const dialog = document.getElementById('lightbox');
    if (!dialog || typeof dialog.showModal !== 'function') return;

    const image = dialog.querySelector('img');

    document.querySelectorAll('a[data-lightbox]').forEach((link) => {
        link.addEventListener('click', (event) => {
            event.preventDefault();
            const thumb = link.querySelector('img');
            image.src = link.href;
            image.alt = thumb?.alt || '';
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
        if (label) label.textContent = video.paused ? 'Play video' : 'Pause video';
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

document.addEventListener('DOMContentLoaded', () => {
    initThemeToggle();
    initCookieNotice();
    initLightbox();
    initBackgroundVideo();
    initSteppers();
    initDayPicker();
    initWizard();
    initConfirmForms();
    initSubmitFeedback();
    initPasswordToggles();
    initJobReport();
    initCopyButtons();
});
