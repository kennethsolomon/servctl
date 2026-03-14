import { Head } from '@inertiajs/react';
import {
    Activity,
    Database,
    FolderOpen,
    Globe,
    Rocket,
    RotateCcw,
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
    properties: Record<string, string> | null;
    created_at: string;
    subject: {
        id: number;
        name?: string;
        domain?: string;
    } | null;
};

const actionConfig: Record<string, { icon: typeof Activity; label: string; color: string }> = {
    'server.created': { icon: Server, label: 'Server added', color: 'text-green-500 bg-green-500/10' },
    'server.deleted': { icon: Trash2, label: 'Server deleted', color: 'text-red-500 bg-red-500/10' },
    'project.created': { icon: FolderOpen, label: 'Project created', color: 'text-blue-500 bg-blue-500/10' },
    'project.deleted': { icon: Trash2, label: 'Project deleted', color: 'text-red-500 bg-red-500/10' },
    'site.created': { icon: Globe, label: 'Site created', color: 'text-green-500 bg-green-500/10' },
    'site.deployed': { icon: Rocket, label: 'Deployment started', color: 'text-blue-500 bg-blue-500/10' },
    'site.rollback': { icon: RotateCcw, label: 'Rollback triggered', color: 'text-amber-500 bg-amber-500/10' },
    'database.created': { icon: Database, label: 'Database created', color: 'text-green-500 bg-green-500/10' },
    'database.deleted': { icon: Trash2, label: 'Database deleted', color: 'text-red-500 bg-red-500/10' },
};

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

function formatDate(dateString: string): string {
    return new Date(dateString).toLocaleString();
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
                            <div className="flex items-center justify-center py-12 text-sm text-muted-foreground">
                                No activity yet. Actions like creating servers, deploying sites, and managing databases will appear here.
                            </div>
                        ) : (
                            activities.map((entry) => {
                                const config = actionConfig[entry.action] ?? {
                                    icon: Activity,
                                    label: entry.action,
                                    color: 'text-muted-foreground bg-muted',
                                };
                                const Icon = config.icon;
                                const props = entry.properties ?? {};
                                const detail = props.name ?? props.domain ?? props.ip ?? '';

                                return (
                                    <div key={entry.id} className="flex items-center gap-3 border-b border-border px-6 py-3 last:border-0">
                                        <div className={`flex h-8 w-8 shrink-0 items-center justify-center rounded-full ${config.color}`}>
                                            <Icon className="h-4 w-4" />
                                        </div>
                                        <div className="flex-1 min-w-0">
                                            <p className="text-sm">
                                                <span className="font-medium">{config.label}</span>
                                                {detail && (
                                                    <span className="ml-1.5 font-mono text-muted-foreground">{detail}</span>
                                                )}
                                            </p>
                                            {Object.keys(props).length > 1 && (
                                                <p className="text-xs text-muted-foreground mt-0.5">
                                                    {Object.entries(props)
                                                        .filter(([k]) => k !== 'name' && k !== 'domain')
                                                        .map(([k, v]) => `${k}: ${v}`)
                                                        .join(' · ')}
                                                </p>
                                            )}
                                        </div>
                                        <div className="text-right shrink-0">
                                            <span className="text-xs text-muted-foreground">{formatTime(entry.created_at)}</span>
                                            <p className="text-[10px] text-muted-foreground/50">{formatDate(entry.created_at)}</p>
                                        </div>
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
