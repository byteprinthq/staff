import { httpErrorToHuman } from '@pterodactyl/sdk';
import { useExtensionTranslation } from './spoken';

export type Say = (key: string, values?: Record<string, string | number>) => string;

/** The words of resources/lang/<language>/ui.php, from the build. Text for people never stands in the code. */
export function useWords() {
    const { t: say, locale, ready } = useExtensionTranslation('ui');
    const t: Say = (key, values) => say(key, values, (value) => (typeof value === 'number' ? value.toLocaleString(locale) : apart(value, locale)));

    return {
        t,
        locale,
        ready,
        /** The panel itself does not turn its pages round. */
        dir: locale.startsWith('ar') ? ('rtl' as const) : ('ltr' as const),
        /** What went wrong, in the language of the reader. */
        problem: (cause: unknown): string => {
            const refused = refusal(cause);
            const said = refused ? t(`why.${refused.reason}`, refused.names) : '';
            return said && said !== `why.${refused!.reason}` ? said : httpErrorToHuman(cause);
        },
    };
}

/** A name in the other direction keeps to itself, and so do the signs after it: "?" stays at the end of the question. */
const apart = (name: string, locale: string): string => (locale.startsWith('ar') || /[\u0590-\u08ff]/.test(name) ? `\u2068${name}\u2069` : name);

export interface Refusal {
    reason: string;
    names: Record<string, string | number>;
    field: string | null;
}

export function refusal(cause: unknown): Refusal | null {
    const data = (cause as { response?: { data?: Partial<Refusal> } } | null)?.response?.data;
    return typeof data?.reason === 'string' ? { reason: data.reason, names: data.names ?? {}, field: data.field ?? null } : null;
}

export const status = (cause: unknown): number | undefined => (cause as { response?: { status?: number } } | null)?.response?.status;

const steps: [Intl.RelativeTimeFormatUnit, number][] = [
    ['day', 86_400],
    ['hour', 3600],
    ['minute', 60],
];

/** "3 hours ago" for the last week, a date for everything before. */
export function when(at: string, locale: string, now = Date.now()): string {
    const seconds = (new Date(at).getTime() - now) / 1000;
    if (Math.abs(seconds) > 7 * 86_400) return new Intl.DateTimeFormat(locale, { day: 'numeric', month: 'short', year: 'numeric' }).format(new Date(at));
    const [unit, size] = steps.find(([, size]) => Math.abs(seconds) >= size) ?? ['second', 0];
    return new Intl.RelativeTimeFormat(locale, { numeric: 'auto' }).format(size ? Math.trunc(seconds / size) : 0, unit);
}

export const exactly = (at: string, locale: string): string => new Intl.DateTimeFormat(locale, { dateStyle: 'medium', timeStyle: 'short' }).format(new Date(at));

/** "45 minutes", "3 hours", "2 days": the largest unit that fits. */
export function span(seconds: number, locale: string): string {
    const [unit, size] = seconds >= 172_800 ? ['day', 86_400] : seconds >= 5400 ? ['hour', 3600] : ['minute', 60];
    return new Intl.NumberFormat(locale, { style: 'unit', unit: unit as string, unitDisplay: 'long', maximumFractionDigits: 0 }).format(Math.max(1, Math.round(seconds / (size as number))));
}

export function bytes(count: number, locale: string): string {
    const [unit, size] = count >= 1024 ** 3 ? ['GB', 1024 ** 3] : count >= 1024 ** 2 ? ['MB', 1024 ** 2] : ['KB', 1024];
    return `${(count / (size as number)).toLocaleString(locale, { maximumFractionDigits: count >= (size as number) * 10 ? 0 : 1 })} ${unit}`;
}
