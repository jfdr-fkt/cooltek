/*
 * Photos & videos page (admin/media.blade.php). Loaded by app.js only on that page.
 *
 * Every upload form there ([data-media-upload]) also works without this script: one file, posted with the
 * page. With it:
 *  - "Our work" takes several photos and videos at once. Each gets its own description (or the one for
 *    all) and goes up in its own request, one after another, with a progress bar, so a slow connection
 *    never has to carry them all at once. One that fails stays in the list with the reason.
 *  - Photos can be cropped (drag, zoom, turn) to the shape the home page shows, and made lighter, stronger
 *    or more colourful. Every photo is first copied here at most WORK_SIDE pixels long: big phone photos
 *    (12-50 MP) are too heavy for a weak phone to edit, and the copy goes up faster on mobile data. Any
 *    photo the phone can show (also HEIC, or one a gallery app sends without a type) becomes a JPEG this
 *    way. The server still checks and re-encodes every photo it gets.
 *  - Videos get a start and an end (only that part plays on the site) and a cover picture: a frame of the
 *    video, chosen here. The video file itself is sent as it is.
 */

const TEXT = (() => {
    try {
        return JSON.parse(document.getElementById('media-upload-text')?.textContent || '{}');
    } catch {
        return {};
    }
})();
const say = (key, vars = {}) => String(TEXT[key] ?? key).replace(/:([a-z]+)/g, (match, name) => (name in vars ? String(vars[name]) : match));

const IMAGE_TYPES = ['image/jpeg', 'image/png', 'image/webp'];
const VIDEO_TYPES = ['video/mp4', 'video/webm'];
const PHOTO_NAMES = /\.(jpe?g|png|webp|heic|heif|avif|gif|bmp)$/i;
const VIDEO_NAMES = /\.(mp4|webm)$/i;

/* The working copy of a photo (edited and sent) and the edited result are at most this many pixels long. */
const WORK_SIDE = 2400;
const LONG_SIDE = 2000;
const MAX_ZOOM = 4;

const clamp = (value, min, max) => Math.min(max, Math.max(min, value));
const once = (target, event) => new Promise((resolve) => target.addEventListener(event, resolve, { once: true }));
/* Some phones never load a video until it is tapped: give up after a while instead of waiting forever. */
const within = (promise, ms) => Promise.race([promise, new Promise((resolve, reject) => setTimeout(() => reject(new Error('timeout')), ms))]);
const frame = () => new Promise((resolve) => requestAnimationFrame(resolve));
const ratioOf = (aspect) => {
    const [w, h] = aspect.split(':').map(Number);
    return w / h;
};
const minutes = (seconds) => {
    const whole = Math.floor(seconds);
    return `${Math.floor(whole / 60)}:${String(whole % 60).padStart(2, '0')}.${Math.floor((seconds - whole) * 10)}`;
};

function loadImage(url) {
    return new Promise((resolve, reject) => {
        const image = new Image();
        image.decoding = 'async';
        image.onload = () => resolve(image);
        image.onerror = reject;
        image.src = url;
    });
}

function toBlob(canvas, quality = 0.9) {
    return new Promise((resolve, reject) => canvas.toBlob((blob) => (blob ? resolve(blob) : reject(new Error('empty'))), 'image/jpeg', quality));
}

/*
 * Photo, video or neither. Gallery apps do not always send a type (or send "image/jpg", HEIC, ...), so
 * the name counts too; the server decides in the end.
 */
function kindOf(file) {
    const type = (file.type || '').toLowerCase();
    if (VIDEO_TYPES.includes(type) || (!type.startsWith('image/') && VIDEO_NAMES.test(file.name))) return 'video';
    if (type.startsWith('video/')) return 'other-video';
    if (type.startsWith('image/') || PHOTO_NAMES.test(file.name)) return 'photo';
    return null;
}

/* A JPEG copy of the photo, upright, at most WORK_SIDE pixels long; null when this browser cannot read it. */
async function decodePhoto(file) {
    const url = URL.createObjectURL(file);
    try {
        const image = await within(loadImage(url), 30000);
        const scale = Math.min(1, WORK_SIDE / Math.max(image.naturalWidth, image.naturalHeight));
        const canvas = document.createElement('canvas');
        canvas.width = Math.max(1, Math.round(image.naturalWidth * scale));
        canvas.height = Math.max(1, Math.round(image.naturalHeight * scale));
        const context = canvas.getContext('2d');
        context.imageSmoothingQuality = 'high';
        context.drawImage(image, 0, 0, canvas.width, canvas.height);
        return await toBlob(canvas, 0.9);
    } catch {
        return null;
    } finally {
        URL.revokeObjectURL(url);
    }
}

