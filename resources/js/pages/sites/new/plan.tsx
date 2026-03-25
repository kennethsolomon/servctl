import { Head, router, useForm } from '@inertiajs/react';
import {
    CheckCircle2,
    AlertTriangle,
    XCircle,
    Server,
    Globe,
} from 'lucide-react';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';
import * as sitesRoutes from '@/routes/projects/sites';

interface ActionItem {
    type: string;
    title: string;
    description: string;
    suggestion: string;
    blocking: boolean;
    resolved: boolean;
    value?: string;
}

interface Plan {
    framework: string;
    siteType: string;
    phpVersion?: string | null;
    nodeVersion?: string | null;
    phpExtensions?: string[];
    services?: string[];
    actionItems: ActionItem[];
    buildCommands: string[];
    warnings?: string[];
}

interface Source {
    type: string;
    server_id: string | number;
    domain?: string | null;
    template_slug?: string | null;
    source_provider_id?: string | number | null;
    repository?: string | null;
    branch?: string | null;
}

interface Project {
    id: number;
    name: string;
}

interface Props {
    project: Project;
    plan: Plan;
    source: Source;
}

export default function PlanPage({ project, plan, source }: Props) {
    const { data, setData, post, processing } = useForm({
        server_id: String(source.server_id),
        domain: source.domain ?? '',
        type: plan.siteType,
        source_type: source.type,
        template_slug: source.template_slug ?? '',
        source_provider_id: source.source_provider_id
            ? String(source.source_provider_id)
            : '',
        repository: source.repository ?? '',
        branch: source.branch ?? 'main',
        env_vars: {} as Record<string, string>,
    });

    const pendingItems = plan.actionItems.filter(
        (item) => item.blocking && !item.resolved,
    );
    const canDeploy = pendingItems.length === 0;

    function setEnvVar(key: string, value: string) {
        setData('env_vars', { ...data.env_vars, [key]: value });
    }

    function handleDeploy(e: React.FormEvent) {
        e.preventDefault();
        post(sitesRoutes.deployFromPlan.url(project.id));
    }

    return (
        <AppLayout>
            <Head title="Deployment Plan" />
            <div className="mx-auto max-w-3xl space-y-6 p-6">
                <div>
                    <h1 className="text-3xl font-bold tracking-tight">
                        Deployment Plan
                    </h1>
                    <p className="mt-1 text-sm text-muted-foreground">
                        Review the detected configuration before deploying.
                    </p>
                </div>

                {/* Detection summary */}
                <Card>
                    <CardHeader>
                        <CardTitle className="text-base">
                            Detected Configuration
                        </CardTitle>
                    </CardHeader>
                    <CardContent className="space-y-3">
                        <div className="flex items-center gap-2">
                            <Server className="h-4 w-4 text-muted-foreground" />
                            <span className="font-medium">
                                {plan.framework}
                            </span>
                            {plan.phpVersion && (
                                <span className="rounded bg-muted px-2 py-0.5 text-xs">
                                    PHP {plan.phpVersion}
                                </span>
                            )}
                            {plan.nodeVersion && (
                                <span className="rounded bg-muted px-2 py-0.5 text-xs">
                                    Node {plan.nodeVersion}
                                </span>
                            )}
                        </div>
                        {source.domain && (
                            <div className="flex items-center gap-2">
                                <Globe className="h-4 w-4 text-muted-foreground" />
                                <span className="text-sm">{source.domain}</span>
                            </div>
                        )}
                        <div className="flex flex-wrap gap-1">
                            {plan.phpExtensions?.map((ext) => (
                                <span
                                    key={ext}
                                    className="rounded bg-muted px-2 py-0.5 text-xs text-muted-foreground"
                                >
                                    ext-{ext}
                                </span>
                            ))}
                            {plan.services?.map((svc) => (
                                <span
                                    key={svc}
                                    className="rounded bg-blue-500/10 px-2 py-0.5 text-xs text-blue-500"
                                >
                                    {svc}
                                </span>
                            ))}
                        </div>
                    </CardContent>
                </Card>

                {/* Action items */}
                {plan.actionItems.length > 0 && (
                    <Card>
                        <CardHeader>
                            <CardTitle className="text-base">
                                Action Items{' '}
                                {pendingItems.length > 0 && (
                                    <span className="text-sm font-normal text-amber-500">
                                        ({pendingItems.length} remaining)
                                    </span>
                                )}
                            </CardTitle>
                        </CardHeader>
                        <CardContent className="space-y-3">
                            {plan.actionItems.map((item, i) => (
                                <div
                                    key={i}
                                    className={`flex items-start gap-3 rounded-lg p-3 ${
                                        item.resolved
                                            ? 'bg-muted/50'
                                            : item.type === 'error'
                                              ? 'border-l-2 border-[var(--destructive)] pl-4'
                                              : item.blocking
                                                ? 'border-l-2 border-[var(--warning)] pl-4'
                                                : ''
                                    }`}
                                >
                                    {item.resolved ? (
                                        <CheckCircle2 className="mt-0.5 h-4 w-4 shrink-0 text-green-500" />
                                    ) : item.type === 'error' ? (
                                        <XCircle className="mt-0.5 h-4 w-4 shrink-0 text-destructive" />
                                    ) : (
                                        <AlertTriangle className="mt-0.5 h-4 w-4 shrink-0 text-amber-500" />
                                    )}
                                    <div className="min-w-0 flex-1">
                                        <p className="text-sm font-medium">
                                            {item.title}
                                        </p>
                                        <p className="text-xs text-muted-foreground">
                                            {item.description}
                                        </p>
                                        {!item.resolved &&
                                            item.type === 'env' && (
                                                <Input
                                                    className="mt-2 h-7 text-xs"
                                                    placeholder={`Enter ${item.title}`}
                                                    onChange={(e) =>
                                                        setEnvVar(
                                                            item.title,
                                                            e.target.value,
                                                        )
                                                    }
                                                />
                                            )}
                                    </div>
                                </div>
                            ))}
                        </CardContent>
                    </Card>
                )}

                {/* Build commands */}
                {plan.buildCommands.length > 0 && (
                    <Card>
                        <CardHeader>
                            <CardTitle className="text-base">
                                Build Commands
                            </CardTitle>
                        </CardHeader>
                        <CardContent>
                            <div className="rounded-lg bg-muted p-3">
                                {plan.buildCommands.map((cmd) => (
                                    <div
                                        key={cmd}
                                        className="font-mono text-xs"
                                    >
                                        <span className="text-muted-foreground">
                                            ${' '}
                                        </span>
                                        {cmd}
                                    </div>
                                ))}
                            </div>
                        </CardContent>
                    </Card>
                )}

                <form onSubmit={handleDeploy}>
                    <div className="flex justify-between">
                        <Button
                            type="button"
                            variant="ghost"
                            onClick={() =>
                                router.visit(
                                    sitesRoutes.newMethod.url(project.id),
                                )
                            }
                        >
                            Back
                        </Button>
                        <Button
                            type="submit"
                            disabled={!canDeploy || processing}
                        >
                            {canDeploy
                                ? 'Deploy Now'
                                : `${pendingItems.length} items remaining`}
                        </Button>
                    </div>
                </form>
            </div>
        </AppLayout>
    );
}
