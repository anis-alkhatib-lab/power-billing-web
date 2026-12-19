import { Head, Link } from '@inertiajs/react';
import {
    index,
    create,
    edit,
} from '@/actions/App/Http/Controllers/UserController';
import { Button } from '@/components/ui/button';
import { useTranslation } from '@/hooks/use-translation';
import type { User } from '@/types';
export default function Users({
    users,
}: {
    users: (User & { is_active: boolean })[];
}) {
    const { t } = useTranslation();
    return (
        <>
            <Head title={t('Users')} />
            <div className="flex justify-between">
                <h1 className="text-2xl font-semibold">{t('Users')}</h1>
                <Button asChild>
                    <Link href={create()}>{t('New user')}</Link>
                </Button>
            </div>
            <div className="divide-y rounded-lg border">
                {users.map((u) => (
                    <div
                        key={u.id}
                        className="flex flex-wrap items-center justify-between gap-3 p-4"
                    >
                        <div>
                            <p>
                                <bdi>{u.name}</bdi>
                            </p>
                            <p className="text-sm text-muted-foreground">
                                <bdi>{u.username}</bdi> · {t(u.role)} ·{' '}
                                {t(u.is_active ? 'active' : 'inactive')}
                            </p>
                        </div>
                        <Button asChild variant="outline">
                            <Link href={edit(u.id)}>{t('Edit')}</Link>
                        </Button>
                    </div>
                ))}
            </div>
        </>
    );
}
Users.layout = { breadcrumbs: [{ title: 'Users', href: index() }] };
