import { usePage } from '@inertiajs/vue3';
import dayjs from 'dayjs';
import customParseFormat from 'dayjs/plugin/customParseFormat';
import duration from 'dayjs/plugin/duration';
import relativeTime from 'dayjs/plugin/relativeTime';
import 'dayjs/locale/de';
import { prefix } from 'metric-prefix';

dayjs.extend(customParseFormat);
dayjs.extend(duration);
dayjs.extend(relativeTime);

/** Intl throws on names such as de_DE, and a plugin can bring a locale that it does not know. */
function intlLocale(locale) {
    try {
        return Intl.NumberFormat.supportedLocalesOf(locale.replace('_', '-'))[0] ?? 'en';
    } catch {
        return 'en';
    }
}

/** The functions read the locale on every call, so that the page follows a language change. */
export function useLocaleFormat() {
    const page = usePage();
    const numberLocale = () => intlLocale(page.props.locale);
    // EVE writes the day first, which en-US does not.
    const dateLocale = () => numberLocale() === 'en' ? 'en-GB' : numberLocale();

    // dayjs keeps its global locale, English, for a locale that was not imported.
    const localized = (time) => time.locale(page.props.locale);

    return {
        numberLocale,
        formatNumber: (number) => number.toLocaleString(numberLocale()),
        formatVolume: (volume) => {
            const [integer, decimals] = prefix(volume, { precision: 3, unit: 'm³' }).split('.');
            const [separator] = (0.1).toLocaleString(numberLocale()).match(/\D/) ?? ['.'];

            return decimals === undefined ? integer : integer + separator + decimals;
        },
        formatEveTime: (timestamp) => new Date(timestamp).toLocaleString(dateLocale(), { timeZone: 'UTC' }),
        formatDate: (timestamp) => new Date(timestamp)
            .toLocaleDateString(dateLocale(), { day: 'numeric', month: 'short', year: 'numeric' }),
        fromNow: (timestamp, format = null) => localized(format ? dayjs(timestamp, format) : dayjs(timestamp)).fromNow(),
        humanizeSeconds: (seconds) => localized(dayjs.duration(seconds, 's')).humanize(),
    };
}
