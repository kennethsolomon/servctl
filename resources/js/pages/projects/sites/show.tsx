import { Head, router, useForm, usePage } from '@inertiajs/react';
import {
    AlertTriangle,
    Check,
    CheckCircle2,
    Circle,
    Clock,
    Copy,
    Database,
    Eye,
    EyeOff,
    GitBranch,
    Globe,
    Link2,
    Loader2,
    Lock,
    Play,
    Plus,
    Rocket,
    Settings,
    ShieldCheck,
    Square,
    Trash2,
    Wrench,
} from 'lucide-react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import { ConfirmModal } from '@/components/confirm-modal';
import InputError from '@/components/input-error';
import type { Status as DotStatus } from '@/components/status-dot';
import { StatusDot } from '@/components/status-dot';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import {
    Dialog,
    DialogContent,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import AppLayout from '@/layouts/app-layout';
import { getCsrfToken, isSafeUrl } from '@/lib/utils';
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
    worker_timeout: number;
    worker_sleep: number;
    worker_command: string | null;
    worker_auto_detected: boolean;
    scheduler_enabled: boolean;
    server: Server;
    deployments: Deployment[];
};

type Project = {
    id: number;
    name: string;
};

type LinkedDatabase = {
    id: number;
    name: string;
    type: string;
    status: string;
};

type ConnectionInfo = {
    host: string;
    port: string;
    database: string;
    username: string;
};

