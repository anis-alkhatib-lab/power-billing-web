import { Form } from '@inertiajs/react';
import { Button } from '@/components/ui/button';
import { useTranslation } from '@/hooks/use-translation';
import { update } from '@/routes/locale';

export function LanguageSwitch() {
    const { locale, t } = useTranslation();
    return (
        <Form {...update.form()} options={{ preserveScroll: true }}>
            {({ processing }) => (
                <>
                    <input
                        type="hidden"
                        name="locale"
                        value={locale === 'ar' ? 'en' : 'ar'}
                    />
                    <Button
                        type="submit"
                        variant="ghost"
                        size="sm"
                        disabled={processing}
                        aria-label={t('Language')}
                    >
                        {locale === 'ar' ? 'English' : 'العربية'}
                    </Button>
                </>
            )}
        </Form>
    );
}
