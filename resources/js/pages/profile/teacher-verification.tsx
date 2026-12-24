import { Head, Link, useForm, usePage } from '@inertiajs/react';
import { AlertCircle, CheckCircle2, ExternalLink, History, ShieldCheck, XCircle } from 'lucide-react';
import type { FormEvent } from 'react';
import { ContextualHelp } from '@/components/contextual-help';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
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

type VerificationRequest = {
    id: number;
    status: string;
    request_message: string | null;
    teaching_experience_summary: string | null;
    free_teaching_agreement: boolean;
    no_payment_agreement: boolean;
    accurate_information_agreement: boolean;
    rejection_reason: string | null;
    public_note: string | null;
    created_at: string | null;
    reviewed_at: string | null;
};

type Props = {
    verification: {
        status: string;
        is_verified: boolean;
        requested_at: string | null;
        reviewed_at: string | null;
        verified_at: string | null;
        rejected_reason: string | null;
        public_note: string | null;
        admin_notes: string | null;
        reviewer: { name: string } | null;
        can_request: boolean;
        public_profile_url: string | null;
        latest_request: VerificationRequest | null;
        history: VerificationRequest[];
    };
    profileCompleteness: Checklist;
    statuses: string[];
};

type VerificationForm = {
    request_message: string;
    teaching_experience_summary: string;
    free_teaching_agreement: boolean;
    no_payment_agreement: boolean;
    accurate_information_agreement: boolean;
    verification?: string;
};

