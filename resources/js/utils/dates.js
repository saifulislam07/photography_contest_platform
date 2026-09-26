// Date helpers. Times travel as ISO UTC strings; we show them in the visitor's
// timezone and offer the edition timezone as secondary information.

export const visitorTimeZone = Intl.DateTimeFormat().resolvedOptions().timeZone;

export function formatDateTime(iso, { timeZone = visitorTimeZone, withZone = false } = {}) {
    if (!iso) return '';
    return new Intl.DateTimeFormat(undefined, {
        dateStyle: 'medium',
        timeStyle: 'short',
        timeZone,
        ...(withZone ? { timeZoneName: 'short' } : {}),
    }).format(new Date(iso));
}

export function formatDate(iso, { timeZone = visitorTimeZone } = {}) {
    if (!iso) return '';
    return new Intl.DateTimeFormat(undefined, { dateStyle: 'medium', timeZone }).format(new Date(iso));
}

/** Remaining time split into parts; all zero once the target has passed. */
export function remaining(targetIso, now = Date.now()) {
    const diff = Math.max(0, new Date(targetIso).getTime() - now);
    const seconds = Math.floor(diff / 1000);

    return {
        done: diff === 0,
        days: Math.floor(seconds / 86400),
        hours: Math.floor((seconds % 86400) / 3600),
        minutes: Math.floor((seconds % 3600) / 60),
        seconds: seconds % 60,
    };
}
