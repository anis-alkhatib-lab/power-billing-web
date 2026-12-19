import type { Customer } from './customer';
export type InvoiceSummary = Record<
    'issued' | 'void' | 'draft',
    { count: number; total_minor: number }
>;
export type Invoice = {
    id: number;
    customer_id: number;
    tariff_id: number;
    period: string;
    billing_cycle: 'weekly' | 'monthly';
    period_start: string;
    period_end: string;
    reading_on: string;
    status: 'draft' | 'issued' | 'void';
    number: string | null;
    issued_at: string | null;
    due_on: string | null;
    void_reason: string | null;
    replaces_invoice_id: number | null;
    total_minor: number;
    customer: Pick<Customer, 'id' | 'name' | 'code'>;
    customer_snapshot: Pick<
        Customer,
        'code' | 'name' | 'address' | 'meter_reference'
    >;
    calculation: {
        previous_reading: string;
        current_reading: string;
        consumption: string;
        amperes: string;
        energy_rate: string;
        ampere_rate: string;
        discount_type: string;
        discount_value: string;
        energy_minor: number;
        subscription_minor: number;
        discount_minor: number;
        total_minor: number;
    };
};
export type CustomerOption = Pick<Customer, 'id' | 'name' | 'code'> & {
    phone?: string | null;
};
export type Tariff = {
    id: number;
    effective_on: string;
    energy_rate: string;
    ampere_rate: string;
};
