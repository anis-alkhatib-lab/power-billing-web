import { usePage } from '@inertiajs/react';
import { useTranslation } from '@/hooks/use-translation';
import { AppContent } from '@/components/app-content';
import { AppShell } from '@/components/app-shell';
import { AppSidebar } from '@/components/app-sidebar';
import { AppSidebarHeader } from '@/components/app-sidebar-header';
import type { AppLayoutProps } from '@/types';

export default function AppSidebarLayout({
    children,
    breadcrumbs = [],
}: AppLayoutProps) {
    const { demoMode } = usePage().props;
    const { t } = useTranslation();

    return (
        <AppShell variant="sidebar">
            <AppSidebar />
            <AppContent variant="sidebar" className="min-w-0 overflow-x-clip">
                <AppSidebarHeader breadcrumbs={breadcrumbs} />
                {demoMode && (
                    <p className="border-b bg-muted px-4 py-2 text-sm text-muted-foreground">
                        {t(
                            'Demo workspace. Administrative and destructive actions are disabled.',
                        )}
                    </p>
                )}
                {children}
            </AppContent>
        </AppShell>
    );
}
