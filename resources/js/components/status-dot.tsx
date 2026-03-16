import { cn } from '@/lib/utils';

type Status =
    | 'active'
    | 'online'
    | 'pending'
    | 'provisioning'
    | 'failed'
    | 'offline'
    | 'inactive';

const colorMap: Record<Status, string> = {
    active: 'bg-[var(--success)]',
    online: 'bg-[var(--success)]',
    pending: 'bg-[var(--warning)]',
    provisioning: 'bg-[var(--warning)]',
    failed: 'bg-[var(--destructive)]',
    offline: 'bg-[var(--destructive)]',
    inactive: 'bg-muted-foreground',
};

const ringColorMap: Record<Status, string> = {
    active: 'bg-[var(--success)]',
    online: 'bg-[var(--success)]',
    pending: 'bg-[var(--warning)]',
    provisioning: 'bg-[var(--warning)]',
    failed: 'bg-[var(--destructive)]',
    offline: 'bg-[var(--destructive)]',
    inactive: 'bg-muted-foreground',
};

const pulsingStatuses = new Set<Status>(['active', 'online']);

interface StatusDotProps {
    status: Status;
    className?: string;
}

function StatusDot({ status, className }: StatusDotProps) {
    const isPulsing = pulsingStatuses.has(status);

    return (
        <span
            aria-label={status}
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
                        ringColorMap[status],
                        'animate-[pulse-ring_2s_ease-out_infinite]',
                    )}
                />
            )}
            <span
                className={cn(
                    'relative z-10 h-1.5 w-1.5 rounded-full',
                    colorMap[status],
                )}
            />
        </span>
    );
}

export { StatusDot };
export type { Status };
