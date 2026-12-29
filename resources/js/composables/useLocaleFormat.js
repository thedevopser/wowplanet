import { useActiveLocale } from './useActiveLocale.js';
import { formatScore } from '../utils/formatScore.js';

// A day (2027-03-31) or a month (2027-03) without a time is read in UTC: shown in the zone of
// the reader, it could slip to the day before.
const CALENDAR_DAY = Object.freeze({ day: '2-digit', month: '2-digit', year: 'numeric', timeZone: 'UTC' });
const CALENDAR_MONTH = Object.freeze({ month: 'long', year: 'numeric', timeZone: 'UTC' });

/**
 * Numbers, scores, dates and alphabetical order in the language of the page.
 */
export function useLocaleFormat() {
    const locale = useActiveLocale();

    return {
        locale,
        formatNumber: (value) => Number(value ?? 0).toLocaleString(locale.value),
        formatScore: (score) => formatScore(score, locale.value),
        formatDate: (timestamp, options) => new Date(timestamp).toLocaleDateString(locale.value, options),
        formatDay: (day) => new Date(day).toLocaleDateString(locale.value, CALENDAR_DAY),
        formatMonth: (month) => new Date(month).toLocaleDateString(locale.value, CALENDAR_MONTH),
        compareNames: (first, second) => first.localeCompare(second, locale.value),
    };
}
