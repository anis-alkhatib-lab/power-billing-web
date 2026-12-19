import { Head } from '@inertiajs/react';
import { Form } from '@/components/protected-form';
import {
    index,
    store,
    download,
    inspect,
    restore,
} from '@/actions/App/Http/Controllers/BackupController';
import { FieldHelp, FormField } from '@/components/form-field';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { useTranslation } from '@/hooks/use-translation';
import { useFormat } from '@/hooks/use-format';
type Backup = { name: string; bytes: number; created_at: string };
type Staged = {
    token: string;
    created_at: string;
    customers: number;
    invoices: number;
    payments: number;
};
export default function Backups({
    backups,
    staged,
}: {
    backups: Backup[];
    staged: Staged | null;
}) {
    const { t } = useTranslation();
    const { date, number } = useFormat();
    return (
        <>
            <Head title={t('Backup and restore')} />
            <h1 className="text-2xl font-semibold">
                {t('Backup and restore')}
            </h1>
            <p>
                {t(
                    'Download a copy and keep it on separate storage. Backups contain private customer and account data.',
                )}
            </p>
            <Form {...store.form()}>
                {({ processing }) => (
                    <Button disabled={processing}>{t('Create backup')}</Button>
                )}
            </Form>
            <div className="space-y-3">
                {backups.map((b) => (
                    <div
                        key={b.name}
                        className="flex items-center justify-between gap-3 rounded-lg border p-3"
                    >
                        <div>
                            <p>{date(b.created_at)}</p>
                            <p className="text-xs text-muted-foreground">
                                {number(Math.ceil(b.bytes / 1024))} KB
                            </p>
                        </div>
                        <Button asChild variant="outline">
                            <a href={download.url(b.name)}>{t('Download')}</a>
                        </Button>
                    </div>
                ))}
            </div>
            <section className="space-y-4 rounded-lg border p-4">
                <h2 className="font-semibold">{t('Restore a backup')}</h2>
                <p className="text-sm">
                    {t(
                        'Restore accepts this installation’s encryption key and current database schema. A recovery backup is saved before replacement.',
                    )}
                </p>
                <Form {...inspect.form()} encType="multipart/form-data">
                    {({ errors, processing }) => (
                        <div className="space-y-3">
                            <FormField
                                name="backup"
                                label="Backup ZIP file"
                                type="file"
                                accept=".zip"
                                required
                                error={errors.backup}
                            />
                            <Button variant="outline" disabled={processing}>
                                {t('Validate backup')}
                            </Button>
                        </div>
                    )}
                </Form>
                {staged && (
                    <Form {...restore.form()}>
                        {({ errors, processing }) => (
                            <div className="space-y-4 border-t pt-4">
                                <input
                                    type="hidden"
                                    name="token"
                                    value={staged.token}
                                />
                                <h3 className="font-semibold">
                                    {t('Validated backup')}
                                </h3>
                                <p>
                                    {date(staged.created_at)} · {t('Customers')}
                                    : {staged.customers} · {t('Invoices')}:{' '}
                                    {staged.invoices} · {t('Payments')}:{' '}
                                    {staged.payments}
                                </p>
                                <label className="flex items-start gap-2">
                                    <input
                                        type="checkbox"
                                        name="confirmation"
                                        aria-describedby="confirmation-help"
                                        value="1"
                                        required
                                        className="mt-1"
                                    />
                                    <span>
                                        {t(
                                            'Replace all current data with this backup and sign out all users.',
                                        )}
                                        <span
                                            aria-hidden="true"
                                            className="ms-1 text-red-600 dark:text-red-400"
                                        >
                                            *
                                        </span>
                                    </span>
                                </label>
                                <FieldHelp
                                    id="confirmation-help"
                                    label="Restore confirmation"
                                />
                                <InputError
                                    message={
                                        errors.confirmation ||
                                        errors.backup ||
                                        errors.token
                                    }
                                />
                                <FormField
                                    name="current_password"
                                    label="Your current password"
                                    type="password"
                                    required
                                    autoComplete="current-password"
                                    error={errors.current_password}
                                />
                                <Button
                                    variant="destructive"
                                    disabled={processing}
                                >
                                    {t('Restore now')}
                                </Button>
                            </div>
                        )}
                    </Form>
                )}
            </section>
        </>
    );
}
Backups.layout = {
    breadcrumbs: [{ title: 'Backup and restore', href: index() }],
};
