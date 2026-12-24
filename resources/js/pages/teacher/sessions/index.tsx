import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { CalendarCheck, CalendarPlus, CheckCircle2, XCircle } from 'lucide-react';
import type { FormEvent, ReactNode } from 'react';
import { ContextualHelp } from '@/components/contextual-help';
import InputError from '@/components/input-error';
import { Avatar, AvatarFallback, AvatarImage } from '@/components/ui/avatar';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { useInitials } from '@/hooks/use-initials';
import { useTranslation } from '@/hooks/use-translation';
import { formatDateTime } from '@/lib/datetime';

type Attendee = {
    id: number;
    status: string;
    user: { name: string; avatar?: string | null };
};

type Session = {
    id: number;
    title: string;
    starts_at: string | null;
    ends_at: string | null;
    timezone: string;
    capacity: number;
    status: string;
    meeting_tool: string;
    enrolled_attendees_count: number;
    offer: { title: string; slug: string };
    conversation?: { id: number } | null;
    attendees: Attendee[];
};

type SchedulableOffer = {
    id: number;
    title: string;
    session_type: string;
    max_students: number | null;
    duration_minutes: number;
    meeting_tool: string | null;
    meeting_url: string | null;
    timezone: string | null;
    teacher_profile?: {
        default_session_duration_minutes: number;
        max_students_per_session: number;
        meeting_tool: string;
        meeting_url: string | null;
    } | null;
};

type Props = {
    sessions: Session[];
    schedulableOffers: SchedulableOffer[];
};

export default function TeacherSessions({ sessions, schedulableOffers }: Props) {
    const { t } = useTranslation();
    const { flash, errors } = usePage().props as unknown as { flash: { status?: string }; errors: Record<string, string> };

    return (
        <>
            <Head title={t('sessions.teacher_meta_title')} />
            <div className="space-y-6 p-4 sm:p-6">
                <section className="rounded-lg border border-slate-200 bg-white p-6 shadow-xs dark:border-slate-800 dark:bg-slate-900">
                    <div className="flex items-start gap-4">
                        <CalendarCheck className="mt-1 size-6 text-emerald-700 dark:text-emerald-300" />
                        <div>
                            <h1 className="text-2xl font-semibold tracking-normal">{t('sessions.teacher_title')}</h1>
                            <p className="mt-2 max-w-3xl text-sm leading-6 text-muted-foreground">{t('sessions.teacher_intro')}</p>
                        </div>
                    </div>
                </section>

                {flash.status && (
                    <div className="rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-900 dark:border-emerald-900/60 dark:bg-emerald-950/30 dark:text-emerald-100">
                        {flash.status}
                    </div>
                )}

                <InputError message={errors.session} />

                {schedulableOffers.length > 0 && <CreateSessionForm offers={schedulableOffers} />}

                <section className="grid gap-4">
                    {sessions.length === 0 && (
                        <div className="rounded-lg border border-slate-200 bg-white p-8 text-center text-sm text-muted-foreground shadow-xs dark:border-slate-800 dark:bg-slate-900">
                            {t('sessions.empty_teacher')}
                        </div>
                    )}
                    {sessions.map((session) => <SessionCard key={session.id} session={session} />)}
                </section>

                <ContextualHelp title={t('sessions.teacher_help_title')}>
                    {t('sessions.teacher_help_body')}
                </ContextualHelp>
            </div>
        </>
    );
}

function defaultsFor(offer: SchedulableOffer) {
    return {
        teaching_offer_id: String(offer.id),
        duration_minutes: String(offer.duration_minutes || offer.teacher_profile?.default_session_duration_minutes || 60),
        timezone: offer.timezone ?? 'Europe/Madrid',
        capacity: String(offer.max_students ?? offer.teacher_profile?.max_students_per_session ?? 1),
        meeting_tool: offer.meeting_tool ?? offer.teacher_profile?.meeting_tool ?? 'not_decided',
        meeting_url: offer.meeting_url ?? offer.teacher_profile?.meeting_url ?? '',
    };
}

