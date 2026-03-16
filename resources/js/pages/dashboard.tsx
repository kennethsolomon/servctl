import { Head, Link } from '@inertiajs/react';
import { FolderOpen, Globe, Server, ShieldCheck } from 'lucide-react';
import { StatusDot } from '@/components/status-dot';
import type { Status } from '@/components/status-dot';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import AppLayout from '@/layouts/app-layout';
import { dashboard } from '@/routes';
import type { BreadcrumbItem } from '@/types';

const breadcrumbs: BreadcrumbItem[] = [
    {
        title: 'Dashboard',
        href: dashboard(),
    },
];

type StatsCardProps = {
    title: string;
    value: string;
    subtitle: string;
    subtitleColor?: string;
    icon: React.ComponentType<{ className?: string }>;
};

function StatsCard({
    title,
    value,
    subtitle,
    subtitleColor = 'text-muted-foreground',
    icon: Icon,
}: StatsCardProps) {
    return (
        <Card>
            <CardHeader className="flex flex-row items-center justify-between pb-2">
                <CardTitle className="text-sm font-medium text-muted-foreground">
                    {title}
                </CardTitle>
                <Icon className="h-4 w-4 text-muted-foreground" />
            </CardHeader>
            <CardContent>
                <div className="font-mono text-2xl font-bold tracking-tight">
                    {value}
                </div>
                <p className={`text-xs ${subtitleColor}`}>{subtitle}</p>
            </CardContent>
        </Card>
    );
}

type ProjectRow = {
    id: number;
    name: string;
    status: string;
    sites_count: number;
    latest_deployment: {
        status: string;
        deployed_at: string | null;
        created_at: string;
    } | null;
};

type ServerRow = {
    id: number;
    name: string;
    ip: string;
    status: string;
    region: string | null;
    cpu: number | null;
    ram: number | null;
    cpu_usage: number | null;
    ram_usage: number | null;
};

