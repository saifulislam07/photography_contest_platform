// Deadline night: many visitors browsing, some signing up, entrants uploading a large
// photo straight to the bucket, saving an entry and paying with the fake gateway.
//
//   k6 run -e BASE_URL=https://staging.example.com -e LOADTEST_PASSWORD=… tests/load/deadline-night.js
//
// Profiles: PROFILE=smoke (1–2 VUs, a minute) | PROFILE=deadline (default; see README.md for targets).
import http from 'k6/http';
import exec from 'k6/execution';
import { check, group, sleep, fail } from 'k6';
import { Trend, Counter } from 'k6/metrics';
import { BASE_URL, get, inertiaPage, jsonHeaders, login, logout, accountFor } from './lib/app.js';

const FILE = open(__ENV.FILE || './fixtures/photo-30mb.jpg', 'b');
const PART_SIZE = 10 * 1024 * 1024; // the uploader's part size

// Durations in milliseconds (time trends): browser → bucket upload, media queue, cart → paid.
const uploadTime = new Trend('upload_time', true);
const processingTime = new Trend('processing_time', true);
const checkoutTime = new Trend('checkout_time', true);
const paidOrders = new Counter('paid_orders');

const PROFILES = {
    // Proves the script and the setup: one or two users.
    smoke: {
        browse: { executor: 'constant-vus', vus: 2, duration: '1m', exec: 'browse' },
        register: { executor: 'per-vu-iterations', vus: 1, iterations: 2, exec: 'register', startTime: '5s' },
        submit: { executor: 'per-vu-iterations', vus: 1, iterations: 2, exec: 'submit', maxDuration: '5m' },
    },
    // A developer machine (single-process PHP server): latency per request, not capacity.
    local: {
        browse: { executor: 'constant-arrival-rate', exec: 'browse', rate: 3, timeUnit: '1s', duration: '3m', preAllocatedVUs: 10, maxVUs: 20 },
        register: { executor: 'constant-arrival-rate', exec: 'register', rate: 6, timeUnit: '1m', duration: '3m', preAllocatedVUs: 2, maxVUs: 4 },
        submit: { executor: 'constant-vus', exec: 'submit', vus: 3, duration: '3m' },
    },
};

export const options = {
    scenarios: PROFILES[__ENV.PROFILE]
        ? PROFILES[__ENV.PROFILE]
        : {
              // Public pages: the share of traffic that never logs in.
              browse: {
                  executor: 'ramping-arrival-rate',
                  exec: 'browse',
                  startRate: 5,
                  timeUnit: '1s',
                  preAllocatedVUs: 50,
                  maxVUs: 300,
                  stages: [
                      { target: 30, duration: '5m' },
                      { target: 60, duration: '10m' },
                      { target: 60, duration: '10m' },
                      { target: 0, duration: '2m' },
                  ],
              },
              register: {
                  executor: 'constant-arrival-rate',
                  exec: 'register',
                  rate: 2,
                  timeUnit: '1s',
                  duration: '25m',
                  preAllocatedVUs: 10,
                  maxVUs: 40,
              },
              // Entrants finishing their submission in the last hour.
              submit: {
                  executor: 'ramping-vus',
                  exec: 'submit',
                  startVUs: 0,
                  stages: [
                      { target: 50, duration: '5m' },
                      { target: 150, duration: '10m' },
                      { target: 150, duration: '10m' },
                      { target: 0, duration: '2m' },
                  ],
              },
          },
    thresholds: {
        http_req_failed: ['rate<0.01'],
        'http_req_duration{kind:page}': ['p(95)<800'],
        'http_req_duration{kind:api}': ['p(95)<500'],
        upload_time: ['p(95)<60000'],
        processing_time: ['p(95)<120000'],
        checkout_time: ['p(95)<5000'],
        checks: ['rate>0.99'],
    },
};

const PUBLIC_PAGES = ['/', '/categories', '/fees-and-deadlines', '/prizes', '/jury', '/faq'];

export function browse() {
    const path = PUBLIC_PAGES[Math.floor(Math.random() * PUBLIC_PAGES.length)];
    const res = get(path, { kind: 'page' });
    check(res, { 'public page 200': (r) => r.status === 200 });
    sleep(Math.random() * 3);
}

export function register() {
    get('/register', { kind: 'page' });
    const id = `${exec.vu.idInTest}-${exec.scenario.iterationInTest}-${Date.now()}`;
    const res = http.post(
        `${BASE_URL}/register`,
        JSON.stringify({
            name: `Load Signup ${id}`,
            email: `signup-${id}@loadtest.invalid`,
            password: __ENV.LOADTEST_PASSWORD,
            password_confirmation: __ENV.LOADTEST_PASSWORD,
            country: 'BD',
            terms: true,
        }),
        { headers: jsonHeaders(), tags: { name: 'POST /register', kind: 'api' } },
    );
    check(res, { 'registered': (r) => [200, 201, 204, 302].includes(r.status) });
    logout();
}

