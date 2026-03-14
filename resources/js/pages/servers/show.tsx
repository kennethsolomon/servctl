import { Head, Link, router } from '@inertiajs/react';
import { Cpu, HardDrive, MemoryStick, RotateCw, Trash2 } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Progress } from '@/components/ui/progress';
import AppLayout from '@/layouts/app-layout';
import type { BreadcrumbItem } from '@/types';

type Site = {
    id: number;
    domain: string;
    status: string;
};

type Service = {
    id: number;
    name: string;
    type: string;
    status: string;
};

type Server = {
    id: number;
    name: string;
    ip: string;
    ssh_port: number;
    ssh_user: string;
    status: string;
    os: string | null;
    cpu: number | null;
    ram: number | null;
    disk: number | null;
    provider: string | null;
    region: string | null;
    cpu_usage?: number;
    ram_usage?: number;
    disk_usage?: number;
    uptime?: string;
    sites: Site[];
    services: Service[];
};

export default function ServerShow({ server }: { server: Server }) {
    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Servers', href: '/servers' },
        { title: server.name, href: `/servers/${server.id}` },
    ];

    function handleDelete() {
        if (confirm('Are you sure you want to delete this server? This action cannot be undone.')) {
            router.delete(`/servers/${server.id}`);
        }
    }

    const cpuUsage = server.cpu_usage ?? 0;
    const ramUsage = server.ram_usage ?? 0;
    const diskUsage = server.disk_usage ?? 0;

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={server.name} />
            <div className="flex h-full flex-1 flex-col gap-6 p-6">
                <div className="flex items-center justify-between">
                    <div className="flex items-center gap-3">
                        <h1 className="text-2xl font-bold tracking-tight font-mono">{server.name}</h1>
                        <div className={`h-2.5 w-2.5 rounded-full ${server.status === 'online' ? 'bg-green-500' : 'bg-red-500'}`} />
                    </div>
                    <div className="flex items-center gap-2">
                        <Button variant="outline" size="sm">
                            <RotateCw className="mr-2 h-4 w-4" />
                            Reboot
                        </Button>
                        <Button variant="destructive" size="sm" onClick={handleDelete}>
                            <Trash2 className="mr-2 h-4 w-4" />
                            Delete
                        </Button>
                    </div>
                </div>

                <div className="grid gap-4 md:grid-cols-3">
                    <ResourceCard
                        title="CPU Usage"
                        value={`${cpuUsage}%`}
                        progress={cpuUsage}
                        icon={Cpu}
                        color="blue"
                    />
                    <ResourceCard
                        title="Memory"
                        value={`${ramUsage}%`}
                        subtitle={server.ram ? `${server.ram} GB total` : undefined}
                        progress={ramUsage}
                        icon={MemoryStick}
                        color={ramUsage > 60 ? 'amber' : 'green'}
                    />
                    <ResourceCard
                        title="Disk"
                        value={`${diskUsage}%`}
                        subtitle={server.disk ? `${server.disk} GB total` : undefined}
                        progress={diskUsage}
                        icon={HardDrive}
                        color="green"
                    />
                </div>

                <div className="grid gap-4 lg:grid-cols-2">
                    <Card>
                        <CardHeader>
                            <CardTitle className="text-base font-semibold">Server Info</CardTitle>
                        </CardHeader>
                        <CardContent className="space-y-3">
                            <InfoRow label="IP Address" value={server.ip} mono />
                            <InfoRow label="OS" value={server.os ?? '-'} />
                            <InfoRow label="Region" value={server.region ?? '-'} />
                            <InfoRow label="Provider" value={server.provider ?? '-'} />
                            <InfoRow label="Uptime" value={server.uptime ?? '-'} />
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader>
                            <CardTitle className="text-base font-semibold">Sites on this server</CardTitle>
                        </CardHeader>
                        <CardContent className="p-0">
                            {server.sites.length === 0 && (
                                <p className="px-6 pb-6 text-sm text-muted-foreground">No sites deployed on this server.</p>
                            )}
                            {server.sites.map((site) => (
                                <div key={site.id} className="flex items-center gap-3 border-b border-border px-6 py-3 last:border-0">
                                    <div className={`h-2 w-2 rounded-full ${site.status === 'active' ? 'bg-green-500' : 'bg-red-500'}`} />
                                    <span className="text-sm font-medium">{site.domain}</span>
                                </div>
                            ))}
                        </CardContent>
                    </Card>
                </div>
            </div>
        </AppLayout>
    );
}

function ResourceCard({
    title,
    value,
    subtitle,
    progress,
    icon: Icon,
    color,
}: {
    title: string;
    value: string;
    subtitle?: string;
    progress: number;
    icon: React.ComponentType<{ className?: string }>;
    color: 'blue' | 'amber' | 'green';
}) {
    const colorMap = {
        blue: '[&_[data-slot=progress-indicator]]:bg-blue-500 bg-blue-500/20',
        amber: '[&_[data-slot=progress-indicator]]:bg-amber-500 bg-amber-500/20',
        green: '[&_[data-slot=progress-indicator]]:bg-green-500 bg-green-500/20',
    };

    return (
        <Card>
            <CardHeader className="flex flex-row items-center justify-between pb-2">
                <CardTitle className="text-sm font-medium text-muted-foreground">{title}</CardTitle>
                <Icon className="h-4 w-4 text-muted-foreground" />
            </CardHeader>
            <CardContent className="space-y-2">
                <div className="text-2xl font-bold tracking-tight font-mono">{value}</div>
                {subtitle && <p className="text-xs text-muted-foreground">{subtitle}</p>}
                <Progress value={progress} className={colorMap[color]} />
            </CardContent>
        </Card>
    );
}

function InfoRow({ label, value, mono }: { label: string; value: string; mono?: boolean }) {
    return (
        <div className="flex items-center justify-between text-sm">
            <span className="text-muted-foreground">{label}</span>
            <span className={mono ? 'font-mono' : ''}>{value}</span>
        </div>
    );
}
