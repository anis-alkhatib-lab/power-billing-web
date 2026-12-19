import {
    Form as InertiaForm,
    router,
    useFormContext,
    usePage,
} from '@inertiajs/react';
import type {
    FormComponentRef,
    FormDataConvertible,
    PendingVisit,
} from '@inertiajs/core';
import {
    createContext,
    useContext,
    useEffect,
    useMemo,
    useRef,
    useState,
} from 'react';
import type { ComponentProps, ReactNode } from 'react';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { useTranslation } from '@/hooks/use-translation';
import { createUnsavedNavigationGuard } from '@/lib/unsaved-navigation';

type Values = Record<string, FormDataConvertible>;
type Props = ComponentProps<typeof InertiaForm<Values>> & {
    confirmation?:
        | ReactNode
        | ((data: FormData) => ReactNode | Promise<ReactNode>);
};
const MemoryContext = createContext<Record<string, string>>({});
export const useFormMemory = () => useContext(MemoryContext);

function FormFeedback({
    memoryKey,
    submitted,
    protect,
}: {
    memoryKey: string;
    submitted: { current: boolean };
    protect: boolean;
}) {
    const state = useFormContext<Values>();
    const { t, direction } = useTranslation();
    const summary = useRef<HTMLDivElement>(null);
    const [pendingVisit, setPendingVisit] = useState<PendingVisit | null>(null);
    const navigation = useMemo(
        () =>
            createUnsavedNavigationGuard(
                () => submitted.current,
                setPendingVisit,
                (url, visit) => router.visit(url, visit),
            ),
        [submitted],
    );
    const dirty = state?.isDirty ?? false;
    const errors = state?.errors ?? {};
    useEffect(() => {
        if (Object.keys(errors).length) {
            summary.current?.focus();
        }
    }, [errors]);
    useEffect(() => {
        if (!protect || !state) {
            return;
        }
        const form = summary.current?.closest('form');
        const remember = () => {
            const values: Record<string, string> = {};
            for (const [name, value] of state.getFormData()) {
                const input = form?.querySelector(
                    `[name="${CSS.escape(name)}"]`,
                );
                if (
                    typeof value === 'string' &&
                    !name.toLowerCase().includes('password') &&
                    ![
                        'request_key',
                        'token',
                        'type',
                        '_token',
                        '_method',
                        'confirmation',
                        'confirm_import',
                    ].includes(name) &&
                    !(
                        input instanceof HTMLInputElement &&
                        input.type === 'password'
                    )
                ) {
                    values[name] = value;
                }
            }
            router.remember(values, memoryKey);
        };
        remember();
        form?.addEventListener('input', remember);
        form?.addEventListener('change', remember);
        return () => {
            form?.removeEventListener('input', remember);
            form?.removeEventListener('change', remember);
        };
    }, [dirty, state, memoryKey, protect]);
    useEffect(() => {
        if (!protect || !dirty) {
            return;
        }
        const off = router.on('before', (event) =>
            navigation.before(event.detail.visit),
        );
        const unload = (event: BeforeUnloadEvent) => {
            if (!submitted.current) {
                event.preventDefault();
                event.returnValue = '';
            }
        };
        window.addEventListener('beforeunload', unload);
        return () => {
            off();
            window.removeEventListener('beforeunload', unload);
        };
    }, [dirty, protect, submitted, navigation]);
    return (
        <>
            <div
                ref={summary}
                tabIndex={-1}
                role={Object.keys(errors).length ? 'alert' : undefined}
                className={
                    Object.keys(errors).length
                        ? 'mb-5 rounded-lg border border-destructive/40 bg-destructive/5 p-4 focus-visible:ring-2 focus-visible:ring-ring'
                        : 'outline-none'
                }
            >
                {!!Object.keys(errors).length && (
                    <>
                        <p className="font-medium">
                            {t('polish.Please correct these fields')}
                        </p>
                        <ul className="mt-2 list-inside list-disc space-y-1 text-sm">
                            {Object.entries(errors).map(([name, message]) => (
                                <li key={name}>
                                    <button
                                        type="button"
                                        className="text-start underline underline-offset-4"
                                        onClick={() => {
                                            const form =
                                                summary.current?.closest(
                                                    'form',
                                                );
                                            const field =
                                                form?.querySelector<HTMLElement>(
                                                    `[id="${CSS.escape(name)}"], [name="${CSS.escape(name)}"]:not([type="hidden"])`,
                                                );
                                            field?.focus();
                                            field?.scrollIntoView({
                                                block: 'center',
                                                behavior: 'smooth',
                                            });
                                        }}
                                    >
                                        {String(message)}
                                    </button>
                                </li>
                            ))}
                        </ul>
                    </>
                )}
            </div>
            <Dialog
                open={pendingVisit !== null}
                onOpenChange={(open) => {
                    if (!open) {
                        setPendingVisit(null);
                    }
                }}
            >
                <DialogContent dir={direction}>
                    <DialogHeader className="text-start">
                        <DialogTitle>{t('polish.Unsaved changes')}</DialogTitle>
                        <DialogDescription>
                            {t('polish.Leave without saving?')}
                        </DialogDescription>
                    </DialogHeader>
                    <DialogFooter>
                        <Button
                            type="button"
                            variant="outline"
                            onClick={() => setPendingVisit(null)}
                        >
                            {t('polish.Keep editing')}
                        </Button>
                        <Button
                            type="button"
                            onClick={() => {
                                if (pendingVisit) {
                                    setPendingVisit(null);
                                    navigation.leave(pendingVisit);
                                }
                            }}
                        >
                            {t('polish.Leave without saving')}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </>
    );
}

