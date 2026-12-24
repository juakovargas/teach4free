import { Head, Link, router } from '@inertiajs/react';
import { AlertTriangle, Filter, ShieldCheck, Star, UserCheck } from 'lucide-react';
import type { FormEvent } from 'react';
import { useState } from 'react';
import { AdminPagination } from '@/components/admin-pagination';
import { ContextualHelp } from '@/components/contextual-help';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useTranslation } from '@/hooks/use-translation';

type VerificationSummary = {
    id: number;
    status: string;
    created_at: string | null;
    reviewed_at: string | null;
    teacher: {
        id: number;
        name: string;
        email: string;
        avatar?: string | null;
        initials: string;
        city?: string | null;
        country_code?: string | null;
        is_restricted: boolean;
    };
    profile: {
        headline?: string | null;
        is_active: boolean;
        is_verified: boolean;
        verification_status: string;
    };
    profile_completeness: {
        required_passed_count: number;
        required_total_count: number;
        required_complete: boolean;
    };
    active_offers_count: number;
    open_incidents_count: number;
    review_count: number;
    average_rating: number | null;
    url: string;
};

type Paginator<T> = {
    data: T[];
    links: { url: string | null; label: string; active: boolean }[];
};

type Props = {
    requests: Paginator<VerificationSummary>;
    filters: {
        search: string;
        status: string;
    };
    statuses: string[];
    summary: {
        pending: number;
        approved: number;
        rejected: number;
        revoked: number;
    };
};

