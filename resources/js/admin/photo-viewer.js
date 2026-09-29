// Admin photo viewer: any element with data-photo='{"src","caption","exif":{label: value}}'
// opens a full-screen view — the image on the left, its EXIF beside it.
// ← / → move through the photos on the page, Esc closes.

let dialog;
let photos = [];
let index = 0;

function el(tag, className, text) {
    const node = document.createElement(tag);
    if (className) node.className = className;
    if (text !== undefined) node.textContent = text;
    return node;
}

function build() {
    dialog = el('dialog', 'photo-viewer m-0 h-dvh max-h-none w-screen max-w-none bg-black/95 p-0 text-white backdrop:bg-black/80');
    dialog.setAttribute('aria-label', 'Photo viewer');
    dialog.innerHTML = `
        <div class="flex h-full flex-col lg:flex-row">
            <div class="relative flex min-h-0 flex-1 items-center justify-center p-4 lg:p-8">
                <img data-pv-image alt="" class="max-h-full max-w-full object-contain shadow-2xl">
                <button type="button" data-pv-prev class="absolute top-1/2 left-3 -translate-y-1/2 rounded-full bg-white/10 px-3 py-2 text-2xl leading-none hover:bg-white/25" aria-label="Previous photo">&#8249;</button>
                <button type="button" data-pv-next class="absolute top-1/2 right-3 -translate-y-1/2 rounded-full bg-white/10 px-3 py-2 text-2xl leading-none hover:bg-white/25" aria-label="Next photo">&#8250;</button>
            </div>
            <aside class="max-h-[40vh] w-full shrink-0 overflow-y-auto border-t border-white/10 bg-neutral-900 p-5 lg:max-h-none lg:w-80 lg:border-t-0 lg:border-l">
                <div class="mb-4 flex items-start justify-between gap-3">
                    <div class="min-w-0">
                        <p class="text-[11px] font-semibold tracking-wider text-white/50 uppercase">EXIF</p>
                        <p data-pv-caption class="mt-1 text-sm font-medium break-words"></p>
                    </div>
                    <button type="button" data-pv-close class="rounded-lg px-2 py-1 text-white/70 hover:bg-white/10 hover:text-white" aria-label="Close">&#10005;</button>
                </div>
                <dl data-pv-exif class="space-y-2.5 text-sm"></dl>
                <div class="mt-6 flex items-center justify-between border-t border-white/10 pt-4 text-xs text-white/50">
                    <span data-pv-count></span>
                    <a data-pv-open target="_blank" rel="noopener" class="hover:text-white">Open image in a new tab ↗</a>
                </div>
                <p class="mt-3 text-[11px] text-white/40">← → next / previous · Esc close</p>
            </aside>
        </div>`;
    document.body.append(dialog);

    dialog.querySelector('[data-pv-close]').addEventListener('click', () => dialog.close());
    dialog.querySelector('[data-pv-prev]').addEventListener('click', () => show(index - 1));
    dialog.querySelector('[data-pv-next]').addEventListener('click', () => show(index + 1));
    dialog.addEventListener('keydown', (event) => {
        if (event.key === 'ArrowLeft') show(index - 1);
        if (event.key === 'ArrowRight') show(index + 1);
    });
    // A click on the dark area around the image closes the viewer.
    dialog.addEventListener('click', (event) => {
        if (event.target === dialog || event.target.matches('.photo-viewer > div > div')) dialog.close();
    });
}

function show(i) {
    if (!photos.length) return;
    index = (i + photos.length) % photos.length;
    const photo = photos[index];

    dialog.querySelector('[data-pv-image]').src = photo.src;
    dialog.querySelector('[data-pv-open]').href = photo.src;
    dialog.querySelector('[data-pv-caption]').textContent = photo.caption || '';
    dialog.querySelector('[data-pv-count]').textContent = photos.length > 1 ? `${index + 1} / ${photos.length}` : '';
    dialog.querySelectorAll('[data-pv-prev], [data-pv-next]').forEach((b) => b.classList.toggle('hidden', photos.length < 2));

    const list = dialog.querySelector('[data-pv-exif]');
    list.replaceChildren();
    const entries = Object.entries(photo.exif || {});
    if (!entries.length) {
        list.append(el('p', 'text-white/50', 'No EXIF data in this file.'));
    }
    for (const [label, value] of entries) {
        const row = el('div', 'flex justify-between gap-4 border-b border-white/5 pb-2');
        row.append(el('dt', 'shrink-0 text-white/50', label), el('dd', 'text-right font-medium break-all', String(value)));
        list.append(row);
    }

    // Warm the next image.
    if (photos.length > 1) new Image().src = photos[(index + 1) % photos.length].src;
}

export function initPhotoViewer() {
    document.addEventListener('click', (event) => {
        const trigger = event.target.closest('[data-photo]');
        if (!trigger) return;
        event.preventDefault();

        const all = [...document.querySelectorAll('[data-photo]')];
        photos = all.map((node) => {
            try {
                return JSON.parse(node.dataset.photo);
            } catch {
                return { src: '', caption: '', exif: {} };
            }
        });

        if (!dialog) build();
        show(all.indexOf(trigger));
        dialog.showModal();
    });
}
