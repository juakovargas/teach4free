import { Link, usePage } from '@inertiajs/react';
import {
    Bell,
    CalendarDays,
    LayoutDashboard,
    MessageCircle,
    Search,
} from 'lucide-react';
import type { LucideIcon } from 'lucide-react';

import { useTranslation } from '@/hooks/use-translation';
import { cn } from '@/lib/utils';
import { dashboard } from '@/routes';

type CountState = {
    unread_count: number;
};

type NavItem = {
    href: string;
    labelKey: string;
    icon: LucideIcon;
    match: (url: string) => boolean;
    count?: number;
};

export function MobileBottomNavigation() {
    const { t } = useTranslation();
    const { props, url } = usePage();
    const messages = props.messages as CountState | undefined;
    const notifications = props.notifications as CountState | undefined;

    const items: NavItem[] = [
        {
            href: dashboard.url(),
            labelKey: 'navigation.dashboard',
            icon: LayoutDashboard,
            match: (current) => current === '/dashboard',
        },
        {
            href: '/offers',
            labelKey: 'navigation.find_free_classes',
            icon: Search,
            match: (current) => current.startsWith('/offers'),
        },
        {
            href: '/messages',
            labelKey: 'navigation.messages',
            icon: MessageCircle,
            match: (current) => current.startsWith('/messages'),
            count: messages?.unread_count ?? 0,
        },
        {
            href: '/my-sessions',
            labelKey: 'navigation.my_sessions',
            icon: CalendarDays,
            match: (current) => current.startsWith('/my-sessions') || current.startsWith('/teacher/sessions'),
        },
        {
            href: '/notifications',
            labelKey: 'navigation.notifications',
            icon: Bell,
            match: (current) => current.startsWith('/notifications'),
            count: notifications?.unread_count ?? 0,
        },
    ];

    return (
        <nav
            aria-label={t('navigation.mobile_primary')}
            className="safe-area-x fixed inset-x-0 bottom-0 z-40 border-t border-slate-200 bg-white/95 px-2 pt-2 pb-[max(env(safe-area-inset-bottom),0.5rem)] shadow-[0_-8px_30px_rgba(15,23,42,0.08)] backdrop-blur-xl lg:hidden dark:border-slate-800 dark:bg-slate-950/95"
        >
            <div className="mx-auto grid max-w-xl grid-cols-5 gap-1">
                {items.map((item) => {
                    const active = item.match(url);
                    const Icon = item.icon;

                    return (
                        <Link
                            key={item.href}
                            href={item.href}
                            aria-current={active ? 'page' : undefined}
                            className={cn(
                                'relative flex min-h-14 min-w-0 flex-col items-center justify-center gap-1 rounded-md px-1 text-center text-[0.68rem] font-medium leading-tight text-muted-foreground transition',
                                active
                                    ? 'bg-emerald-50 text-emerald-900 dark:bg-emerald-950/50 dark:text-emerald-100'
                                    : 'hover:bg-slate-100 hover:text-slate-950 dark:hover:bg-slate-900 dark:hover:text-white',
                            )}
                        >
                            <Icon className="size-5 shrink-0" />
                            <span className="line-clamp-2">{t(item.labelKey)}</span>
                            {(item.count ?? 0) > 0 && (
                                <span className="absolute right-2 top-1 flex min-w-5 items-center justify-center rounded-full bg-rose-600 px-1.5 text-[0.65rem] font-semibold leading-5 text-white">
                                    {(item.count ?? 0) > 99 ? '99+' : item.count}
                                </span>
                            )}
                        </Link>
                    );
                })}
            </div>
        </nav>
    );
}