export default function AdminTeacherVerificationsIndex({ requests, filters, statuses, summary }: Props) {
    const { t } = useTranslation();
    const [form, setForm] = useState(filters);

    const submit = (event: FormEvent) => {
        event.preventDefault();
        router.get('/admin/teacher-verifications', form, { preserveState: true, replace: true });
    };

    return (
        <>
            <Head title={t('admin_teacher_verifications.meta_title')} />
            <div className="space-y-6 p-4 sm:p-6">
                <section className="rounded-lg border border-slate-200 bg-white p-6 shadow-xs dark:border-slate-800 dark:bg-slate-900">
                    <div className="flex items-start gap-4">
                        <ShieldCheck className="mt-1 size-6 text-emerald-700 dark:text-emerald-300" />
                        <div>
                            <h1 className="text-2xl font-semibold tracking-normal">{t('admin_teacher_verifications.title')}</h1>
                            <p className="mt-2 max-w-3xl text-sm leading-6 text-muted-foreground">{t('admin_teacher_verifications.intro')}</p>
                        </div>
                    </div>
                </section>

                <section className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                    <Stat label={t('verification_statuses.pending')} value={summary.pending} />
                    <Stat label={t('verification_statuses.approved')} value={summary.approved} />
                    <Stat label={t('verification_statuses.rejected')} value={summary.rejected} />
                    <Stat label={t('verification_statuses.revoked')} value={summary.revoked} />
                </section>

                <form onSubmit={submit} className="grid gap-4 rounded-lg border border-slate-200 bg-white p-4 shadow-xs dark:border-slate-800 dark:bg-slate-900 sm:grid-cols-[1fr_14rem_auto]">
                    <div className="grid gap-2">
                        <Label htmlFor="search">{t('admin_teacher_verifications.search')}</Label>
                        <Input id="search" value={form.search} onChange={(event) => setForm({ ...form, search: event.target.value })} />
                    </div>
                    <div className="grid gap-2">
                        <Label htmlFor="status">{t('admin_teacher_verifications.status')}</Label>
                        <select id="status" value={form.status} onChange={(event) => setForm({ ...form, status: event.target.value })} className="h-10 rounded-md border border-input bg-background px-3 text-sm">
                            <option value="all">{t('admin_teacher_verifications.all_statuses')}</option>
                            {statuses.map((status) => (
                                <option key={status} value={status}>{t(`verification_statuses.${status}`)}</option>
                            ))}
                        </select>
                    </div>
                    <div className="flex items-end">
                        <Button type="submit" className="w-full">
                            <Filter />
                            {t('actions.filter')}
                        </Button>
                    </div>
                </form>

                <section className="overflow-hidden rounded-lg border border-slate-200 bg-white shadow-xs dark:border-slate-800 dark:bg-slate-900">
                    <div className="overflow-x-auto">
                        <table className="min-w-[76rem] w-full text-left text-sm">
                            <thead className="border-b bg-slate-50 text-xs uppercase text-muted-foreground dark:bg-slate-950">
                                <tr>
                                    <th className="px-4 py-3">{t('admin_teacher_verifications.teacher')}</th>
                                    <th className="px-4 py-3">{t('admin_teacher_verifications.status')}</th>
                                    <th className="px-4 py-3">{t('admin_teacher_verifications.profile_completeness')}</th>
                                    <th className="px-4 py-3">{t('admin_teacher_verifications.activity')}</th>
                                    <th className="px-4 py-3">{t('admin_teacher_verifications.safety')}</th>
                                    <th className="px-4 py-3">{t('admin_teacher_verifications.requested_at')}</th>
                                    <th className="px-4 py-3 text-right">{t('admin_teacher_verifications.actions')}</th>
                                </tr>
                            </thead>
                            <tbody>
                                {requests.data.length === 0 && (
                                    <tr>
                                        <td colSpan={7} className="px-4 py-8 text-center text-muted-foreground">{t('admin_teacher_verifications.empty')}</td>
                                    </tr>
                                )}
                                {requests.data.map((request) => (
                                    <tr key={request.id} className="border-b last:border-0">
                                        <td className="px-4 py-4">
                                            <div className="flex items-center gap-3">
                                                {request.teacher.avatar ? (
                                                    <img src={request.teacher.avatar} alt="" className="size-10 rounded-full object-cover" />
                                                ) : (
                                                    <span className="flex size-10 items-center justify-center rounded-full bg-emerald-100 text-sm font-semibold text-emerald-900 dark:bg-emerald-950 dark:text-emerald-100">{request.teacher.initials}</span>
                                                )}
                                                <div className="min-w-0">
                                                    <p className="truncate font-medium">{request.teacher.name}</p>
                                                    <p className="truncate text-xs text-muted-foreground">{request.teacher.email}</p>
                                                    <p className="truncate text-xs text-muted-foreground">{[request.teacher.city, request.teacher.country_code].filter(Boolean).join(', ') || t('common.none')}</p>
                                                </div>
                                            </div>
                                        </td>
                                        <td className="px-4 py-4">
                                            <div className="flex flex-wrap gap-2">
                                                <Badge variant={request.status === 'pending' ? 'default' : 'outline'}>{t(`verification_statuses.${request.status}`)}</Badge>
                                                {request.profile.is_verified && (
                                                    <Badge variant="outline">
                                                        <UserCheck className="size-3" />
                                                        {t('teacher_verification.public_badge_short')}
                                                    </Badge>
                                                )}
                                                {request.teacher.is_restricted && (
                                                    <Badge variant="destructive">{t('admin_teacher_verifications.restricted')}</Badge>
                                                )}
                                            </div>
                                        </td>
                                        <td className="px-4 py-4">
                                            <Badge variant={request.profile_completeness.required_complete ? 'outline' : 'secondary'}>
                                                {t('admin_teacher_verifications.required_progress', {
                                                    passed: request.profile_completeness.required_passed_count,
                                                    total: request.profile_completeness.required_total_count,
                                                })}
                                            </Badge>
                                        </td>
                                        <td className="px-4 py-4">
                                            <div className="grid gap-1 text-xs text-muted-foreground">
                                                <span>{t('admin_teacher_verifications.offers_count', { count: request.active_offers_count })}</span>
                                                <span className="flex items-center gap-1">
                                                    <Star className="size-3" />
                                                    {request.review_count > 0
                                                        ? t('reviews.rating_summary_short', { rating: request.average_rating ?? '-', count: request.review_count })
                                                        : t('reviews.no_reviews_short')}
                                                </span>
                                            </div>
                                        </td>
                                        <td className="px-4 py-4">
                                            {request.open_incidents_count > 0 ? (
                                                <Badge variant="destructive">
                                                    <AlertTriangle className="size-3" />
                                                    {t('admin_teacher_verifications.open_incidents_count', { count: request.open_incidents_count })}
                                                </Badge>
                                            ) : (
                                                <Badge variant="outline">{t('admin_teacher_verifications.no_open_incidents')}</Badge>
                                            )}
                                        </td>
                                        <td className="px-4 py-4 text-muted-foreground">{formatDate(request.created_at)}</td>
                                        <td className="px-4 py-4 text-right">
                                            <Button variant="outline" size="sm" asChild>
                                                <Link href={request.url}>{t('actions.view')}</Link>
                                            </Button>
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                </section>

                <AdminPagination links={requests.links} />

                <ContextualHelp title={t('admin_teacher_verifications.help_title')}>
                    {t('admin_teacher_verifications.help_body')}
                </ContextualHelp>
            </div>
        </>
    );
}

function Stat({ label, value }: { label: string; value: number }) {
    return (
        <article className="rounded-lg border border-slate-200 bg-white p-5 shadow-xs dark:border-slate-800 dark:bg-slate-900">
            <p className="text-sm text-muted-foreground">{label}</p>
            <p className="mt-3 text-3xl font-semibold">{value}</p>
        </article>
    );
}

function formatDate(value: string | null): string {
    return value ? new Date(value).toLocaleString() : '-';
}
