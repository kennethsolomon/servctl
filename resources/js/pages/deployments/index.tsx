import { Head } from '@inertiajs/react';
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

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Deployments', href: '/deployments' },
];

type Deployment = {
    id: number;
    commit_hash: string | null;
    branch: string | null;
    status: string;
    duration: number | null;
    deployed_at: string | null;
    created_at: string;
    site: {
        id: number;
        domain: string;
        project_id: number | null;
    };
};

type PaginatedData<T> = {
    data: T[];
    current_page: number;
    last_page: number;
    per_page: number;
    total: number;
};

const statusColors: Record<string, string> = {
    success: 'bg-green-500',
    failed: 'bg-red-500',
    pending: 'bg-yellow-500',
    running: 'bg-blue-500',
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

    return date.toLocaleString();
}

function deploymentUrl(deployment: Deployment): string {
    if (deployment.site.project_id) {
        return `/projects/${deployment.site.project_id}/sites/${deployment.site.id}/deployments/${deployment.id}`;
    }

    return '#';
}

export default function DeploymentsIndex({ deployments }: { deployments: PaginatedData<Deployment> }) {
    const items = deployments.data;

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Deployments" />
            <div className="flex h-full flex-1 flex-col gap-6 p-6">
                <div>
                    <h1 className="text-2xl font-bold tracking-tight">Deployments</h1>
                    <p className="text-sm text-muted-foreground">All deployments across your sites.</p>
                </div>

                <Card>
                    <CardContent className="p-0">
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead className="w-10">Status</TableHead>
                                    <TableHead>Site</TableHead>
                                    <TableHead>Commit</TableHead>
                                    <TableHead>Branch</TableHead>
                                    <TableHead>Duration</TableHead>
                                    <TableHead>Deployed At</TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {items.length === 0 ? (
                                    <TableRow>
                                        <TableCell colSpan={6} className="text-center text-muted-foreground py-8">
                                            No deployments yet. Deploy a site to see it here.
                                        </TableCell>
                                    </TableRow>
                                ) : (
                                    items.map((deployment) => (
                                        <TableRow
                                            key={deployment.id}
                                            className="cursor-pointer"
                                            onClick={() => window.location.href = deploymentUrl(deployment)}
                                        >
                                            <TableCell>
                                                <div className={`h-2 w-2 rounded-full ${statusColors[deployment.status] ?? 'bg-gray-500'}`} />
                                            </TableCell>
                                            <TableCell className="font-medium">{deployment.site.domain}</TableCell>
                                            <TableCell className="font-mono text-muted-foreground">
                                                {deployment.commit_hash ? deployment.commit_hash.substring(0, 7) : '-'}
                                            </TableCell>
                                            <TableCell className="font-mono text-muted-foreground">
                                                {deployment.branch ?? '-'}
                                            </TableCell>
                                            <TableCell className="font-mono text-muted-foreground">
                                                {formatDuration(deployment.duration)}
                                            </TableCell>
                                            <TableCell className="text-muted-foreground">
                                                {formatDate(deployment.deployed_at ?? deployment.created_at)}
                                            </TableCell>
                                        </TableRow>
                                    ))
                                )}
                            </TableBody>
                        </Table>
                    </CardContent>
                </Card>

                {deployments.last_page > 1 && (
                    <div className="flex items-center justify-between text-sm text-muted-foreground">
                        <span>Page {deployments.current_page} of {deployments.last_page} ({deployments.total} total)</span>
                    </div>
                )}
            </div>
        </AppLayout>
    );
}
