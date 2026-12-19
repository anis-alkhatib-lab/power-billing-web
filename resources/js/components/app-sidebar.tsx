import { Link, usePage } from '@inertiajs/react';
import {
    LayoutGrid,
    Settings,
    Users,
    Receipt,
    Banknote,
    ChartNoAxesCombined,
    BookOpen,
    ArrowRightLeft,
    Info,
} from 'lucide-react';
import { NavMain } from '@/components/nav-main';
import {
    Sidebar,
    SidebarContent,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import { useTranslation } from '@/hooks/use-translation';
import { about, dashboard, userManual } from '@/routes';
import { index as reports } from '@/routes/reports';
import { index as csvTransfer } from '@/routes/csv-transfer';
import { index as payments } from '@/routes/payments';
import { index as staffExpenses } from '@/routes/staff-expenses';
import { index as invoices } from '@/routes/invoices';
import { index as customers } from '@/routes/customers';
import { system } from '@/routes/settings';
import type { NavItem } from '@/types';
import AppLogo from './app-logo';

export function AppSidebar() {
    const { t, direction } = useTranslation();
    const { auth } = usePage().props;
    const items: NavItem[] = [
        { title: t('Dashboard'), href: dashboard(), icon: LayoutGrid },
        { title: t('Customers'), href: customers(), icon: Users },
        { title: t('Invoices'), href: invoices(), icon: Receipt },
        { title: t('Payments'), href: payments(), icon: Banknote },
        { title: t('Staff Expenses'), href: staffExpenses(), icon: Receipt },
        { title: t('Reports'), href: reports(), icon: ChartNoAxesCombined },
        {
            title: t('csv.Import / export'),
            href: csvTransfer(),
            icon: ArrowRightLeft,
        },
        { title: t('User manual'), href: userManual(), icon: BookOpen },
        { title: t('polish.About Power Billing'), href: about(), icon: Info },
    ];
    if (auth.canManageSettings) {
        items.push({ title: t('Settings'), href: system(), icon: Settings });
    }
    return (
        <Sidebar
            side={direction === 'rtl' ? 'right' : 'left'}
            collapsible="icon"
            variant="inset"
        >
            <SidebarHeader>
                <SidebarMenu>
                    <SidebarMenuItem>
                        <SidebarMenuButton size="lg" asChild>
                            <Link href={dashboard()}>
                                <AppLogo />
                            </Link>
                        </SidebarMenuButton>
                    </SidebarMenuItem>
                </SidebarMenu>
            </SidebarHeader>
            <SidebarContent>
                <NavMain items={items} />
            </SidebarContent>
        </Sidebar>
    );
}
