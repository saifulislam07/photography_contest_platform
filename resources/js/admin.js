// Admin panel helpers (plain JS; the admin is Blade, not Inertia).
import Sortable from 'sortablejs';
import 'trix';
import 'trix/dist/trix.css';
import { initPhotoViewer } from './admin/photo-viewer';
import { initAdminUi, notify } from './admin/ui';

// Error tracking (Phase 20), only when a DSN was set at build time.
if (import.meta.env.VITE_SENTRY_DSN) {
    import('./sentry').then(({ initSentry }) => initSentry());
}

const IMAGE_TYPES = ['image/jpeg', 'image/png', 'image/webp', 'image/gif'];
const MAX_IMAGE_BYTES = 10 * 1024 * 1024;

// Rich text editor: only images, uploaded to medialibrary through our endpoint.
document.addEventListener('trix-file-accept', (event) => {
    if (!IMAGE_TYPES.includes(event.file.type) || event.file.size > MAX_IMAGE_BYTES) {
        event.preventDefault();
        notify('Only JPEG, PNG, WebP or GIF images up to 10 MB can be inserted.', 'error');
    }
});

document.addEventListener('trix-attachment-add', async (event) => {
    const { attachment } = event;
    if (!attachment.file) return;

    const uploadUrl = event.target.dataset.uploadUrl;
    const form = new FormData();
    form.append('file', attachment.file);

    try {
        const response = await fetch(uploadUrl, {
            method: 'POST',
            headers: {
                Accept: 'application/json',
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content,
            },
            body: form,
        });
        if (!response.ok) throw new Error(`Upload failed (${response.status})`);
        const { url, href } = await response.json();
        attachment.setAttributes({ url, href });
    } catch (error) {
        attachment.remove();
        notify(error.message, 'error');
    }
});

const browserZone = Intl.DateTimeFormat().resolvedOptions().timeZone;

function formatInZone(date, timeZone) {
    return new Intl.DateTimeFormat(undefined, {
        dateStyle: 'medium',
        timeStyle: 'short',
        timeZone,
    }).format(date);
}

// <time data-local-time datetime="...Z"> → "12 Jan 2027, 18:00 (Europe/Berlin)"
function renderLocalTimes(root = document) {
    root.querySelectorAll('[data-local-time]').forEach((el) => {
        const date = new Date(el.getAttribute('datetime'));
        if (!Number.isNaN(date.getTime())) {
            el.textContent = `${formatInZone(date, browserZone)} (your time, ${browserZone})`;
        }
    });
}

/**
 * Interpret a wall-clock "YYYY-MM-DDTHH:mm" in an IANA zone and return the real instant.
 * Uses the zone's offset at that moment (DST-aware) via Intl.
 */
function zonedWallTimeToDate(value, timeZone) {
    const [datePart, timePart = '00:00'] = value.split('T');
    const [y, m, d] = datePart.split('-').map(Number);
    const [hh, mm] = timePart.split(':').map(Number);
    const asUtc = Date.UTC(y, m - 1, d, hh, mm);

    const offsetAt = (instant) => {
        const parts = Object.fromEntries(
            new Intl.DateTimeFormat('en-US', {
                timeZone,
                hourCycle: 'h23',
                year: 'numeric',
                month: '2-digit',
                day: '2-digit',
                hour: '2-digit',
                minute: '2-digit',
            })
                .formatToParts(new Date(instant))
                .map((p) => [p.type, p.value]),
        );
        const wall = Date.UTC(parts.year, parts.month - 1, parts.day, parts.hour, parts.minute);
        return wall - instant;
    };

    // Two passes settle the offset around DST transitions.
    let instant = asUtc - offsetAt(asUtc);
    instant = asUtc - offsetAt(instant);
    return new Date(instant);
}

// <input type="datetime-local" data-zone="Asia/Dhaka" data-preview="#id"> → live "your time" preview.
function bindZonedInputs(root = document) {
    root.querySelectorAll('input[data-zone]').forEach((input) => {
        const preview = root.querySelector(input.dataset.preview);
        if (!preview) return;

        const update = () => {
            preview.textContent = input.value
                ? `${formatInZone(zonedWallTimeToDate(input.value, input.dataset.zone), browserZone)} your time (${browserZone})`
                : '';
        };

        input.addEventListener('input', update);
        update();
    });
}

// <ul data-sortable-url="..."><li data-id="1"><button data-drag-handle>… → POST {"ids": [...]} on drop.
function bindSortables(root = document) {
    const csrf = document.querySelector('meta[name="csrf-token"]')?.content;

    root.querySelectorAll('[data-sortable-url]').forEach((list) => {
        const status = list.parentElement.querySelector('[data-sortable-status]');
        const setStatus = (text) => status && (status.textContent = text);

        Sortable.create(list, {
            handle: '[data-drag-handle]',
            animation: 150,
            onEnd: async () => {
                const ids = [...list.querySelectorAll(':scope > [data-id]')].map((el) => Number(el.dataset.id));
                setStatus('Saving order…');
                try {
                    const response = await fetch(list.dataset.sortableUrl, {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            Accept: 'application/json',
                            'X-CSRF-TOKEN': csrf,
                        },
                        body: JSON.stringify({ ids }),
                    });
                    setStatus(response.ok ? 'Order saved.' : 'Could not save the order. Reload and try again.');
                } catch {
                    setStatus('Could not save the order. Check your connection.');
                }
            },
        });
    });
}

document.addEventListener('DOMContentLoaded', () => {
    initAdminUi();
    initPhotoViewer();
    renderLocalTimes();
    bindZonedInputs();
    bindSortables();
});