/* ---------- Light and colour ---------- */

const NO_ADJUST = { brightness: 0, contrast: 0, saturation: 0 };

const cssFilter = ({ brightness, contrast, saturation }) =>
    brightness || contrast || saturation ? `brightness(${1 + brightness / 100}) contrast(${1 + contrast / 100}) saturate(${1 + saturation / 100})` : 'none';

/* Canvas filters (Chrome, Edge, Firefox, Safari 18+); otherwise the same changes are made pixel by pixel. */
const canvasCanFilter = (() => {
    const context = document.createElement('canvas').getContext('2d');
    if (!context || !('filter' in context)) return false;
    context.filter = 'brightness(1.1)';
    return context.filter === 'brightness(1.1)';
})();

function adjustPixels(context, width, height, { brightness, contrast, saturation }) {
    const b = 1 + brightness / 100;
    const c = 1 + contrast / 100;
    const s = 1 + saturation / 100;
    const image = context.getImageData(0, 0, width, height);
    const d = image.data;
    for (let i = 0; i < d.length; i += 4) {
        const r = (d[i] * b - 128) * c + 128;
        const g = (d[i + 1] * b - 128) * c + 128;
        const bl = (d[i + 2] * b - 128) * c + 128;
        const grey = 0.2126 * r + 0.7152 * g + 0.0722 * bl;
        d[i] = grey + (r - grey) * s;
        d[i + 1] = grey + (g - grey) * s;
        d[i + 2] = grey + (bl - grey) * s;
    }
    context.putImageData(image, 0, 0);
}

/* ---------- Crop ---------- */

/*
 * The crop, independent of the screen: the shape (aspect), zoom, quarter turns, and where the photo sits
 * (x, y: how far its middle is from the middle of the crop, as a share of the crop's width and height).
 */
const freshCrop = (aspect) => ({ aspect, zoom: 1, rotation: 0, x: 0, y: 0, ...NO_ADJUST });

/* Size of the crop in pixels of the (turned) photo; keeps the photo covering the whole crop. */
function cropBox(width, height, crop) {
    const turned = crop.rotation % 180 !== 0;
    const W = turned ? height : width;
    const H = turned ? width : height;
    const ratio = crop.aspect === 'free' ? W / H : ratioOf(crop.aspect);
    const fullWidth = W / H > ratio ? H * ratio : W;
    const cw = fullWidth / crop.zoom;
    const ch = cw / ratio;
    const maxX = (W - cw) / 2 / cw;
    const maxY = (H - ch) / 2 / ch;
    crop.x = clamp(crop.x, -maxX, maxX);
    crop.y = clamp(crop.y, -maxY, maxY);
    return { ratio, cw, ch };
}

/* The cropped, turned and adjusted photo as a JPEG, at most LONG_SIDE pixels long. */
async function renderPhoto(image, crop) {
    const width = image.naturalWidth;
    const height = image.naturalHeight;
    const { cw, ch } = cropBox(width, height, crop);
    const scale = Math.min(1, LONG_SIDE / Math.max(cw, ch));
    const canvas = document.createElement('canvas');
    canvas.width = Math.max(1, Math.round(cw * scale));
    canvas.height = Math.max(1, Math.round(ch * scale));
    const context = canvas.getContext('2d');
    const filter = cssFilter(crop);
    if (canvasCanFilter) context.filter = filter;
    context.imageSmoothingQuality = 'high';
    context.translate(canvas.width / 2, canvas.height / 2);
    context.scale(scale, scale);
    context.translate(crop.x * cw, crop.y * ch);
    context.rotate((crop.rotation * Math.PI) / 180);
    context.drawImage(image, -width / 2, -height / 2, width, height);
    if (!canvasCanFilter && filter !== 'none') {
        context.setTransform(1, 0, 0, 1, 0, 0);
        adjustPixels(context, canvas.width, canvas.height, crop);
    }
    return toBlob(canvas);
}

