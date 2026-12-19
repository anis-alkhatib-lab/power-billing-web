import { useTranslation } from '@/hooks/use-translation';
import type { LucideIcon } from 'lucide-react';
import { Monitor, Moon, Sun } from 'lucide-react';
import type { HTMLAttributes } from 'react';
import type { Appearance } from '@/hooks/use-appearance';
import { useAppearance } from '@/hooks/use-appearance';
import { cn } from '@/lib/utils';

export default function AppearanceToggleTab({
    className = '',
    compactOnMobile = false,
    ...props
}: HTMLAttributes<HTMLDivElement> & { compactOnMobile?: boolean }) {
    const { t } = useTranslation();
    const { appearance, updateAppearance } = useAppearance();

    const tabs: { value: Appearance; icon: LucideIcon; label: string }[] = [
        { value: 'light', icon: Sun, label: 'Light' },
        { value: 'dark', icon: Moon, label: 'Dark' },
        { value: 'system', icon: Monitor, label: 'System' },
    ];

    return (
        <div
            className={cn(
                'inline-flex gap-1 rounded-lg bg-neutral-100 p-1 dark:bg-neutral-800',
                className,
            )}
            {...props}
        >
            {tabs.map(({ value, icon: Icon, label }) => (
                <button
                    key={value}
                    aria-pressed={appearance === value}
                    onClick={() => updateAppearance(value)}
                    className={cn(
                        'flex items-center rounded-md py-1.5 transition-colors',
                        compactOnMobile ? 'px-2 sm:px-3.5' : 'px-3.5',
                        appearance === value
                            ? 'bg-white shadow-xs dark:bg-neutral-700 dark:text-neutral-100'
                            : 'text-neutral-500 hover:bg-neutral-200/60 hover:text-black dark:text-neutral-400 dark:hover:bg-neutral-700/60',
                    )}
                >
                    <Icon
                        className={cn(
                            'h-4 w-4',
                            compactOnMobile ? 'sm:-ms-1' : '-ms-1',
                        )}
                    />
                    <span
                        className={cn(
                            'ms-1.5 text-sm',
                            compactOnMobile && 'sr-only sm:not-sr-only',
                        )}
                    >
                        {t(label)}
                    </span>
                </button>
            ))}
        </div>
    );
}
