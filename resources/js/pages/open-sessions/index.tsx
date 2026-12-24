import { Head, Link, router, usePage } from '@inertiajs/react';
import {
    ArrowRight,
    CalendarClock,
    CheckCircle2,
    Clock,
    ExternalLink,
    Globe2,
    Languages,
    LogIn,
    Search,
    ShieldCheck,
    Star,
    UserPlus,
    Users,
} from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import type { FormEvent } from 'react';
import type { ReactNode } from 'react';
import { useMemo, useState } from 'react';

import { EmptyState, LanguageBadge, LevelBadge, PublicSection, TeachingModeBadge } from '@/components/public/public-identity';
import type { PublicLanguage, PublicReputationSummary } from '@/components/public/public-identity';
import { SeoHead } from '@/components/seo-head';
import type { SeoHeadProps } from '@/components/seo-head';
import { Avatar, AvatarFallback, AvatarImage } from '@/components/ui/avatar';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useInitials } from '@/hooks/use-initials';
import { useTranslation } from '@/hooks/use-translation';
import type { Auth } from '@/types';

type OpenSession = {
    id: number;
    title: string;
    description: string | null;
    starts_at: string | null;
    ends_at: string | null;
    timezone: string;
    duration_minutes: number | null;
    capacity: number;
    enrolled_attendees_count: number;
    available_seats: number;
    is_full: boolean;
    meeting_tool: string;
    meeting_url: string | null;
    meeting_url_visible: boolean;
    attendee_status: string | null;
    is_enrolled: boolean;
    is_own_session: boolean;
    can_join: boolean;
    can_leave: boolean;
    teacher: {
        id: number;
        name: string;
        avatar: string | null;
        initials: string;
        profile_url: string | null;
        is_verified: boolean;
        rating_summary?: { average: number | null; count: number } | null;
        reputation_summary?: PublicReputationSummary | null;
    };
    offer: {
        title: string;
        slug: string;
        summary: string | null;
        url: string | null;
        level: string;
        teaching_mode: string;
        category: { name: string; slug: string; color: string | null } | null;
        subject: { name: string; slug: string } | null;
        languages: PublicLanguage[];
    };
};

type FilterState = {
    search: string;
    language: string;
    category: string;
    subject: string;
    level: string;
    mode: string;
    date_range: string;
    sort: string;
};

type Props = {
    sessions: OpenSession[];
    filters: FilterState;
    languages: PublicLanguage[];
    categories: { id: number; name: string; slug: string; color: string | null }[];
    subjects: { id: number; name: string; slug: string; category_slug: string | null }[];
    levels: string[];
    modes: string[];
    dateRanges: string[];
    sortOptions: string[];
    startTeachingUrl: string;
    seo: SeoHeadProps;
};

