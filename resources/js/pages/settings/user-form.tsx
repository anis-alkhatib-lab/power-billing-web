import { Head } from '@inertiajs/react';
import { useState } from 'react';
import { Form } from '@/components/protected-form';
import {
    index,
    store,
    update,
} from '@/actions/App/Http/Controllers/UserController';
import { FormField, SelectField } from '@/components/form-field';
import { Button } from '@/components/ui/button';
import { useTranslation } from '@/hooks/use-translation';
import type { User } from '@/types';
export default function UserForm({
    target,
}: {
    target: (User & { is_active: boolean }) | null;
}) {
    const { t } = useTranslation();
    const [newPassword, setNewPassword] = useState('');
    return (
        <>
            <Head title={t(target ? 'Edit user' : 'New user')} />
            <h1 className="text-2xl font-semibold">
                {t(target ? 'Edit user' : 'New user')}
            </h1>
            <Form
                {...(target ? update.form(target.id) : store.form())}
                transform={(data) => ({
                    ...data,
                    is_active: data.is_active === 'active',
                })}
            >
                {({ errors, processing }) => (
                    <div className="space-y-4">
                        <FormField
                            name="name"
                            label="Name"
                            defaultValue={target?.name}
                            required
                            error={errors.name}
                        />
                        <FormField
                            name="username"
                            label="Username"
                            defaultValue={target?.username}
                            required
                            error={errors.username}
                        />
                        <SelectField
                            name="role"
                            required
                            label="Role"
                            value={target?.role || 'auditor'}
                            options={['owner', 'accountant', 'auditor']}
                            error={errors.role}
                        />
                        <SelectField
                            name="is_active"
                            required
                            label="Status"
                            description="help.User status"
                            value={
                                target?.is_active === false
                                    ? 'inactive'
                                    : 'active'
                            }
                            options={['active', 'inactive']}
                            error={errors.is_active}
                        />
                        <FormField
                            name="password"
                            label="New password"
                            type="password"
                            autoComplete="new-password"
                            required={!target}
                            onChange={(event) =>
                                setNewPassword(event.target.value)
                            }
                            error={errors.password}
                        />
                        {target && (
                            <p className="text-sm text-muted-foreground">
                                {t('Leave blank to keep the current password.')}
                            </p>
                        )}
                        <FormField
                            name="password_confirmation"
                            label="Confirm password"
                            required={!target || newPassword.length > 0}
                            type="password"
                            autoComplete="new-password"
                            error={errors.password_confirmation}
                        />
                        <FormField
                            name="current_password"
                            label="Your current password"
                            type="password"
                            autoComplete="current-password"
                            required
                            error={errors.current_password}
                        />
                        <Button disabled={processing}>{t('Save')}</Button>
                    </div>
                )}
            </Form>
        </>
    );
}
UserForm.layout = { breadcrumbs: [{ title: 'Users', href: index() }] };
