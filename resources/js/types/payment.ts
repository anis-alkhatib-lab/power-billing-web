import type { CustomerOption } from './billing';
export type Payment = {
    id: number;
    customer_id: number;
    number: string;
    currency: 'SYP' | 'USD';
    amount_minor: number;
    syp_minor: number;
    exchange_rate: string | null;
    received_on: string;
    notes: string | null;
    customer: CustomerOption;
    reversal: { reason: string; created_at: string } | null;
    allocations?: {
        id: number;
        amount_minor: number;
        invoice: {
            id: number;
            number: string;
            status: 'draft' | 'issued' | 'void';
        };
    }[];
};
