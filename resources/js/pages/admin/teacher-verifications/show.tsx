import { Head, Link, useForm, usePage } from '@inertiajs/react';
import { ArrowLeft, CheckCircle2, ExternalLink, ShieldAlert, ShieldCheck, Star, XCircle } from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import type { FormEvent } from 'react';
import { ContextualHelp } from '@/components/contextual-help';
import InputError from '@/components/input-error';
import { Avatar, AvatarFallback, AvatarImage } from '@/components/ui/avatar';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { useTranslation } from '@/hooks/use-translation';

type ChecklistItem = {
    key: string;
    passed: boolean;
};

type Checklist = {
    required: ChecklistItem[];
    recommended: ChecklistItem[];
    required_complete: boolean;
    required_passed_count: number;
    required_total_count: number;
    recommended_passed_count: number;
    recommended_total_count: number;
    active_public_offers_count: number;
    public_reviews_count: number;
    completed_sessions_count: number;
    open_incidents_count: number;
    urgent_open_incidents_count: number;
};

type VerificationDetail = {
    id: number;
    status: string;
    request_message: string | null;
    teaching_experience_summary: string | null;
    free_teaching_agreement: boolean;
    no_payment_agreement: boolean;
    accurate_information_agreement: boolean;
    rejection_reason: string | null;
    admin_notes: string | null;
    public_note: string | null;
    created_at: string | null;
    reviewed_at: string | null;
    reviewer: { name: string; email: string } | null;
};

type Props = {
    request: VerificationDetail;
    teacher: {
        id: number;
        name: string;
        email: string;
        avatar: string | null;
        initials: string;
        city: string | null;
        country_code: string | null;
        bio: string | null;
        is_restricted: boolean;
        banned_at: string | null;
        blocked_at: string | null;
        public_profile_url: string | null;
        languages: { code: string | null; name: string | null; native_name: string | null }[];
    };
    profile: {
        headline: string | null;
        teaching_bio: string | null;
        experience_summary: string | null;
        public_intro: string | null;
        banner: string | null;
        is_active: boolean;
        is_accepting_requests: boolean;
        is_verified: boolean;
        verification_status: string;
        verification_public_note: string | null;
        verified_at: string | null;
    };
    profileCompleteness: Checklist;
    offers: {
        id: number;
        title: string;
        slug: string;
        category: string | null;
        subject: string | null;
        published_at: string | null;
        url: string;
    }[];
    safety: {
        open_incidents_count: number;
        resolved_incidents_count: number;
        incidents_url: string;
        latest_incidents: {
            id: number;
            subject: string;
            status: string;
            priority: string;
            created_at: string | null;
            url: string;
        }[];
    };
    reputation: {
        average_rating: number | null;
        published_review_count: number;
        completed_sessions_count: number;
        students_helped_count: number;
        teaching_hours: number;
        reliability_label: string;
    };
    reviews: {
        reported_count: number;
    };
    history: VerificationDetail[];
};

type ApproveForm = {
    public_note: string;
    admin_notes: string;
};

type RejectForm = {
    rejection_reason: string;
    admin_notes: string;
};

type RevokeForm = {
    rejection_reason: string;
    public_note: string;
    admin_notes: string;
};

