import { Head, router } from '@inertiajs/react';
import { Loader2, RotateCcw } from 'lucide-react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import AppLayout from '@/layouts/app-layout';
import type { BreadcrumbItem } from '@/types';

type Server = {
    id: number;
    name: string;
    ip: string;
};

type Site = {
    id: number;
    domain: string;
    server: Server;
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

const statusBadgeClass: Record<string, string> = {
    success: 'border-green-500/30 bg-green-500/10 text-green-700 dark:text-green-400',
    failed: 'border-red-500/30 bg-red-500/10 text-red-700 dark:text-red-400',
    pending: 'border-yellow-500/30 bg-yellow-500/10 text-yellow-700 dark:text-yellow-400',
};

function formatDuration(seconds: number | null): string {
    if (seconds == null) return '-';
    if (seconds < 60) return `${seconds}s`;
    const minutes = Math.floor(seconds / 60);
    const remaining = seconds % 60;
    return `${minutes}m ${remaining}s`;
}

export default function DeploymentShow({ site, deployment }: { site: Site; deployment: Deployment }) {
    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Sites', href: '/sites' },
        { title: site.domain, href: `/sites/${site.id}` },
        { title: `Deploy #${deployment.id}`, href: `/sites/${site.id}/deployments/${deployment.id}` },
    ];

    function handleRollback() {
        if (confirm('Are you sure you want to rollback to this deployment?')) {
            router.post(`/sites/${site.id}/deployments/${deployment.id}/rollback`);
        }
    }

    const logLines = deployment.log ? deployment.log.split('\n') : [];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={`Deploy #${deployment.id}`} />
            <div className="flex h-full flex-1 flex-col gap-6 p-6">
                <div className="flex items-center justify-between">
                    <div className="flex items-center gap-3">
                        <h1 className="text-2xl font-bold tracking-tight">Deploy #{deployment.id}</h1>
                        <Badge variant="outline" className={statusBadgeClass[deployment.status] ?? ''}>
                            {deployment.status.charAt(0).toUpperCase() + deployment.status.slice(1)}
                        </Badge>
                    </div>
                    {deployment.status === 'success' && (
                        <Button variant="outline" size="sm" onClick={handleRollback}>
                            <RotateCcw className="mr-2 h-4 w-4" />
                            Rollback
                        </Button>
                    )}
                </div>

                <div className="flex items-center gap-8 text-sm">
                    <div>
                        <span className="text-muted-foreground">Commit</span>
                        <p className="font-mono">{deployment.commit_hash ? deployment.commit_hash.substring(0, 7) : '-'}</p>
                    </div>
                    <div>
                        <span className="text-muted-foreground">Branch</span>
                        <p className="font-mono">{deployment.branch ?? '-'}</p>
                    </div>
                    <div>
                        <span className="text-muted-foreground">Duration</span>
                        <p className="font-mono">{formatDuration(deployment.duration)}</p>
                    </div>
                    <div>
                        <span className="text-muted-foreground">Server</span>
                        <p className="font-mono">{site.server.name}</p>
                    </div>
                </div>

                {deployment.status === 'pending' ? (
                    <Card className="border-yellow-500/30">
                        <CardContent className="flex items-center gap-3 py-8 justify-center">
                            <Loader2 className="h-5 w-5 animate-spin text-yellow-500" />
                            <span className="text-muted-foreground">Deployment in progress...</span>
                        </CardContent>
                    </Card>
                ) : (
                    <div className="rounded-lg bg-[#000] p-5 font-mono text-xs leading-relaxed">
                        {logLines.map((line, index) => (
                            <div key={index}>
                                {line.startsWith('$ ') ? (
                                    <span className="text-[#22c55e]">{line}</span>
                                ) : (
                                    <span className="text-muted-foreground">{line}</span>
                                )}
                            </div>
                        ))}
                        {deployment.status === 'success' && (
                            <div className="mt-4 text-[#22c55e]">Deploy complete. ✓</div>
                        )}
                        {deployment.status === 'failed' && (
                            <div className="mt-4 text-red-500">Deploy failed. ✗</div>
                        )}
                    </div>
                )}
            </div>
        </AppLayout>
    );
}
