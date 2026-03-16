import { Head, Link } from '@inertiajs/react';
import { FolderOpen, Plus } from 'lucide-react';
import { StatusDot } from '@/components/status-dot';
import type { Status } from '@/components/status-dot';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import AppLayout from '@/layouts/app-layout';
import type { BreadcrumbItem } from '@/types';

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Projects', href: '/projects' },
];

type LatestDeployment = {
    status: string;
    deployed_at: string | null;
    created_at: string;
};

type Project = {
    id: number;
    name: string;
    description: string | null;
    repository: string | null;
    status: string;
    sites_count: number;
    databases_count: number;
    latest_deployment: LatestDeployment | null;
    created_at: string;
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

export default function ProjectsIndex({ projects }: { projects: Project[] }) {
    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Projects" />
            <div className="flex h-full flex-1 flex-col gap-6 p-6">
                <div className="mb-6 flex items-start justify-between border-b border-border pb-6">
                    <div>
                        <h1 className="text-3xl font-bold tracking-tight">
                            Projects
                        </h1>
                        <p className="mt-1 text-sm text-muted-foreground">
                            Manage your applications and their resources.
                        </p>
                    </div>
                    <Button asChild>
                        <Link href="/projects/create">
                            <Plus className="mr-2 h-4 w-4" />
                            New Project
                        </Link>
                    </Button>
                </div>

                {projects.length === 0 ? (
                    <Card className="flex flex-col items-center justify-center py-16">
                        <CardContent className="text-center">
                            <FolderOpen className="mx-auto h-12 w-12 text-muted-foreground/50" />
                            <h3 className="mt-4 text-lg font-semibold">
                                No projects yet
                            </h3>
                            <p className="mt-2 text-sm text-muted-foreground">
                                Create your first project to start deploying
                                applications.
                            </p>
                            <Button asChild className="mt-4">
                                <Link href="/projects/create">
                                    <Plus className="mr-2 h-4 w-4" />
                                    New Project
                                </Link>
                            </Button>
                        </CardContent>
                    </Card>
                ) : (
                    <div className="grid gap-4 md:grid-cols-2 lg:grid-cols-3">
                        {projects.map((project) => (
                            <Link
                                key={project.id}
                                href={`/projects/${project.id}`}
                                className="block"
                            >
                                <Card className="h-full transition-colors hover:border-primary/50">
                                    <CardContent className="p-5">
                                        <div className="flex items-start justify-between">
                                            <div className="min-w-0 flex-1">
                                                <h3 className="truncate text-base font-semibold">
                                                    {project.name}
                                                </h3>
                                                {project.description && (
                                                    <p className="mt-1 line-clamp-2 text-sm text-muted-foreground">
                                                        {project.description}
                                                    </p>
                                                )}
                                            </div>
                                            {project.latest_deployment && (
                                                <StatusDot
                                                    status={
                                                        deployStatusMap[
                                                            project
                                                                .latest_deployment
                                                                .status
                                                        ] ?? 'inactive'
                                                    }
                                                    className="mt-1 ml-3 shrink-0"
                                                />
                                            )}
                                        </div>

                                        <div className="mt-4 flex items-center gap-4 text-xs text-muted-foreground">
                                            <span>
                                                {project.sites_count} site
                                                {project.sites_count !== 1
                                                    ? 's'
                                                    : ''}
                                            </span>
                                            <span>
                                                {project.databases_count} db
                                                {project.databases_count !== 1
                                                    ? 's'
                                                    : ''}
                                            </span>
                                            {project.latest_deployment && (
                                                <span className="ml-auto">
                                                    {timeAgo(
                                                        project
                                                            .latest_deployment
                                                            .deployed_at ??
                                                            project
                                                                .latest_deployment
                                                                .created_at,
                                                    )}
                                                </span>
                                            )}
                                        </div>

                                        {project.repository && (
                                            <p className="mt-2 truncate font-mono text-xs text-muted-foreground">
                                                {project.repository.replace(
                                                    /^https?:\/\//,
                                                    '',
                                                )}
                                            </p>
                                        )}
                                    </CardContent>
                                </Card>
                            </Link>
                        ))}
                    </div>
                )}
            </div>
        </AppLayout>
    );
}
