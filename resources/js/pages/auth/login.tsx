import { useTranslation } from '@/hooks/use-translation';
import { Form, Head } from '@inertiajs/react';
import InputError from '@/components/input-error';
import { FieldHelp } from '@/components/form-field';
import PasswordInput from '@/components/password-input';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { store } from '@/routes/login';

type Props = {
    status?: string;
    canResetPassword: boolean;
};

export default function Login({ status }: Props) {
    const { t } = useTranslation();
    return (
        <>
            <Head title={t('Log in')} />

            <Form
                {...store.form()}
                resetOnSuccess={['password']}
                className="flex flex-col gap-6"
            >
                {({ processing, errors }) => (
                    <>
                        <div className="grid gap-6">
                            <div className="grid gap-2">
                                <Label htmlFor="username" required>
                                    {t('Username')}
                                </Label>
                                <Input
                                    id="username"
                                    type="text"
                                    name="username"
                                    aria-describedby="username-help"
                                    required
                                    autoFocus
                                    tabIndex={1}
                                    autoComplete="username"
                                    dir="ltr"
                                />
                                <FieldHelp
                                    id="username-help"
                                    label="Username"
                                />
                                <InputError message={errors.username} />
                            </div>

                            <div className="grid gap-2">
                                <div className="flex items-center">
                                    <Label htmlFor="password" required>
                                        {t('Password')}
                                    </Label>
                                </div>
                                <PasswordInput
                                    id="password"
                                    name="password"
                                    aria-describedby="password-help"
                                    required
                                    tabIndex={2}
                                    autoComplete="current-password"
                                    placeholder={t('Password')}
                                />
                                <FieldHelp
                                    id="password-help"
                                    label="Password"
                                />
                                <InputError message={errors.password} />
                            </div>

                            <div className="grid gap-2">
                                <div className="flex items-center gap-3">
                                    <Checkbox
                                        id="remember"
                                        name="remember"
                                        aria-describedby="remember-help"
                                        tabIndex={3}
                                    />
                                    <Label htmlFor="remember">
                                        {t('Remember me')}
                                    </Label>
                                </div>
                                <FieldHelp
                                    id="remember-help"
                                    label="Remember me"
                                />
                            </div>

                            <Button
                                type="submit"
                                className="mt-4 w-full"
                                tabIndex={4}
                                disabled={processing}
                                data-test="login-button"
                            >
                                {processing && <Spinner />}
                                {t('Log in')}
                            </Button>
                        </div>
                    </>
                )}
            </Form>

            {status && (
                <div className="mb-4 text-center text-sm font-medium text-green-600">
                    {status}
                </div>
            )}
        </>
    );
}

Login.layout = {
    title: 'Log in to your account',
    description: 'Enter your username and password below to log in',
};
