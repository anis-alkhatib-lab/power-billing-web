import { Link } from '@inertiajs/react';
import {
    ChevronLeft,
    ChevronRight,
    ChevronsLeft,
    ChevronsRight,
} from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { useIsMobile } from '@/hooks/use-mobile';
import { useTranslation } from '@/hooks/use-translation';
import { paginationItems, paginationUrl } from '@/lib/pagination';
import type { Paginated } from '@/types/customer';

export function Pagination({
    page,
    pageName = 'page',
}: {
    page: Omit<Paginated<unknown>, 'data'>;
    pageName?: string;
}) {
    const { t, locale, direction } = useTranslation();
    const compact = useIsMobile();
    const number = new Intl.NumberFormat(locale);
    const items = paginationItems(page.current_page, page.last_page, compact);
    const buttonClass = 'h-8 min-w-7 px-1.5 sm:min-w-8 sm:px-2';
    const url = (target: number) =>
        paginationUrl(page.first_page_url, pageName, target);
    function control(
        label: string,
        target: number,
        disabled: boolean,
        Icon: LucideIcon,
    ) {
        const icon = (
            <Icon
                aria-hidden="true"
                className={direction === 'rtl' ? 'rotate-180' : ''}
            />
        );
        return disabled ? (
            <Button
                type="button"
                variant="outline"
                size="sm"
                className={buttonClass}
                disabled
                aria-label={t(label)}
                title={t(label)}
            >
                {icon}
            </Button>
        ) : (
            <Button asChild variant="outline" size="sm" className={buttonClass}>
                <Link
                    href={url(target)}
                    preserveScroll
                    aria-label={t(label)}
                    title={t(label)}
                >
                    {icon}
                </Link>
            </Button>
        );
    }
    return (
        <nav
            aria-label={t('Pagination')}
            className="flex flex-wrap items-center justify-between gap-3"
        >
            <p className="text-sm text-muted-foreground">
                {t('Records')}: {number.format(page.total)} · {t('Page')}{' '}
                {number.format(page.current_page)} /{' '}
                {number.format(page.last_page)}
            </p>
            <div className="flex items-center gap-1" dir={direction}>
                {control('First page', 1, page.current_page <= 1, ChevronsLeft)}
                {control(
                    'Previous page',
                    Math.max(1, page.current_page - 1),
                    page.current_page <= 1,
                    ChevronLeft,
                )}
                {items.map((item) =>
                    typeof item === 'string' ? (
                        <span
                            key={item}
                            aria-hidden="true"
                            className="flex h-8 min-w-5 items-center justify-center px-0.5 text-muted-foreground"
                        >
                            …
                        </span>
                    ) : item === page.current_page ? (
                        <Button
                            key={item}
                            type="button"
                            size="sm"
                            className={buttonClass}
                            aria-current="page"
                            aria-label={`${t('Page')} ${number.format(item)}`}
                        >
                            {number.format(item)}
                        </Button>
                    ) : (
                        <Button
                            key={item}
                            asChild
                            variant="outline"
                            size="sm"
                            className={buttonClass}
                        >
                            <Link
                                href={url(item)}
                                preserveScroll
                                aria-label={`${t('Page')} ${number.format(item)}`}
                            >
                                {number.format(item)}
                            </Link>
                        </Button>
                    ),
                )}
                {control(
                    'Next page',
                    page.current_page + 1,
                    page.current_page >= page.last_page,
                    ChevronRight,
                )}
                {control(
                    'Last page',
                    page.last_page,
                    page.current_page === page.last_page,
                    ChevronsRight,
                )}
            </div>
        </nav>
    );
}