function CreateSessionForm({ offers }: { offers: SchedulableOffer[] }) {
    const { t } = useTranslation();
    const form = useForm({ title: '', description: '', starts_at: '', ...defaultsFor(offers[0]) });

    const selectOffer = (id: string) => {
        const offer = offers.find((candidate) => String(candidate.id) === id);

        if (offer) {
            form.setData((data) => ({ ...data, ...defaultsFor(offer) }));
        }
    };

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.post('/teacher/sessions', {
            preserveScroll: true,
            onSuccess: () => form.setData((data) => ({ ...data, title: '', description: '', starts_at: '' })),
        });
    };

    const selectClass = 'h-10 w-full rounded-md border border-input bg-background px-3 text-sm';

    return (
        <details className="rounded-lg border border-slate-200 bg-white p-5 shadow-xs dark:border-slate-800 dark:bg-slate-900">
            <summary className="cursor-pointer font-semibold">{t('sessions.create_title')}</summary>
            <p className="mt-2 max-w-3xl text-sm leading-6 text-muted-foreground">{t('sessions.create_intro')}</p>
            <form onSubmit={submit} className="mt-4 grid gap-4">
                <div className="grid gap-3 md:grid-cols-3">
                    <Field id="teaching_offer_id" label={t('sessions.offer')} error={form.errors.teaching_offer_id}>
                        <select id="teaching_offer_id" className={selectClass} value={form.data.teaching_offer_id} onChange={(event) => selectOffer(event.target.value)}>
                            {offers.map((offer) => (
                                <option key={offer.id} value={offer.id}>{offer.title} ({t(`session_types.${offer.session_type}`)})</option>
                            ))}
                        </select>
                    </Field>
                    <Field id="title" label={t('sessions.title_optional')} error={form.errors.title}>
                        <Input id="title" value={form.data.title} onChange={(event) => form.setData('title', event.target.value)} />
                    </Field>
                    <Field id="starts_at" label={t('sessions.starts_at')} error={form.errors.starts_at}>
                        <Input id="starts_at" type="datetime-local" required value={form.data.starts_at} onChange={(event) => form.setData('starts_at', event.target.value)} />
                    </Field>
                    <Field id="timezone" label={t('sessions.timezone')} error={form.errors.timezone}>
                        <Input id="timezone" value={form.data.timezone} onChange={(event) => form.setData('timezone', event.target.value)} />
                    </Field>
                    <Field id="duration_minutes" label={t('sessions.duration_minutes')} error={form.errors.duration_minutes}>
                        <Input id="duration_minutes" type="number" min="15" max="240" value={form.data.duration_minutes} onChange={(event) => form.setData('duration_minutes', event.target.value)} />
                    </Field>
                    <Field id="capacity" label={t('sessions.capacity')} error={form.errors.capacity}>
                        <Input id="capacity" type="number" min="1" max="500" value={form.data.capacity} onChange={(event) => form.setData('capacity', event.target.value)} />
                    </Field>
                    <Field id="meeting_tool" label={t('sessions.meeting_tool')} error={form.errors.meeting_tool}>
                        <select id="meeting_tool" className={selectClass} value={form.data.meeting_tool} onChange={(event) => form.setData('meeting_tool', event.target.value)}>
                            {['not_decided', 'google_meet', 'jitsi', 'zoom', 'discord', 'microsoft_teams', 'custom'].map((tool) => (
                                <option key={tool} value={tool}>{t(`meeting_tools.${tool}`)}</option>
                            ))}
                        </select>
                    </Field>
                    <Field id="meeting_url" label={t('sessions.meeting_url')} error={form.errors.meeting_url}>
                        <Input id="meeting_url" value={form.data.meeting_url} onChange={(event) => form.setData('meeting_url', event.target.value)} />
                    </Field>
                </div>
                <Field id="description" label={t('sessions.description_optional')} error={form.errors.description}>
                    <Textarea id="description" value={form.data.description} onChange={(event) => form.setData('description', event.target.value)} />
                </Field>
                <Button className="w-full sm:w-fit" disabled={form.processing}>
                    <CalendarPlus />
                    {t('sessions.create_submit')}
                </Button>
            </form>
        </details>
    );
}

function Field({ id, label, error, children }: { id: string; label: string; error?: string; children: ReactNode }) {
    return (
        <div className="grid content-start gap-2">
            <Label htmlFor={id}>{label}</Label>
            {children}
            <InputError message={error} />
        </div>
    );
}