/* A small square picture for the list (drawn from a photo, an edited photo or a video frame). */
async function thumbnail(blob) {
    const url = URL.createObjectURL(blob);
    try {
        const image = await loadImage(url);
        const size = 160;
        const canvas = document.createElement('canvas');
        canvas.width = size;
        canvas.height = size;
        const side = Math.min(image.naturalWidth, image.naturalHeight);
        canvas
            .getContext('2d')
            .drawImage(image, (image.naturalWidth - side) / 2, (image.naturalHeight - side) / 2, side, side, 0, 0, size, size);
        return canvas.toDataURL('image/jpeg', 0.8);
    } finally {
        URL.revokeObjectURL(url);
    }
}

/* ---------- Video frames ---------- */

async function seek(video, seconds) {
    if (Math.abs(video.currentTime - seconds) < 0.01 && video.readyState >= 2) return;
    const seeked = once(video, 'seeked');
    video.currentTime = seconds;
    await within(seeked, 8000);
}

/* The frame at this moment as a JPEG (the cover picture), at most 1280 pixels wide. */
async function grabFrame(video, seconds) {
    await seek(video, seconds);
    await frame();
    const scale = Math.min(1, 1280 / (video.videoWidth || 1280));
    const canvas = document.createElement('canvas');
    canvas.width = Math.max(1, Math.round((video.videoWidth || 1280) * scale));
    canvas.height = Math.max(1, Math.round((video.videoHeight || 720) * scale));
    canvas.getContext('2d').drawImage(video, 0, 0, canvas.width, canvas.height);
    return toBlob(canvas, 0.85);
}

async function openVideo(url) {
    const video = document.createElement('video');
    video.muted = true;
    video.playsInline = true;
    video.preload = 'auto';
    video.src = url;
    if (video.readyState < 1) await within(once(video, 'loadedmetadata'), 8000);
    return video;
}

/* ---------- Dialogs ---------- */

function openDialog(dialog) {
    return new Promise((resolve) => {
        dialog.returnValue = '';
        dialog.addEventListener('close', () => resolve(dialog.returnValue === 'done'), { once: true });
        dialog.showModal();
    });
}

