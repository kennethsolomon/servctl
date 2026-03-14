import { Head } from '@inertiajs/react';
import {
    Activity,
    Globe,
    HardDrive,
    Key,
    Rocket,
    Server,
    Trash2,
} from 'lucide-react';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import AppLayout from '@/layouts/app-layout';
import type { BreadcrumbItem } from '@/types';

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Activity', href: '/activity' },
];

type ActivityEntry = {
    id: number;
    action: string;
    subject_type: string | null;
    subject_id: number | null;
    properties: Record<string, unknown> | null;
    created_at: string;
    subject: {
        id: number;
        name?: string;
        domain?: string;
    } | null;
};

const actionIcons: Record<string, typeof Activity> = {
    created: Rocket,
    deleted: Trash2,
    deployed: Rocket,
    bootstrapped: Server,
    connected: Key,
};

function getIcon(action: string) {
    return actionIcons[action] ?? Activity;
}

function getSubjectLabel(entry: ActivityEntry): string {
    if (!entry.subject) return '';
    if (entry.subject.name) return entry.subject.name;
    if (entry.subject.domain) return entry.subject.domain;
    return `#${entry.subject.id}`;
}

function getSubjectHref(entry: ActivityEntry): string | null {
    if (!entry.subject_type || !entry.subject_id) return null;
    const type = entry.subject_type.split('\\').pop()?.toLowerCase();
    switch (type) {
        case 'server': return `/servers/${entry.subject_id}`;
        case 'site': return `/sites/${entry.subject_id}`;
        case 'deployment': return null;
        case 'database': return `/databases`;
        default: return null;
    }
}

function getSubjectIcon(subjectType: string | null) {
    if (!subjectType) return Activity;
    const type = subjectType.split('\\').pop()?.toLowerCase();
    switch (type) {
        case 'server': return Server;
        case 'site': return Globe;
        case 'deployment': return Rocket;
        case 'database': return HardDrive;
        default: return Activity;
    }
}

function formatTime(dateString: string): string {
    const date = new Date(dateString);
    const now = new Date();
    const seconds = Math.floor((now.getTime() - date.getTime()) / 1000);
    if (seconds < 60) return `${seconds}s ago`;
    const minutes = Math.floor(seconds / 60);
    if (minutes < 60) return `${minutes}m ago`;
    const hours = Math.floor(minutes / 60);
    if (hours < 24) return `${hours}h ago`;
    const days = Math.floor(hours / 24);
    if (days < 7) return `${days}d ago`;
    return date.toLocaleDateString();
}

export default function ActivityIndex({ activities }: { activities: ActivityEntry[] }) {
    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Activity" />
            <div className="flex h-full flex-1 flex-col gap-6 p-6">
                <div>
                    <h1 className="text-2xl font-bold tracking-tight">Activity</h1>
                    <p className="text-sm text-muted-foreground">Recent activity across your infrastructure.</p>
                </div>

                <Card>
                    <CardHeader>
                        <CardTitle className="text-base font-semibold">Recent Activity</CardTitle>
                    </CardHeader>
                    <CardContent className="p-0">
                        {activities.length === 0 ? (
                            <div className="flex items-center justify-center py-8 text-sm text-muted-foreground">
                                No activity yet.
                            </div>
                        ) : (
                            activities.map((entry) => {
                                const Icon = getIcon(entry.action);
                                const SubjectIcon = getSubjectIcon(entry.subject_type);
                                const subjectLabel = getSubjectLabel(entry);
                                const subjectHref = getSubjectHref(entry);

                                return (
                                    <div key={entry.id} className="flex items-center gap-3 border-b border-border px-6 py-3 last:border-0">
                                        <div className="flex h-8 w-8 items-center justify-center rounded-full bg-muted">
                                            <Icon className="h-4 w-4 text-muted-foreground" />
                                        </div>
                                        <div className="flex-1 min-w-0">
                                            <p className="text-sm">
                                                <span className="font-medium capitalize">{entry.action}</span>
                                                {entry.subject_type && (
                                                    <span className="text-muted-foreground">
                                                        {' '}{entry.subject_type.split('\\').pop()?.toLowerCase()}
                                                    </span>
                                                )}
                                                {subjectLabel && (
                                                    subjectHref ? (
                                                        <a href={subjectHref} className="ml-1 font-medium text-primary hover:underline">
                                                            {subjectLabel}
                                                        </a>
                                                    ) : (
                                                        <span className="ml-1 font-mono text-muted-foreground">{subjectLabel}</span>
                                                    )
                                                )}
                                            </p>
                                        </div>
                                        <span className="text-xs text-muted-foreground whitespace-nowrap">
                                            {formatTime(entry.created_at)}
                                        </span>
                                    </div>
                                );
                            })
                        )}
                    </CardContent>
                </Card>
            </div>
        </AppLayout>
    );
}
