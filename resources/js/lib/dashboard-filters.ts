export type DashboardDates = { from?: string; to?: string };

export function dashboardQuery(
    weekStart: string,
    dates: DashboardDates,
): Record<string, string> {
    const query: Record<string, string> = { week_start: weekStart };
    if (dates.from) query.from = dates.from;
    if (dates.to) query.to = dates.to;
    return query;
}