/* Photo editor: returns the new crop, or null when cancelled. */
async function editPhoto(item, aspects) {
    const dialog = document.getElementById('photo-editor');
    const stage = dialog.querySelector('[data-stage]');
    const picture = dialog.querySelector('[data-photo]');
    const zoom = dialog.querySelector('[data-zoom]');
    const sliders = [...dialog.querySelectorAll('[data-adjust]')];
    const choices = dialog.querySelector('[data-aspect-choices]');

    const url = URL.createObjectURL(item.work ?? item.file);
    const image = await loadImage(url).catch(() => null);
    if (!image) {
        URL.revokeObjectURL(url);
        return null;
    }
    picture.src = url;
    picture.style.width = `${image.naturalWidth}px`;
    picture.style.height = `${image.naturalHeight}px`;

    const crop = { ...(item.crop ?? freshCrop(aspects[0])) };
    choices.hidden = aspects.length < 2;
    dialog.querySelectorAll('[data-aspect-option]').forEach((option) => {
        option.hidden = !aspects.includes(option.dataset.aspectOption);
        option.querySelector('input').checked = option.dataset.aspectOption === crop.aspect;
    });

    let queued = false;
    const draw = () => {
        if (queued) return;
        queued = true;
        requestAnimationFrame(() => {
            queued = false;
            const { ratio, cw } = cropBox(image.naturalWidth, image.naturalHeight, crop);
            stage.style.aspectRatio = String(ratio);
            stage.style.width = `min(100%, ${(52 * ratio).toFixed(2)}dvh)`;
            const shown = stage.clientWidth || 1;
            const scale = shown / cw;
            const height = shown / ratio;
            picture.style.transform = `translate(-50%, -50%) translate(${crop.x * shown}px, ${crop.y * height}px) rotate(${crop.rotation}deg) scale(${scale})`;
            picture.style.filter = cssFilter(crop);
            zoom.value = String(crop.zoom);
            sliders.forEach((slider) => (slider.value = String(crop[slider.dataset.adjust])));
        });
    };

    // Moving with a finger or the mouse; two fingers zoom.
    const pointers = new Map();
    let pinch = null;
    const spread = () => {
        const [a, b] = [...pointers.values()];
        return Math.hypot(a.x - b.x, a.y - b.y) || 1;
    };
    const controller = new AbortController();
    const on = (target, event, handler) => target.addEventListener(event, handler, { signal: controller.signal });

    on(stage, 'pointerdown', (event) => {
        stage.setPointerCapture(event.pointerId);
        pointers.set(event.pointerId, { x: event.clientX, y: event.clientY });
        if (pointers.size === 2) pinch = { spread: spread(), zoom: crop.zoom };
    });
    on(stage, 'pointermove', (event) => {
        const last = pointers.get(event.pointerId);
        if (!last) return;
        pointers.set(event.pointerId, { x: event.clientX, y: event.clientY });
        if (pointers.size === 1) {
            const shown = stage.clientWidth || 1;
            crop.x += (event.clientX - last.x) / shown;
            crop.y += (event.clientY - last.y) / (stage.clientHeight || 1);
        } else if (pinch) {
            crop.zoom = clamp((pinch.zoom * spread()) / pinch.spread, 1, MAX_ZOOM);
        }
        draw();
    });
    const lift = (event) => {
        pointers.delete(event.pointerId);
        if (pointers.size < 2) pinch = null;
    };
    on(stage, 'pointerup', lift);
    on(stage, 'pointercancel', lift);
    on(stage, 'wheel', (event) => {
        event.preventDefault();
        crop.zoom = clamp(crop.zoom * (1 - event.deltaY * 0.0015), 1, MAX_ZOOM);
        draw();
    });
    on(stage, 'keydown', (event) => {
        const step = event.shiftKey ? 0.1 : 0.02;
        const moves = { ArrowLeft: [step, 0], ArrowRight: [-step, 0], ArrowUp: [0, step], ArrowDown: [0, -step] };
        if (!moves[event.key]) return;
        event.preventDefault();
        crop.x += moves[event.key][0];
        crop.y += moves[event.key][1];
        draw();
    });
    on(zoom, 'input', () => {
        crop.zoom = Number(zoom.value);
        draw();
    });
    sliders.forEach((slider) =>
        on(slider, 'input', () => {
            crop[slider.dataset.adjust] = Number(slider.value);
            draw();
        }),
    );
    on(choices, 'change', (event) => {
        crop.aspect = event.target.value;
        draw();
    });
    on(dialog.querySelector('[data-rotate]'), 'click', () => {
        crop.rotation = (crop.rotation + 90) % 360;
        crop.x = 0;
        crop.y = 0;
        draw();
    });
    on(dialog.querySelector('[data-reset]'), 'click', () => {
        Object.assign(crop, freshCrop(crop.aspect));
        draw();
    });

    const done = openDialog(dialog);
    draw();
    const accepted = await done;
    controller.abort();
    picture.removeAttribute('src');
    URL.revokeObjectURL(url);
    return accepted ? crop : null;
}

