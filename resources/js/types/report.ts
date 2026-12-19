import type { Paginated } from '@/types/customer';

export type ReportRow = Record<string, string | number | boolean | null>;

export type ReportTable = {
    title: string;
    page_name: string;
    columns: Record<string, string>;
    rows: Paginated<ReportRow>;
    totals: Record<string, number>;
    formulas: Record<string, string>;
};
