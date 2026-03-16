import { CheckCircle2, AlertTriangle } from 'lucide-react';
import type { DiagnosticResult } from '@/components/diagnostic-card';
import { Button } from '@/components/ui/button';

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
        return (
            <div className="flex items-center gap-3 rounded-lg border border-[var(--success)]/30 bg-[var(--success)]/10 px-4 py-3">
                <CheckCircle2 className="h-5 w-5 shrink-0 text-[var(--success)]" />
                <div className="flex-1">
                    <p className="text-sm font-medium text-[var(--success)]">
                        Your site is live
                    </p>
                    <p className="text-xs text-muted-foreground">
                        <a
                            href={props.url}
                            target="_blank"
                            rel="noreferrer"
                            className="hover:underline"
                        >
                            {props.url}
                        </a>
                        {props.responseTime != null &&
                            ` · ${props.responseTime}ms`}
                    </p>
                </div>
                <Button variant="outline" size="sm" asChild>
                    <a href={props.url} target="_blank" rel="noreferrer">
                        Visit site
                    </a>
                </Button>
            </div>
        );
    }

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
            {props.siteUrl && (
                <Button variant="outline" size="sm" asChild>
                    <a href={props.siteUrl} target="_blank" rel="noreferrer">
                        View site
                    </a>
                </Button>
            )}
        </div>
    );
}