export function submit() {
    login(accountFor(exec.vu.idInTest));

    group('entry builder', () => {
        const page = inertiaPage(get('/account/entries/new', { kind: 'page' }));
        // A single-image colour category that takes a file this big and has room for another entry.
        const category = (page.props.categories || []).find(
            (c) =>
                c.minImages === 1 &&
                !c.isMonochrome &&
                !c.isYouth &&
                (c.remaining === null || c.remaining > 0) &&
                c.upload.maxFileBytes >= FILE.byteLength &&
                c.upload.allowedMimes.includes('image/jpeg'),
        );
        if (!category) fail('No open single-image colour category with room: is the edition taking entries?');

        const uploadId = uploadPhoto(category.id);
        if (!uploadId) return;

        const entry = http.post(
            `${BASE_URL}/account/entries`,
            JSON.stringify({
                category_id: category.id,
                title: `Load test ${exec.vu.idInTest}-${exec.vu.iterationInScenario}`,
                ai_declaration: 'none',
                editing_declaration_accepted: true,
                images: [{ upload_id: uploadId }],
                add_to_cart: true,
            }),
            { headers: jsonHeaders({ Accept: 'text/html' }), tags: { name: 'POST /account/entries', kind: 'page' } },
        );
        if (!check(entry, { 'entry in cart': (r) => r.url.includes('/account/cart') })) {
            console.warn(`Entry not added to the cart: ${entry.status} ${entry.url}`);
            return;
        }

        checkout();
    });

    logout();
}

function uploadPhoto(categoryId) {
    const started = Date.now();
    const start = http.post(
        `${BASE_URL}/uploads`,
        JSON.stringify({ category_id: categoryId, filename: 'loadtest.jpg', type: 'image/jpeg', size: FILE.byteLength }),
        { headers: jsonHeaders(), tags: { name: 'POST /uploads', kind: 'api' } },
    );
    if (!check(start, { 'upload started': (r) => r.status === 201 })) return null;
    const upload = start.json('upload');

    const parts = [];
    for (let part = 1, offset = 0; offset < FILE.byteLength; part++, offset += PART_SIZE) {
        const signed = http.post(`${BASE_URL}/uploads/${upload.id}/parts`, JSON.stringify({ partNumber: part }), {
            headers: jsonHeaders(),
            tags: { name: 'POST /uploads/{id}/parts', kind: 'api' },
        });
        if (!check(signed, { 'part signed': (r) => r.status === 200 })) return null;

        // Straight to the bucket: the bytes never touch PHP.
        const put = http.put(signed.json('url'), FILE.slice(offset, offset + PART_SIZE), {
            tags: { name: 'PUT bucket part', kind: 'bucket' },
            timeout: '120s',
        });
        if (!check(put, { 'part stored': (r) => r.status === 200 && r.headers.Etag })) return null;
        parts.push({ PartNumber: part, ETag: put.headers.Etag });
    }

    const done = http.post(`${BASE_URL}/uploads/${upload.id}/complete`, JSON.stringify({ parts }), {
        headers: jsonHeaders(),
        tags: { name: 'POST /uploads/{id}/complete', kind: 'api' },
    });
    if (!check(done, { 'upload completed': (r) => r.status === 200 })) return null;
    uploadTime.add(Date.now() - started);

    // The media queue makes the derivatives; the entry form waits for "ready" the same way.
    const processing = Date.now();
    for (let i = 0; i < 60; i++) {
        sleep(2);
        const status = http.get(`${BASE_URL}/uploads/${upload.id}`, { headers: jsonHeaders(), tags: { name: 'GET /uploads/{id}', kind: 'api' } });
        const state = status.json('upload.status');
        if (state === 'ready') {
            processingTime.add(Date.now() - processing);
            return upload.id;
        }
        if (state === 'rejected' || state === 'failed') {
            check(status, { 'upload accepted': () => false });
            return null;
        }
    }
    check(null, { 'upload processed in 2 minutes': () => false });
    return null;
}

function checkout() {
    const started = Date.now();
    const cart = inertiaPage(get('/account/cart', { kind: 'page' }));
    if (!(cart.props.gateways || []).some((g) => g.key === 'fake')) fail('The fake gateway is not offered: PAYMENTS_FAKE_ENABLED=true on staging?');

    // Checkout → fake gateway page (redirects are followed).
    const pay = http.post(`${BASE_URL}/account/checkout`, JSON.stringify({ gateway: 'fake' }), {
        headers: jsonHeaders({ Accept: 'text/html' }),
        tags: { name: 'POST /account/checkout', kind: 'page' },
    });
    if (!check(pay, { 'at the gateway': (r) => r.url.includes('/payments/fake/') })) {
        console.warn(`Checkout did not reach the gateway: ${pay.status} ${pay.url} ${String(pay.body).slice(0, 200)}`);
        return;
    }

    const approve = http.post(pay.url, { decision: 'approve' }, { tags: { name: 'POST fake gateway', kind: 'page' } });
    if (check(approve, { 'order paid': (r) => r.status === 200 && r.url.includes('/account/orders/') })) {
        paidOrders.add(1);
        checkoutTime.add(Date.now() - started);
    }
}