export default function TeacherVerificationPage({ verification, profileCompleteness }: Props) {
    const { t } = useTranslation();
    const { flash } = usePage().props;
    const form = useForm<VerificationForm>({
        request_message: '',
        teaching_experience_summary: verification.latest_request?.teaching_experience_summary ?? '',
        free_teaching_agreement: false,
        no_payment_agreement: false,
        accurate_information_agreement: false,
    });

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.post('/profile/teacher/verification/request', {
            preserveScroll: true,
            onSuccess: () => form.reset('request_message', 'free_teaching_agreement', 'no_payment_agreement', 'accurate_information_agreement'),
        });
    };

    return (
        <>
            <Head title={t('teacher_verification.meta_title')} />
            <div className="space-y-6 p-4 sm:p-6">
                <section className="rounded-lg border border-slate-200 bg-white p-6 shadow-xs dark:border-slate-800 dark:bg-slate-900">
                    <div className="flex flex-col gap-4 lg:flex-row lg:items-start lg:justify-between">
                        <div className="flex items-start gap-4">
                            <ShieldCheck className="mt-1 size-7 text-emerald-700 dark:text-emerald-300" />
                            <div>
                                <h1 className="text-2xl font-semibold tracking-normal">
                                    {t('teacher_verification.title')}
                                </h1>
                                <p className="mt-2 max-w-3xl text-sm leading-6 text-muted-foreground">
                                    {t('teacher_verification.intro')}
                                </p>
                                <p className="mt-2 max-w-3xl text-sm leading-6 text-muted-foreground">
                                    {t('teacher_verification.not_guarantee')}
                                </p>
                            </div>
                        </div>
                        {verification.public_profile_url && (
                            <Button variant="outline" asChild>
                                <Link href={verification.public_profile_url}>
                                    <ExternalLink />
                                    {t('teacher_verification.public_profile')}
                                </Link>
                            </Button>
                        )}
                    </div>
                </section>

                {flash.status && (
                    <div className="rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-900 dark:border-emerald-900/60 dark:bg-emerald-950/30 dark:text-emerald-100">
                        {flash.status}
                    </div>
                )}

                <section className="grid gap-4 lg:grid-cols-[1fr_22rem]">
                    <article className="rounded-lg border border-slate-200 bg-white p-6 shadow-xs dark:border-slate-800 dark:bg-slate-900">
                        <div className="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                            <div>
                                <h2 className="text-lg font-semibold">
                                    {t('teacher_verification.current_status')}
                                </h2>
                                <p className="mt-2 text-sm leading-6 text-muted-foreground">
                                    {t('teacher_verification.status_intro')}
                                </p>
                            </div>
                            <Badge className="w-fit rounded-full" variant={verification.is_verified ? 'default' : 'outline'}>
                                {t(`verification_statuses.${verification.status}`)}
                            </Badge>
                        </div>
                        {verification.status === 'approved' && (
                            <div className="mt-5 rounded-lg border border-emerald-200 bg-emerald-50 p-4 text-sm leading-6 text-emerald-950 dark:border-emerald-900/60 dark:bg-emerald-950/20 dark:text-emerald-100">
                                {t('teacher_verification.approved_message')}
                                {verification.public_note && <p className="mt-2 font-medium">{verification.public_note}</p>}
                            </div>
                        )}
                        {verification.status === 'pending' && (
                            <div className="mt-5 rounded-lg border border-amber-200 bg-amber-50 p-4 text-sm leading-6 text-amber-950 dark:border-amber-900/60 dark:bg-amber-950/20 dark:text-amber-100">
                                {t('teacher_verification.pending_message')}
                            </div>
                        )}
                        {verification.status === 'rejected' && verification.rejected_reason && (
                            <div className="mt-5 rounded-lg border border-rose-200 bg-rose-50 p-4 text-sm leading-6 text-rose-950 dark:border-rose-900/60 dark:bg-rose-950/20 dark:text-rose-100">
                                <p className="font-semibold">{t('teacher_verification.private_rejection_reason')}</p>
                                <p className="mt-2">{verification.rejected_reason}</p>
                            </div>
                        )}
                        {verification.status === 'revoked' && (
                            <div className="mt-5 rounded-lg border border-slate-200 bg-slate-50 p-4 text-sm leading-6 text-slate-700 dark:border-slate-800 dark:bg-slate-950 dark:text-slate-200">
                                <p className="font-semibold">{t('teacher_verification.revoked_title')}</p>
                                <p className="mt-2">{verification.public_note ?? t('teacher_verification.revoked_message')}</p>
                            </div>
                        )}
                    </article>

                    <article className="rounded-lg border border-slate-200 bg-white p-6 shadow-xs dark:border-slate-800 dark:bg-slate-900">
                        <h2 className="text-lg font-semibold">
                            {t('teacher_verification.completeness_title')}
                        </h2>
                        <p className="mt-2 text-sm leading-6 text-muted-foreground">
                            {t('teacher_verification.completeness_intro')}
                        </p>
                        <div className="mt-4 grid gap-2 text-sm">
                            <p className="font-medium">
                                {t('teacher_verification.required_progress', {
                                    passed: profileCompleteness.required_passed_count,
                                    total: profileCompleteness.required_total_count,
                                })}
                            </p>
                            <p className="text-muted-foreground">
                                {t('teacher_verification.recommended_progress', {
                                    passed: profileCompleteness.recommended_passed_count,
                                    total: profileCompleteness.recommended_total_count,
                                })}
                            </p>
                        </div>
                    </article>
                </section>

                <section className="grid gap-6 lg:grid-cols-2">
                    <ChecklistPanel title={t('teacher_verification.required_checks')} items={profileCompleteness.required} />
                    <ChecklistPanel title={t('teacher_verification.recommended_checks')} items={profileCompleteness.recommended} />
                </section>

                {verification.can_request && (
                    <form onSubmit={submit} className="space-y-5 rounded-lg border border-slate-200 bg-white p-6 shadow-xs dark:border-slate-800 dark:bg-slate-900">
                        <div>
                            <h2 className="text-lg font-semibold">
                                {t('teacher_verification.request_title')}
                            </h2>
                            <p className="mt-2 max-w-3xl text-sm leading-6 text-muted-foreground">
                                {t('teacher_verification.request_intro')}
                            </p>
                        </div>
                        {!profileCompleteness.required_complete && (
                            <div className="rounded-lg border border-amber-200 bg-amber-50 p-4 text-sm text-amber-950 dark:border-amber-900/60 dark:bg-amber-950/20 dark:text-amber-100">
                                <AlertCircle className="mb-2 size-4" />
                                {t('teacher_verification.complete_required_before_request')}
                            </div>
                        )}
                        <InputError message={form.errors.verification} />
                        <div className="grid gap-2">
                            <Label htmlFor="request_message">{t('teacher_verification.request_message')}</Label>
                            <Textarea
                                id="request_message"
                                value={form.data.request_message}
                                onChange={(event) => form.setData('request_message', event.target.value)}
                                rows={4}
                            />
                            <InputError message={form.errors.request_message} />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="teaching_experience_summary">{t('teacher_verification.teaching_experience_summary')}</Label>
                            <Textarea
                                id="teaching_experience_summary"
                                value={form.data.teaching_experience_summary}
                                onChange={(event) => form.setData('teaching_experience_summary', event.target.value)}
                                rows={4}
                            />
                            <InputError message={form.errors.teaching_experience_summary} />
                        </div>
                        <div className="grid gap-3">
                            <Agreement
                                id="free_teaching_agreement"
                                checked={form.data.free_teaching_agreement}
                                onChange={(checked) => form.setData('free_teaching_agreement', checked)}
                                label={t('teacher_verification.free_teaching_agreement')}
                                error={form.errors.free_teaching_agreement}
                            />
                            <Agreement
                                id="no_payment_agreement"
                                checked={form.data.no_payment_agreement}
                                onChange={(checked) => form.setData('no_payment_agreement', checked)}
                                label={t('teacher_verification.no_payment_agreement')}
                                error={form.errors.no_payment_agreement}
                            />
                            <Agreement
                                id="accurate_information_agreement"
                                checked={form.data.accurate_information_agreement}
                                onChange={(checked) => form.setData('accurate_information_agreement', checked)}
                                label={t('teacher_verification.accurate_information_agreement')}
                                error={form.errors.accurate_information_agreement}
                            />
                        </div>
                        <Button disabled={form.processing || !profileCompleteness.required_complete} className="w-full sm:w-auto">
                            <ShieldCheck />
                            {t('teacher_verification.submit_request')}
                        </Button>
                    </form>
                )}

                {!verification.can_request && verification.status !== 'pending' && verification.status !== 'approved' && (
                    <div className="rounded-lg border border-slate-200 bg-white p-5 text-sm leading-6 text-muted-foreground shadow-xs dark:border-slate-800 dark:bg-slate-900">
                        {t('teacher_verification.request_unavailable')}
                    </div>
                )}

                {verification.history.length > 0 && (
                    <section className="rounded-lg border border-slate-200 bg-white p-6 shadow-xs dark:border-slate-800 dark:bg-slate-900">
                        <div className="flex items-center gap-2">
                            <History className="size-5 text-emerald-700 dark:text-emerald-300" />
                            <h2 className="text-lg font-semibold">{t('teacher_verification.history_title')}</h2>
                        </div>
                        <div className="mt-4 grid gap-3">
                            {verification.history.map((request) => (
                                <div key={request.id} className="rounded-md border border-slate-200 p-4 text-sm dark:border-slate-800">
                                    <div className="flex flex-wrap items-center justify-between gap-2">
                                        <Badge variant="outline">{t(`verification_statuses.${request.status}`)}</Badge>
                                        <span className="text-xs text-muted-foreground">{formatDate(request.created_at)}</span>
                                    </div>
                                    {request.rejection_reason && (
                                        <p className="mt-3 text-muted-foreground">{request.rejection_reason}</p>
                                    )}
                                </div>
                            ))}
                        </div>
                    </section>
                )}

                <ContextualHelp title={t('teacher_verification.help_title')}>
                    {t('teacher_verification.help_body')}
                </ContextualHelp>
            </div>
        </>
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
                        {item.passed ? (
                            <CheckCircle2 className="mt-0.5 size-4 text-emerald-700 dark:text-emerald-300" />
                        ) : (
                            <XCircle className="mt-0.5 size-4 text-amber-700 dark:text-amber-300" />
                        )}
                        <span>{t(`teacher_verification.checks.${item.key}`)}</span>
                    </div>
                ))}
            </div>
        </section>
    );
}

function Agreement({
    id,
    checked,
    label,
    error,
    onChange,
}: {
    id: keyof VerificationForm;
    checked: boolean;
    label: string;
    error?: string;
    onChange: (checked: boolean) => void;
}) {
    return (
        <div>
            <label htmlFor={id} className="flex items-start gap-3 rounded-md border border-slate-200 p-3 text-sm dark:border-slate-800">
                <Checkbox id={id} checked={checked} onCheckedChange={(value) => onChange(value === true)} />
                <span>{label}</span>
            </label>
            <InputError message={error} />
        </div>
    );
}

function formatDate(value: string | null): string {
    if (!value) {
        return '-';
    }

    return new Date(value).toLocaleString();
}

TeacherVerificationPage.layout = {
    breadcrumbs: [
        {
            title: 'teacher_verification.meta_title',
            href: '/profile/teacher/verification',
        },
    ],
};
