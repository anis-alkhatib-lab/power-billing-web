import type { PendingVisit } from '@inertiajs/core';

export function createUnsavedNavigationGuard(
    isSubmitting: () => boolean,
    review: (visit: PendingVisit) => void,
    navigate: (url: URL, visit: PendingVisit) => void,
) {
    let approved = false;

    return {
        before(visit: PendingVisit): boolean {
            if (isSubmitting() || approved) {
                approved = false;
                return true;
            }

            review(visit);
            return false;
        },
        leave(visit: PendingVisit): void {
            approved = true;
            try {
                navigate(visit.url, visit);
            } finally {
                approved = false;
            }
        },
    };
}
