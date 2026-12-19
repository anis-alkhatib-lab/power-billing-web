export type Customer = {
    id: number;
    code: string;
    name: string;
    category: 'household' | 'commercial';
    address: string;
    amperes: string;
    energy_rate: string | null;
    ampere_rate: string | null;
    discount_type: 'none' | 'fixed' | 'percentage';
    discount_value: string;
    service_started_on: string | null;
    status: 'active' | 'inactive';
    opening_reading: string;
    opening_reading_on: string | null;
    phone: string | null;
    area: string | null;
    meter_reference: string | null;
    shop_name: string | null;
    notes: string | null;
};
export type Paginated<T> = {
    data: T[];
    current_page: number;
    last_page: number;
    total: number;
    first_page_url: string;
    last_page_url: string;
    prev_page_url: string | null;
    next_page_url: string | null;
};
export type AuditEvent = {
    id: number;
    actor_name: string;
    action: string;
    created_at: string;
    reason: string | null;
    details: {
        before?: Record<string, unknown>;
        after?: Record<string, unknown>;
    };
};