export default function OpenSessionsIndex({
    sessions,
    filters,
    languages,
    categories,
    subjects,
    levels,
    modes,
    dateRanges,
    sortOptions,
    startTeachingUrl,
    seo,
}: Props) {
    const { t } = useTranslation();
    const { auth, flash, errors } = usePage().props as unknown as {
        auth: Auth;
        flash: { status?: string };
        errors: Record<string, string>;
    };
    const [form, setForm] = useState<FilterState>(filters);

    const groupedSessions = useMemo(() => groupSessions(sessions), [sessions]);

    const submit = (event: FormEvent) => {
        event.preventDefault();
        router.get('/open-sessions', compact(form), { preserveState: true, replace: true });
    };

    const reset = () => {
        const next = { search: '', language: '', category: '', subject: '', level: '', mode: '', date_range: 'all', sort: 'soonest' };
        setForm(next);
        router.get('/open-sessions', {}, { preserveState: true, replace: true });
    };

    return (
        <>
            <SeoHead {...seo} />
            <Head title={t('open_sessions.meta_title')} />

            <section className="border-b border-emerald-900/10 bg-[radial-gradient(circle_at_top_left,rgba(16,185,129,0.16),transparent_34rem),linear-gradient(180deg,#fffaf3_0%,#ffffff_100%)] dark:border-white/10 dark:bg-[radial-gradient(circle_at_top_left,rgba(16,185,129,0.20),transparent_32rem),linear-gradient(180deg,#07140f_0%,#0f172a_100%)]">
                <div className="mx-auto grid max-w-7xl gap-8 px-4 py-12 sm:px-6 lg:grid-cols-[1fr_0.75fr] lg:px-8">
                    <div>
                        <p className="inline-flex items-center gap-2 rounded-full border border-emerald-200 bg-white/80 px-3 py-1 text-sm font-medium text-emerald-900 shadow-xs dark:border-emerald-800 dark:bg-emerald-950/40 dark:text-emerald-100">
                            <CalendarClock className="size-4" />
                            {t('open_sessions.eyebrow')}
                        </p>
                        <h1 className="mt-5 max-w-4xl text-4xl font-semibold tracking-normal text-slate-950 sm:text-5xl dark:text-white">
                            {t('open_sessions.title')}
                        </h1>
                        <p className="mt-5 max-w-2xl text-base leading-7 text-slate-700 dark:text-slate-300">
                            {t('open_sessions.intro')}
                        </p>
                        <div className="mt-7 flex flex-wrap gap-3">
                            <Button asChild>
                                <a href="#open-session-list">
                                    <Search />
                                    {t('open_sessions.browse_sessions')}
                                </a>
                            </Button>
                            <Button variant="outline" asChild>
                                <Link href={startTeachingUrl}>
                                    <UserPlus />
                                    {t('open_sessions.host_cta')}
                                </Link>
                            </Button>
                        </div>
                    </div>
                    <div className="grid gap-3 rounded-lg border border-white/80 bg-white/75 p-5 shadow-xl shadow-emerald-950/10 backdrop-blur dark:border-white/10 dark:bg-white/10">
                        {['free', 'community', 'external_tools'].map((item) => (
                            <div key={item} className="flex items-start gap-3 rounded-lg bg-white/80 p-3 text-sm leading-6 dark:bg-slate-950/50">
                                <CheckCircle2 className="mt-0.5 size-5 shrink-0 text-emerald-700 dark:text-emerald-300" />
                                <span>{t(`open_sessions.trust_${item}`)}</span>
                            </div>
                        ))}
                    </div>
                </div>
            </section>

            <main className="bg-white dark:bg-slate-950">
                <PublicSection
                    eyebrow={t('open_sessions.filters_eyebrow')}
                    title={t('open_sessions.filters_title')}
                    intro={t('open_sessions.filters_intro')}
                >
                    <form onSubmit={submit} className="grid gap-4 rounded-lg border border-slate-200 bg-white p-4 shadow-xs dark:border-slate-800 dark:bg-slate-900 lg:grid-cols-[1.2fr_repeat(4,minmax(0,1fr))]">
                        <Field label={t('open_sessions.search')}>
                            <Input value={form.search} onChange={(event) => setForm({ ...form, search: event.target.value })} placeholder={t('open_sessions.search_placeholder')} />
                        </Field>
                        <SelectField label={t('open_sessions.language')} value={form.language} onChange={(value) => setForm({ ...form, language: value })}>
                            <option value="">{t('common.all')}</option>
                            {languages.map((language) => (
                                <option key={language.code} value={language.code}>{language.name}</option>
                            ))}
                        </SelectField>
                        <SelectField label={t('open_sessions.category')} value={form.category} onChange={(value) => setForm({ ...form, category: value, subject: '' })}>
                            <option value="">{t('common.all')}</option>
                            {categories.map((category) => (
                                <option key={category.slug} value={category.slug}>{category.name}</option>
                            ))}
                        </SelectField>
                        <SelectField label={t('open_sessions.subject')} value={form.subject} onChange={(value) => setForm({ ...form, subject: value })}>
                            <option value="">{t('common.all')}</option>
                            {subjects
                                .filter((subject) => !form.category || subject.category_slug === form.category)
                                .map((subject) => (
                                    <option key={subject.slug} value={subject.slug}>{subject.name}</option>
                                ))}
                        </SelectField>
                        <SelectField label={t('open_sessions.date_range')} value={form.date_range} onChange={(value) => setForm({ ...form, date_range: value })}>
                            {dateRanges.map((range) => (
                                <option key={range} value={range}>{t(`open_sessions.date_ranges.${range}`)}</option>
                            ))}
                        </SelectField>
                        <SelectField label={t('open_sessions.level')} value={form.level} onChange={(value) => setForm({ ...form, level: value })}>
                            <option value="">{t('common.all')}</option>
                            {levels.map((level) => (
                                <option key={level} value={level}>{t(`offer_levels.${level}`)}</option>
                            ))}
                        </SelectField>
                        <SelectField label={t('open_sessions.mode')} value={form.mode} onChange={(value) => setForm({ ...form, mode: value })}>
                            <option value="">{t('common.all')}</option>
                            {modes.map((mode) => (
                                <option key={mode} value={mode}>{t(`learning_modes.${mode}`)}</option>
                            ))}
                        </SelectField>
                        <SelectField label={t('open_sessions.sort')} value={form.sort} onChange={(value) => setForm({ ...form, sort: value })}>
                            {sortOptions.map((sort) => (
                                <option key={sort} value={sort}>{t(`open_sessions.sort_options.${sort}`)}</option>
                            ))}
                        </SelectField>
                        <div className="flex items-end gap-2 lg:col-span-2">
                            <Button className="w-full">
                                <Search />
                                {t('open_sessions.apply_filters')}
                            </Button>
                            <Button type="button" variant="outline" onClick={reset}>
                                {t('open_sessions.reset_filters')}
                            </Button>
                        </div>
                    </form>
                </PublicSection>

                <section id="open-session-list" className="mx-auto max-w-7xl space-y-6 px-4 pb-12 sm:px-6 lg:px-8">
                    {flash.status && (
                        <div className="rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-900 dark:border-emerald-900/60 dark:bg-emerald-950/30 dark:text-emerald-100">
                            {flash.status}
                        </div>
                    )}
                    {errors.session && (
                        <div className="rounded-lg border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-900 dark:border-rose-900/60 dark:bg-rose-950/30 dark:text-rose-100">
                            {errors.session}
                        </div>
                    )}

                    {sessions.length === 0 ? (
                        <EmptyState title={t('open_sessions.empty_title')}>
                            {t('open_sessions.empty_body')}
                            <span className="mt-4 block">
                                <Button asChild>
                                    <Link href={startTeachingUrl}>{t('open_sessions.host_cta')}</Link>
                                </Button>
                            </span>
                        </EmptyState>
                    ) : (
                        groupedSessions.map((group) => (
                            <section key={group.key} className="space-y-4">
                                <div>
                                    <h2 className="text-2xl font-semibold tracking-normal">{t(`open_sessions.groups.${group.key}`)}</h2>
                                    <p className="mt-1 text-sm text-muted-foreground">{t('open_sessions.group_count', { count: group.sessions.length })}</p>
                                </div>
                                <div className="grid gap-4 lg:grid-cols-2">
                                    {group.sessions.map((session) => (
                                        <OpenSessionCard key={session.id} session={session} isAuthenticated={Boolean(auth.user)} />
                                    ))}
                                </div>
                            </section>
                        ))
                    )}
                </section>
            </main>
        </>
    );
}

