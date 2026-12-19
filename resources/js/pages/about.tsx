import { Head, Link, usePage } from '@inertiajs/react';
import { Button } from '@/components/ui/button';
import { useTranslation } from '@/hooks/use-translation';
import { about, userManual } from '@/routes';
import { index as backups } from '@/routes/backups';

export default function About({ version }: { version: string }) {
    const { t } = useTranslation();
    const { auth } = usePage().props;

    return (
        <>
            <Head title={t('polish.About Power Billing')} />
            <div className="max-w-3xl space-y-6 p-4 md:p-6">
                <h1 className="text-2xl font-semibold">
                    {t('polish.About Power Billing')}
                </h1>
                <p className="text-sm text-muted-foreground">
                    {t('polish.About description')}
                </p>
                <dl className="rounded-xl border p-5">
                    <dt className="mb-1 text-sm text-muted-foreground">
                        {t('polish.Application version')}
                    </dt>
                    <dd className="font-medium">
                        <bdi dir="ltr">{version}</bdi>
                    </dd>
                </dl>
                <div className="flex flex-wrap gap-3">
                    <Button asChild variant="outline">
                        <Link href={userManual()}>{t('User manual')}</Link>
                    </Button>
                    {auth.canManageSettings && (
                        <Button asChild variant="outline">
                            <Link href={backups()}>
                                {t('Backup and restore')}
                            </Link>
                        </Button>
                    )}
                </div>
            </div>
        </>
    );
}
About.layout = {
    breadcrumbs: [{ title: 'polish.About Power Billing', href: about() }],
};
