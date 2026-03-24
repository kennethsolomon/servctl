import { Head, Link } from '@inertiajs/react';
import { CheckCircle2, XCircle, Clock, Activity } from 'lucide-react';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import type { BreadcrumbItem } from '@/types';

type Project = { id: number; name: string };
type Site = { id: number; domain: string };

type ActivityEntry = {
    id: number;
    action: string;
    subject_type: string | null;
    subject_id: number | null;
    properties: Record<string, unknown>;
    created_at: string;
};

type PaginatedActivities = {
    data: ActivityEntry[];
    next_page_url: string | null;
    prev_page_url: string | null;
    current_page: number;
    last_page: number;
};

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

    if (days < 30) {
        return `${days}d ago`;
    }

    return date.toLocaleDateString();
}

function actionIcon(action: string) {
    if (action.includes('failed') || action.includes('deleted')) {
        return <XCircle className="h-4 w-4 text-red-400" />;
    }

    if (
        action.includes('created') ||
        action.includes('deployed') ||
        action.includes('success')
    ) {
        return <CheckCircle2 className="h-4 w-4 text-green-400" />;
    }

    return <Clock className="h-4 w-4 text-muted-foreground" />;
}

function formatAction(action: string): string {
    return action
        .replace(/\./g, ' ')
        .replace(/_/g, ' ')
        .replace(/\b\w/g, (c) => c.toUpperCase());
}

export default function SiteActivity({
    project,
    site,
    activities,
}: {
    project: Project;
    site: Site;
    activities: PaginatedActivities;
}) {
    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Projects', href: '/projects' },
        { title: project.name, href: `/projects/${project.id}` },
        {
            title: site.domain,
            href: `/projects/${project.id}/sites/${site.id}`,
        },
        {
            title: 'Activity',
            href: `/projects/${project.id}/sites/${site.id}/activity`,
        },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={`Activity — ${site.domain}`} />
            <div className="flex h-full flex-1 flex-col gap-6 p-6">
                <div className="mb-2 flex items-start justify-between border-b border-border pb-4">
                    <div className="flex items-center gap-3">
                        <Activity className="h-5 w-5 text-muted-foreground" />
                        <div>
                            <h1 className="text-3xl font-bold tracking-tight">
                                Activity
                            </h1>
                            <p className="mt-1 text-xs text-muted-foreground">
                                {site.domain}
                            </p>
                        </div>
                    </div>
                </div>

                <div className="space-y-1">
                    {activities.data.length === 0 && (
                        <div className="py-12 text-center text-sm text-muted-foreground">
                            No activity recorded yet.
                        </div>
                    )}

                    {activities.data.map((entry) => (
                        <div
                            key={entry.id}
                            className="flex items-start gap-3 rounded-lg px-4 py-3 transition-colors hover:bg-muted/30"
                        >
                            <div className="mt-0.5">
                                {actionIcon(entry.action)}
                            </div>
                            <div className="min-w-0 flex-1">
                                <div className="text-sm font-medium">
                                    {formatAction(entry.action)}
                                </div>
                                {entry.properties &&
                                    Object.keys(entry.properties).length >
                                        0 && (
                                        <div className="mt-0.5 text-xs text-muted-foreground">
                                            {Object.entries(
                                                entry.properties,
                                            ).map(([key, value]) => (
                                                <span
                                                    key={key}
                                                    className="mr-3"
                                                >
                                                    {key}:{' '}
                                                    <span className="font-mono">
                                                        {String(value)}
                                                    </span>
                                                </span>
                                            ))}
                                        </div>
                                    )}
                            </div>
                            <span className="shrink-0 text-xs text-muted-foreground">
                                {formatTimeAgo(entry.created_at)}
                            </span>
                        </div>
                    ))}
                </div>

                {/* Pagination */}
                {activities.last_page > 1 && (
                    <div className="flex items-center justify-center gap-2 pt-4">
                        {activities.prev_page_url && (
                            <Button variant="outline" size="sm" asChild>
                                <Link href={activities.prev_page_url}>
                                    Previous
                                </Link>
                            </Button>
                        )}
                        <span className="text-xs text-muted-foreground">
                            Page {activities.current_page} of{' '}
                            {activities.last_page}
                        </span>
                        {activities.next_page_url && (
                            <Button variant="outline" size="sm" asChild>
                                <Link href={activities.next_page_url}>
                                    Next
                                </Link>
                            </Button>
                        )}
                    </div>
                )}
            </div>
        </AppLayout>
    );
}