function SessionCard({ session }: { session: Session }) {
    const { t, locale } = useTranslation();
    const getInitials = useInitials();
    const cancelForm = useForm({ cancellation_reason: '' });
    const actionable = session.status === 'scheduled';
    const started = session.starts_at !== null && new Date(session.starts_at) <= new Date();

    return (
        <article className="rounded-lg border border-slate-200 bg-white p-5 shadow-xs dark:border-slate-800 dark:bg-slate-900">
            <div className="grid gap-5 xl:grid-cols-[1fr_22rem]">
                <div className="space-y-3">
                    <div className="flex flex-wrap gap-2">
                        <Badge>{t(`session_statuses.${session.status}`)}</Badge>
                        <Badge variant="outline">{t('sessions.capacity_value', { count: session.capacity })}</Badge>
                        <Badge variant="outline">{t('sessions.attendee_count', { count: session.enrolled_attendees_count })}</Badge>
                    </div>
                    <div>
                        <h2 className="text-lg font-semibold">{session.title}</h2>
                        <p className="mt-1 text-sm text-muted-foreground">
                            {formatDateTime(session.starts_at, session.timezone, locale)} - {formatDateTime(session.ends_at, session.timezone, locale)} / {session.timezone}
                        </p>
                    </div>
                    <Link href={`/offers/${session.offer.slug}`} className="text-sm text-emerald-700 hover:underline dark:text-emerald-300">
                        {session.offer.title}
                    </Link>
                    <div className="grid gap-2">
                        {session.attendees.map((attendee) => (
                            <div key={attendee.id} className="flex items-center justify-between gap-3 rounded-md border border-slate-200 p-2 dark:border-slate-800">
                                <div className="flex items-center gap-3">
                                    <Avatar className="size-8">
                                        <AvatarImage src={attendee.user.avatar ?? undefined} alt={attendee.user.name} />
                                        <AvatarFallback>{getInitials(attendee.user.name)}</AvatarFallback>
                                    </Avatar>
                                    <p className="text-sm font-medium">{attendee.user.name}</p>
                                </div>
                                <Badge variant="outline">{t(`attendee_statuses.${attendee.status}`)}</Badge>
                            </div>
                        ))}
                    </div>
                </div>
                <div className="grid content-start gap-3">
                    {session.conversation && (
                        <Button variant="outline" asChild>
                            <Link href={`/messages/${session.conversation.id}`}>{t('messages.open_session_conversation')}</Link>
                        </Button>
                    )}
                    {actionable && (
                        <>
                            {!started && <p className="text-sm text-muted-foreground">{t('sessions.close_after_start')}</p>}
                            <Button disabled={!started} onClick={() => router.patch(`/teacher/sessions/${session.id}/complete`, {}, { preserveScroll: true })}>
                                <CheckCircle2 />
                                {t('sessions.mark_completed')}
                            </Button>
                            <Button variant="outline" disabled={!started} onClick={() => router.patch(`/teacher/sessions/${session.id}/no-show`, {}, { preserveScroll: true })}>
                                <XCircle />
                                {t('sessions.mark_no_show')}
                            </Button>
                            <form
                                className="grid gap-2"
                                onSubmit={(event) => {
                                    event.preventDefault();
                                    cancelForm.patch(`/teacher/sessions/${session.id}/cancel`, { preserveScroll: true });
                                }}
                            >
                                <Input value={cancelForm.data.cancellation_reason} onChange={(event) => cancelForm.setData('cancellation_reason', event.target.value)} placeholder={t('sessions.cancellation_reason')} />
                                {cancelForm.errors.cancellation_reason && <p className="text-sm text-destructive">{cancelForm.errors.cancellation_reason}</p>}
                                <Button variant="outline" disabled={cancelForm.processing}>
                                    <XCircle />
                                    {t('sessions.cancel_session')}
                                </Button>
                            </form>
                        </>
                    )}
                </div>
            </div>
        </article>
    );
}

TeacherSessions.layout = {
    breadcrumbs: [
        {
            title: 'navigation.teacher_sessions',
            href: '/teacher/sessions',
        },
    ],
};