export default function AdminTeacherVerificationShow({
    request: verificationRequest,
    teacher,
    profile,
    profileCompleteness,
    offers,
    safety,
    reputation,
    reviews,
    history,
}: Props) {
    const { t } = useTranslation();
    const { flash } = usePage().props;
    const approveForm = useForm<ApproveForm>({ public_note: profile.verification_public_note ?? '', admin_notes: verificationRequest.admin_notes ?? '' });
    const rejectForm = useForm<RejectForm>({ rejection_reason: '', admin_notes: verificationRequest.admin_notes ?? '' });
    const revokeForm = useForm<RevokeForm>({ rejection_reason: '', public_note: profile.verification_public_note ?? '', admin_notes: verificationRequest.admin_notes ?? '' });

    const approve = (event: FormEvent) => {
        event.preventDefault();
        approveForm.patch(`/admin/teacher-verifications/${verificationRequest.id}/approve`, { preserveScroll: true });
    };
    const reject = (event: FormEvent) => {
        event.preventDefault();
        rejectForm.patch(`/admin/teacher-verifications/${verificationRequest.id}/reject`, { preserveScroll: true });
    };
    const revoke = (event: FormEvent) => {
        event.preventDefault();
        revokeForm.patch(`/admin/teacher-verifications/${verificationRequest.id}/revoke`, { preserveScroll: true });
    };

    return (
        <>
            <Head title={t('admin_teacher_verifications.detail_meta_title', { teacher: teacher.name })} />
            <div className="space-y-6 p-4 sm:p-6">
                <Button variant="outline" asChild>
                    <Link href="/admin/teacher-verifications">
                        <ArrowLeft />
                        {t('admin_teacher_verifications.back_to_queue')}
                    </Link>
                </Button>

                <section className="rounded-lg border border-slate-200 bg-white p-6 shadow-xs dark:border-slate-800 dark:bg-slate-900">
                    <div className="flex flex-col gap-5 lg:flex-row lg:items-start lg:justify-between">
                        <div className="flex items-start gap-4">
                            <Avatar className="size-14">
                                <AvatarImage src={teacher.avatar ?? undefined} alt={teacher.name} />
                                <AvatarFallback>{teacher.initials}</AvatarFallback>
                            </Avatar>
                            <div>
                                <div className="flex flex-wrap items-center gap-2">
                                    <h1 className="text-2xl font-semibold tracking-normal">{teacher.name}</h1>
                                    <Badge variant={verificationRequest.status === 'pending' ? 'default' : 'outline'}>
                                        {t(`verification_statuses.${verificationRequest.status}`)}
                                    </Badge>
                                    {profile.is_verified && (
                                        <Badge className="rounded-full bg-emerald-700 text-white hover:bg-emerald-700">
                                            <ShieldCheck className="mr-1 size-3" />
                                            {t('teacher_verification.public_badge_short')}
                                        </Badge>
                                    )}
                                    {teacher.is_restricted && <Badge variant="destructive">{t('admin_teacher_verifications.restricted')}</Badge>}
                                </div>
                                <p className="mt-2 text-sm text-muted-foreground">{teacher.email}</p>
                                <p className="mt-1 text-sm text-muted-foreground">{[teacher.city, teacher.country_code].filter(Boolean).join(', ') || t('common.none')}</p>
                            </div>
                        </div>
                        <div className="flex flex-col gap-2 sm:flex-row">
                            <Button variant="outline" asChild>
                                <Link href={`/admin/users/${teacher.id}`}>{t('admin_teacher_verifications.open_user')}</Link>
                            </Button>
                            {teacher.public_profile_url && (
                                <Button variant="outline" asChild>
                                    <Link href={teacher.public_profile_url}>
                                        <ExternalLink />
                                        {t('admin_teacher_verifications.public_profile')}
                                    </Link>
                                </Button>
                            )}
                        </div>
                    </div>
                </section>

                {flash.status && (
                    <div className="rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-900 dark:border-emerald-900/60 dark:bg-emerald-950/30 dark:text-emerald-100">
                        {flash.status}
                    </div>
                )}

                <section className="grid gap-6 xl:grid-cols-[1.25fr_0.75fr]">
                    <article className="space-y-5 rounded-lg border border-slate-200 bg-white p-6 shadow-xs dark:border-slate-800 dark:bg-slate-900">
                        <h2 className="text-lg font-semibold">{t('admin_teacher_verifications.profile_summary')}</h2>
                        {profile.banner && <img src={profile.banner} alt="" className="h-40 w-full rounded-md object-cover" />}
                        <Info label={t('teacher_profile.headline')} value={profile.headline} />
                        <Info label={t('teacher_profile.public_intro')} value={profile.public_intro} />
                        <Info label={t('teacher_profile.teaching_bio')} value={profile.teaching_bio} multiline />
                        <Info label={t('teacher_profile.experience_summary')} value={profile.experience_summary} multiline />
                        <div>
                            <p className="text-sm font-medium">{t('teachers.teaching_languages')}</p>
                            <div className="mt-2 flex flex-wrap gap-2">
                                {teacher.languages.length === 0 && <Badge variant="outline">{t('common.none')}</Badge>}
                                {teacher.languages.map((language) => (
                                    <Badge key={`${language.code}-${language.name}`} variant="outline">{language.name ?? language.code}</Badge>
                                ))}
                            </div>
                        </div>
                    </article>

                    <article className="space-y-4 rounded-lg border border-slate-200 bg-white p-6 shadow-xs dark:border-slate-800 dark:bg-slate-900">
                        <h2 className="text-lg font-semibold">{t('admin_teacher_verifications.request_details')}</h2>
                        <Info label={t('admin_teacher_verifications.requested_at')} value={formatDate(verificationRequest.created_at)} />
                        <Info label={t('admin_teacher_verifications.reviewed_at')} value={formatDate(verificationRequest.reviewed_at)} />
                        <Info label={t('admin_teacher_verifications.request_message')} value={verificationRequest.request_message} multiline />
                        <Info label={t('admin_teacher_verifications.teaching_experience_summary')} value={verificationRequest.teaching_experience_summary} multiline />
                        <AgreementList request={verificationRequest} />
                        {verificationRequest.rejection_reason && (
                            <Info label={t('admin_teacher_verifications.rejection_reason')} value={verificationRequest.rejection_reason} multiline />
                        )}
                    </article>
                </section>

                <section className="grid gap-6 lg:grid-cols-2">
                    <ChecklistPanel title={t('teacher_verification.required_checks')} items={profileCompleteness.required} />
                    <ChecklistPanel title={t('teacher_verification.recommended_checks')} items={profileCompleteness.recommended} />
                </section>

                <section className="grid gap-6 lg:grid-cols-3">
                    <Metric icon={Star} label={t('reviews.average_rating')} value={reputation.published_review_count > 0 ? t('reviews.rating_summary_short', { rating: reputation.average_rating ?? '-', count: reputation.published_review_count }) : t('reviews.no_reviews_short')} />
                    <Metric icon={ShieldCheck} label={t('reputation.completed_sessions')} value={String(reputation.completed_sessions_count)} />
                    <Metric icon={ShieldAlert} label={t('admin_teacher_verifications.safety')} value={t('admin_teacher_verifications.safety_counts', { open: safety.open_incidents_count, resolved: safety.resolved_incidents_count })} />
                </section>

                <section className="grid gap-6 xl:grid-cols-2">
                    <article className="rounded-lg border border-slate-200 bg-white p-6 shadow-xs dark:border-slate-800 dark:bg-slate-900">
                        <div className="flex items-center justify-between gap-3">
                            <h2 className="text-lg font-semibold">{t('admin_teacher_verifications.active_offers')}</h2>
                            <Badge variant="outline">{offers.length}</Badge>
                        </div>
                        <div className="mt-4 grid gap-3">
                            {offers.length === 0 && <p className="text-sm text-muted-foreground">{t('admin_teacher_verifications.no_active_offers')}</p>}
                            {offers.map((offer) => (
                                <Link key={offer.id} href={offer.url} className="rounded-md border border-slate-200 p-3 text-sm hover:border-emerald-300 dark:border-slate-800">
                                    <p className="font-medium">{offer.title}</p>
                                    <p className="mt-1 text-xs text-muted-foreground">{[offer.category, offer.subject].filter(Boolean).join(' / ') || t('common.none')}</p>
                                </Link>
                            ))}
                        </div>
                    </article>

                    <article className="rounded-lg border border-slate-200 bg-white p-6 shadow-xs dark:border-slate-800 dark:bg-slate-900">
                        <div className="flex items-center justify-between gap-3">
                            <h2 className="text-lg font-semibold">{t('admin_teacher_verifications.safety_context')}</h2>
                            <Button variant="outline" size="sm" asChild>
                                <Link href={safety.incidents_url}>{t('admin_teacher_verifications.view_incidents')}</Link>
                            </Button>
                        </div>
                        <p className="mt-2 text-sm text-muted-foreground">
                            {t('admin_teacher_verifications.reported_reviews_count', { count: reviews.reported_count })}
                        </p>
                        <div className="mt-4 grid gap-3">
                            {safety.latest_incidents.length === 0 && <p className="text-sm text-muted-foreground">{t('admin_teacher_verifications.no_incidents')}</p>}
                            {safety.latest_incidents.map((incident) => (
                                <Link key={incident.id} href={incident.url} className="rounded-md border border-slate-200 p-3 text-sm hover:border-emerald-300 dark:border-slate-800">
                                    <div className="flex items-center justify-between gap-2">
                                        <p className="font-medium">{incident.subject}</p>
                                        <Badge variant={incident.priority === 'urgent' || incident.priority === 'high' ? 'destructive' : 'outline'}>{t(`incident_priorities.${incident.priority}`)}</Badge>
                                    </div>
                                    <p className="mt-1 text-xs text-muted-foreground">{t(`incident_statuses.${incident.status}`)}</p>
                                </Link>
                            ))}
                        </div>
                    </article>
                </section>

                <section className="grid gap-6 xl:grid-cols-3">
                    <form onSubmit={approve} className="space-y-4 rounded-lg border border-emerald-200 bg-white p-6 shadow-xs dark:border-emerald-900/60 dark:bg-slate-900">
                        <h2 className="text-lg font-semibold">{t('admin_teacher_verifications.approve_title')}</h2>
                        <p className="text-sm leading-6 text-muted-foreground">{t('admin_teacher_verifications.approve_intro')}</p>
                        <Field label={t('admin_teacher_verifications.public_note')} value={approveForm.data.public_note} onChange={(value) => approveForm.setData('public_note', value)} error={approveForm.errors.public_note} />
                        <Field label={t('admin_teacher_verifications.admin_notes')} value={approveForm.data.admin_notes} onChange={(value) => approveForm.setData('admin_notes', value)} error={approveForm.errors.admin_notes} />
                        <Button disabled={approveForm.processing}>
                            <CheckCircle2 />
                            {t('admin_teacher_verifications.approve')}
                        </Button>
                    </form>

                    <form onSubmit={reject} className="space-y-4 rounded-lg border border-amber-200 bg-white p-6 shadow-xs dark:border-amber-900/60 dark:bg-slate-900">
                        <h2 className="text-lg font-semibold">{t('admin_teacher_verifications.reject_title')}</h2>
                        <p className="text-sm leading-6 text-muted-foreground">{t('admin_teacher_verifications.reject_intro')}</p>
                        <Field label={t('admin_teacher_verifications.rejection_reason')} value={rejectForm.data.rejection_reason} onChange={(value) => rejectForm.setData('rejection_reason', value)} error={rejectForm.errors.rejection_reason} required />
                        <Field label={t('admin_teacher_verifications.admin_notes')} value={rejectForm.data.admin_notes} onChange={(value) => rejectForm.setData('admin_notes', value)} error={rejectForm.errors.admin_notes} />
                        <Button variant="outline" disabled={rejectForm.processing}>
                            <XCircle />
                            {t('admin_teacher_verifications.reject')}
                        </Button>
                    </form>

                    <form onSubmit={revoke} className="space-y-4 rounded-lg border border-rose-200 bg-white p-6 shadow-xs dark:border-rose-900/60 dark:bg-slate-900">
                        <h2 className="text-lg font-semibold">{t('admin_teacher_verifications.revoke_title')}</h2>
                        <p className="text-sm leading-6 text-muted-foreground">{t('admin_teacher_verifications.revoke_intro')}</p>
                        <Field label={t('admin_teacher_verifications.rejection_reason')} value={revokeForm.data.rejection_reason} onChange={(value) => revokeForm.setData('rejection_reason', value)} error={revokeForm.errors.rejection_reason} required />
                        <Field label={t('admin_teacher_verifications.public_note')} value={revokeForm.data.public_note} onChange={(value) => revokeForm.setData('public_note', value)} error={revokeForm.errors.public_note} />
                        <Field label={t('admin_teacher_verifications.admin_notes')} value={revokeForm.data.admin_notes} onChange={(value) => revokeForm.setData('admin_notes', value)} error={revokeForm.errors.admin_notes} />
                        <Button variant="destructive" disabled={revokeForm.processing}>
                            <ShieldAlert />
                            {t('admin_teacher_verifications.revoke')}
                        </Button>
                    </form>
                </section>

                <section className="rounded-lg border border-slate-200 bg-white p-6 shadow-xs dark:border-slate-800 dark:bg-slate-900">
                    <h2 className="text-lg font-semibold">{t('teacher_verification.history_title')}</h2>
                    <div className="mt-4 grid gap-3">
                        {history.map((item) => (
                            <div key={item.id} className="rounded-md border border-slate-200 p-4 text-sm dark:border-slate-800">
                                <div className="flex flex-wrap items-center justify-between gap-2">
                                    <Badge variant="outline">{t(`verification_statuses.${item.status}`)}</Badge>
                                    <span className="text-xs text-muted-foreground">{formatDate(item.created_at)}</span>
                                </div>
                                {item.reviewer && (
                                    <p className="mt-2 text-xs text-muted-foreground">{t('admin_teacher_verifications.reviewed_by', { reviewer: item.reviewer.name })}</p>
                                )}
                                {item.rejection_reason && <p className="mt-2 text-muted-foreground">{item.rejection_reason}</p>}
                            </div>
                        ))}
                    </div>
                </section>

                <ContextualHelp title={t('admin_teacher_verifications.detail_help_title')}>
                    {t('admin_teacher_verifications.detail_help_body')}
                </ContextualHelp>
            </div>
        </>
    );
}