function OpenSessionCard({ session, isAuthenticated }: { session: OpenSession; isAuthenticated: boolean }) {
    const { t } = useTranslation();
    const getInitials = useInitials();
    const startsAt = session.starts_at ? new Date(session.starts_at) : null;

    const join = () => {
        router.post(`/open-sessions/${session.id}/join`, {}, { preserveScroll: true });
    };

    const leave = () => {
        router.delete(`/open-sessions/${session.id}/leave`, { preserveScroll: true });
    };

    return (
        <article id={`session-${session.id}`} className="rounded-lg border border-slate-200 bg-white p-5 shadow-xs dark:border-slate-800 dark:bg-slate-900">
            <div className="flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
                <div className="min-w-0">
                    <div className="mb-3 flex flex-wrap gap-2">
                        <Badge className="rounded-full bg-emerald-700 text-white hover:bg-emerald-700">{t('offers.free_badge')}</Badge>
                        <LevelBadge level={session.offer.level} />
                        <TeachingModeBadge mode={session.offer.teaching_mode} />
                    </div>
                    <h3 className="text-xl font-semibold leading-snug text-slate-950 dark:text-white">{session.title}</h3>
                    <p className="mt-2 line-clamp-2 text-sm leading-6 text-muted-foreground">
                        {session.description ?? session.offer.summary ?? t('open_sessions.default_description')}
                    </p>
                </div>
                {session.is_enrolled && (
                    <Badge variant="secondary" className="w-fit rounded-full">
                        <CheckCircle2 className="mr-1 size-3" />
                        {t('open_sessions.enrolled')}
                    </Badge>
                )}
            </div>

            <div className="mt-5 grid gap-4 sm:grid-cols-[1fr_auto]">
                <Link href={session.teacher.profile_url ?? `/offers?teacher=${session.teacher.id}`} className="flex min-w-0 items-center gap-3 rounded-md outline-hidden transition hover:text-emerald-800 focus-visible:ring-2 focus-visible:ring-ring dark:hover:text-emerald-200">
                    <Avatar className="size-11">
                        <AvatarImage src={session.teacher.avatar ?? undefined} alt={session.teacher.name} />
                        <AvatarFallback>{session.teacher.initials ?? getInitials(session.teacher.name)}</AvatarFallback>
                    </Avatar>
                    <div className="min-w-0">
                        <div className="flex flex-wrap items-center gap-2">
                            <p className="truncate text-sm font-semibold">{session.teacher.name}</p>
                            {session.teacher.is_verified && (
                                <span className="inline-flex items-center gap-1 rounded-full bg-emerald-50 px-1.5 py-0.5 text-[0.68rem] font-semibold text-emerald-800 dark:bg-emerald-950/40 dark:text-emerald-100" title={t('teacher_verification.public_badge_help')}>
                                    <ShieldCheck className="size-3" />
                                    {t('teacher_verification.public_badge_short')}
                                </span>
                            )}
                        </div>
                        {session.teacher.rating_summary && session.teacher.rating_summary.count > 0 && (
                            <p className="mt-1 flex items-center gap-1 text-xs font-medium text-amber-700 dark:text-amber-300">
                                <Star className="size-3 fill-current" />
                                {t('reviews.rating_summary_short', {
                                    rating: session.teacher.rating_summary.average ?? '-',
                                    count: session.teacher.rating_summary.count,
                                })}
                            </p>
                        )}
                    </div>
                </Link>
            </div>

            <div className="mt-5 grid gap-3 text-sm text-slate-700 sm:grid-cols-2 dark:text-slate-200">
                <Info icon={CalendarClock} label={t('open_sessions.date_time')} value={startsAt ? startsAt.toLocaleString([], { dateStyle: 'medium', timeStyle: 'short' }) : '-'} />
                <Info icon={Globe2} label={t('open_sessions.timezone')} value={session.timezone} />
                <Info icon={Clock} label={t('open_sessions.duration')} value={session.duration_minutes ? t('offers.duration_value', { minutes: session.duration_minutes }) : '-'} />
                <Info icon={Users} label={t('open_sessions.available_seats')} value={t('open_sessions.available_seats_value', { available: session.available_seats, capacity: session.capacity })} />
                <Info icon={ExternalLink} label={t('open_sessions.meeting_tool')} value={t(`meeting_tools.${session.meeting_tool}`)} />
                <Info icon={Languages} label={t('open_sessions.languages')} value={session.offer.languages.map((language) => language.name).join(', ')} />
            </div>

            <div className="mt-5 flex flex-wrap gap-2">
                {session.offer.category && <Badge variant="outline" className="rounded-full">{session.offer.category.name}</Badge>}
                {session.offer.subject && <Badge variant="outline" className="rounded-full">{session.offer.subject.name}</Badge>}
                {session.offer.languages.map((language) => (
                    <LanguageBadge key={language.code} language={language} />
                ))}
            </div>

            <div className="mt-6 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                <div className="flex flex-wrap gap-2">
                    {session.offer.url && (
                        <Button variant="outline" asChild>
                            <Link href={session.offer.url}>
                                {t('open_sessions.view_offer')}
                                <ArrowRight />
                            </Link>
                        </Button>
                    )}
                    {session.teacher.profile_url && (
                        <Button variant="ghost" asChild>
                            <Link href={session.teacher.profile_url}>{t('open_sessions.view_teacher')}</Link>
                        </Button>
                    )}
                </div>
                <div className="flex flex-wrap gap-2">
                    {session.meeting_url_visible && session.meeting_url && (
                        <Button variant="secondary" asChild>
                            <a href={session.meeting_url} target="_blank" rel="noopener noreferrer">
                                <ExternalLink />
                                {t('sessions.open_meeting')}
                            </a>
                        </Button>
                    )}
                    {!isAuthenticated ? (
                        <Button asChild>
                            <Link href="/login">
                                <LogIn />
                                {t('open_sessions.login_to_join')}
                            </Link>
                        </Button>
                    ) : session.is_own_session ? (
                        <Badge variant="outline" className="flex min-h-10 items-center rounded-md px-3">{t('open_sessions.own_session')}</Badge>
                    ) : session.can_leave ? (
                        <Button variant="outline" onClick={leave}>{t('open_sessions.leave_session')}</Button>
                    ) : session.is_full ? (
                        <Badge variant="destructive" className="flex min-h-10 items-center rounded-md px-3">{t('open_sessions.session_full')}</Badge>
                    ) : (
                        <Button onClick={join}>{t('open_sessions.join_session')}</Button>
                    )}
                </div>
            </div>
            {session.meeting_url_visible && session.meeting_url && (
                <p className="mt-2 text-xs text-muted-foreground">{t('common.external_meeting_link_hint')}</p>
            )}
        </article>
    );
}