export function Form({
    children,
    confirmation,
    onBefore,
    onFinish,
    onSuccess,
    ...props
}: Props) {
    const { t, direction } = useTranslation();
    const page = usePage();
    const form = useRef<FormComponentRef<Values>>(null);
    const submitted = useRef(false);
    const approved = useRef(false);
    const [review, setReview] = useState(false);
    const [reviewContent, setReviewContent] = useState<ReactNode>(null);
    const [reviewFailed, setReviewFailed] = useState(false);
    const reviewAttempt = useRef(0);
    const action =
        typeof props.action === 'string'
            ? props.action
            : (props.action?.url ?? '');
    const protect =
        (
            props.method ??
            (typeof props.action === 'object' ? props.action.method : 'get')
        ).toLowerCase() !== 'get';
    const memoryKey = `form:${action}:${page.url}:fields`;
    const remembered = useMemo(
        () => router.restore<Record<string, string>>(memoryKey) ?? {},
        [memoryKey],
    );
    return (
        <MemoryContext value={remembered}>
            <InertiaForm<Values>
                {...props}
                ref={form}
                disableWhileProcessing
                setDefaultsOnSuccess
                onBefore={(visit) => {
                    if (confirmation && !approved.current) {
                        const attempt = ++reviewAttempt.current;
                        const data =
                            form.current?.getFormData() ?? new FormData();
                        setReviewContent(null);
                        setReviewFailed(false);
                        setReview(true);
                        void Promise.resolve(
                            typeof confirmation === 'function'
                                ? confirmation(data)
                                : confirmation,
                        )
                            .then((content) => {
                                if (reviewAttempt.current === attempt) {
                                    setReviewContent(content);
                                }
                            })
                            .catch(() => {
                                if (reviewAttempt.current === attempt) {
                                    setReviewFailed(true);
                                }
                            });
                        return false;
                    }
                    const allowed = onBefore?.(visit);
                    submitted.current = allowed !== false;
                    return allowed;
                }}
                onSuccess={(page) => {
                    if (protect) {
                        router.flushAll();
                    }
                    router.remember({}, memoryKey);
                    return onSuccess?.(page);
                }}
                onFinish={(visit) => {
                    submitted.current = false;
                    approved.current = false;
                    onFinish?.(visit);
                }}
            >
                {(state) => (
                    <>
                        <FormFeedback
                            memoryKey={memoryKey}
                            submitted={submitted}
                            protect={protect}
                        />
                        {typeof children === 'function'
                            ? children(state)
                            : children}
                    </>
                )}
            </InertiaForm>
            {confirmation && (
                <Dialog
                    open={review}
                    onOpenChange={(open) => {
                        if (!open) {
                            reviewAttempt.current++;
                        }
                        setReview(open);
                    }}
                >
                    <DialogContent dir={direction}>
                        <DialogHeader className="text-start">
                            <DialogTitle>
                                {t('polish.Review transaction')}
                            </DialogTitle>
                            <DialogDescription>
                                {t(
                                    'polish.Check the details before confirming.',
                                )}
                            </DialogDescription>
                        </DialogHeader>
                        {reviewFailed ? (
                            <p
                                role="alert"
                                className="text-sm text-destructive"
                            >
                                {t('polish.Review failed')}
                            </p>
                        ) : (
                            (reviewContent ?? (
                                <p
                                    role="status"
                                    className="animate-pulse text-sm text-muted-foreground"
                                >
                                    {t('polish.Preparing review')}
                                </p>
                            ))
                        )}
                        <DialogFooter>
                            <Button
                                type="button"
                                variant="outline"
                                onClick={() => {
                                    reviewAttempt.current++;
                                    setReview(false);
                                }}
                            >
                                {t('Cancel')}
                            </Button>
                            <Button
                                type="button"
                                disabled={!reviewContent || reviewFailed}
                                onClick={() => {
                                    approved.current = true;
                                    setReview(false);
                                    form.current?.submit();
                                }}
                            >
                                {t('polish.Confirm transaction')}
                            </Button>
                        </DialogFooter>
                    </DialogContent>
                </Dialog>
            )}
        </MemoryContext>
    );
}
