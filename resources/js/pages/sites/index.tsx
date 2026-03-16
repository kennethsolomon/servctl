import { Head, Link, router } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { StatusDot } from '@/components/status-dot';
import type { Status as DotStatus } from '@/components/status-dot';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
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

type Deployment = {
    id: number;
    status: string;
    deployed_at: string | null;
};

type Server = {
    id: number;
    name: string;
};

type Site = {
    id: number;
    domain: string;
    url: string;
    ssl_status: string;
    type: string;
    status: string;
    branch: string | null;
    server: Server;
    deployments?: Deployment[];
    latest_deployment?: Deployment | null;
};

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Sites', href: '/sites' }];

function formatTimeAgo(dateString: string): string {
    const date = new Date(dateString);
    const now = new Date();
    const seconds = Math.floor((now.getTime() - date.getTime()) / 1000);

    if (seconds < 60) {
        return 'just now';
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

export default function SitesIndex({ sites }: { sites: Site[] }) {
    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Sites" />
            <div className="flex h-full flex-1 flex-col gap-6 p-6">
                <div className="mb-6 flex items-start justify-between border-b border-border pb-6">
                    <div>
                        <h1 className="text-3xl font-bold tracking-tight">
                            Sites
                        </h1>
                        <p className="mt-1 text-sm text-muted-foreground">
                            Manage your deployed sites.
                        </p>
                    </div>
                    <Button asChild>
                        <Link href="/sites/create">
                            <Plus className="mr-2 h-4 w-4" />
                            Create Site
                        </Link>
                    </Button>
                </div>

                <Card>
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
                                    <TableHead>Last Deploy</TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {sites.length === 0 && (
                                    <TableRow>
                                        <TableCell
                                            colSpan={6}
                                            className="py-8 text-center text-muted-foreground"
                                        >
                                            No sites yet. Create your first site
                                            to get started.
                                        </TableCell>
                                    </TableRow>
                                )}
                                {sites.map((site) => {
                                    const lastDeploy =
                                        site.deployments?.[0] ??
                                        site.latest_deployment;
                                    const lastDeployFailed =
                                        lastDeploy?.status === 'failed';

                                    return (
                                        <TableRow
                                            key={site.id}
                                            className="cursor-pointer"
                                            onClick={() =>
                                                router.visit(
                                                    `/sites/${site.id}`,
                                                )
                                            }
                                        >
                                            <TableCell>
                                                <StatusDot
                                                    status={
                                                        ([
                                                            'active',
                                                            'online',
                                                            'pending',
                                                            'provisioning',
                                                            'failed',
                                                            'offline',
                                                            'inactive',
                                                        ].includes(site.status)
                                                            ? site.status
                                                            : 'inactive') as DotStatus
                                                    }
                                                />
                                            </TableCell>
                                            <TableCell className="font-mono font-medium">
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
                                            <TableCell
                                                className={
                                                    lastDeployFailed
                                                        ? 'text-red-500'
                                                        : 'text-muted-foreground'
                                                }
                                            >
                                                {lastDeploy?.deployed_at
                                                    ? formatTimeAgo(
                                                          lastDeploy.deployed_at,
                                                      )
                                                    : '-'}
                                            </TableCell>
                                        </TableRow>
                                    );
                                })}
                            </TableBody>
                        </Table>
                    </CardContent>
                </Card>
            </div>
        </AppLayout>
    );
}