type DeploymentRow = {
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

type DashboardProps = {
    projectCount: number;
    serverCount: number;
    siteCount: number;
    deploymentCount: number;
    uptime: number | null;
    recentProjects: ProjectRow[];
    recentServers: ServerRow[];
    recentDeployments: DeploymentRow[];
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

const deployStatusMap: Record<string, Status> = {
    success: 'active',
    failed: 'failed',
    pending: 'pending',
    running: 'pending',
};

export default function Dashboard({
    projectCount,
    serverCount,
    siteCount,
    uptime,
    recentProjects,
    recentServers,
    recentDeployments,
}: DashboardProps) {
    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Dashboard" />
            <div className="flex h-full flex-1 flex-col gap-6 p-6">
                <div className="mb-6 flex items-start justify-between border-b border-border pb-6">
                    <div>
                        <h1 className="text-3xl font-bold tracking-tight">
                            Dashboard
                        </h1>
                        <p className="mt-1 text-sm text-muted-foreground">
                            Monitor your infrastructure at a glance.
                        </p>
                    </div>
                    <div className="flex items-center gap-2">
                        <Button variant="outline" asChild>
                            <Link href="/projects/create">
                                <FolderOpen className="mr-2 h-4 w-4" />
                                New Project
                            </Link>
                        </Button>
                        <Button asChild>
                            <Link href="/servers/create">
                                <Server className="mr-2 h-4 w-4" />
                                Add Server
                            </Link>
                        </Button>
                    </div>
                </div>

                <div className="grid gap-4 md:grid-cols-2 lg:grid-cols-4">
                    <StatsCard
                        title="Projects"
                        value={String(projectCount)}
                        subtitle={
                            projectCount === 0
                                ? 'No projects yet'
                                : `${projectCount} project${projectCount !== 1 ? 's' : ''}`
                        }
                        subtitleColor={
                            projectCount > 0
                                ? 'text-green-500'
                                : 'text-muted-foreground'
                        }
                        icon={FolderOpen}
                    />
                    <StatsCard
                        title="Servers"
                        value={String(serverCount)}
                        subtitle={
                            serverCount === 0
                                ? 'No servers yet'
                                : `${serverCount} server${serverCount !== 1 ? 's' : ''}`
                        }
                        icon={Server}
                    />
                    <StatsCard
                        title="Sites"
                        value={String(siteCount)}
                        subtitle={
                            siteCount === 0
                                ? 'No sites yet'
                                : `${siteCount} site${siteCount !== 1 ? 's' : ''}`
                        }
                        icon={Globe}
                    />
                    <StatsCard
                        title="Uptime"
                        value={uptime != null ? `${uptime}%` : '-'}
                        subtitle={
                            uptime != null
                                ? 'Based on server status'
                                : 'No data'
                        }
                        subtitleColor={
                            uptime != null && uptime >= 99
                                ? 'text-green-500'
                                : 'text-muted-foreground'
                        }
                        icon={ShieldCheck}
                    />
                </div>

                <div className="grid flex-1 gap-4 lg:grid-cols-3">
                    {/* Projects */}
                    <Card className="flex flex-col">
                        <CardHeader className="flex flex-row items-center justify-between">
                            <CardTitle className="text-base font-semibold">
                                Projects
                            </CardTitle>
                            <Link
                                href="/projects"
                                className="text-sm font-medium text-primary"
                            >
                                View all
                            </Link>
                        </CardHeader>
                        <CardContent className="flex-1 p-0">
                            {recentProjects.length === 0 ? (
                                <div className="flex items-center justify-center py-8 text-sm text-muted-foreground">
                                    No projects yet. Create one to get started.
                                </div>
                            ) : (
                                recentProjects.map((project) => (
                                    <Link
                                        key={project.id}
                                        href={`/projects/${project.id}`}
                                        className="flex items-center gap-3 border-b border-border px-6 py-3 last:border-0 hover:bg-muted/50"
                                    >
                                        {project.latest_deployment ? (
                                            <StatusDot
                                                status={
                                                    deployStatusMap[
                                                        project
                                                            .latest_deployment
                                                            .status
                                                    ] ?? 'inactive'
                                                }
                                            />
                                        ) : (
                                            <StatusDot status="inactive" />
                                        )}
                                        <div className="min-w-0 flex-1">
                                            <p className="text-sm font-medium">
                                                {project.name}
                                            </p>
                                            <p className="text-xs text-muted-foreground">
                                                {project.sites_count} site
                                                {project.sites_count !== 1
                                                    ? 's'
                                                    : ''}
                                            </p>
                                        </div>
                                        {project.latest_deployment && (
                                            <span className="text-xs text-muted-foreground">
                                                {timeAgo(
                                                    project.latest_deployment
                                                        .deployed_at ??
                                                        project
                                                            .latest_deployment
                                                            .created_at,
                                                )}
                                            </span>
                                        )}
                                    </Link>
                                ))
                            )}
                        </CardContent>
                    </Card>

                    {/* Servers */}
                    <Card className="flex flex-col">
                        <CardHeader className="flex flex-row items-center justify-between">
                            <CardTitle className="text-base font-semibold">
                                Servers
                            </CardTitle>
                            <Link
                                href="/servers"
                                className="text-sm font-medium text-primary"
                            >
                                View all
                            </Link>
                        </CardHeader>
                        <CardContent className="flex-1 p-0">
                            {recentServers.length === 0 ? (
                                <div className="flex items-center justify-center py-8 text-sm text-muted-foreground">
                                    No servers yet. Add your first server.
                                </div>
                            ) : (
                                recentServers.map((server) => (
                                    <div
                                        key={server.id}
                                        className="flex items-center gap-3 border-b border-border px-6 py-3 last:border-0"
                                    >
                                        <StatusDot
                                            status={
                                                ([
                                                    'active',
                                                    'online',
                                                    'pending',
                                                    'failed',
                                                    'offline',
                                                    'inactive',
                                                    'provisioning',
                                                ].includes(server.status)
                                                    ? server.status
                                                    : 'inactive') as Status
                                            }
                                        />
                                        <div className="min-w-0 flex-1">
                                            <p className="font-mono text-sm font-medium">
                                                {server.name}
                                            </p>
                                            <p className="text-xs text-muted-foreground">
                                                {server.cpu && server.ram
                                                    ? `${server.cpu} vCPU · ${server.ram} GB`
                                                    : server.ip}
                                                {server.region
                                                    ? ` · ${server.region}`
                                                    : ''}
                                            </p>
                                        </div>
                                        <div className="flex gap-4 text-right">
                                            <div>
                                                <p className="font-mono text-sm font-medium">
                                                    {server.cpu_usage != null
                                                        ? `${server.cpu_usage}%`
                                                        : '-'}
                                                </p>
                                                <p className="text-[11px] text-muted-foreground">
                                                    CPU
                                                </p>
                                            </div>
                                            <div>
                                                <p
                                                    className={`font-mono text-sm font-medium ${(server.ram_usage ?? 0) > 70 ? 'text-amber-500' : ''}`}
                                                >
                                                    {server.ram_usage != null
                                                        ? `${server.ram_usage}%`
                                                        : '-'}
                                                </p>
                                                <p className="text-[11px] text-muted-foreground">
                                                    RAM
                                                </p>
                                            </div>
                                        </div>
                                    </div>
                                ))
                            )}
                        </CardContent>
                    </Card>

                    {/* Recent Deployments */}
                    <Card className="flex flex-col">
                        <CardHeader className="flex flex-row items-center justify-between">
                            <CardTitle className="text-base font-semibold">
                                Recent Deployments
                            </CardTitle>
                            <Link
                                href="/deployments"
                                className="text-sm font-medium text-primary"
                            >
                                View all
                            </Link>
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
                                        className="flex items-center gap-3 border-b border-border px-6 py-3 last:border-0"
                                    >
                                        <StatusDot
                                            status={
                                                deployStatusMap[
                                                    deploy.status
                                                ] ?? 'inactive'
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
                                        <span className="text-xs text-muted-foreground">
                                            {timeAgo(
                                                deploy.deployed_at ??
                                                    deploy.created_at,
                                            )}
                                        </span>
                                    </div>
                                ))
                            )}
                        </CardContent>
                    </Card>
                </div>
            </div>
        </AppLayout>
    );
}
