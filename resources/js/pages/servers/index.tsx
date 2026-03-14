import { Head, Link } from '@inertiajs/react';
import { Plus } from 'lucide-react';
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

type Server = {
    id: number;
    name: string;
    ip: string;
    status: string;
    region: string | null;
    cpu: number | null;
    ram: number | null;
    disk: number | null;
    provider: string | null;
    cpu_usage?: number;
    ram_usage?: number;
};

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Servers', href: '/servers' },
];

export default function ServersIndex({ servers }: { servers: Server[] }) {
    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Servers" />
            <div className="flex h-full flex-1 flex-col gap-6 p-6">
                <div className="flex items-center justify-between">
                    <div>
                        <h1 className="text-2xl font-bold tracking-tight">Servers</h1>
                        <p className="text-sm text-muted-foreground">Manage and monitor your servers.</p>
                    </div>
                    <Button asChild>
                        <Link href="/servers/create">
                            <Plus className="mr-2 h-4 w-4" />
                            Add Server
                        </Link>
                    </Button>
                </div>

                <Card>
                    <CardContent className="p-0">
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead className="w-10">Status</TableHead>
                                    <TableHead>Name</TableHead>
                                    <TableHead>IP Address</TableHead>
                                    <TableHead>Region</TableHead>
                                    <TableHead>Specs</TableHead>
                                    <TableHead className="text-right">CPU%</TableHead>
                                    <TableHead className="text-right">RAM%</TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {servers.length === 0 && (
                                    <TableRow>
                                        <TableCell colSpan={7} className="text-center text-muted-foreground py-8">
                                            No servers yet. Add your first server to get started.
                                        </TableCell>
                                    </TableRow>
                                )}
                                {servers.map((server) => (
                                    <TableRow key={server.id} className="cursor-pointer" onClick={() => window.location.href = `/servers/${server.id}`}>
                                        <TableCell>
                                            <div className={`h-2 w-2 rounded-full ${server.status === 'active' || server.status === 'online' ? 'bg-green-500' : server.status === 'pending' ? 'bg-yellow-500' : 'bg-red-500'}`} />
                                        </TableCell>
                                        <TableCell className="font-medium font-mono">{server.name}</TableCell>
                                        <TableCell className="font-mono text-muted-foreground">{server.ip}</TableCell>
                                        <TableCell className="text-muted-foreground">{server.region ?? '-'}</TableCell>
                                        <TableCell className="text-muted-foreground">
                                            {server.cpu && server.ram ? `${server.cpu} vCPU \u00b7 ${server.ram} GB` : '-'}
                                        </TableCell>
                                        <TableCell className="text-right font-mono">
                                            {server.cpu_usage != null ? `${server.cpu_usage}%` : '-'}
                                        </TableCell>
                                        <TableCell className={`text-right font-mono ${(server.ram_usage ?? 0) > 70 ? 'text-amber-500' : ''}`}>
                                            {server.ram_usage != null ? `${server.ram_usage}%` : '-'}
                                        </TableCell>
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                    </CardContent>
                </Card>
            </div>
        </AppLayout>
    );
}
