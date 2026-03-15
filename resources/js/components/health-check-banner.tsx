import { CheckCircle2, AlertTriangle } from 'lucide-react';
import { Button } from '@/components/ui/button';
import type { DiagnosticResult } from '@/components/diagnostic-card';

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
            <div className="flex items-center gap-3 rounded-lg border border-green-500/30 bg-green-500/10 px-4 py-3">
                <CheckCircle2 className="h-5 w-5 shrink-0 text-green-500" />
                <div className="flex-1">
                    <p className="text-sm font-medium text-green-700 dark:text-green-400">
                        Your site is live
                    </p>
                    <p className="text-muted-foreground text-xs">
                        <a href={props.url} target="_blank" rel="noreferrer" className="hover:underline">
                            {props.url}
                        </a>
                        {props.responseTime != null && ` · ${props.responseTime}ms`}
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
        <div className="flex items-start gap-3 rounded-lg border border-amber-500/30 bg-amber-500/10 px-4 py-3">
            <AlertTriangle className="mt-0.5 h-5 w-5 shrink-0 text-amber-500" />
            <div className="flex-1">
                <p className="text-sm font-medium text-amber-700 dark:text-amber-400">
                    {props.diagnostic.title}
                </p>
                <p className="text-muted-foreground text-xs">{props.diagnostic.description}</p>
                {props.diagnostic.suggestion && (
                    <p className="mt-1 text-xs">{props.diagnostic.suggestion}</p>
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