function CopyButton({ text }: { text: string }) {
    const [copied, setCopied] = useState(false);
    function handleCopy() {
        navigator.clipboard.writeText(text);
        setCopied(true);
        setTimeout(() => setCopied(false), 2000);
    }

    return (
        <Button
            variant="ghost"
            size="sm"
            className="h-7 w-7 p-0"
            onClick={handleCopy}
        >
            {copied ? (
                <Check className="h-3.5 w-3.5 text-green-500" />
            ) : (
                <Copy className="h-3.5 w-3.5" />
            )}
        </Button>
    );
}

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
    project,
    site,
    linkedDatabase,
    connectionInfo,
}: {
    project: Project;
    site: Site;
    linkedDatabase: LinkedDatabase | null;
    connectionInfo: ConnectionInfo | null;
}) {
    const { flash } = usePage<{ flash: { message: string | null } }>().props;
    const p = `/projects/${project.id}/sites/${site.id}`;
    const [addDbOpen, setAddDbOpen] = useState(false);
    const [isDeploying, setIsDeploying] = useState(false);
    const [showPassword, setShowPassword] = useState(false);
    const [siteCredentials, setSiteCredentials] = useState<{
        password: string;
        connection_string: string;
    } | null>(null);
    const [loadingSiteCredentials, setLoadingSiteCredentials] = useState(false);
    const [deleteDatabase, setDeleteDatabase] = useState(false);

    async function revealSiteCredentials() {
        if (siteCredentials) {
            setShowPassword(!showPassword);

            return;
        }

        if (!linkedDatabase) {
            return;
        }

        setLoadingSiteCredentials(true);

        try {
            const res = await fetch(
                `/projects/${project.id}/databases/${linkedDatabase.id}/credentials`,
                {
                    headers: { 'X-XSRF-TOKEN': getCsrfToken() },
                    credentials: 'same-origin',
                },
            );

            if (res.ok) {
                const data = await res.json();
                setSiteCredentials(data);
                setShowPassword(true);
            }
        } catch {
            // JSON parse error or network error — loading resets via finally
        } finally {
            setLoadingSiteCredentials(false);
        }
    }

    const repoForm = useForm({
        repository: site.repository ?? '',
        branch: site.branch ?? 'main',
    });

    const dbForm = useForm({
        name: site.domain
            .replace(/[^a-zA-Z0-9]/g, '_')
            .replace(/^_+|_+$/g, '')
            .slice(0, 32),
        type: 'mysql',
    });

    function handleCreateDatabase(e: FormEvent) {
        e.preventDefault();
        dbForm.post(`${p}/database`, {
            onSuccess: () => {
                dbForm.reset();
                setAddDbOpen(false);
            },
        });
    }

    const hasCustomDomain = site.domain && !isIpAddress(site.domain);
    const siteLabel = hasCustomDomain ? site.domain : `${site.server.ip} (IP)`;
    const activeDeployment = site.deployments.find(
        (d) => d.status === 'pending' || d.status === 'running',
    );

    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Projects', href: '/projects' },
        { title: project.name, href: `/projects/${project.id}` },
        { title: siteLabel, href: p },
    ];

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
                                href={`${p}/logs`}
                                className="hover:text-foreground"
                            >
                                Logs
                            </a>
                            <span>|</span>
                            <a
                                href={`${p}/terminal`}
                                className="hover:text-foreground"
                            >
                                Terminal
                            </a>
                            <span>|</span>
                            <a
                                href={`${p}/file-manager`}
                                className="hover:text-foreground"
                            >
                                Files
                            </a>
                            <span>|</span>
                            <a
                                href={`${p}/activity`}
                                className="hover:text-foreground"
                            >
                                Activity
                            </a>
                            <span>|</span>
                            <a
                                href={`${p}/domains`}
                                className="hover:text-foreground"
                            >
                                Domains
                            </a>
                            <span>|</span>
                            <a
                                href={`${p}/env`}
                                className="hover:text-foreground"
                            >
                                Environment
                            </a>
                            <span>|</span>
                            <a
                                href={`${p}/settings`}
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
                                    router.visit(`${p}/deploy-settings`)
                                }
                            >
                                <Wrench className="mr-2 h-4 w-4" />
                                Deploy Settings
                            </Button>
                            {site.status === 'pending' && (
                                <Button
                                    variant="outline"
                                    size="sm"
                                    onClick={() =>
                                        router.post(`${p}/provision`)
                                    }
                                >
                                    <Settings className="mr-2 h-4 w-4" />
                                    Provision
                                </Button>
                            )}
                            <Button
                                variant="outline"
                                size="sm"
                                disabled={isDeploying}
                                onClick={() => {
                                    setIsDeploying(true);
                                    router.post(`${p}/deploy`);
                                }}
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
                            href={`${p}/deployments/${activeDeployment.id}`}
                            className="ml-auto text-amber-300 underline hover:text-amber-200"
                        >
                            View →
                        </a>
                    </div>
                )}

                {site.deployments.length > 0 &&
                    site.deployments[0].status === 'failed' && (
                        <div className="flex items-center justify-between rounded-md border border-red-500/30 bg-red-500/10 px-4 py-3">
                            <div className="flex items-center gap-2">
                                <AlertTriangle className="h-4 w-4 text-red-400" />
                                <span className="text-sm font-medium text-red-400">
                                    Last deployment failed
                                </span>
                                {site.deployments[0].deployed_at && (
                                    <span className="text-xs text-red-400/70">
                                        —{' '}
                                        {new Date(
                                            site.deployments[0].deployed_at,
                                        ).toLocaleString()}
                                    </span>
                                )}
                            </div>
                            <a
                                href={`${p}/deployments/${site.deployments[0].id}`}
                                className="text-xs font-medium text-red-400 hover:text-red-300"
                            >
                                View Logs →
                            </a>
                        </div>
                    )}

                {/* Domain & SSL */}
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
                                        href={`${p}/settings`}
                                        className="text-blue-600 hover:underline dark:text-blue-400"
                                    >
                                        Settings
                                    </a>
                                    .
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
                                        onClick={() =>
                                            router.post(`${p}/check-dns`)
                                        }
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
                                    {(site.ssl_status === 'none' ||
                                        site.ssl_status === 'failed') && (
                                        <div className="pl-6">
                                            <Button
                                                variant="outline"
                                                size="sm"
                                                onClick={() =>
                                                    router.post(
                                                        `${p}/request-ssl`,
                                                    )
                                                }
                                            >
                                                <Lock className="mr-2 h-4 w-4" />
                                                Enable SSL
                                            </Button>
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

                {/* Getting Started (no deployments) */}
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
                                    Configure environment variables{' '}
                                    <a
                                        href={`${p}/env`}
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
                                        onClick={() => {
                                            setIsDeploying(true);
                                            router.post(`${p}/deploy`);
                                        }}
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

                {/* Site Info */}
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

                {/* Repository */}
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
                        <form
                            onSubmit={(e: FormEvent) => {
                                e.preventDefault();
                                repoForm.put(`${p}/repository`);
                            }}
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
                    </CardContent>
                </Card>

                {/* Deployments */}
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
                                                `${p}/deployments/${deployment.id}`,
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

                {/* Database */}
                <Card>
                    <CardHeader className="flex flex-row items-center justify-between">
                        <CardTitle className="flex items-center gap-2 text-base font-semibold">
                            <Database className="h-4 w-4" />
                            Database
                        </CardTitle>
                        {linkedDatabase && (
                            <a
                                href={`/projects/${project.id}/databases/${linkedDatabase.id}`}
                            >
                                <Button variant="outline" size="sm">
                                    <Link2 className="mr-2 h-4 w-4" />
                                    View Database
                                </Button>
                            </a>
                        )}
                    </CardHeader>
                    <CardContent>
                        {linkedDatabase ? (
                            <div className="space-y-4">
                                <div className="mb-4 flex items-center gap-3">
                                    <span className="font-mono font-medium">
                                        {linkedDatabase.name}
                                    </span>
                                    <Badge variant="outline">
                                        {linkedDatabase.type}
                                    </Badge>
                                    <span
                                        className={`inline-flex items-center rounded-md border px-2 py-0.5 text-xs font-medium ${linkedDatabase.status === 'active' ? 'border-green-500/30 bg-green-500/10 text-green-400' : linkedDatabase.status === 'pending' ? 'border-yellow-500/30 bg-yellow-500/10 text-yellow-400' : 'border-red-500/30 bg-red-500/10 text-red-400'}`}
                                    >
                                        {linkedDatabase.status}
                                    </span>
                                </div>
                                {connectionInfo && (
                                    <div className="space-y-3">
                                        <div className="grid grid-cols-2 gap-3">
                                            <div className="flex items-center justify-between rounded-md border border-border bg-muted/50 px-3 py-2">
                                                <div>
                                                    <span className="text-xs text-muted-foreground">
                                                        Host
                                                    </span>
                                                    <p className="font-mono text-sm">
                                                        {connectionInfo.host}
                                                    </p>
                                                </div>
                                                <CopyButton
                                                    text={connectionInfo.host}
                                                />
                                            </div>
                                            <div className="flex items-center justify-between rounded-md border border-border bg-muted/50 px-3 py-2">
                                                <div>
                                                    <span className="text-xs text-muted-foreground">
                                                        Port
                                                    </span>
                                                    <p className="font-mono text-sm">
                                                        {connectionInfo.port}
                                                    </p>
                                                </div>
                                                <CopyButton
                                                    text={connectionInfo.port}
                                                />
                                            </div>
                                            <div className="flex items-center justify-between rounded-md border border-border bg-muted/50 px-3 py-2">
                                                <div>
                                                    <span className="text-xs text-muted-foreground">
                                                        Username
                                                    </span>
                                                    <p className="font-mono text-sm">
                                                        {
                                                            connectionInfo.username
                                                        }
                                                    </p>
                                                </div>
                                                <CopyButton
                                                    text={
                                                        connectionInfo.username
                                                    }
                                                />
                                            </div>
                                            <div className="flex items-center justify-between rounded-md border border-border bg-muted/50 px-3 py-2">
                                                <div>
                                                    <span className="text-xs text-muted-foreground">
                                                        Password
                                                    </span>
                                                    <p className="font-mono text-sm">
                                                        {showPassword &&
                                                        siteCredentials
                                                            ? siteCredentials.password
                                                            : '\u2022'.repeat(
                                                                  12,
                                                              )}
                                                    </p>
                                                </div>
                                                <div className="flex items-center gap-1">
                                                    <Button
                                                        variant="ghost"
                                                        size="sm"
                                                        className="h-7 w-7 p-0"
                                                        onClick={
                                                            revealSiteCredentials
                                                        }
                                                        disabled={
                                                            loadingSiteCredentials
                                                        }
                                                    >
                                                        {showPassword ? (
                                                            <EyeOff className="h-3.5 w-3.5" />
                                                        ) : (
                                                            <Eye className="h-3.5 w-3.5" />
                                                        )}
                                                    </Button>
                                                    {siteCredentials && (
                                                        <CopyButton
                                                            text={
                                                                siteCredentials.password
                                                            }
                                                        />
                                                    )}
                                                </div>
                                            </div>
                                        </div>
                                        {siteCredentials && (
                                            <div className="flex items-center justify-between rounded-md border border-border bg-zinc-950 px-3 py-2">
                                                <div className="min-w-0 flex-1">
                                                    <span className="text-xs text-muted-foreground">
                                                        Connection String
                                                    </span>
                                                    <p className="truncate font-mono text-xs text-zinc-300">
                                                        {
                                                            siteCredentials.connection_string
                                                        }
                                                    </p>
                                                </div>
                                                <CopyButton
                                                    text={
                                                        siteCredentials.connection_string
                                                    }
                                                />
                                            </div>
                                        )}
                                    </div>
                                )}
                            </div>
                        ) : (
                            <div className="flex flex-col items-center justify-center py-8 text-center">
                                <Database className="mb-3 h-8 w-8 text-muted-foreground" />
                                <p className="mb-4 text-sm text-muted-foreground">
                                    No database linked to this site.
                                </p>
                                <Button
                                    variant="outline"
                                    size="sm"
                                    onClick={() => setAddDbOpen(true)}
                                >
                                    <Plus className="mr-2 h-4 w-4" />
                                    Add Database
                                </Button>
                            </div>
                        )}
                    </CardContent>
                </Card>

                {/* Workers & Schedulers — hidden for static sites */}
                {site.type !== 'static' && (
                    <WorkersCard site={site} basePath={p} />
                )}

                {/* Danger Zone */}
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
                                    router.delete(p, {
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
                                            id="delete-db-danger"
                                            checked={deleteDatabase}
                                            onChange={(e) =>
                                                setDeleteDatabase(
                                                    e.target.checked,
                                                )
                                            }
                                            className="h-4 w-4 rounded border-border"
                                        />
                                        <label
                                            htmlFor="delete-db-danger"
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
            {/* Add Database Dialog */}
            <Dialog open={addDbOpen} onOpenChange={setAddDbOpen}>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>Add Database</DialogTitle>
                    </DialogHeader>
                    <form onSubmit={handleCreateDatabase}>
                        <div className="grid gap-4 py-4">
                            <div className="grid gap-2">
                                <Label htmlFor="db-name">Database Name</Label>
                                <Input
                                    id="db-name"
                                    value={dbForm.data.name}
                                    onChange={(e) =>
                                        dbForm.setData('name', e.target.value)
                                    }
                                    placeholder="my_database"
                                    required
                                />
                                <InputError message={dbForm.errors.name} />
                                <p className="text-xs text-muted-foreground">
                                    A user and password will be auto-generated.
                                </p>
                            </div>
                            <div className="grid gap-2">
                                <Label htmlFor="db-type">Type</Label>
                                <Select
                                    value={dbForm.data.type}
                                    onValueChange={(value) =>
                                        dbForm.setData('type', value)
                                    }
                                >
                                    <SelectTrigger>
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="mysql">
                                            MySQL
                                        </SelectItem>
                                        <SelectItem value="postgresql">
                                            PostgreSQL
                                        </SelectItem>
                                    </SelectContent>
                                </Select>
                                <InputError message={dbForm.errors.type} />
                            </div>
                        </div>
                        <DialogFooter>
                            <Button
                                type="button"
                                variant="outline"
                                onClick={() => setAddDbOpen(false)}
                            >
                                Cancel
                            </Button>
                            <Button type="submit" disabled={dbForm.processing}>
                                Create & Link
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        </AppLayout>
    );
}

function WorkersCard({ site, basePath }: { site: Site; basePath: string }) {
    const isLaravel = site.type === 'laravel' || site.type === 'laravel-echo';
    const isNode =
        site.type === 'nextjs' ||
        site.type === 'nuxtjs' ||
        site.type === 'nodejs';

    const laravelForm = useForm({
        worker_connection: site.worker_connection ?? 'redis',
        worker_queue: site.worker_queue ?? 'default',
        worker_tries: site.worker_tries ?? 3,
        worker_timeout: site.worker_timeout ?? 90,
        worker_sleep: site.worker_sleep ?? 3,
    });

    const nodeForm = useForm({
        worker_command: site.worker_command ?? '',
    });

    const commandPreview = isLaravel
        ? `php artisan queue:work ${laravelForm.data.worker_connection} --queue=${laravelForm.data.worker_queue} --tries=${laravelForm.data.worker_tries} --timeout=${laravelForm.data.worker_timeout} --sleep=${laravelForm.data.worker_sleep}`
        : '';

    function handleSaveSettings(e: FormEvent) {
        e.preventDefault();

        if (isLaravel) {
            laravelForm.put(`${basePath}/worker/settings`);
        } else {
            nodeForm.put(`${basePath}/worker/settings`);
        }
    }

    return (
        <Card>
            <CardHeader>
                <CardTitle className="text-base font-semibold">
                    Workers & Schedulers
                </CardTitle>
            </CardHeader>
            <CardContent className="space-y-6">
                {/* Worker Header */}
                <div className="flex items-center justify-between">
                    <div className="space-y-1">
                        <div className="flex items-center gap-2">
                            <Play className="h-4 w-4 text-muted-foreground" />
                            <span className="text-sm font-medium">
                                {isLaravel
                                    ? 'Queue Worker'
                                    : 'Background Worker'}
                            </span>
                        </div>
                    </div>
                    <div className="flex items-center gap-3">
                        <span
                            className={`inline-flex items-center rounded-md border px-2 py-0.5 text-xs font-medium ${site.worker_enabled ? 'border-green-500/30 bg-green-500/10 text-green-700 dark:text-green-400' : 'border-red-500/30 bg-red-500/10 text-red-700 dark:text-red-400'}`}
                        >
                            {site.worker_enabled ? 'Running' : 'Stopped'}
                        </span>
                        <Button
                            variant="outline"
                            size="sm"
                            onClick={() =>
                                router.post(
                                    `${basePath}/worker/${site.worker_enabled ? 'stop' : 'start'}`,
                                )
                            }
                        >
                            {site.worker_enabled ? (
                                <Square className="mr-2 h-4 w-4" />
                            ) : (
                                <Play className="mr-2 h-4 w-4" />
                            )}
                            {site.worker_enabled ? 'Stop' : 'Start'}
                        </Button>
                    </div>
                </div>

                {/* Worker Settings Form */}
                <form onSubmit={handleSaveSettings} className="space-y-4 pl-6">
                    {site.worker_enabled && (
                        <p className="text-xs text-yellow-500">
                            Stop the worker to edit settings.
                        </p>
                    )}

                    {isLaravel && (
                        <>
                            <div className="grid grid-cols-2 gap-4">
                                <div className="grid gap-2">
                                    <Label htmlFor="worker_connection">
                                        Connection
                                    </Label>
                                    <Select
                                        value={
                                            laravelForm.data.worker_connection
                                        }
                                        onValueChange={(v) =>
                                            laravelForm.setData(
                                                'worker_connection',
                                                v,
                                            )
                                        }
                                        disabled={site.worker_enabled}
                                    >
                                        <SelectTrigger>
                                            <SelectValue />
                                        </SelectTrigger>
                                        <SelectContent>
                                            <SelectItem value="redis">
                                                redis
                                            </SelectItem>
                                            <SelectItem value="database">
                                                database
                                            </SelectItem>
                                            <SelectItem value="sqs">
                                                sqs
                                            </SelectItem>
                                            <SelectItem value="beanstalkd">
                                                beanstalkd
                                            </SelectItem>
                                        </SelectContent>
                                    </Select>
                                    <InputError
                                        message={
                                            laravelForm.errors.worker_connection
                                        }
                                    />
                                </div>
                                <div className="grid gap-2">
                                    <Label htmlFor="worker_queue">Queue</Label>
                                    <Input
                                        id="worker_queue"
                                        value={laravelForm.data.worker_queue}
                                        onChange={(e) =>
                                            laravelForm.setData(
                                                'worker_queue',
                                                e.target.value,
                                            )
                                        }
                                        disabled={site.worker_enabled}
                                        className="font-mono text-sm"
                                        placeholder="default"
                                    />
                                    <InputError
                                        message={
                                            laravelForm.errors.worker_queue
                                        }
                                    />
                                </div>
                            </div>
                            <div className="grid grid-cols-3 gap-4">
                                <div className="grid gap-2">
                                    <Label htmlFor="worker_tries">Tries</Label>
                                    <Input
                                        id="worker_tries"
                                        type="number"
                                        min={1}
                                        value={laravelForm.data.worker_tries}
                                        onChange={(e) =>
                                            laravelForm.setData(
                                                'worker_tries',
                                                parseInt(e.target.value) || 1,
                                            )
                                        }
                                        disabled={site.worker_enabled}
                                    />
                                    <InputError
                                        message={
                                            laravelForm.errors.worker_tries
                                        }
                                    />
                                </div>
                                <div className="grid gap-2">
                                    <Label htmlFor="worker_timeout">
                                        Timeout (s)
                                    </Label>
                                    <Input
                                        id="worker_timeout"
                                        type="number"
                                        min={0}
                                        value={laravelForm.data.worker_timeout}
                                        onChange={(e) =>
                                            laravelForm.setData(
                                                'worker_timeout',
                                                parseInt(e.target.value) || 0,
                                            )
                                        }
                                        disabled={site.worker_enabled}
                                    />
                                    <InputError
                                        message={
                                            laravelForm.errors.worker_timeout
                                        }
                                    />
                                </div>
                                <div className="grid gap-2">
                                    <Label htmlFor="worker_sleep">
                                        Sleep (s)
                                    </Label>
                                    <Input
                                        id="worker_sleep"
                                        type="number"
                                        min={0}
                                        value={laravelForm.data.worker_sleep}
                                        onChange={(e) =>
                                            laravelForm.setData(
                                                'worker_sleep',
                                                parseInt(e.target.value) || 0,
                                            )
                                        }
                                        disabled={site.worker_enabled}
                                    />
                                    <InputError
                                        message={
                                            laravelForm.errors.worker_sleep
                                        }
                                    />
                                </div>
                            </div>
                            {/* Command Preview */}
                            <div className="rounded-md border border-border bg-zinc-950 px-3 py-2">
                                <p className="font-mono text-xs break-all text-zinc-400">
                                    {commandPreview}
                                </p>
                            </div>
                        </>
                    )}

                    {isNode && (
                        <>
                            <div className="grid gap-2">
                                <Label htmlFor="worker_command">Command</Label>
                                <Input
                                    id="worker_command"
                                    value={nodeForm.data.worker_command}
                                    onChange={(e) =>
                                        nodeForm.setData(
                                            'worker_command',
                                            e.target.value,
                                        )
                                    }
                                    disabled={site.worker_enabled}
                                    className="font-mono text-sm"
                                    placeholder="node worker.js"
                                />
                                <p className="text-xs text-muted-foreground">
                                    e.g., node worker.js, npx ts-node
                                    src/worker.ts
                                </p>
                                <InputError
                                    message={nodeForm.errors.worker_command}
                                />
                            </div>
                            <p className="text-xs text-muted-foreground">
                                Managed by pm2 — auto-restarts on crash.
                            </p>
                        </>
                    )}

                    <div className="flex justify-end">
                        <Button
                            type="submit"
                            variant="outline"
                            size="sm"
                            disabled={
                                site.worker_enabled ||
                                (isLaravel
                                    ? !laravelForm.isDirty
                                    : !nodeForm.isDirty) ||
                                (isLaravel
                                    ? laravelForm.processing
                                    : nodeForm.processing)
                            }
                        >
                            Save Settings
                        </Button>
                    </div>
                </form>

                {/* Scheduler — Laravel only */}
                {isLaravel && (
                    <>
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
                                <Button
                                    variant="outline"
                                    size="sm"
                                    onClick={() =>
                                        router.post(
                                            `${basePath}/scheduler/${site.scheduler_enabled ? 'disable' : 'enable'}`,
                                        )
                                    }
                                >
                                    {site.scheduler_enabled ? (
                                        <Square className="mr-2 h-4 w-4" />
                                    ) : (
                                        <Play className="mr-2 h-4 w-4" />
                                    )}
                                    {site.scheduler_enabled
                                        ? 'Disable'
                                        : 'Enable'}
                                </Button>
                            </div>
                        </div>
                    </>
                )}
            </CardContent>
        </Card>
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
