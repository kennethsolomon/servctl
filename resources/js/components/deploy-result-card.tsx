import { CheckCircle2, XCircle } from 'lucide-react';

import { cn, isSafeUrl } from '@/lib/utils';

interface DeployResultCardProps {
    status: 'success' | 'failed';
    siteUrl: string;
    commitHash: string | null;
    duration: number;
    healthStatus: 'healthy' | null;
}

export function DeployResultCard({
    status,
    siteUrl,
    commitHash,
    duration,
    healthStatus,
}: DeployResultCardProps) {
    const shortHash = commitHash?.slice(0, 7);
    const isSuccess = status === 'success';

    return (
        <div
            className={cn(
                'rounded-lg border px-4 py-3',
                isSuccess
                    ? 'border-[var(--success)]/30 bg-[var(--success)]/10'
                    : 'border-[var(--destructive)]/30 bg-[var(--destructive)]/10',
            )}
        >
            <div className="flex items-start gap-3">
                {isSuccess ? (
                    <CheckCircle2 className="mt-0.5 h-5 w-5 shrink-0 text-[var(--success)]" />
                ) : (
                    <XCircle className="mt-0.5 h-5 w-5 shrink-0 text-[var(--destructive)]" />
                )}
                <div className="flex-1 space-y-1">
                    <p
                        className={cn(
                            'text-sm font-medium',
                            isSuccess
                                ? 'text-[var(--success)]'
                                : 'text-[var(--destructive)]',
                        )}
                    >
                        {isSuccess ? 'Deploy successful' : 'Deploy failed'}
                    </p>
                    <div className="flex flex-wrap gap-x-3 gap-y-0.5 text-xs text-muted-foreground">
                        {shortHash && <span>{shortHash}</span>}
                        <span>{duration}s</span>
                        {isSuccess && healthStatus && (
                            <span>{healthStatus}</span>
                        )}
                    </div>
                    {isSuccess && isSafeUrl(siteUrl) && (
                        <p className="text-xs text-muted-foreground">
                            <a
                                href={siteUrl}
                                target="_blank"
                                rel="noreferrer"
                                className="hover:underline"
                            >
                                {siteUrl}
                            </a>
                        </p>
                    )}
                </div>
            </div>
        </div>
    );
}
