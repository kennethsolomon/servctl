import { memo } from 'react';

import { cn } from '@/lib/utils';

type Status =
    | 'active'
    | 'online'
    | 'pending'
    | 'provisioning'
    | 'deleting'
    | 'failed'
    | 'destroy_failed'
    | 'offline'
    | 'inactive';

const colorMap: Record<Status, string> = {
    active: 'bg-[var(--success)]',
    online: 'bg-[var(--success)]',
    pending: 'bg-[var(--warning)]',
    provisioning: 'bg-[var(--warning)]',
    deleting: 'bg-[var(--warning)]',
    failed: 'bg-[var(--destructive)]',
    destroy_failed: 'bg-[var(--destructive)]',
    offline: 'bg-[var(--destructive)]',
    inactive: 'bg-muted-foreground',
};

const pulsingStatuses = new Set<Status>(['active', 'online']);

interface StatusDotProps {
    status: Status;
    className?: string;
}

const StatusDot = memo(function StatusDot({
    status,
    className,
}: StatusDotProps) {
    const isPulsing = pulsingStatuses.has(status);
    const color = colorMap[status];

    return (
        <span
            role="img"
            aria-label={`Status: ${status}`}
            title={status}
            className={cn(
                'relative inline-flex h-4 w-4 items-center justify-center',
                className,
            )}
        >
            {isPulsing && (
                <span
                    className={cn(
                        'absolute inset-0 rounded-full opacity-20',
                        color,
                        'animate-[pulse-ring_2s_ease-out_infinite]',
                    )}
                />
            )}
            <span
                className={cn('relative z-10 h-1.5 w-1.5 rounded-full', color)}
            />
        </span>
    );
});

export { StatusDot };
export type { Status };
