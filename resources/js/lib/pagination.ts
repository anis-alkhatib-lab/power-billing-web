export type PaginationItem = number | 'start-ellipsis' | 'end-ellipsis';

export function paginationItems(
    currentPage: number,
    lastPage: number,
    compact = false,
): PaginationItem[] {
    const last = Math.max(1, lastPage);
    const current = Math.max(1, Math.min(currentPage, last));
    const range = (start: number, end: number): number[] =>
        Array.from({ length: end - start + 1 }, (_, index) => start + index);

    if (compact) {
        if (last <= 3) return range(1, last);
        const start = Math.max(1, Math.min(current - 1, last - 2));
        const end = start + 2;
        return [
            ...(start > 1 ? ['start-ellipsis' as const] : []),
            ...range(start, end),
            ...(end < last ? ['end-ellipsis' as const] : []),
        ];
    }
    if (last <= 7) return range(1, last);
    if (current <= 4) return [...range(1, 5), 'end-ellipsis', last];
    if (current >= last - 3)
        return [1, 'start-ellipsis', ...range(last - 4, last)];
    return [
        1,
        'start-ellipsis',
        current - 1,
        current,
        current + 1,
        'end-ellipsis',
        last,
    ];
}

export function paginationUrl(
    firstPageUrl: string,
    pageName: string,
    targetPage: number,
): string {
    const url = new URL(firstPageUrl, 'http://pagination.local');
    url.searchParams.set(pageName, String(targetPage));
    return /^[a-z][a-z\d+.-]*:\/\//i.test(firstPageUrl)
        ? url.toString()
        : `${url.pathname}${url.search}${url.hash}`;
}
