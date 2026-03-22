import { Head, Link, router, usePage } from '@inertiajs/react';
import { Database, Globe, Plus, Rocket, Settings, Trash2 } from 'lucide-react';
import { ConfirmModal } from '@/components/confirm-modal';
import { StatusDot } from '@/components/status-dot';
import type { Status } from '@/components/status-dot';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import AppLayout from '@/layouts/app-layout';
import type { BreadcrumbItem } from '@/types';

type Server = {
    id: number;
    name: string;
    ip: string;
    status: string;
};

type Site = {
    id: number;
    domain: string;
    url: string;
    type: string;
    status: string;
    branch: string | null;
    server: Server;
};

type Deployment = {
    id: number;
    commit_hash: string | null;
    branch: string | null;
    status: string;
    deployed_at: string | null;
    created_at: string;
    site: {
        id: number;
        domain: string;
    };
};

type Db = {
    id: number;
    name: string;
    type: string;
    status: string;
    server: Server;
    linked_site: { id: number; domain: string } | null;
};

type Project = {
    id: number;
    name: string;
    description: string | null;
    status: string;
};

const validStatuses = new Set([
    'active',
    'online',
    'pending',
    'failed',
    'offline',
    'inactive',
    'provisioning',
]);

const deployBadgeVariant: Record<
    string,
    'active' | 'failed' | 'pending' | 'inactive'
> = {
    success: 'active',
    failed: 'failed',
    pending: 'pending',
    running: 'pending',
};

function timeAgo(dateString: string): string {
    const now = new Date();
    const date = new Date(dateString);
    const seconds = Math.floor((now.getTime() - date.getTime()) / 1000);

    if (seconds < 60) {
        return `${seconds}s ago`;
    }

    const minutes = Math.floor(seconds / 60);

    if (minutes < 60) {
        return `${minutes}m ago`;
    }

    const hours = Math.floor(minutes / 60);

    if (hours < 24) {
        return `${hours}h ago`;
    }

    const days = Math.floor(hours / 24);

    return `${days}d ago`;
}

