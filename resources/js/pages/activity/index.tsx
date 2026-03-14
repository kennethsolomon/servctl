import { Head, router } from '@inertiajs/react';
import {
    Activity,
    CheckCircle,
    Cloud,
    Cog,
    Database,
    FolderOpen,
    Forward,
    Github,
    Globe,
    HardDrive,
    Inbox,
    Key,
    Link,
    Mail,
    Play,
    RefreshCw,
    Rocket,
    RotateCcw,
    Server,
    Settings,
    Shield,
    ShieldCheck,
    Trash2,
    Unlink,
    UserMinus,
    UserPlus,
    Variable,
    Wifi,
} from 'lucide-react';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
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

type PaginatedData = {
    data: ActivityEntry[];
    current_page: number;
    last_page: number;
    total: number;
    links: {
        url: string | null;
        label: string;
        active: boolean;
    }[];
    prev_page_url: string | null;
    next_page_url: string | null;
};

const actionConfig: Record<string, { icon: typeof Activity; label: string; color: string }> = {
    // Project
    'project.created': { icon: FolderOpen, label: 'Project created', color: 'text-green-500 bg-green-500/10' },
    'project.updated': { icon: FolderOpen, label: 'Project updated', color: 'text-blue-500 bg-blue-500/10' },
    'project.deleted': { icon: Trash2, label: 'Project deleted', color: 'text-red-500 bg-red-500/10' },
    // Server
    'server.created': { icon: Server, label: 'Server added', color: 'text-green-500 bg-green-500/10' },
    'server.updated': { icon: Server, label: 'Server updated', color: 'text-blue-500 bg-blue-500/10' },
    'server.deleted': { icon: Trash2, label: 'Server deleted', color: 'text-red-500 bg-red-500/10' },
    'server.connection_tested': { icon: Wifi, label: 'Connection tested', color: 'text-blue-500 bg-blue-500/10' },
    'server.bootstrap_started': { icon: Play, label: 'Bootstrap started', color: 'text-purple-500 bg-purple-500/10' },
    // Site
    'site.created': { icon: Globe, label: 'Site created', color: 'text-green-500 bg-green-500/10' },
    'site.updated': { icon: Settings, label: 'Site updated', color: 'text-blue-500 bg-blue-500/10' },
    'site.deleted': { icon: Trash2, label: 'Site deleted', color: 'text-red-500 bg-red-500/10' },
    'site.deployed': { icon: Rocket, label: 'Deployment started', color: 'text-blue-500 bg-blue-500/10' },
    'site.rollback': { icon: RotateCcw, label: 'Rollback triggered', color: 'text-amber-500 bg-amber-500/10' },
    'site.ssl_requested': { icon: ShieldCheck, label: 'SSL requested', color: 'text-blue-500 bg-blue-500/10' },
    'site.provisioned': { icon: CheckCircle, label: 'Site provisioned', color: 'text-green-500 bg-green-500/10' },
    // Deployment
    'deployment.created': { icon: Rocket, label: 'Deployment created', color: 'text-green-500 bg-green-500/10' },
    'deployment.updated': { icon: Rocket, label: 'Deployment updated', color: 'text-blue-500 bg-blue-500/10' },
    'deployment.deleted': { icon: Trash2, label: 'Deployment deleted', color: 'text-red-500 bg-red-500/10' },
    // Database
    'database.created': { icon: Database, label: 'Database created', color: 'text-green-500 bg-green-500/10' },
    'database.updated': { icon: Database, label: 'Database updated', color: 'text-blue-500 bg-blue-500/10' },
    'database.deleted': { icon: Trash2, label: 'Database deleted', color: 'text-red-500 bg-red-500/10' },
    'database.backup_started': { icon: HardDrive, label: 'Backup started', color: 'text-purple-500 bg-purple-500/10' },
    'database.restore_started': { icon: RotateCcw, label: 'Restore started', color: 'text-purple-500 bg-purple-500/10' },
    'database.linked_to_site': { icon: Link, label: 'Database linked', color: 'text-blue-500 bg-blue-500/10' },
    'database.unlinked_from_site': { icon: Unlink, label: 'Database unlinked', color: 'text-amber-500 bg-amber-500/10' },
    // Database User
    'database_user.created': { icon: UserPlus, label: 'DB user created', color: 'text-green-500 bg-green-500/10' },
    'database_user.updated': { icon: UserPlus, label: 'DB user updated', color: 'text-blue-500 bg-blue-500/10' },
    'database_user.deleted': { icon: UserMinus, label: 'DB user deleted', color: 'text-red-500 bg-red-500/10' },
    'database_user.password_reset': { icon: Key, label: 'Password reset', color: 'text-amber-500 bg-amber-500/10' },
    // Database Backup
    'database_backup.created': { icon: HardDrive, label: 'Backup created', color: 'text-green-500 bg-green-500/10' },
    'database_backup.deleted': { icon: Trash2, label: 'Backup deleted', color: 'text-red-500 bg-red-500/10' },
    // Mail Domain
    'mail_domain.created': { icon: Mail, label: 'Mail domain added', color: 'text-green-500 bg-green-500/10' },
    'mail_domain.updated': { icon: Mail, label: 'Mail domain updated', color: 'text-blue-500 bg-blue-500/10' },
    'mail_domain.deleted': { icon: Trash2, label: 'Mail domain deleted', color: 'text-red-500 bg-red-500/10' },
    'mail_domain.dns_verified': { icon: CheckCircle, label: 'DNS verified', color: 'text-green-500 bg-green-500/10' },
    'mail_domain.dkim_regenerated': { icon: RefreshCw, label: 'DKIM regenerated', color: 'text-amber-500 bg-amber-500/10' },
    'mail_domain.mode_changed': { icon: Settings, label: 'Mail mode changed', color: 'text-amber-500 bg-amber-500/10' },
    'mail_domain.spam_filtering_toggled': { icon: Shield, label: 'Spam filtering toggled', color: 'text-amber-500 bg-amber-500/10' },
    'mail_domain.webmail_toggled': { icon: Globe, label: 'Webmail toggled', color: 'text-amber-500 bg-amber-500/10' },
    // Mailbox
    'mailbox.created': { icon: Inbox, label: 'Mailbox created', color: 'text-green-500 bg-green-500/10' },
    'mailbox.updated': { icon: Inbox, label: 'Mailbox updated', color: 'text-blue-500 bg-blue-500/10' },
    'mailbox.deleted': { icon: Trash2, label: 'Mailbox deleted', color: 'text-red-500 bg-red-500/10' },
    // Mail Alias
    'mail_alias.created': { icon: Forward, label: 'Alias created', color: 'text-green-500 bg-green-500/10' },
    'mail_alias.deleted': { icon: Trash2, label: 'Alias deleted', color: 'text-red-500 bg-red-500/10' },
    // Provider Credential
    'provider_credential.created': { icon: Cloud, label: 'Provider added', color: 'text-green-500 bg-green-500/10' },
    'provider_credential.deleted': { icon: Trash2, label: 'Provider removed', color: 'text-red-500 bg-red-500/10' },
    // Source Provider
    'source_provider.created': { icon: Github, label: 'Provider connected', color: 'text-green-500 bg-green-500/10' },
    'source_provider.updated': { icon: Github, label: 'Provider updated', color: 'text-blue-500 bg-blue-500/10' },
    'source_provider.deleted': { icon: Trash2, label: 'Provider disconnected', color: 'text-red-500 bg-red-500/10' },
    'source_provider.connected': { icon: Github, label: 'GitHub connected', color: 'text-green-500 bg-green-500/10' },
    // Environment Variable
    'environment_variable.created': { icon: Variable, label: 'Env var added', color: 'text-green-500 bg-green-500/10' },
    'environment_variable.updated': { icon: Variable, label: 'Env var updated', color: 'text-blue-500 bg-blue-500/10' },
    'environment_variable.deleted': { icon: Trash2, label: 'Env var deleted', color: 'text-red-500 bg-red-500/10' },
    // Site Domain
    'site_domain.created': { icon: Globe, label: 'Domain added', color: 'text-green-500 bg-green-500/10' },
    'site_domain.deleted': { icon: Trash2, label: 'Domain removed', color: 'text-red-500 bg-red-500/10' },
    // Service
    'service.created': { icon: Cog, label: 'Service added', color: 'text-green-500 bg-green-500/10' },
    'service.updated': { icon: Cog, label: 'Service updated', color: 'text-blue-500 bg-blue-500/10' },
    'service.deleted': { icon: Trash2, label: 'Service removed', color: 'text-red-500 bg-red-500/10' },
};

