// The header call-to-action for each edition phase (label is a translation key).
// Targets are resolved lazily so route() is only called in the browser.

const notify = { label: 'Get notified', href: () => `${route('home')}#notify` };
const enter = {
    label: 'Enter now',
    // Phase 9 points logged-in photographers at the entry builder.
    href: (page) => (page.props.auth.user ? route('categories.index') : route('register')),
};
const resultsComing = { label: 'Results coming', href: () => route('fees') };
// Phase 21 points this at the winners gallery.
const winners = { label: 'See winners', href: () => `${route('home')}#winners` };

export const phaseCta = {
    draft: notify,
    announced: notify,
    early_bird: enter,
    regular: enter,
    late: enter,
    closed: resultsComing,
    judging: resultsComing,
    results: winners,
    archived: winners,
};

export function ctaFor(page) {
    const cta = phaseCta[page.props.edition?.phase ?? 'draft'] ?? notify;
    return { label: cta.label, href: cta.href(page) };
}
