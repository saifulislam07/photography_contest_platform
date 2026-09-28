// Optimistic score saving for the judging viewer (Phase 16).
//
// Every change is written to localStorage first, then everything pending is
// sent in one batch request. A failed request stays queued and is retried with
// backoff (and when the browser comes back online), so a reload or a lost
// connection never loses a score. Each change carries `revision` (the time it
// was made): the server ignores a retry older than what it already has.

import { reactive } from 'vue';
import { api } from '@/utils/uploadApi';

const BATCH = 50;

export function createScoreQueue({ storageKey, batchUrl, onSaved, onRejected }) {
    const state = reactive({ status: 'saved', pending: 0, error: '' });
    let queue = read();
    let flushing = false;
    let timer = null;
    let delay = 2000;

    function read() {
        try {
            return JSON.parse(localStorage.getItem(storageKey) || '{}');
        } catch {
            return {};
        }
    }

    function persist() {
        try {
            localStorage.setItem(storageKey, JSON.stringify(queue));
        } catch {
            // Private mode or full storage: the in-memory queue still retries.
        }
        state.pending = Object.keys(queue).length;
    }

    // patch: { value?, comment?, flagged? } — merged with anything not yet sent for this entry.
    function enqueue(id, patch) {
        const current = queue[id] ?? { payload: {} };
        queue[id] = { payload: { ...current.payload, ...patch }, revision: Date.now() };
        persist();
        flush();
    }

    async function flush() {
        if (flushing) return;
        flushing = true;
        clearTimeout(timer);

        while (Object.keys(queue).length) {
            const batch = Object.entries(queue).slice(0, BATCH).map(([id, { payload, revision }]) => ({ id: Number(id), ...payload, revision }));
            state.status = 'saving';

            try {
                const data = await api('PUT', batchUrl, { changes: batch });
                const sent = new Map(batch.map((change) => [change.id, change.revision]));

                data.saved.forEach(({ id, score }) => {
                    // Only drop it if nothing newer was queued while the request was in flight.
                    if (queue[id]?.revision === sent.get(id)) delete queue[id];
                    onSaved?.(id, score);
                });
                data.rejected.forEach(({ id, message }) => {
                    // Rejected for good (out of range, round closed, not yours): tell the screen.
                    delete queue[id];
                    state.error = message;
                    onRejected?.(id, message);
                });
                persist();
                onSaved?.(null, null, data.counts);
                delay = 2000;
            } catch (error) {
                if (error.status === 404 || error.status === 403) {
                    // The round closed or access ended: nothing in the queue can be saved any more.
                    state.error = error.message;
                    state.status = 'closed';
                    flushing = false;
                    return;
                }

                state.status = navigator.onLine === false ? 'offline' : 'retrying';
                timer = setTimeout(flush, delay);
                delay = Math.min(delay * 2, 30000);
                flushing = false;
                return;
            }
        }

        state.status = 'saved';
        flushing = false;
    }

    // Queued changes (from an earlier visit) to show on top of the server state.
    function pendingFor(id) {
        return queue[id]?.payload ?? null;
    }

    window.addEventListener('online', flush);
    persist();

    return { state, enqueue, flush, pendingFor, dispose: () => window.removeEventListener('online', flush) };
}