export default function ProjectShow({
    project,
    sites,
    recentDeployments,
    databases,
}: {
    project: Project;
    sites: Site[];
    recentDeployments: Deployment[];
    databases: Db[];
}) {
    const { flash } = usePage<{ flash: { message: string | null } }>().props;

    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Projects', href: '/projects' },
        { title: project.name, href: `/projects/${project.id}` },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={project.name} />
            <div className="flex h-full flex-1 flex-col gap-6 p-6">
                <div className="mb-6 flex items-start justify-between border-b border-border pb-6">
                    <div>
                        <div className="flex items-center gap-3">
                            <h1 className="text-3xl font-bold tracking-tight">
                                {project.name}
                            </h1>
                            <Badge variant="outline">{project.status}</Badge>
                        </div>
                        {project.description && (
                            <p className="mt-1 text-sm text-muted-foreground">
                                {project.description}
                            </p>
                        )}
                    </div>
                    <div className="flex items-center gap-2">
                        <Button variant="outline" size="sm" asChild>
                            <Link href={`/projects/${project.id}/edit`}>
                                <Settings className="mr-2 h-4 w-4" />
                                Settings
                            </Link>
                        </Button>
                        <ConfirmModal
                            title="Delete project"
                            description="Sites and databases will be unlinked, not deleted."
                            confirmLabel="Delete project"
                            variant="destructive"
                            trigger={
                                <Button variant="destructive" size="sm">
                                    <Trash2 className="mr-2 h-4 w-4" />
                                    Delete
                                </Button>
                            }
                            onConfirm={() =>
                                router.delete(`/projects/${project.id}`)
                            }
                        />
                    </div>
                </div>

                {flash?.message && (
                    <div className="rounded-md border border-blue-500/30 bg-blue-500/10 p-3 text-sm text-blue-700 dark:text-blue-400">
                        {flash.message}
                    </div>
                )}

                {/* Sites */}
                <Card>
                    <CardHeader className="flex flex-row items-center justify-between">
                        <CardTitle className="flex items-center gap-2 text-base font-semibold">
                            <Globe className="h-4 w-4" />
                            Sites
                        </CardTitle>
                        <Button size="sm" asChild>
                            <Link href={`/projects/${project.id}/sites/new`}>
                                <Plus className="mr-2 h-4 w-4" />
                                Add Site
                            </Link>
                        </Button>
                    </CardHeader>
                    <CardContent className="p-0">
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead className="w-10">
                                        Status
                                    </TableHead>
                                    <TableHead>Domain</TableHead>
                                    <TableHead>Server</TableHead>
                                    <TableHead>Type</TableHead>
                                    <TableHead>Branch</TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {sites.length === 0 && (
                                    <TableRow>
                                        <TableCell
                                            colSpan={5}
                                            className="py-8 text-center text-muted-foreground"
                                        >
                                            No sites yet. Add your first site to
                                            this project.
                                        </TableCell>
                                    </TableRow>
                                )}
                                {sites.map((site) => {
                                    const siteStatus =
                                        site.server?.status === 'offline'
                                            ? 'offline'
                                            : validStatuses.has(site.status)
                                              ? site.status
                                              : 'inactive';

                                    return (
                                        <TableRow
                                            key={site.id}
                                            className="cursor-pointer"
                                            onClick={() =>
                                                router.visit(
                                                    `/projects/${project.id}/sites/${site.id}`,
                                                )
                                            }
                                        >
                                            <TableCell>
                                                <StatusDot
                                                    status={
                                                        siteStatus as Status
                                                    }
                                                />
                                            </TableCell>
                                            <TableCell className="font-medium">
                                                {site.url}
                                            </TableCell>
                                            <TableCell className="font-mono text-muted-foreground">
                                                {site.server.name}
                                            </TableCell>
                                            <TableCell className="text-muted-foreground">
                                                {site.type}
                                            </TableCell>
                                            <TableCell className="font-mono text-muted-foreground">
                                                {site.branch ?? '-'}
                                            </TableCell>
                                        </TableRow>
                                    );
                                })}
                            </TableBody>
                        </Table>
                    </CardContent>
                </Card>

                <div className="grid gap-4 lg:grid-cols-2">
                    {/* Recent Deployments */}
                    <Card className="flex flex-col">
                        <CardHeader className="flex flex-row items-center justify-between">
                            <CardTitle className="flex items-center gap-2 text-base font-semibold">
                                <Rocket className="h-4 w-4" />
                                Recent Deployments
                            </CardTitle>
                        </CardHeader>
                        <CardContent className="flex-1 p-0">
                            {recentDeployments.length === 0 ? (
                                <div className="flex items-center justify-center py-8 text-sm text-muted-foreground">
                                    No deployments yet.
                                </div>
                            ) : (
                                recentDeployments.map((deploy) => (
                                    <div
                                        key={deploy.id}
                                        className="flex cursor-pointer items-center gap-3 border-b border-border px-6 py-3 last:border-0 hover:bg-muted/50"
                                        onClick={() =>
                                            router.visit(
                                                `/projects/${project.id}/sites/${deploy.site.id}/deployments/${deploy.id}`,
                                            )
                                        }
                                    >
                                        <StatusDot
                                            status={
                                                deployBadgeVariant[
                                                    deploy.status
                                                ] ??
                                                (validStatuses.has(
                                                    deploy.status,
                                                )
                                                    ? (deploy.status as Status)
                                                    : 'inactive')
                                            }
                                        />
                                        <div className="min-w-0 flex-1">
                                            <p className="text-sm font-medium">
                                                {deploy.site.domain}
                                            </p>
                                            <p className="font-mono text-xs text-muted-foreground">
                                                {deploy.branch ?? '-'} ·{' '}
                                                {deploy.commit_hash
                                                    ? deploy.commit_hash.substring(
                                                          0,
                                                          7,
                                                      )
                                                    : '-'}
                                            </p>
                                        </div>
                                        <div className="flex items-center gap-2">
                                            <Badge
                                                variant={
                                                    deployBadgeVariant[
                                                        deploy.status
                                                    ] ?? 'inactive'
                                                }
                                            >
                                                {deploy.status}
                                            </Badge>
                                            <span className="text-xs text-muted-foreground">
                                                {timeAgo(
                                                    deploy.deployed_at ??
                                                        deploy.created_at,
                                                )}
                                            </span>
                                        </div>
                                    </div>
                                ))
                            )}
                        </CardContent>
                    </Card>

                    {/* Databases */}
                    <Card className="flex flex-col">
                        <CardHeader className="flex flex-row items-center justify-between">
                            <CardTitle className="flex items-center gap-2 text-base font-semibold">
                                <Database className="h-4 w-4" />
                                Databases
                            </CardTitle>
                            <Button size="sm" variant="outline" asChild>
                                <Link
                                    href={`/projects/${project.id}/databases/create`}
                                >
                                    <Plus className="mr-2 h-4 w-4" />
                                    Add
                                </Link>
                            </Button>
                        </CardHeader>
                        <CardContent className="flex-1 p-0">
                            {databases.length === 0 ? (
                                <div className="flex items-center justify-center py-8 text-sm text-muted-foreground">
                                    No databases yet.
                                </div>
                            ) : (
                                databases.map((db) => {
                                    const dbStatus =
                                        db.server?.status === 'offline'
                                            ? 'offline'
                                            : validStatuses.has(db.status)
                                              ? db.status
                                              : 'inactive';

                                    return (
                                        <div
                                            key={db.id}
                                            className="flex cursor-pointer items-center gap-3 border-b border-border px-6 py-3 last:border-0 hover:bg-muted/50"
                                            onClick={() =>
                                                router.visit(
                                                    `/projects/${project.id}/databases/${db.id}`,
                                                )
                                            }
                                        >
                                            <StatusDot
                                                status={dbStatus as Status}
                                            />
                                            <div className="min-w-0 flex-1">
                                                <p className="font-mono text-sm font-medium">
                                                    {db.name}
                                                </p>
                                                <p className="text-xs text-muted-foreground">
                                                    {db.type} on{' '}
                                                    {db.server.name}
                                                    {db.linked_site && (
                                                        <>
                                                            {' '}
                                                            &middot; linked to{' '}
                                                            <span className="text-blue-400">
                                                                {
                                                                    db
                                                                        .linked_site
                                                                        .domain
                                                                }
                                                            </span>
                                                        </>
                                                    )}
                                                </p>
                                            </div>
                                        </div>
                                    );
                                })
                            )}
                        </CardContent>
                    </Card>
                </div>
            </div>
        </AppLayout>
    );
}
