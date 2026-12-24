/**
 * Session times are stored in UTC and always shown in the timezone of the session,
 * because that is the timezone printed next to them.
 */
export function formatDateTime(value: string | null | undefined, timezone?: string | null, locale?: string): string {
    const date = value ? new Date(value) : null;

    if (!date || Number.isNaN(date.getTime())) {
        return '-';
    }

    const options: Intl.DateTimeFormatOptions = { dateStyle: 'medium', timeStyle: 'short' };

    try {
        return date.toLocaleString(locale, { ...options, timeZone: timezone ?? undefined });
    } catch {
        return date.toLocaleString(locale, options);
    }
}

/** Value for a datetime-local input, expressed in the given timezone. */
export function toDateTimeLocal(value: string | null | undefined, timezone: string): string {
    const date = value ? new Date(value) : null;

    if (!date || Number.isNaN(date.getTime())) {
        return '';
    }

    try {
        // The Swedish locale writes dates as YYYY-MM-DD HH:mm.
        return new Intl.DateTimeFormat('sv-SE', {
            timeZone: timezone,
            year: 'numeric',
            month: '2-digit',
            day: '2-digit',
            hour: '2-digit',
            minute: '2-digit',
        })
            .format(date)
            .replace(' ', 'T');
    } catch {
        return '';
    }
}
