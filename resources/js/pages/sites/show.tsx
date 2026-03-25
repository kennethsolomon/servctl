import { Head, router, useForm, usePage } from '@inertiajs/react';
import {
    AlertTriangle,
    CheckCircle2,
    Circle,
    Clock,
    GitBranch,
    Globe,
    Loader2,
    Lock,
    Play,
    Rocket,
    Settings,
    ShieldCheck,
    Square,
    Trash2,
    WifiOff,
    Wrench,
} from 'lucide-react';
import type { FormEvent } from 'react';
import { useState } from 'react';
import { ConfirmModal } from '@/components/confirm-modal';
import InputError from '@/components/input-error';
import type { Status as DotStatus } from '@/components/status-dot';
import { StatusDot } from '@/components/status-dot';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import AppLayout from '@/layouts/app-layout';
import { isSafeUrl } from '@/lib/utils';
import type { BreadcrumbItem } from '@/types';

type Deployment = {
    id: number;
    commit_hash: string | null;
    branch: string | null;
    status: string;
    duration: number | null;
    deployed_at: string | null;
};

type Server = {
    id: number;
    name: string;
    ip: string;
    status: string;
};

type LinkedDatabase = {
    id: number;
    name: string;
    type: string;
};

type Site = {
    id: number;
    domain: string;
    url: string;
    type: string;
    status: string;
    dns_verified: boolean;
    ssl_status: string;
    php_version: string | null;
    web_root: string | null;
    repository: string | null;
    branch: string | null;
    worker_enabled: boolean;
    worker_connection: string;
    worker_queue: string;
    worker_tries: number;
    scheduler_enabled: boolean;
    server: Server;
    deployments: Deployment[];
};

function isIpAddress(value: string): boolean {
    return /^\d{1,3}\.\d{1,3}\.\d{1,3}\.\d{1,3}$/.test(value);
}

type BadgeVariant = 'active' | 'failed' | 'pending' | 'inactive';
const badgeVariantMap: Record<string, BadgeVariant> = {
    active: 'active',
    online: 'active',
    success: 'active',
    pending: 'pending',
    running: 'pending',
    provisioning: 'pending',
    failed: 'failed',
    inactive: 'inactive',
    offline: 'inactive',
};

function toBadgeVariant(status: string): BadgeVariant {
    return badgeVariantMap[status] ?? 'inactive';
}

