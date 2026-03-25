import { Head, router, usePoll } from '@inertiajs/react';
import { Loader2, RotateCcw } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { ConfirmModal } from '@/components/confirm-modal';
import { DeployPhaseProgress } from '@/components/deploy-phase-progress';
import { DeployResultCard } from '@/components/deploy-result-card';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';
import { WsDisconnectBanner } from '@/components/ws-disconnect-banner';
import { useEcho } from '@/hooks/use-echo';
import AppLayout from '@/layouts/app-layout';
import type { BreadcrumbItem } from '@/types';

type Project = {
    id: number;
    name: string;
};

type Site = {
    id: number;
    domain: string;
    url: string;
    server: {
        id: number;
        name: string;
        ip: string;
    };
};

type Deployment = {
    id: number;
    commit_hash: string | null;
    branch: string | null;
    status: string;
    duration: number | null;
    deployed_at: string | null;
    log: string | null;
};

type DeployLogEvent = {
    deployment_id: number;
    log_line: string;
    status: string;
    phase?: string | null;
};

const statusVariantMap: Record<string, 'active' | 'failed' | 'pending'> = {
    success: 'active',
    failed: 'failed',
    pending: 'pending',
    running: 'pending',
};

function formatDuration(seconds: number | null): string {
    if (seconds == null) {
        return '-';
    }

    if (seconds < 60) {
        return `${seconds}s`;
    }

    const minutes = Math.floor(seconds / 60);
    const remaining = seconds % 60;

    return `${minutes}m ${remaining}s`;
}

