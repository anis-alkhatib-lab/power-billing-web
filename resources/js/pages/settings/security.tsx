import { useTranslation } from '@/hooks/use-translation';
import { Head } from '@inertiajs/react';
import { Form } from '@/components/protected-form';
import { useRef } from 'react';
import SecurityController from '@/actions/App/Http/Controllers/Settings/SecurityController';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { FieldHelp } from '@/components/form-field';
import PasswordInput from '@/components/password-input';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { edit } from '@/routes/security';

// oxfmt-ignore
type Props = {
    passwordRules: string;
};

export default function Security(props: Props) {
    const { t } = useTranslation();
    const passwordInput = useRef<HTMLInputElement>(null);
    const currentPasswordInput = useRef<HTMLInputElement>(null);

    return (
        <>
            <Head title={t('Security settings')} />

            <h1 className="sr-only">{t('Security settings')}</h1>

            <div className="space-y-6">
                <Heading
                    variant="small"
                    title={t('Update password')}
                    description={t(
                        'Ensure your account is using a long, random password to stay secure',
                    )}
                />

                <Form
                    {...SecurityController.update.form()}
                    options={{
                        preserveScroll: true,
                    }}
                    resetOnError={[
                        'password',
                        'password_confirmation',
                        'current_password',
                    ]}
                    resetOnSuccess
                    onError={(errors) => {
                        if (errors.password) {
                            passwordInput.current?.focus();
                        }

                        if (errors.current_password) {
                            currentPasswordInput.current?.focus();
                        }
                    }}
                    className="space-y-6"
                >
                    {({ errors, processing }) => (
                        <>
                            <div className="grid gap-2">
                                <Label htmlFor="current_password" required>
                                    {t('Current password')}
                                </Label>

                                <PasswordInput
                                    id="current_password"
                                    required
                                    ref={currentPasswordInput}
                                    name="current_password"
                                    aria-describedby="current-password-help"
                                    className="mt-1 block w-full"
                                    autoComplete="current-password"
                                    placeholder={t('Current password')}
                                />

                                <FieldHelp
                                    id="current-password-help"
                                    label="Current password"
                                />
                                <InputError message={errors.current_password} />
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="password" required>
                                    {t('New password')}
                                </Label>

                                <PasswordInput
                                    id="password"
                                    required
                                    ref={passwordInput}
                                    name="password"
                                    aria-describedby="password-help"
                                    className="mt-1 block w-full"
                                    autoComplete="new-password"
                                    placeholder={t('New password')}
                                    passwordrules={props.passwordRules}
                                />

                                <FieldHelp
                                    id="password-help"
                                    label="New password"
                                />
                                <InputError message={errors.password} />
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="password_confirmation" required>
                                    {t('Confirm password')}
                                </Label>

                                <PasswordInput
                                    id="password_confirmation"
                                    required
                                    name="password_confirmation"
                                    aria-describedby="password-confirmation-help"
                                    className="mt-1 block w-full"
                                    autoComplete="new-password"
                                    placeholder={t('Confirm password')}
                                    passwordrules={props.passwordRules}
                                />

                                <FieldHelp
                                    id="password-confirmation-help"
                                    label="Confirm password"
                                />
                                <InputError
                                    message={errors.password_confirmation}
                                />
                            </div>

                            <div className="flex items-center gap-4">
                                <Button
                                    disabled={processing}
                                    data-test="update-password-button"
                                >
                                    {t('Save')}
                                </Button>
                            </div>
                        </>
                    )}
                </Form>
            </div>
        </>
    );
}

Security.layout = {
    breadcrumbs: [
        {
            title: 'Security settings',
            href: edit(),
        },
    ],
};
