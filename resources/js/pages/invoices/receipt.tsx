import { Head, Link } from '@inertiajs/react';
import { Form } from '@/components/protected-form';
import { useRef } from 'react';
import { show, store } from '@/actions/App/Http/Controllers/ReceiptController';
import {
    show as invoiceShow,
    index,
} from '@/actions/App/Http/Controllers/InvoiceController';
import { Button } from '@/components/ui/button';
import { StatusBadge } from '@/components/status-badge';
import { SelectField } from '@/components/form-field';
import { useTranslation } from '@/hooks/use-translation';
import type { Invoice } from '@/types/billing';
export default function Receipt({
    invoice,
    html,
    language,
}: {
    invoice: Invoice;
    html: string;
    language: string;
}) {
    const { t } = useTranslation();
    const frame = useRef<HTMLIFrameElement>(null);
    return (
        <>
            <Head title={t('Print preview')} />
            <div className="space-y-5 p-4 md:p-6">
                <h1 className="text-2xl font-semibold">
                    {t('Print preview')} · <bdi>{invoice.number}</bdi>
                </h1>
                <StatusBadge status={invoice.status} />
                <p className="text-sm leading-6 text-muted-foreground">
                    {t(`invoiceScope.${invoice.status}`)}
                </p>
                <div className="flex flex-wrap items-end gap-3">
                    <Form
                        {...show.form(invoice.id)}
                        className="flex items-end gap-3"
                    >
                        <SelectField
                            name="language"
                            label="Language"
                            value={language}
                            options={['ar', 'en', 'bilingual']}
                        />
                        <Button variant="outline">{t('Preview')}</Button>
                    </Form>
                    <Form
                        {...store.form(invoice.id)}
                        options={{ preserveScroll: true }}
                        onSuccess={() => frame.current?.contentWindow?.print()}
                    >
                        {({ processing }) => (
                            <>
                                <input
                                    type="hidden"
                                    name="language"
                                    value={language}
                                />
                                <Button disabled={processing}>
                                    {t('Print invoice')}
                                </Button>
                            </>
                        )}
                    </Form>
                    <Button asChild variant="outline">
                        <Link href={invoiceShow(invoice.id)}>
                            {t('Back to invoice')}
                        </Link>
                    </Button>
                </div>
                <iframe
                    ref={frame}
                    srcDoc={html}
                    title={t('Invoice receipt')}
                    className="h-[900px] w-full max-w-md rounded-lg border bg-white"
                />
            </div>
        </>
    );
}
Receipt.layout = { breadcrumbs: [{ title: 'Invoices', href: index() }] };
