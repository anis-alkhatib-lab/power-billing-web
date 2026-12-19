import { useTranslation } from '@/hooks/use-translation';
import { Avatar, AvatarFallback, AvatarImage } from '@/components/ui/avatar';
import { useInitials } from '@/hooks/use-initials';
import { cn } from '@/lib/utils';
import type { User } from '@/types';

export function UserInfo({
    user,
    showEmail = false,
    compactOnMobile = false,
}: {
    user: User;
    showEmail?: boolean;
    compactOnMobile?: boolean;
}) {
    const getInitials = useInitials();
    const { t } = useTranslation();

    return (
        <>
            <Avatar className="h-8 w-8 overflow-hidden rounded-full">
                <AvatarImage src={user.avatar} alt={user.name} />
                <AvatarFallback className="rounded-lg bg-neutral-200 text-black dark:bg-neutral-700 dark:text-white">
                    {getInitials(user.name)}
                </AvatarFallback>
            </Avatar>
            <div
                className={cn(
                    'min-w-0 flex-1 text-start text-sm leading-tight',
                    compactOnMobile ? 'hidden sm:grid' : 'grid',
                )}
            >
                <span className="truncate font-medium">{user.name}</span>
                <span className="truncate text-xs text-muted-foreground">
                    {t(user.role)}
                </span>
                {showEmail && (
                    <span className="truncate text-xs text-muted-foreground">
                        {user.username}
                    </span>
                )}
            </div>
        </>
    );
}
