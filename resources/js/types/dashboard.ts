import type { InvoiceSummary } from '@/types/billing';

export type ActivityStats = {
    newCustomers: number;
    issuedMinor: number;
    receivedMinor: number;
    incurredExpensesMinor: number;
    paidExpensesMinor: number;
    overallProfitMinor: number;
    netCashMinor: number;
};

export type DashboardStats = ActivityStats & {
    customers: number;
    drafts: number;
    outstandingMinor: number;
    creditMinor: number;
    staffExpensesMinor: number;
};

export type WeeklyDashboard = {
    from: string;
    to: string;
    stats: ActivityStats;
    invoiceSummary: InvoiceSummary;
};
