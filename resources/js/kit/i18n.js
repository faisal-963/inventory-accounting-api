import { prefs } from './prefs';

/**
 * Translations in about 60 lines, on top of the browser's own Intl.
 *
 *   t('deals.title')                        → "Deals" / "الصفقات"
 *   t('deals.moved', { name, stage })       → fills {name} and {stage}
 *   t('deals.count', { n: 3 })              → picks the plural form for n
 *
 * A plural message is an object with the forms its language needs. English has two (one, other);
 * Arabic has up to six (zero, one, two, few, many, other). "other" is always required.
 *
 * prefs.locale is reactive, so every template that calls t() updates when the language changes.
 */
let messages = {};

export function setMessages(byLocale) {
    messages = byLocale;
}

const find = (locale, key) => key.split('.').reduce((node, part) => node?.[part], messages[locale]);

export function t(key, params = {}) {
    // English is the fallback; showing the key itself makes a missing text easy to spot.
    let message = find(prefs.locale, key) ?? find('en', key) ?? key;

    if (typeof message === 'object') {
        message = message[new Intl.PluralRules(prefs.locale).select(params.n)] ?? message.other;
    }

    return message.replace(/\{(\w+)\}/g, (whole, name) => {
        if (!(name in params)) return whole;
        return name === 'n' ? number(params.n) : params[name];
    });
}

// Western digits in both languages: amounts must read the same on screen, in a PDF and in a spreadsheet.
const tag = () => (prefs.locale === 'ar' ? 'ar-u-nu-latn' : 'en-GB');

export const number = (value, options) => new Intl.NumberFormat('en-US', options).format(value);

/** "1250.5" → "1,250.50" */
export const money = (value) => number(value, { minimumFractionDigits: 2, maximumFractionDigits: 2 });

/** "2026-12-22" or an ISO date-time → "22 Dec 2026" / "22 ديسمبر 2026" */
export function date(value, options = { day: 'numeric', month: 'short', year: 'numeric' }) {
    if (!value) return '';
    // A date without a time is a calendar day: read it as local, or it can slip to the day before.
    const parsed = new Date(/^\d{4}-\d{2}-\d{2}$/.test(value) ? `${value}T00:00` : value);
    return new Intl.DateTimeFormat(tag(), options).format(parsed);
}

export const dateTime = (value) =>
    date(value, { day: 'numeric', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit', hour12: false });
