import { Head, router } from '@inertiajs/react';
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
import {
    actionConfig,
    actionTypeLabels,
    defaultActionConfig,
    resourceTypeLabels,
} from './action-config';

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

function formatTime(dateString: string): string {
    const date = new Date(dateString);
    const now = new Date();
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

    if (days < 7) {
        return `${days}d ago`;
    }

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

export default function ActivityIndex({
    activities,
    filters,
    resourceTypes,
    actionTypes,
}: Props) {
    const hasFilters = filters.resource_type || filters.action;

    function applyFilter(key: string, value: string | null) {
        const params: Record<string, string> = {};

        if (key === 'resource_type') {
            if (value) {
                params.resource_type = value;
            }

            if (filters.action) {
                params.action = filters.action;
            }
        } else {
            if (filters.resource_type) {
                params.resource_type = filters.resource_type;
            }

            if (value) {
                params.action = value;
            }
        }

        router.get('/activity', params, {
            preserveState: true,
            preserveScroll: true,
        });
    }

    function clearFilters() {
        router.get(
            '/activity',
            {},
            { preserveState: true, preserveScroll: true },
        );
    }

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Activity" />
            <div className="flex h-full flex-1 flex-col gap-6 p-6">
                <div className="mb-6 flex items-start justify-between border-b border-border pb-6">
                    <div>
                        <h1 className="text-3xl font-bold tracking-tight">
                            Activity
                        </h1>
                        <p className="mt-1 text-sm text-muted-foreground">
                            Recent activity across your infrastructure.
                        </p>
                    </div>
                </div>

                {/* Filter toolbar */}
                <div className="flex items-center gap-3">
                    <Select
                        value={filters.resource_type ?? ''}
                        onValueChange={(v) =>
                            applyFilter('resource_type', v || null)
                        }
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
                            className="cursor-pointer text-sm text-muted-foreground hover:text-foreground"
                        >
                            Clear filters
                        </button>
                    )}
                </div>

                <Card>
                    <CardHeader className="flex-row items-center justify-between">
                        <CardTitle className="text-base font-semibold">
                            Recent Activity
                        </CardTitle>
                        <span className="rounded-full bg-muted px-2 py-0.5 font-mono text-xs text-muted-foreground">
                            {activities.total}
                        </span>
                    </CardHeader>
                    <CardContent className="p-0">
                        {activities.data.length === 0 ? (
                            <div className="flex flex-col items-center justify-center gap-2 py-12 text-sm text-muted-foreground">
                                {hasFilters ? (
                                    <>
                                        <span>
                                            No activity matches your filters.
                                        </span>
                                        <button
                                            onClick={clearFilters}
                                            className="cursor-pointer text-sm text-blue-500 hover:text-blue-400"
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
                                const config =
                                    actionConfig[entry.action] ??
                                    defaultActionConfig;
                                const Icon = config.icon;
                                const props = entry.properties ?? {};
                                const detail =
                                    props.name ??
                                    props.domain ??
                                    props.ip ??
                                    props.email ??
                                    props.username ??
                                    props.key ??
                                    '';

                                return (
                                    <div
                                        key={entry.id}
                                        className="flex items-center gap-3 border-b border-border px-6 py-3 last:border-0"
                                    >
                                        <div
                                            className={`flex h-8 w-8 shrink-0 items-center justify-center rounded-full ${config.color}`}
                                        >
                                            <Icon className="h-4 w-4" />
                                        </div>
                                        <div className="min-w-0 flex-1">
                                            <p className="text-sm">
                                                <span className="font-medium">
                                                    {config.label}
                                                </span>
                                                {detail && (
                                                    <span className="ml-1.5 font-mono text-muted-foreground">
                                                        {String(detail)}
                                                    </span>
                                                )}
                                            </p>
                                            {Object.keys(props).length > 1 && (
                                                <p className="mt-0.5 text-xs text-muted-foreground">
                                                    {Object.entries(props)
                                                        .filter(
                                                            ([k]) =>
                                                                k !== 'name' &&
                                                                k !==
                                                                    'domain' &&
                                                                k !== 'email' &&
                                                                k !==
                                                                    'username' &&
                                                                k !== 'key',
                                                        )
                                                        .map(
                                                            ([k, v]) =>
                                                                `${k}: ${String(v)}`,
                                                        )
                                                        .join(' · ')}
                                                </p>
                                            )}
                                        </div>
                                        <div className="shrink-0 text-right">
                                            <span className="text-xs text-muted-foreground">
                                                {formatTime(entry.created_at)}
                                            </span>
                                            <p className="text-[10px] text-muted-foreground/50">
                                                {formatDate(entry.created_at)}
                                            </p>
                                        </div>
                                    </div>
                                );
                            })
                        )}

                        {/* Pagination */}
                        {activities.last_page > 1 && (
                            <div className="flex items-center justify-between border-t border-border px-6 py-3">
                                <Button
                                    variant="outline"
                                    size="sm"
                                    disabled={!activities.prev_page_url}
                                    onClick={() =>
                                        activities.prev_page_url &&
                                        router.get(
                                            activities.prev_page_url,
                                            {},
                                            { preserveState: true },
                                        )
                                    }
                                >
                                    Previous
                                </Button>
                                <span className="text-sm text-muted-foreground">
                                    Page {activities.current_page} of{' '}
                                    {activities.last_page}
                                </span>
                                <Button
                                    variant="outline"
                                    size="sm"
                                    disabled={!activities.next_page_url}
                                    onClick={() =>
                                        activities.next_page_url &&
                                        router.get(
                                            activities.next_page_url,
                                            {},
                                            { preserveState: true },
                                        )
                                    }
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
