import { CheckCircle2, AlertTriangle } from 'lucide-react';
import type { DiagnosticResult } from '@/components/diagnostic-card';
import { Button } from '@/components/ui/button';
import { isSafeUrl } from '@/lib/utils';

interface HealthyProps {
    url: string;
    responseTime?: number | null;
}

interface UnhealthyProps {
    diagnostic: DiagnosticResult;
    siteUrl?: string;
}

type Props =
    | ({ healthy: true } & HealthyProps)
    | ({ healthy: false } & UnhealthyProps);

export function HealthCheckBanner(props: Props) {
    if (props.healthy) {
        const safeUrl = isSafeUrl(props.url) ? props.url : null;

        return (
            <div className="flex items-center gap-3 rounded-lg border border-[var(--success)]/30 bg-[var(--success)]/10 px-4 py-3">
                <CheckCircle2 className="h-5 w-5 shrink-0 text-[var(--success)]" />
                <div className="flex-1">
                    <p className="text-sm font-medium text-[var(--success)]">
                        Your site is live
                    </p>
                    <p className="text-xs text-muted-foreground">
                        {safeUrl ? (
                            <a
                                href={safeUrl}
                                target="_blank"
                                rel="noreferrer"
                                className="hover:underline"
                            >
                                {props.url}
                            </a>
                        ) : (
                            props.url
                        )}
                        {props.responseTime != null &&
                            ` · ${props.responseTime}ms`}
                    </p>
                </div>
                {safeUrl && (
                    <Button variant="outline" size="sm" asChild>
                        <a href={safeUrl} target="_blank" rel="noreferrer">
                            Visit site
                        </a>
                    </Button>
                )}
            </div>
        );
    }

    const safeSiteUrl =
        props.siteUrl && isSafeUrl(props.siteUrl) ? props.siteUrl : null;

    return (
        <div className="flex items-start gap-3 rounded-lg border border-[var(--warning)]/30 bg-[var(--warning)]/10 px-4 py-3">
            <AlertTriangle className="mt-0.5 h-5 w-5 shrink-0 text-[var(--warning)]" />
            <div className="flex-1">
                <p className="text-sm font-medium text-[var(--warning)]">
                    {props.diagnostic.title}
                </p>
                <p className="text-xs text-muted-foreground">
                    {props.diagnostic.description}
                </p>
                {props.diagnostic.suggestion && (
                    <p className="mt-1 text-xs">
                        {props.diagnostic.suggestion}
                    </p>
                )}
            </div>
            {safeSiteUrl && (
                <Button variant="outline" size="sm" asChild>
                    <a href={safeSiteUrl} target="_blank" rel="noreferrer">
                        View site
                    </a>
                </Button>
            )}
        </div>
    );
}