/* Video editor: returns { clip, coverAt, poster } or null when cancelled. */
async function editVideo(item) {
    const dialog = document.getElementById('video-editor');
    const video = dialog.querySelector('[data-video]');
    const field = (name) => dialog.querySelector(`[data-${name}]`);
    const out = (name) => dialog.querySelector(`[data-${name}-out]`);
    const [start, end, cover] = ['start', 'end', 'cover'].map(field);

    video.src = item.videoUrl;
    if (video.readyState < 1) {
        try {
            await within(once(video, 'loadedmetadata'), 10000);
        } catch {
            video.removeAttribute('src');
            return null;
        }
    }
    const length = Number.isFinite(video.duration) ? video.duration : 0;
    [start, end, cover].forEach((slider) => (slider.max = String(length.toFixed(1))));

    const set = (clipStart, clipEnd, coverAt) => {
        start.value = String(clipStart);
        end.value = String(clipEnd);
        cover.value = String(coverAt);
        show();
    };
    const show = () => {
        out('start').textContent = minutes(Number(start.value));
        out('end').textContent = minutes(Number(end.value));
        out('cover').textContent = minutes(Number(cover.value));
    };
    set(item.clip?.start ?? 0, item.clip?.end ?? length, item.coverAt ?? 0);

    const controller = new AbortController();
    const on = (target, event, handler) => target.addEventListener(event, handler, { signal: controller.signal });
    const keepOrder = (moved) => {
        let a = Number(start.value);
        let b = Number(end.value);
        if (b - a < 0.5) {
            if (moved === start) b = Math.min(length, a + 0.5);
            else a = Math.max(0, b - 0.5);
        }
        set(a, b, clamp(Number(cover.value), a, b));
    };
    on(start, 'input', () => {
        keepOrder(start);
        video.currentTime = Number(start.value);
    });
    on(end, 'input', () => {
        keepOrder(end);
        video.currentTime = Number(end.value);
    });
    on(cover, 'input', () => {
        cover.value = String(clamp(Number(cover.value), Number(start.value), Number(end.value)));
        show();
        video.currentTime = Number(cover.value);
    });
    on(dialog.querySelector('[data-reset]'), 'click', () => {
        set(0, length, 0);
        video.currentTime = 0;
    });

    video.currentTime = Number(cover.value);
    const accepted = await openDialog(dialog);
    controller.abort();

    if (!accepted) {
        video.removeAttribute('src');
        video.load();
        return null;
    }

    const clipStart = Number(start.value);
    const clipEnd = Number(end.value);
    const coverAt = Number(cover.value);
    const poster = await grabFrame(video, coverAt).catch(() => null);
    video.removeAttribute('src');
    video.load();

    return {
        clip: clipStart > 0.05 || clipEnd < length - 0.05 ? { start: clipStart, end: clipEnd < length - 0.05 ? clipEnd : null } : null,
        coverAt,
        poster,
    };
}

/* ---------- Upload ---------- */

function post(url, data, onProgress) {
    return new Promise((resolve) => {
        const request = new XMLHttpRequest();
        request.open('POST', url);
        request.setRequestHeader('Accept', 'application/json');
        request.setRequestHeader('X-Requested-With', 'XMLHttpRequest');
        request.upload.addEventListener('progress', (event) => {
            if (event.lengthComputable) onProgress(Math.round((event.loaded / event.total) * 100));
        });
        request.addEventListener('load', () => {
            let body = null;
            try {
                body = JSON.parse(request.responseText);
            } catch {
                body = null;
            }
            if (request.status >= 200 && request.status < 300) resolve({ ok: true });
            else if (request.status === 422 && body?.errors) resolve({ ok: false, message: Object.values(body.errors).flat()[0] });
            else if (request.status === 419) resolve({ ok: false, message: say('expired'), stop: true });
            else resolve({ ok: false, message: `${say('failed')} (${request.status || 0})` });
        });
        request.addEventListener('error', () => resolve({ ok: false, message: say('failed') }));
        request.send(data);
    });
}