function Info({ label, value, multiline = false }: { label: string; value?: string | null; multiline?: boolean }) {
    return (
        <div>
            <p className="text-sm font-medium">{label}</p>
            <p className={`mt-1 text-sm leading-6 text-muted-foreground ${multiline ? 'whitespace-pre-line' : ''}`}>{value || '-'}</p>
        </div>
    );
}

function AgreementList({ request }: { request: VerificationDetail }) {
    const { t } = useTranslation();
    const items = [
        ['free_teaching_agreement', request.free_teaching_agreement],
        ['no_payment_agreement', request.no_payment_agreement],
        ['accurate_information_agreement', request.accurate_information_agreement],
    ] as const;

    return (
        <div className="grid gap-2">
            {items.map(([key, passed]) => (
                <div key={key} className="flex items-start gap-2 text-sm">
                    {passed ? <CheckCircle2 className="mt-0.5 size-4 text-emerald-700" /> : <XCircle className="mt-0.5 size-4 text-amber-700" />}
                    <span>{t(`teacher_verification.${key}`)}</span>
                </div>
            ))}
        </div>
    );
}

function ChecklistPanel({ title, items }: { title: string; items: ChecklistItem[] }) {
    const { t } = useTranslation();

    return (
        <section className="rounded-lg border border-slate-200 bg-white p-6 shadow-xs dark:border-slate-800 dark:bg-slate-900">
            <h2 className="text-lg font-semibold">{title}</h2>
            <div className="mt-4 grid gap-3">
                {items.map((item) => (
                    <div key={item.key} className="flex items-start gap-3 rounded-md border border-slate-200 p-3 text-sm dark:border-slate-800">
                        {item.passed ? <CheckCircle2 className="mt-0.5 size-4 text-emerald-700" /> : <XCircle className="mt-0.5 size-4 text-amber-700" />}
                        <span>{t(`teacher_verification.checks.${item.key}`)}</span>
                    </div>
                ))}
            </div>
        </section>
    );
}

function Metric({ icon: Icon, label, value }: { icon: LucideIcon; label: string; value: string }) {
    return (
        <article className="rounded-lg border border-slate-200 bg-white p-5 shadow-xs dark:border-slate-800 dark:bg-slate-900">
            <Icon className="mb-3 size-5 text-emerald-700 dark:text-emerald-300" />
            <p className="text-sm text-muted-foreground">{label}</p>
            <p className="mt-2 font-semibold">{value}</p>
        </article>
    );
}

function Field({ label, value, error, required = false, onChange }: { label: string; value: string; error?: string; required?: boolean; onChange: (value: string) => void }) {
    return (
        <div className="grid gap-2">
            <Label>
                {label}
                {required ? ' *' : ''}
            </Label>
            <Textarea value={value} onChange={(event) => onChange(event.target.value)} rows={3} />
            <InputError message={error} />
        </div>
    );
}

function formatDate(value: string | null): string {
    return value ? new Date(value).toLocaleString() : '-';
}
