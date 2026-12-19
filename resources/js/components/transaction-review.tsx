import type { ReactNode } from 'react';
import { useTranslation } from '@/hooks/use-translation';

export function textField(data: FormData, name: string): string {
    const value = data.get(name);
    return typeof value === 'string' ? value : '';
}

export function TransactionReview({
    action,
    details,
    note,
}: {
    action: string;
    details: Record<string, ReactNode>;
    note?: string;
}) {
    const { t } = useTranslation();
    return (
        <div className="space-y-4">
            <p className="font-semibold">{t(action)}</p>
            <dl className="grid gap-3 rounded-lg border bg-muted/30 p-4">
                {Object.entries(details).map(([label, value]) => (
                    <div key={label} className="grid grid-cols-2 gap-3">
                        <dt className="text-sm text-muted-foreground">
                            {t(label)}
                        </dt>
                        <dd className="text-sm font-medium break-words">
                            <bdi>{value}</bdi>
                        </dd>
                    </div>
                ))}
            </dl>
            {note && <p className="text-sm text-muted-foreground">{t(note)}</p>}
        </div>
    );
}
