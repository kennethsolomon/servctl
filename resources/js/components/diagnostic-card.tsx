import { AlertTriangle, XCircle, Info } from 'lucide-react';
import { Card, CardContent } from '@/components/ui/card';

export interface DiagnosticResult {
    severity: 'error' | 'warning' | 'info';
    title: string;
    description: string;
    suggestion: string;
    steps: string[];
    docsUrl?: string | null;
}

interface Props {
    diagnostic: DiagnosticResult;
}

const severityConfig = {
    error: {
        border: 'border-l-4 border-destructive bg-destructive/5',
        icon: XCircle,
        iconClass: 'text-destructive',
    },
    warning: {
        border: 'border-l-4 border-amber-500 bg-amber-500/5',
        icon: AlertTriangle,
        iconClass: 'text-amber-500',
    },
    info: {
        border: 'border-l-4 border-blue-500 bg-blue-500/5',
        icon: Info,
        iconClass: 'text-blue-500',
    },
} as const;

export function DiagnosticCard({ diagnostic }: Props) {
    const config = severityConfig[diagnostic.severity] ?? severityConfig.error;
    const Icon = config.icon;

    return (
        <Card className={`${config.border} rounded-none shadow-none`}>
            <CardContent className="p-4">
                <div className="flex items-start gap-3">
                    <Icon className={`mt-0.5 h-4 w-4 shrink-0 ${config.iconClass}`} />
                    <div className="min-w-0 flex-1 space-y-1">
                        <p className="text-sm font-medium">{diagnostic.title}</p>
                        <p className="text-muted-foreground text-sm">{diagnostic.description}</p>
                        {diagnostic.suggestion && (
                            <p className="text-sm">
                                <span className="font-medium">Fix: </span>
                                {diagnostic.suggestion}
                            </p>
                        )}
                        {diagnostic.steps.length > 0 && (
                            <div className="mt-2">
                                <p className="text-muted-foreground mb-1 text-xs font-medium uppercase tracking-wide">
                                    How to fix
                                </p>
                                <ol className="space-y-1">
                                    {diagnostic.steps.map((step, i) => (
                                        <li key={i} className="flex gap-2 text-xs">
                                            <span className="text-muted-foreground shrink-0">{i + 1}.</span>
                                            <code className="font-mono">{step}</code>
                                        </li>
                                    ))}
                                </ol>
                            </div>
                        )}
                        {diagnostic.docsUrl && (
                            <a
                                href={diagnostic.docsUrl}
                                target="_blank"
                                rel="noreferrer"
                                className="text-blue-500 text-xs hover:underline"
                            >
                                View documentation →
                            </a>
                        )}
                    </div>
                </div>
            </CardContent>
        </Card>
    );
}
