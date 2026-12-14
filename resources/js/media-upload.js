/*
 * Photos & videos page (admin/media.blade.php). Loaded by app.js only on that page.
 *
 * Every upload form there ([data-media-upload]) also works without this script: one file, posted with the
 * page by its Upload button. With it, picking is uploading: each photo or video goes up the moment it is
 * picked, in its own request, one after another, with a progress bar, so a slow connection never has to
 * carry them all at once. "Our work" takes several at once. One that fails stays in the list with the reason.
 *
 * Files are sent as they are. The phone never redraws a photo: a weak phone runs out of memory on a big
 * photo and silently draws it black. The server turns photos upright, scales them down and re-encodes them.
 * The preview in the list is the picked file itself, shown by the browser.
 */

const TEXT = (() => {
    try {
        return JSON.parse(document.getElementById('media-upload-text')?.textContent || '{}');
    } catch {
        return {};
    }
})();
const say = (key, vars = {}) => String(TEXT[key] ?? key).replace(/:([a-z]+)/g, (match, name) => (name in vars ? String(vars[name]) : match));

const VIDEO_TYPES = ['video/mp4', 'video/webm'];
const PHOTO_NAMES = /\.(jpe?g|png|webp|heic|heif|avif|gif|bmp)$/i;
const VIDEO_NAMES = /\.(mp4|webm)$/i;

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
            else if (request.status === 419) resolve({ ok: false, message: say('expired') });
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
    const description = form.querySelector('input[name="alt_text"]');
    const template = document.getElementById('upload-item');
    if (!input || !list || !template) return;

    const several = 'multiple' in form.dataset;
    const takesVideo = input.accept.split(',').some((type) => VIDEO_TYPES.includes(type));
    const maxImage = Number(TEXT.maxImageKb || 10240) * 1024;
    const maxVideo = Number(TEXT.maxVideoKb || 40960) * 1024;
    let room = form.dataset.left ? Number(form.dataset.left) : Infinity;

    // Taken over from here: picking sends, so the Upload button (for pages without this script) goes.
    input.multiple = several;
    input.required = false;
    // Any photo or video, so phone gallery apps (Google Photos) offer everything; checked below and on the server.
    input.accept = takesVideo ? 'image/*,video/*' : 'image/*';
    if (description) description.required = false;
    form.querySelectorAll('[data-upload-button]').forEach((button) => (button.hidden = true));
    form.querySelectorAll('[data-label-js]').forEach((label) => (label.textContent = label.dataset.labelJs));
    form.querySelectorAll('[data-js-only]').forEach((element) => (element.hidden = false));

    let queue = Promise.resolve();
    let going = 0;
    let added = 0;
    let failed = 0;

    const stayWarning = (event) => {
        event.preventDefault();
        event.returnValue = '';
    };

    const setState = (item, text, tone = 'normal') => {
        const state = item.element.querySelector('[data-state]');
        state.textContent = text;
        state.classList.toggle('text-emerald-700', tone === 'good');
    };

    // Shown with its reason, with a button to take it off the list.
    const setError = (item, message) => {
        const error = item.element.querySelector('[data-error]');
        error.textContent = message;
        error.hidden = false;
        item.element.classList.add('border-rose-300');
        item.element.querySelector('[data-remove]').hidden = false;
    };

    const send = async (item) => {
        const bar = item.element.querySelector('[data-progress]');
        const data = new FormData();
        form.querySelectorAll('input[type="hidden"]').forEach((hidden) => data.append(hidden.name, hidden.value));
        if (description?.value.trim()) data.append('alt_text', description.value.trim());
        data.append('file', item.file, item.file.name || (item.kind === 'video' ? 'video.mp4' : 'photo.jpg'));

        setState(item, say('uploading', { percent: 0 }));
        bar.hidden = false;
        const result = await post(form.action, data, (percent) => {
            bar.firstElementChild.style.width = `${percent}%`;
            setState(item, say('uploading', { percent }));
        });
        bar.hidden = true;

        if (result.ok) {
            added += 1;
            setState(item, say('added'), 'good');
        } else {
            failed += 1;
            room += 1;
            setState(item, '');
            setError(item, result.message);
        }
    };

    // When the last one is done: all went up, so show them on the page; else say how many did.
    const finished = () => {
        going -= 1;
        if (going > 0) return;
        window.removeEventListener('beforeunload', stayWarning);
        if (failed === 0) {
            status.textContent = say('allAdded');
            history.replaceState(null, '', `#${form.querySelector('input[name="placement"]').value}`);
            setTimeout(() => location.reload(), 500);
            return;
        }
        status.textContent = say('someFailed', { done: added, total: added + failed });
    };

    const add = (file) => {
        const found = kindOf(file);
        const kind = found === 'other-video' ? null : found;
        const element = template.content.firstElementChild.cloneNode(true);
        const item = { file, kind, element };
        list.append(element);
        list.hidden = false;

        element.querySelector('[data-kind]').textContent = kind ? say(kind) : file.name;
        element.querySelector('[data-video-icon]').hidden = kind !== 'video';
        element.querySelector('[data-remove]').addEventListener('click', () => {
            element.remove();
            list.hidden = list.children.length === 0;
        });

        const problem = !kind
            ? say('notSupported')
            : kind === 'video' && !takesVideo
              ? say('photosOnly')
              : kind === 'video' && file.size > maxVideo
                ? say('tooBigVideo')
                : kind === 'photo' && file.size > maxImage
                  ? say('tooBigPhoto')
                  : room <= 0
                    ? say('tooMany', { count: 0 })
                    : '';
        if (problem) {
            setError(item, problem);
            return;
        }
        room -= 1;

        if (kind === 'photo') {
            const picture = element.querySelector('[data-thumb]');
            const url = URL.createObjectURL(file);
            picture.addEventListener('load', () => URL.revokeObjectURL(url), { once: true });
            picture.addEventListener('error', () => {
                URL.revokeObjectURL(url);
                picture.hidden = true;
            }, { once: true });
            picture.src = url;
            picture.hidden = false;
        }

        setState(item, say('waiting'));
        if (going === 0) window.addEventListener('beforeunload', stayWarning);
        going += 1;
        queue = queue.then(() => send(item)).then(finished, finished);
    };

    input.addEventListener('change', () => {
        status.textContent = '';
        if (!several) list.replaceChildren();
        [...input.files].slice(0, several ? 50 : 1).forEach(add);
        input.value = '';
    });

    // Without the button, Enter in the description would post the empty file field: nothing to send yet.
    form.addEventListener('submit', (event) => event.preventDefault());
}