export default function DeploymentShow({
    project,
    site,
    deployment,
}: {
    project: Project;
    site: Site;
    deployment: Deployment;
}) {
    const { echo, disconnected } = useEcho();
    const [streamedLines, setStreamedLines] = useState<string[]>([]);
    const [currentStatus, setCurrentStatus] = useState(deployment.status);
    const [elapsed, setElapsed] = useState(0);
    const [currentPhase, setCurrentPhase] = useState<string | null>(null);
    const [phaseStatuses, setPhaseStatuses] = useState<
        Partial<Record<string, 'done' | 'failed'>>
    >({});
    const terminalRef = useRef<HTMLDivElement>(null);
    const currentPhaseRef = useRef<string | null>(null);

    // Sync deployment prop changes (from usePoll / router.reload) into local state
    /* eslint-disable react-hooks/set-state-in-effect -- syncing Inertia props to local state is intentional */
    useEffect(() => {
        setCurrentStatus(deployment.status);

        if (deployment.log) {
            setStreamedLines(deployment.log.split('\n').filter(Boolean));
        }
    }, [deployment.status, deployment.log]);
    /* eslint-enable react-hooks/set-state-in-effect */

    // Poll every 3s while deployment is active (works without WebSocket)
    usePoll(
        3000,
        { only: ['deployment'] },
        {
            autoStart:
                deployment.status === 'pending' ||
                deployment.status === 'running',
        },
    );

    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Projects', href: '/projects' },
        { title: project.name, href: `/projects/${project.id}` },
        {
            title: site.domain,
            href: `/projects/${project.id}/sites/${site.id}`,
        },
        {
            title: `Deploy #${deployment.id}`,
            href: `/projects/${project.id}/sites/${site.id}/deployments/${deployment.id}`,
        },
    ];

    // WebSocket for instant updates (when Reverb is available)
    useEffect(() => {
        if (currentStatus !== 'pending' && currentStatus !== 'running') {
            return;
        }

        if (!echo) {
            return;
        }

        const channel = echo.private(`deployment.${deployment.id}`);

        channel.listen(
            '.App\\Events\\DeployLogUpdated',
            (event: DeployLogEvent) => {
                // Track phase transitions
                if (event.phase) {
                    if (currentPhaseRef.current) {
                        setPhaseStatuses((prev) => ({
                            ...prev,
                            [currentPhaseRef.current!]: 'done',
                        }));
                    }

                    currentPhaseRef.current = event.phase;
                    setCurrentPhase(event.phase);
                }

                if (event.status === 'success' || event.status === 'failed') {
                    if (currentPhaseRef.current) {
                        setPhaseStatuses((prev) => ({
                            ...prev,
                            [currentPhaseRef.current!]:
                                event.status === 'success' ? 'done' : 'failed',
                        }));
                        currentPhaseRef.current = null;
                        setCurrentPhase(null);
                    }
                }

                if (event.log_line) {
                    setStreamedLines((prev) => [...prev, event.log_line]);
                }

                setCurrentStatus(event.status);

                if (event.status === 'success' || event.status === 'failed') {
                    setTimeout(() => {
                        router.reload();
                    }, 1000);
                }
            },
        );

        return () => {
            channel.stopListening('.App\\Events\\DeployLogUpdated');
            echo.leave(`deployment.${deployment.id}`);
        };
    }, [deployment.id, currentStatus, echo]);

    // Auto-scroll terminal
    useEffect(() => {
        if (terminalRef.current) {
            terminalRef.current.scrollTop = terminalRef.current.scrollHeight;
        }
    }, [streamedLines]);

    // Elapsed timer
    useEffect(() => {
        if (currentStatus !== 'pending' && currentStatus !== 'running') {
            return;
        }

        const interval = setInterval(() => {
            setElapsed((prev) => prev + 1);
        }, 1000);

        return () => clearInterval(interval);
    }, [currentStatus]);

    const isStreaming =
        currentStatus === 'pending' || currentStatus === 'running';
    const logLines = deployment.log ? deployment.log.split('\n') : [];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={`Deploy #${deployment.id}`} />
            <div className="flex h-full flex-1 flex-col gap-6 p-6">
                <WsDisconnectBanner disconnected={disconnected} />
                <div className="mb-6 flex items-start justify-between border-b border-border pb-6">
                    <div className="flex items-center gap-3">
                        <h1 className="text-3xl font-bold tracking-tight">
                            Deploy #{deployment.id}
                        </h1>
                        <Badge
                            variant={
                                statusVariantMap[currentStatus] ?? 'inactive'
                            }
                        >
                            {currentStatus.charAt(0).toUpperCase() +
                                currentStatus.slice(1)}
                        </Badge>
                    </div>
                    {currentStatus === 'success' && (
                        <ConfirmModal
                            title="Rollback deployment"
                            description="This will roll back the site to this deployment's state."
                            confirmLabel="Rollback"
                            variant="destructive"
                            trigger={
                                <Button variant="outline" size="sm">
                                    <RotateCcw className="mr-2 h-4 w-4" />
                                    Rollback
                                </Button>
                            }
                            onConfirm={() =>
                                router.post(
                                    `/projects/${project.id}/sites/${site.id}/deployments/${deployment.id}/rollback`,
                                )
                            }
                        />
                    )}
                </div>

                <div className="flex items-center gap-8 text-sm">
                    <div>
                        <span className="text-muted-foreground">Commit</span>
                        <p className="font-mono">
                            {deployment.commit_hash
                                ? deployment.commit_hash.substring(0, 7)
                                : '-'}
                        </p>
                    </div>
                    <div>
                        <span className="text-muted-foreground">Branch</span>
                        <p className="font-mono">{deployment.branch ?? '-'}</p>
                    </div>
                    <div>
                        <span className="text-muted-foreground">Duration</span>
                        <p className="font-mono">
                            {isStreaming
                                ? formatDuration(elapsed)
                                : formatDuration(deployment.duration)}
                        </p>
                    </div>
                    <div>
                        <span className="text-muted-foreground">Server</span>
                        <p className="font-mono">{site.server.name}</p>
                    </div>
                </div>

                <Tabs defaultValue="overview" className="flex-1">
                    <TabsList className="mb-4">
                        <TabsTrigger value="overview">Overview</TabsTrigger>
                        <TabsTrigger value="logs">Logs</TabsTrigger>
                    </TabsList>

                    <TabsContent
                        value="overview"
                        className="flex flex-col gap-4"
                    >
                        {(currentStatus === 'pending' ||
                            currentStatus === 'running') && (
                            <DeployPhaseProgress
                                currentPhase={currentPhase}
                                phaseStatuses={phaseStatuses}
                            />
                        )}

                        {(currentStatus === 'success' ||
                            currentStatus === 'failed') && (
                            <DeployResultCard
                                status={currentStatus as 'success' | 'failed'}
                                siteUrl={site.url}
                                commitHash={deployment.commit_hash}
                                duration={deployment.duration ?? 0}
                                healthStatus={null}
                            />
                        )}
                    </TabsContent>

                    <TabsContent value="logs">
                        {isStreaming ? (
                            <div
                                ref={terminalRef}
                                className="max-h-[600px] overflow-y-auto rounded-lg bg-[#000] p-5 font-mono text-xs leading-relaxed"
                            >
                                {streamedLines.length === 0 ? (
                                    <div className="flex items-center justify-center gap-3 py-4">
                                        <Loader2 className="h-5 w-5 animate-spin text-yellow-500" />
                                        <span className="text-muted-foreground">
                                            Waiting for deploy output...
                                        </span>
                                    </div>
                                ) : (
                                    streamedLines.map((line, index) => (
                                        <div key={index}>
                                            {line.startsWith('$ ') ? (
                                                <span className="text-[#22c55e]">
                                                    {line}
                                                </span>
                                            ) : (
                                                <span className="text-muted-foreground">
                                                    {line}
                                                </span>
                                            )}
                                        </div>
                                    ))
                                )}
                                {currentStatus === 'running' && (
                                    <div className="mt-2 flex items-center gap-2">
                                        <Loader2 className="h-3 w-3 animate-spin text-blue-400" />
                                        <span className="text-xs text-blue-400">
                                            Deploying...
                                        </span>
                                    </div>
                                )}
                            </div>
                        ) : (
                            <div className="rounded-lg bg-[#000] p-5 font-mono text-xs leading-relaxed">
                                {logLines.map((line, index) => (
                                    <div key={index}>
                                        {line.startsWith('$ ') ? (
                                            <span className="text-[#22c55e]">
                                                {line}
                                            </span>
                                        ) : (
                                            <span className="text-muted-foreground">
                                                {line}
                                            </span>
                                        )}
                                    </div>
                                ))}
                                {currentStatus === 'success' && (
                                    <Card className="mt-4 border-0 bg-transparent shadow-none">
                                        <CardContent className="p-0">
                                            <span className="text-[#22c55e]">
                                                Deploy complete.
                                            </span>
                                        </CardContent>
                                    </Card>
                                )}
                                {currentStatus === 'failed' && (
                                    <div className="mt-4 text-red-500">
                                        Deploy failed.
                                    </div>
                                )}
                            </div>
                        )}
                    </TabsContent>
                </Tabs>
            </div>
        </AppLayout>
    );
}
