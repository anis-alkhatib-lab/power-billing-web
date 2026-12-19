import { Head } from '@inertiajs/react';
import { BookOpen } from 'lucide-react';
import { useTranslation } from '@/hooks/use-translation';
import { userManual } from '@/routes';

type Manual = {
    introduction: string;
    sections: { id: string; title: string; steps: string[]; note?: string }[];
};

export default function UserManual({ manual }: { manual: Manual }) {
    const { t } = useTranslation();
    return (
        <>
            <Head title={t('User manual')} />
            <div className="mx-auto w-full max-w-5xl space-y-6 p-4 md:p-6">
                <div className="space-y-3">
                    <h1 className="flex items-center gap-3 text-2xl font-semibold">
                        <BookOpen className="size-6" />
                        {t('User manual')}
                    </h1>
                    <p className="leading-7 text-muted-foreground">
                        {manual.introduction}
                    </p>
                </div>
                <nav
                    aria-label={t('Contents')}
                    className="grid gap-2 rounded-xl border bg-muted/30 p-5 sm:grid-cols-2"
                >
                    {manual.sections.map((section) => (
                        <a
                            key={section.id}
                            href={`#${section.id}`}
                            className="rounded-md p-2 text-sm underline-offset-4 hover:bg-muted hover:underline"
                        >
                            {section.title}
                        </a>
                    ))}
                </nav>
                {manual.sections.map((section) => (
                    <section
                        key={section.id}
                        id={section.id}
                        className="scroll-mt-24 space-y-4 rounded-xl border p-5 md:p-6"
                    >
                        <h2 className="text-lg font-semibold">
                            {section.title}
                        </h2>
                        <ol className="list-decimal space-y-3 ps-6 leading-7">
                            {section.steps.map((step, index) => (
                                <li key={index} className="ps-1">
                                    {step}
                                </li>
                            ))}
                        </ol>
                        {section.note && (
                            <p className="rounded-lg bg-muted p-4 text-sm leading-6">
                                {section.note}
                            </p>
                        )}
                    </section>
                ))}
            </div>
        </>
    );
}

UserManual.layout = {
    breadcrumbs: [{ title: 'User manual', href: userManual() }],
};
