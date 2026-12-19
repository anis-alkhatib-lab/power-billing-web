import { usePage } from '@inertiajs/react';
import AppearanceTabs from '@/components/appearance-tabs';
import { Breadcrumbs } from '@/components/breadcrumbs';
import { LanguageSwitch } from '@/components/language-switch';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { SidebarTrigger } from '@/components/ui/sidebar';
import { UserInfo } from '@/components/user-info';
import { UserMenuContent } from '@/components/user-menu-content';
import { useTranslation } from '@/hooks/use-translation';
import type { BreadcrumbItem } from '@/types';

export function AppSidebarHeader({
    breadcrumbs = [],
}: {
    breadcrumbs?: BreadcrumbItem[];
}) {
    const { auth } = usePage().props;
    const { t, direction } = useTranslation();
    return (
        <header className="sticky top-0 z-40 flex min-h-16 shrink-0 flex-wrap items-center justify-between gap-3 border-b border-sidebar-border/50 bg-background px-4 py-2 shadow-sm">
            <div className="flex items-center gap-2">
                <SidebarTrigger
                    aria-label={t('Toggle sidebar')}
                    className="rtl:rotate-180"
                />
                <Breadcrumbs breadcrumbs={breadcrumbs} />
            </div>
            <div className="flex items-center gap-2">
                <LanguageSwitch />
                <AppearanceTabs compactOnMobile />
                <DropdownMenu dir={direction}>
                    <DropdownMenuTrigger asChild>
                        <Button
                            variant="ghost"
                            className="h-auto max-w-48 gap-2 px-2"
                            aria-label={t('Your account')}
                        >
                            <UserInfo user={auth.user} compactOnMobile />
                        </Button>
                    </DropdownMenuTrigger>
                    <DropdownMenuContent align="end" className="min-w-56">
                        <UserMenuContent user={auth.user} />
                    </DropdownMenuContent>
                </DropdownMenu>
            </div>
        </header>
    );
}
