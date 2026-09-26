import { usePage } from '@inertiajs/vue3';

/**
 * UI translations shared by the server from lang/{locale}.json.
 * Keys are the English text (like Laravel's __()), so a missing key shows English.
 * Placeholders use Laravel style: trans('Hello :name', { name: 'Ayesha' }).
 */
export function trans(key, replacements = {}, translations = null) {
    const dictionary = translations ?? usePage().props.translations ?? {};
    let text = dictionary[key] ?? key;

    for (const [name, value] of Object.entries(replacements)) {
        text = text.replaceAll(`:${name}`, String(value));
    }

    return text;
}

export const i18n = {
    install(app) {
        app.config.globalProperties.$t = function (key, replacements = {}) {
            return trans(key, replacements, this.$page?.props?.translations);
        };
    },
};