const resourceTypeLabels: Record<string, string> = {
    project: 'Project',
    server: 'Server',
    site: 'Site',
    deployment: 'Deployment',
    database: 'Database',
    database_user: 'Database User',
    database_backup: 'Database Backup',
    mail_domain: 'Mail Domain',
    mailbox: 'Mailbox',
    mail_alias: 'Mail Alias',
    source_provider: 'Source Provider',
    provider_credential: 'Provider',
    environment_variable: 'Env Variable',
    site_domain: 'Site Domain',
    service: 'Service',
};

const actionTypeLabels: Record<string, string> = {
    created: 'Created',
    updated: 'Updated',
    deleted: 'Deleted',
    deployed: 'Deployed',
    rollback: 'Rollback',
    connection_tested: 'Connection Tested',
    bootstrap_started: 'Bootstrap Started',
    ssl_requested: 'SSL Requested',
    provisioned: 'Provisioned',
    backup_started: 'Backup Started',
    restore_started: 'Restore Started',
    linked_to_site: 'Linked to Site',
    unlinked_from_site: 'Unlinked from Site',
    password_reset: 'Password Reset',
    dns_verified: 'DNS Verified',
    dkim_regenerated: 'DKIM Regenerated',
    mode_changed: 'Mode Changed',
    spam_filtering_toggled: 'Spam Toggled',
    webmail_toggled: 'Webmail Toggled',
    connected: 'Connected',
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

type Props = {
    activities: PaginatedData;
    filters: {
        resource_type: string | null;
        action: string | null;
    };
    resourceTypes: string[];
    actionTypes: string[];
};

export default function ActivityIndex({ activities, filters, resourceTypes, actionTypes }: Props) {
    const hasFilters = filters.resource_type || filters.action;

    function applyFilter(key: string, value: string | null) {
        const params: Record<string, string> = {};
        if (key === 'resource_type') {
            if (value) params.resource_type = value;
            if (filters.action) params.action = filters.action;
        } else {
            if (filters.resource_type) params.resource_type = filters.resource_type;
            if (value) params.action = value;
        }
        router.get('/activity', params, { preserveState: true, preserveScroll: true });
    }

    function clearFilters() {
        router.get('/activity', {}, { preserveState: true, preserveScroll: true });
    }

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Activity" />
            <div className="flex h-full flex-1 flex-col gap-6 p-6">
                <div>
                    <h1 className="text-2xl font-bold tracking-tight">Activity</h1>
                    <p className="text-sm text-muted-foreground">Recent activity across your infrastructure.</p>
                </div>

                {/* Filter toolbar */}
                <div className="flex items-center gap-3">
                    <Select
                        value={filters.resource_type ?? ''}
                        onValueChange={(v) => applyFilter('resource_type', v || null)}
                    >
                        <SelectTrigger className="w-[180px]">
                            <SelectValue placeholder="All Resources" />
                        </SelectTrigger>
                        <SelectContent>
                            {resourceTypes.map((type) => (
                                <SelectItem key={type} value={type}>
                                    {resourceTypeLabels[type] ?? type}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>

                    <Select
                        value={filters.action ?? ''}
                        onValueChange={(v) => applyFilter('action', v || null)}
                    >
                        <SelectTrigger className="w-[180px]">
                            <SelectValue placeholder="All Actions" />
                        </SelectTrigger>
                        <SelectContent>
                            {actionTypes.map((type) => (
                                <SelectItem key={type} value={type}>
                                    {actionTypeLabels[type] ?? type}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>

                    {hasFilters && (
                        <button
                            onClick={clearFilters}
                            className="text-sm text-muted-foreground hover:text-foreground cursor-pointer"
                        >
                            Clear filters
                        </button>
                    )}
                </div>

                <Card>
                    <CardHeader className="flex-row items-center justify-between">
                        <CardTitle className="text-base font-semibold">Recent Activity</CardTitle>
                        <span className="text-xs text-muted-foreground bg-muted px-2 py-0.5 rounded-full font-mono">
                            {activities.total}
                        </span>
                    </CardHeader>
                    <CardContent className="p-0">
                        {activities.data.length === 0 ? (
                            <div className="flex flex-col items-center justify-center py-12 text-sm text-muted-foreground gap-2">
                                {hasFilters ? (
                                    <>
                                        <span>No activity matches your filters.</span>
                                        <button
                                            onClick={clearFilters}
                                            className="text-sm text-blue-500 hover:text-blue-400 cursor-pointer"
                                        >
                                            Clear filters
                                        </button>
                                    </>
                                ) : (
                                    'No activity yet. Actions like creating servers, deploying sites, and managing databases will appear here.'
                                )}
                            </div>
                        ) : (
                            activities.data.map((entry) => {
                                const config = actionConfig[entry.action] ?? {
                                    icon: Activity,
                                    label: entry.action,
                                    color: 'text-muted-foreground bg-muted',
                                };
                                const Icon = config.icon;
                                const props = entry.properties ?? {};
                                const detail = props.name ?? props.domain ?? props.ip ?? props.email ?? props.username ?? props.key ?? '';

                                return (
                                    <div key={entry.id} className="flex items-center gap-3 border-b border-border px-6 py-3 last:border-0">
                                        <div className={`flex h-8 w-8 shrink-0 items-center justify-center rounded-full ${config.color}`}>
                                            <Icon className="h-4 w-4" />
                                        </div>
                                        <div className="flex-1 min-w-0">
                                            <p className="text-sm">
                                                <span className="font-medium">{config.label}</span>
                                                {detail && (
                                                    <span className="ml-1.5 font-mono text-muted-foreground">{String(detail)}</span>
                                                )}
                                            </p>
                                            {Object.keys(props).length > 1 && (
                                                <p className="text-xs text-muted-foreground mt-0.5">
                                                    {Object.entries(props)
                                                        .filter(([k]) => k !== 'name' && k !== 'domain' && k !== 'email' && k !== 'username' && k !== 'key')
                                                        .map(([k, v]) => `${k}: ${String(v)}`)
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

                        {/* Pagination */}
                        {activities.last_page > 1 && (
                            <div className="flex items-center justify-between px-6 py-3 border-t border-border">
                                <Button
                                    variant="outline"
                                    size="sm"
                                    disabled={!activities.prev_page_url}
                                    onClick={() => activities.prev_page_url && router.get(activities.prev_page_url, {}, { preserveState: true })}
                                >
                                    Previous
                                </Button>
                                <span className="text-sm text-muted-foreground">
                                    Page {activities.current_page} of {activities.last_page}
                                </span>
                                <Button
                                    variant="outline"
                                    size="sm"
                                    disabled={!activities.next_page_url}
                                    onClick={() => activities.next_page_url && router.get(activities.next_page_url, {}, { preserveState: true })}
                                >
                                    Next
                                </Button>
                            </div>
                        )}
                    </CardContent>
                </Card>
            </div>
        </AppLayout>
    );
}