export function attachUploader(form) {
    const input = form.querySelector('input[type="file"]');
    const list = form.querySelector('[data-upload-queue]');
    const status = form.querySelector('[data-upload-status]');
    const button = form.querySelector('[data-upload-button]');
    const buttonLabel = form.querySelector('[data-upload-label]');
    const shared = form.querySelector('input[name="alt_text"]');
    const template = document.getElementById('upload-item');
    if (!input || !list || !template) return;

    const several = 'multiple' in form.dataset;
    const aspects = (form.dataset.aspects || 'free').split(',');
    const takesVideo = input.accept.split(',').some((type) => VIDEO_TYPES.includes(type));
    const room = form.dataset.left ? Number(form.dataset.left) : Infinity;
    const maxImage = Number(TEXT.maxImageKb || 10240) * 1024;
    const maxVideo = Number(TEXT.maxVideoKb || 40960) * 1024;
    const items = [];
    const needDescription = several ? say('needDescription') : say('needDescriptionOne');
    let busy = false;
    let thumbs = Promise.resolve();

    // Taken over from here: several files, and the descriptions are checked here before anything is sent.
    input.multiple = several;
    input.required = false;
    // Any photo or video, so phone gallery apps (Google Photos) offer everything; checked below and on the server.
    input.accept = takesVideo ? 'image/*,video/*' : 'image/*';
    if (several) shared.required = false;
    form.querySelectorAll('[data-label-js]').forEach((label) => (label.textContent = label.dataset.labelJs));
    form.querySelectorAll('[data-js-only]').forEach((element) => (element.hidden = false));

    const setState = (item, text, tone = 'normal') => {
        const state = item.element.querySelector('[data-state]');
        state.textContent = text;
        state.classList.toggle('text-emerald-700', tone === 'good');
    };
    const setError = (item, message) => {
        const error = item.element.querySelector('[data-error]');
        error.textContent = message || '';
        error.hidden = !message;
        item.element.classList.toggle('border-rose-300', Boolean(message));
    };
    const pending = () => items.filter((item) => !item.done && !item.invalid);

    const refresh = () => {
        list.hidden = items.length === 0;
        const count = pending().length;
        buttonLabel.textContent = several && count > 0 ? say('uploadCount', { count }) : say('uploadOne');
        items.forEach((item, index) => {
            const caption = item.element.querySelector('[data-caption]');
            caption.setAttribute('aria-label', say('descriptionOf', { kind: say(item.kind).toLowerCase(), number: index + 1 }));
        });
    };

    const showThumb = (item, source) => {
        const picture = item.element.querySelector('[data-thumb]');
        picture.src = source;
        picture.hidden = false;
    };

    const prepareThumb = (item) => {
        thumbs = thumbs
            .then(async () => {
                if (item.kind === 'photo') {
                    setState(item, say('preparing'));
                    item.work = await decodePhoto(item.file);
                    if (!item.work && !IMAGE_TYPES.includes(item.file.type)) {
                        refuse(item, say('notSupported'));
                        return;
                    }
                    setState(item, say('waiting'));
                    showThumb(item, await thumbnail(item.work ?? item.file));
                    return;
                }
                const video = await openVideo(item.videoUrl);
                const coverAt = Math.min(1, (video.duration || 0) / 2);
                const poster = await grabFrame(video, coverAt);
                video.removeAttribute('src');
                video.load();
                // A cover chosen in the editor meanwhile wins over this automatic one.
                if (item.edited) return;
                Object.assign(item, { coverAt, poster });
                showThumb(item, await thumbnail(poster));
            })
            .catch(() => {});
        item.ready = thumbs;
    };

    // Shown with its reason and never sent.
    const refuse = (item, message) => {
        item.invalid = true;
        item.unsupported = true;
        setState(item, '');
        setError(item, message);
        item.element.querySelector('[data-edit]').hidden = true;
        checkRoom();
        refresh();
    };

    const remove = (item) => {
        items.splice(items.indexOf(item), 1);
        item.element.remove();
        if (item.videoUrl) URL.revokeObjectURL(item.videoUrl);
        checkRoom();
        refresh();
    };

    // The gallery holds a limited number: the ones over it are marked and not sent.
    const checkRoom = () => {
        let fits = room;
        items.forEach((item) => {
            if (item.unsupported) return;
            if (item.done) {
                fits -= 1;
                return;
            }
            const over = fits <= 0;
            if (over !== Boolean(item.overRoom)) setError(item, over ? say('tooMany', { count: Math.max(0, fits) }) : '');
            item.overRoom = over;
            item.invalid = over;
            if (!over) fits -= 1;
        });
    };

    const add = (file) => {
        const found = kindOf(file);
        const kind = found === 'other-video' ? null : found;
        const element = template.content.firstElementChild.cloneNode(true);
        const item = { file, kind: kind ?? 'photo', element, crop: null, clip: null, poster: null, done: false, invalid: false };
        items.push(item);
        list.append(element);

        element.querySelector('[data-kind]').textContent = kind ? say(kind) : file.name;
        element.querySelector('[data-caption-wrap]').hidden = !several;
        element.querySelector('[data-edit-label]').textContent = say(item.kind === 'video' ? 'editVideo' : 'editPhoto');
        element.querySelector('[data-video-icon]').hidden = item.kind !== 'video';
        element.querySelector('[data-remove]').addEventListener('click', () => !busy && remove(item));

        const problem = !kind
            ? say('notSupported')
            : kind === 'video' && !takesVideo
              ? say('photosOnly')
              : kind === 'video' && file.size > maxVideo
                ? say('tooBigVideo')
                : kind === 'photo' && file.size > maxImage * 4
                  ? say('tooBigPhoto')
                  : '';
        if (problem) {
            item.invalid = true;
            item.unsupported = true;
            setError(item, problem);
            element.querySelector('[data-edit]').hidden = true;
            return;
        }

        if (kind === 'video') item.videoUrl = URL.createObjectURL(file);
        setState(item, say('waiting'));
        prepareThumb(item);

        element.querySelector('[data-edit]').addEventListener('click', async () => {
            if (busy) return;
            if (item.kind === 'photo') {
                const crop = await editPhoto(item, aspects);
                if (!crop) return;
                item.crop = crop;
                setState(item, say('preparing'));
                const url = URL.createObjectURL(item.work ?? file);
                const image = await loadImage(url).catch(() => null);
                item.output = image ? await renderPhoto(image, crop).catch(() => null) : null;
                URL.revokeObjectURL(url);
                if (item.output) showThumb(item, await thumbnail(item.output));
            } else {
                const edit = await editVideo(item);
                if (!edit) return;
                item.edited = true;
                Object.assign(item, edit);
                if (item.poster) showThumb(item, await thumbnail(item.poster));
            }
            element.querySelector('[data-edited]').hidden = false;
            setError(item, '');
            setState(item, say('waiting'));
        });
    };

    input.addEventListener('change', () => {
        if (busy) return;
        if (!several) [...items].forEach(remove);
        [...input.files].slice(0, several ? 50 : 1).forEach(add);
        input.value = '';
        status.textContent = '';
        checkRoom();
        refresh();
    });

    // A photo goes as edited, else as its working copy; the original only when this browser could not read it.
    const fileToSend = async (item) => {
        if (item.kind === 'video') return [item.file, item.file.name];
        await item.ready;
        if (item.output) return [item.output, 'photo.jpg'];
        if (item.work) return [item.work, 'photo.jpg'];
        return [item.file, item.file.name];
    };

    const send = async (item) => {
        setError(item, '');
        setState(item, say('preparing'));
        const bar = item.element.querySelector('[data-progress]');
        const [file, name] = await fileToSend(item);

        const data = new FormData();
        form.querySelectorAll('input[type="hidden"]').forEach((hidden) => data.append(hidden.name, hidden.value));
        data.append('alt_text', item.element.querySelector('[data-caption]').value.trim() || shared.value.trim());
        data.append('file', file, name);
        if (item.kind === 'video') {
            if (item.poster) data.append('poster', item.poster, 'cover.jpg');
            if (item.clip?.start) data.append('clip_start', item.clip.start.toFixed(1));
            if (item.clip?.end) data.append('clip_end', item.clip.end.toFixed(1));
        }

        bar.hidden = false;
        const result = await post(form.action, data, (percent) => {
            bar.firstElementChild.style.width = `${percent}%`;
            setState(item, say('uploading', { percent }));
        });
        bar.hidden = true;

        if (result.ok) {
            item.done = true;
            setState(item, say('added'), 'good');
            item.element.querySelector('[data-edit]').hidden = true;
            item.element.querySelector('[data-remove]').hidden = true;
        } else {
            setState(item, '');
            setError(item, result.message);
        }
        return result;
    };

    const stayWarning = (event) => {
        event.preventDefault();
        event.returnValue = '';
    };

    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        if (busy) return;

        const toSend = pending();
        if (toSend.length === 0) {
            status.textContent = say('pickFirst');
            input.focus();
            return;
        }

        // Every one needs a description: its own, or the one for all.
        const missing = toSend.filter((item) => (item.element.querySelector('[data-caption]').value.trim() || shared.value.trim()).length < 3);
        if (missing.length) {
            missing.forEach((item) => setError(item, needDescription));
            (several ? missing[0].element.querySelector('[data-caption]') : shared).focus();
            return;
        }

        busy = true;
        button.disabled = true;
        input.disabled = true;
        window.addEventListener('beforeunload', stayWarning);
        status.textContent = '';

        let added = 0;
        let tried = 0;
        for (const item of toSend) {
            await item.ready;
            if (item.invalid) continue;
            tried += 1;
            const result = await send(item);
            if (result.ok) added += 1;
            if (result.stop) break;
        }

        window.removeEventListener('beforeunload', stayWarning);
        busy = false;

        if (added > 0 && added === tried) {
            status.textContent = say('allAdded');
            history.replaceState(null, '', `#${form.querySelector('input[name="placement"]').value}`);
            setTimeout(() => location.reload(), 500);
            return;
        }

        button.disabled = false;
        input.disabled = false;
        status.textContent = say('someFailed', { done: added, total: tried });
        refresh();
    });

    refresh();
}