const deploymentDotMap: Record<string, DotStatus> = {
    success: 'active',
    failed: 'failed',
    pending: 'pending',
    running: 'provisioning',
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

function formatDate(dateString: string | null): string {
    if (!dateString) {
        return '-';
    }

    const date = new Date(dateString);

    return date.toLocaleDateString('en-US', {
        month: 'short',
        day: 'numeric',
        hour: '2-digit',
        minute: '2-digit',
    });
}

export default function SiteShow({
    site,
    linkedDatabase,
}: {
    site: Site;
    linkedDatabase?: LinkedDatabase | null;
}) {
    const { flash } = usePage<{ flash: { message: string | null } }>().props;

    const repoForm = useForm({
        repository: site.repository ?? '',
        branch: site.branch ?? 'main',
    });

    const [deleteDatabase, setDeleteDatabase] = useState(false);
    const [isDeploying, setIsDeploying] = useState(false);

    const hasCustomDomain = site.domain && !isIpAddress(site.domain);
    const siteLabel = hasCustomDomain ? site.domain : `${site.server.ip} (IP)`;
    const isServerOffline = site.server.status === 'offline';
    const activeDeployment = site.deployments.find(
        (d) => d.status === 'pending' || d.status === 'running',
    );

    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Sites', href: '/sites' },
        { title: siteLabel, href: `/sites/${site.id}` },
    ];

    function handleDeploy() {
        setIsDeploying(true);
        router.post(`/sites/${site.id}/deploy`);
    }

    function handleRepoSubmit(e: FormEvent) {
        e.preventDefault();
        repoForm.put(`/sites/${site.id}/repository`);
    }

    function handleStartWorker() {
        router.post(`/sites/${site.id}/worker/start`);
    }

    function handleStopWorker() {
        router.post(`/sites/${site.id}/worker/stop`);
    }

    function handleEnableScheduler() {
        router.post(`/sites/${site.id}/scheduler/enable`);
    }

    function handleDisableScheduler() {
        router.post(`/sites/${site.id}/scheduler/disable`);
    }

    function handleProvision() {
        router.post(`/sites/${site.id}/provision`);
    }

    function handleCheckDns() {
        router.post(`/sites/${site.id}/check-dns`);
    }

    function handleRequestSsl() {
        router.post(`/sites/${site.id}/request-ssl`);
    }

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={siteLabel} />
            <div className="flex h-full flex-1 flex-col gap-6 p-6">
                <div className="mb-6 flex items-start justify-between border-b border-border pb-6">
                    <div className="flex items-center gap-3">
                        <h1 className="font-mono text-3xl font-bold tracking-tight">
                            {siteLabel}
                        </h1>
                        <StatusDot status={site.status as DotStatus} />
                        <Badge variant={toBadgeVariant(site.status)}>
                            {site.status}
                        </Badge>
                    </div>
                    <div className="flex items-center gap-4">
                        <div className="flex items-center gap-2 text-sm text-muted-foreground">
                            <span className="font-medium text-foreground">
                                Overview
                            </span>
                            <span>|</span>
                            <a
                                href={`/sites/${site.id}/domains`}
                                className="hover:text-foreground"
                            >
                                Domains
                            </a>
                            <span>|</span>
                            <a
                                href={`/sites/${site.id}/env`}
                                className="hover:text-foreground"
                            >
                                Environment
                            </a>
                            <span>|</span>
                            <a
                                href={`/sites/${site.id}/settings`}
                                className="hover:text-foreground"
                            >
                                Settings
                            </a>
                        </div>
                        <div className="flex items-center gap-2">
                            <Button
                                variant="outline"
                                size="sm"
                                onClick={() =>
                                    router.visit(
                                        `/sites/${site.id}/deploy-settings`,
                                    )
                                }
                            >
                                <Wrench className="mr-2 h-4 w-4" />
                                Deploy Settings
                            </Button>
                            {site.status === 'pending' && (
                                <Button
                                    variant="outline"
                                    size="sm"
                                    disabled={isServerOffline}
                                    onClick={handleProvision}
                                >
                                    <Settings className="mr-2 h-4 w-4" />
                                    Provision
                                </Button>
                            )}
                            <Button
                                variant="outline"
                                size="sm"
                                disabled={isDeploying || isServerOffline}
                                onClick={handleDeploy}
                            >
                                {isDeploying ? (
                                    <>
                                        <Loader2 className="mr-2 h-4 w-4 animate-spin" />
                                        Deploying...
                                    </>
                                ) : (
                                    <>
                                        <Rocket className="mr-2 h-4 w-4" />
                                        Deploy Now
                                    </>
                                )}
                            </Button>
                        </div>
                    </div>
                </div>

                {flash?.message && (
                    <div className="rounded-md border border-blue-500/30 bg-blue-500/10 p-3 text-sm text-blue-700 dark:text-blue-400">
                        {flash.message}
                    </div>
                )}

                {activeDeployment && (
                    <div className="flex items-center gap-3 rounded-lg border border-amber-500/30 bg-amber-500/10 px-4 py-3 text-sm text-amber-400">
                        <Loader2 className="h-4 w-4 animate-spin flex-shrink-0" />
                        <span>
                            Deploy in progress
                            {activeDeployment.branch
                                ? ` — ${activeDeployment.branch}`
                                : ''}
                            {activeDeployment.commit_hash
                                ? ` (${activeDeployment.commit_hash.slice(0, 7)})`
                                : ''}
                        </span>
                        <a
                            href={`/sites/${site.id}/deployments/${activeDeployment.id}`}
                            className="ml-auto text-amber-300 underline hover:text-amber-200"
                        >
                            View →
                        </a>
                    </div>
                )}

                {isServerOffline && (
                    <div className="flex items-center gap-2 rounded-md border border-red-500/30 bg-red-500/10 p-3 text-sm text-red-700 dark:text-red-400">
                        <WifiOff className="h-4 w-4 shrink-0" />
                        Server is offline — actions that require SSH are disabled.
                    </div>
                )}

                <Card>
                    <CardHeader>
                        <CardTitle className="text-base font-semibold">
                            <div className="flex items-center gap-2">
                                <Globe className="h-4 w-4" />
                                Domain & SSL
                            </div>
                        </CardTitle>
                    </CardHeader>
                    <CardContent className="space-y-3">
                        {!hasCustomDomain && (
                            <div className="space-y-2">
                                <div className="flex items-center gap-2 text-sm">
                                    <Globe className="h-4 w-4 text-blue-500" />
                                    <span>
                                        Your site is accessible at{' '}
                                        {isSafeUrl(site.url) ? (
                                            <a
                                                href={site.url}
                                                target="_blank"
                                                rel="noopener noreferrer"
                                                className="font-mono text-blue-600 hover:underline dark:text-blue-400"
                                            >
                                                {site.url}
                                            </a>
                                        ) : (
                                            <span className="font-mono">
                                                {site.url}
                                            </span>
                                        )}
                                    </span>
                                </div>
                                <p className="pl-6 text-xs text-muted-foreground">
                                    To use a custom domain, go to{' '}
                                    <a
                                        href={`/sites/${site.id}/settings`}
                                        className="text-blue-600 hover:underline dark:text-blue-400"
                                    >
                                        Settings
                                    </a>{' '}
                                    and add one.
                                </p>
                            </div>
                        )}

                        {hasCustomDomain && !site.dns_verified && (
                            <div className="space-y-3">
                                <div className="flex items-center gap-2 text-sm">
                                    <AlertTriangle className="h-4 w-4 text-yellow-500" />
                                    <span className="font-medium">
                                        DNS not configured
                                    </span>
                                </div>
                                <p className="pl-6 text-sm text-muted-foreground">
                                    Point your domain's A record to{' '}
                                    <span className="font-mono">
                                        {site.server.ip}
                                    </span>
                                    :
                                </p>
                                <div className="ml-6 rounded-md border bg-muted/50 p-3">
                                    <div className="grid grid-cols-4 gap-2 text-xs font-medium text-muted-foreground">
                                        <span>Type</span>
                                        <span>Name</span>
                                        <span>Value</span>
                                        <span>TTL</span>
                                    </div>
                                    <div className="mt-1 grid grid-cols-4 gap-2 font-mono text-sm">
                                        <span>A</span>
                                        <span>@</span>
                                        <span>{site.server.ip}</span>
                                        <span>300</span>
                                    </div>
                                </div>
                                <div className="pl-6">
                                    <Button
                                        variant="outline"
                                        size="sm"
                                        disabled={isServerOffline}
                                        onClick={handleCheckDns}
                                    >
                                        <ShieldCheck className="mr-2 h-4 w-4" />
                                        Check DNS
                                    </Button>
                                </div>
                            </div>
                        )}

                        {hasCustomDomain &&
                            site.dns_verified &&
                            site.ssl_status !== 'active' && (
                                <div className="space-y-3">
                                    <div className="flex items-center gap-2 text-sm">
                                        <CheckCircle2 className="h-4 w-4 text-green-500" />
                                        <span className="font-medium">
                                            DNS verified
                                        </span>
                                    </div>
                                    {site.ssl_status === 'pending' && (
                                        <p className="pl-6 text-sm text-muted-foreground">
                                            SSL certificate is being
                                            provisioned...
                                        </p>
                                    )}
                                    {site.ssl_status === 'failed' && (
                                        <p className="pl-6 text-sm text-red-500">
                                            SSL certificate request failed. You
                                            can try again.
                                        </p>
                                    )}
                                    {(site.ssl_status === 'none' ||
                                        site.ssl_status === 'failed') && (
                                        <div className="pl-6">
                                            <Button
                                                variant="outline"
                                                size="sm"
                                                disabled={isServerOffline}
                                                onClick={handleRequestSsl}
                                            >
                                                <Lock className="mr-2 h-4 w-4" />
                                                Enable SSL
                                            </Button>
                                            <p className="mt-1 text-xs text-muted-foreground">
                                                Automatically configure HTTPS
                                                via Let's Encrypt
                                            </p>
                                        </div>
                                    )}
                                </div>
                            )}

                        {hasCustomDomain && site.ssl_status === 'active' && (
                            <div className="flex items-center gap-2 text-sm">
                                <Lock className="h-4 w-4 text-green-500" />
                                {isSafeUrl(site.url) ? (
                                    <a
                                        href={site.url}
                                        target="_blank"
                                        rel="noopener noreferrer"
                                        className="font-mono text-green-600 hover:underline dark:text-green-400"
                                    >
                                        {site.url}
                                    </a>
                                ) : (
                                    <span className="font-mono">
                                        {site.url}
                                    </span>
                                )}
                                <span className="text-muted-foreground">
                                    -- SSL active
                                </span>
                            </div>
                        )}
                    </CardContent>
                </Card>

                {site.deployments.length === 0 && (
                    <Card className="border-blue-500/30 bg-blue-500/5">
                        <CardHeader>
                            <CardTitle className="text-base font-semibold">
                                Getting Started
                            </CardTitle>
                        </CardHeader>
                        <CardContent className="space-y-3">
                            <div className="flex items-center gap-3 text-sm">
                                <CheckCircle2 className="h-5 w-5 shrink-0 text-green-500" />
                                <span>Site created</span>
                            </div>
                            <div className="flex items-center gap-3 text-sm">
                                {site.repository ? (
                                    <CheckCircle2 className="h-5 w-5 shrink-0 text-green-500" />
                                ) : (
                                    <Circle className="h-5 w-5 shrink-0 text-yellow-500" />
                                )}
                                <span>
                                    {site.repository
                                        ? 'Repository connected'
                                        : 'Connect a repository below'}
                                </span>
                            </div>
                            <div className="flex items-center gap-3 text-sm">
                                <Circle className="h-5 w-5 shrink-0 text-muted-foreground" />
                                <span>
                                    Configure environment variables
                                    <a
                                        href={`/sites/${site.id}/env`}
                                        className="ml-1 text-blue-600 hover:underline dark:text-blue-400"
                                    >
                                        Edit
                                    </a>
                                </span>
                            </div>
                            <div className="flex items-center gap-3 text-sm">
                                <Circle className="h-5 w-5 shrink-0 text-muted-foreground" />
                                <span>Deploy your code</span>
                            </div>
                            {site.repository && (
                                <div className="pt-2">
                                    <Button
                                        size="sm"
                                        disabled={isDeploying}
                                        onClick={handleDeploy}
                                    >
                                        {isDeploying ? (
                                            <>
                                                <Loader2 className="mr-2 h-4 w-4 animate-spin" />
                                                Deploying...
                                            </>
                                        ) : (
                                            <>
                                                <Rocket className="mr-2 h-4 w-4" />
                                                Deploy Now
                                            </>
                                        )}
                                    </Button>
                                </div>
                            )}
                        </CardContent>
                    </Card>
                )}

                <Card>
                    <CardHeader>
                        <CardTitle className="text-base font-semibold">
                            Site Info
                        </CardTitle>
                    </CardHeader>
                    <CardContent className="space-y-3">
                        <InfoRow label="URL" value={site.url} mono />
                        <InfoRow label="Server" value={site.server.name} mono />
                        <InfoRow label="Type" value={site.type} />
                        <InfoRow
                            label="PHP Version"
                            value={site.php_version ?? '-'}
                        />
                        <InfoRow
                            label="Branch"
                            value={site.branch ?? '-'}
                            mono
                        />
                        <InfoRow
                            label="Repository"
                            value={site.repository ?? '-'}
                        />
                        <InfoRow
                            label="Web Root"
                            value={site.web_root ?? '-'}
                        />
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader>
                        <CardTitle className="text-base font-semibold">
                            <div className="flex items-center gap-2">
                                <GitBranch className="h-4 w-4" />
                                Repository
                            </div>
                        </CardTitle>
                    </CardHeader>
                    <CardContent>
                        {!site.repository ? (
                            <div className="py-4 text-center">
                                <p className="mb-3 text-sm text-muted-foreground">
                                    No repository connected. Add one to enable
                                    deployments.
                                </p>
                                <form
                                    onSubmit={handleRepoSubmit}
                                    className="mx-auto max-w-md space-y-4 text-left"
                                >
                                    <div className="grid gap-2">
                                        <Label htmlFor="repository">
                                            Repository URL
                                        </Label>
                                        <Input
                                            id="repository"
                                            value={repoForm.data.repository}
                                            onChange={(e) =>
                                                repoForm.setData(
                                                    'repository',
                                                    e.target.value,
                                                )
                                            }
                                            placeholder="https://github.com/user/repo"
                                        />
                                        <InputError
                                            message={repoForm.errors.repository}
                                        />
                                    </div>
                                    <div className="grid gap-2">
                                        <Label htmlFor="branch">Branch</Label>
                                        <Input
                                            id="branch"
                                            value={repoForm.data.branch}
                                            onChange={(e) =>
                                                repoForm.setData(
                                                    'branch',
                                                    e.target.value,
                                                )
                                            }
                                            placeholder="main"
                                        />
                                        <InputError
                                            message={repoForm.errors.branch}
                                        />
                                    </div>
                                    <Button
                                        type="submit"
                                        disabled={repoForm.processing}
                                    >
                                        Save Repository
                                    </Button>
                                </form>
                            </div>
                        ) : (
                            <form
                                onSubmit={handleRepoSubmit}
                                className="space-y-4"
                            >
                                <div className="grid grid-cols-2 gap-4">
                                    <div className="grid gap-2">
                                        <Label htmlFor="repository">
                                            Repository URL
                                        </Label>
                                        <Input
                                            id="repository"
                                            value={repoForm.data.repository}
                                            onChange={(e) =>
                                                repoForm.setData(
                                                    'repository',
                                                    e.target.value,
                                                )
                                            }
                                            placeholder="https://github.com/user/repo"
                                            className="font-mono text-sm"
                                        />
                                        <InputError
                                            message={repoForm.errors.repository}
                                        />
                                    </div>
                                    <div className="grid gap-2">
                                        <Label htmlFor="branch">Branch</Label>
                                        <Input
                                            id="branch"
                                            value={repoForm.data.branch}
                                            onChange={(e) =>
                                                repoForm.setData(
                                                    'branch',
                                                    e.target.value,
                                                )
                                            }
                                            placeholder="main"
                                            className="font-mono text-sm"
                                        />
                                        <InputError
                                            message={repoForm.errors.branch}
                                        />
                                    </div>
                                </div>
                                <Button
                                    type="submit"
                                    size="sm"
                                    disabled={repoForm.processing}
                                >
                                    Save
                                </Button>
                            </form>
                        )}
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader>
                        <CardTitle className="text-base font-semibold">
                            Deployments
                        </CardTitle>
                    </CardHeader>
                    <CardContent className="p-0">
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead className="w-10">
                                        Status
                                    </TableHead>
                                    <TableHead>Commit</TableHead>
                                    <TableHead>Branch</TableHead>
                                    <TableHead>Duration</TableHead>
                                    <TableHead>Deployed</TableHead>
                                    <TableHead className="text-right">
                                        Result
                                    </TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {site.deployments.length === 0 && (
                                    <TableRow>
                                        <TableCell
                                            colSpan={6}
                                            className="py-8 text-center text-muted-foreground"
                                        >
                                            No deployments yet.
                                        </TableCell>
                                    </TableRow>
                                )}
                                {site.deployments.map((deployment) => (
                                    <TableRow
                                        key={deployment.id}
                                        className="cursor-pointer"
                                        onClick={() =>
                                            router.visit(
                                                `/sites/${site.id}/deployments/${deployment.id}`,
                                            )
                                        }
                                    >
                                        <TableCell>
                                            <StatusDot
                                                status={
                                                    deploymentDotMap[
                                                        deployment.status
                                                    ] ?? 'inactive'
                                                }
                                            />
                                        </TableCell>
                                        <TableCell className="font-mono text-muted-foreground">
                                            {deployment.commit_hash
                                                ? deployment.commit_hash.substring(
                                                      0,
                                                      7,
                                                  )
                                                : '-'}
                                        </TableCell>
                                        <TableCell className="font-mono text-muted-foreground">
                                            {deployment.branch ?? '-'}
                                        </TableCell>
                                        <TableCell className="text-muted-foreground">
                                            {formatDuration(
                                                deployment.duration,
                                            )}
                                        </TableCell>
                                        <TableCell className="text-muted-foreground">
                                            {formatDate(deployment.deployed_at)}
                                        </TableCell>
                                        <TableCell className="text-right">
                                            <Badge
                                                variant={toBadgeVariant(
                                                    deployment.status,
                                                )}
                                            >
                                                {deployment.status}
                                            </Badge>
                                        </TableCell>
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader>
                        <CardTitle className="text-base font-semibold">
                            Workers & Schedulers
                        </CardTitle>
                    </CardHeader>
                    <CardContent className="space-y-6">
                        <div className="flex items-center justify-between">
                            <div className="space-y-1">
                                <div className="flex items-center gap-2">
                                    <Play className="h-4 w-4 text-muted-foreground" />
                                    <span className="text-sm font-medium">
                                        Queue Worker
                                    </span>
                                </div>
                                <p className="text-xs text-muted-foreground">
                                    Connection: {site.worker_connection} |
                                    Queue: {site.worker_queue} | Tries:{' '}
                                    {site.worker_tries}
                                </p>
                            </div>
                            <div className="flex items-center gap-3">
                                <span
                                    className={`inline-flex items-center rounded-md border px-2 py-0.5 text-xs font-medium ${site.worker_enabled ? 'border-green-500/30 bg-green-500/10 text-green-700 dark:text-green-400' : 'border-red-500/30 bg-red-500/10 text-red-700 dark:text-red-400'}`}
                                >
                                    {site.worker_enabled
                                        ? 'Running'
                                        : 'Stopped'}
                                </span>
                                {site.worker_enabled ? (
                                    <Button
                                        variant="outline"
                                        size="sm"
                                        disabled={isServerOffline}
                                        onClick={handleStopWorker}
                                    >
                                        <Square className="mr-2 h-4 w-4" />
                                        Stop
                                    </Button>
                                ) : (
                                    <Button
                                        variant="outline"
                                        size="sm"
                                        disabled={isServerOffline}
                                        onClick={handleStartWorker}
                                    >
                                        <Play className="mr-2 h-4 w-4" />
                                        Start
                                    </Button>
                                )}
                            </div>
                        </div>

                        <div className="border-t border-border" />

                        <div className="flex items-center justify-between">
                            <div className="space-y-1">
                                <div className="flex items-center gap-2">
                                    <Clock className="h-4 w-4 text-muted-foreground" />
                                    <span className="text-sm font-medium">
                                        Task Scheduler
                                    </span>
                                </div>
                                <p className="text-xs text-muted-foreground">
                                    Runs artisan schedule:run every minute via
                                    cron
                                </p>
                            </div>
                            <div className="flex items-center gap-3">
                                <span
                                    className={`inline-flex items-center rounded-md border px-2 py-0.5 text-xs font-medium ${site.scheduler_enabled ? 'border-green-500/30 bg-green-500/10 text-green-700 dark:text-green-400' : 'border-red-500/30 bg-red-500/10 text-red-700 dark:text-red-400'}`}
                                >
                                    {site.scheduler_enabled
                                        ? 'Enabled'
                                        : 'Disabled'}
                                </span>
                                {site.scheduler_enabled ? (
                                    <Button
                                        variant="outline"
                                        size="sm"
                                        disabled={isServerOffline}
                                        onClick={handleDisableScheduler}
                                    >
                                        <Square className="mr-2 h-4 w-4" />
                                        Disable
                                    </Button>
                                ) : (
                                    <Button
                                        variant="outline"
                                        size="sm"
                                        disabled={isServerOffline}
                                        onClick={handleEnableScheduler}
                                    >
                                        <Play className="mr-2 h-4 w-4" />
                                        Enable
                                    </Button>
                                )}
                            </div>
                        </div>
                    </CardContent>
                </Card>
                <Card className="border-red-900/60 transition-colors hover:bg-red-950/20">
                    <CardHeader>
                        <CardTitle className="text-base font-semibold text-red-500">
                            Danger Zone
                        </CardTitle>
                    </CardHeader>
                    <CardContent>
                        <div className="flex items-center justify-between">
                            <div>
                                <p className="text-sm font-medium">
                                    Delete site
                                </p>
                                <p className="text-xs text-muted-foreground">
                                    Permanently removes files, nginx config, and
                                    all deployments.
                                </p>
                            </div>
                            <ConfirmModal
                                title="Delete site"
                                description="This will stop the site, remove all server files and nginx configuration. This action cannot be undone."
                                confirmText={site.domain}
                                confirmLabel="Delete site"
                                trigger={
                                    <Button variant="destructive" size="sm">
                                        <Trash2 className="mr-2 h-4 w-4" />
                                        Delete
                                    </Button>
                                }
                                onConfirm={() =>
                                    router.delete(`/sites/${site.id}`, {
                                        data: {
                                            delete_database: deleteDatabase,
                                            confirmed_name: site.domain,
                                        },
                                    })
                                }
                                onClose={() => setDeleteDatabase(false)}
                            >
                                {linkedDatabase && (
                                    <div className="flex items-center gap-2">
                                        <input
                                            type="checkbox"
                                            id="delete-db"
                                            checked={deleteDatabase}
                                            onChange={(e) =>
                                                setDeleteDatabase(
                                                    e.target.checked,
                                                )
                                            }
                                            className="h-4 w-4 rounded border-border"
                                        />
                                        <label
                                            htmlFor="delete-db"
                                            className="cursor-pointer text-sm"
                                        >
                                            Also delete linked database{' '}
                                            <span className="font-mono font-semibold">
                                                {linkedDatabase.name}
                                            </span>{' '}
                                            ({linkedDatabase.type})
                                        </label>
                                    </div>
                                )}
                            </ConfirmModal>
                        </div>
                    </CardContent>
                </Card>
            </div>
        </AppLayout>
    );
}

function InfoRow({
    label,
    value,
    mono,
}: {
    label: string;
    value: string;
    mono?: boolean;
}) {
    return (
        <div className="flex items-center justify-between text-sm">
            <span className="text-muted-foreground">{label}</span>
            <span className={mono ? 'font-mono' : ''}>{value}</span>
        </div>
    );
}