function Field({ label, children }: { label: string; children: ReactNode }) {
    return (
        <div className="grid gap-2">
            <Label>{label}</Label>
            {children}
        </div>
    );
}

function SelectField({ label, value, onChange, children }: { label: string; value: string; onChange: (value: string) => void; children: ReactNode }) {
    return (
        <Field label={label}>
            <select className="h-10 w-full rounded-md border border-input bg-background px-3 text-sm" value={value} onChange={(event) => onChange(event.target.value)}>
                {children}
            </select>
        </Field>
    );
}

function Info({ icon: Icon, label, value }: { icon: LucideIcon; label: string; value: string }) {
    return (
        <div className="flex gap-2">
            <Icon className="mt-0.5 size-4 shrink-0 text-emerald-700 dark:text-emerald-300" />
            <div>
                <p className="text-xs font-medium uppercase tracking-wide text-muted-foreground">{label}</p>
                <p className="mt-0.5">{value}</p>
            </div>
        </div>
    );
}

function groupSessions(sessions: OpenSession[]) {
    const now = new Date();
    const endOfToday = new Date(now);
    endOfToday.setHours(23, 59, 59, 999);
    const endOfWeek = new Date(now);
    endOfWeek.setDate(now.getDate() + 7);

    const groups = [
        { key: 'today', sessions: [] as OpenSession[] },
        { key: 'week', sessions: [] as OpenSession[] },
        { key: 'later', sessions: [] as OpenSession[] },
    ];

    sessions.forEach((session) => {
        const startsAt = session.starts_at ? new Date(session.starts_at) : null;
        if (startsAt && startsAt <= endOfToday) {
            groups[0].sessions.push(session);
        } else if (startsAt && startsAt <= endOfWeek) {
            groups[1].sessions.push(session);
        } else {
            groups[2].sessions.push(session);
        }
    });

    return groups.filter((group) => group.sessions.length > 0);
}

function compact(filters: FilterState) {
    return Object.fromEntries(
        Object.entries(filters).filter(([, value]) => value !== '' && value !== 'all'),
    );
}
