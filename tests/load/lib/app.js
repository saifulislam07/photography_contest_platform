// Helpers for driving the Laravel app from k6: XSRF header, Inertia page props, login.
import http from 'k6/http';
import { check, fail } from 'k6';
import { parseHTML } from 'k6/html';

export const BASE_URL = (__ENV.BASE_URL || 'http://127.0.0.1:8000').replace(/\/$/, '');
export const PASSWORD = __ENV.LOADTEST_PASSWORD || '';

export function xsrf() {
    const cookies = http.cookieJar().cookiesForURL(BASE_URL);
    const token = (cookies['XSRF-TOKEN'] || [])[0];
    return token ? decodeURIComponent(token) : '';
}

// Headers for JSON calls (upload API) and form posts made the way the browser does.
export function jsonHeaders(extra = {}) {
    return {
        Accept: 'application/json',
        'Content-Type': 'application/json',
        'X-Requested-With': 'XMLHttpRequest',
        'X-XSRF-TOKEN': xsrf(),
        ...extra,
    };
}

// The Inertia page object embedded in a full HTML response.
export function inertiaPage(res) {
    const json = parseHTML(res.body).find('script[data-page]').text();
    if (!json) fail(`No Inertia page in ${res.url} (${res.status})`);
    return JSON.parse(json);
}

export function get(path, tags = {}) {
    return http.get(`${BASE_URL}${path}`, { tags: { page: path, ...tags } });
}

export function login(email) {
    get('/login', { name: 'login form' });
    const res = http.post(
        `${BASE_URL}/login`,
        JSON.stringify({ email, password: PASSWORD, remember: false }),
        { headers: jsonHeaders(), tags: { name: 'POST /login' } },
    );
    const ok = check(res, { 'logged in': (r) => r.status === 200 || r.status === 204 || r.status === 302 });
    if (!ok) fail(`Login failed for ${email}: ${res.status} ${String(res.body).slice(0, 200)}`);
}

export function logout() {
    http.post(`${BASE_URL}/logout`, null, { headers: jsonHeaders(), tags: { name: 'POST /logout' } });
    http.cookieJar().clear(BASE_URL);
}

// loadtest-1 … loadtest-N, created by `php artisan loadtest:prepare`.
export function accountFor(n) {
    const users = Number(__ENV.USERS || 200);
    return `loadtest-${((n - 1) % users) + 1}@loadtest.invalid`;
}
