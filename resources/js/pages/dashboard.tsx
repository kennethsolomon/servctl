import { Head, Link } from '@inertiajs/react';
import {
    Globe,
    Rocket,
    Server,
    ShieldCheck,
} from 'lucide-react';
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

function StatsCard({ title, value, subtitle, subtitleColor = 'text-muted-foreground', icon: Icon }: StatsCardProps) {
    return (
        <Card>
            <CardHeader className="flex flex-row items-center justify-between pb-2">
                <CardTitle className="text-sm font-medium text-muted-foreground">{title}</CardTitle>
                <Icon className="h-4 w-4 text-muted-foreground" />
            </CardHeader>
            <CardContent>
                <div className="text-2xl font-bold tracking-tight font-mono">{value}</div>
                <p className={`text-xs ${subtitleColor}`}>{subtitle}</p>
            </CardContent>
        </Card>
    );
}

type ServerRow = {
    name: string;
    specs: string;
    cpu: number;
    ram: number;
    status: 'online' | 'offline';
};

type DeployRow = {
    domain: string;
    branch: string;
    commit: string;
    time: string;
    status: 'success' | 'failed';
};

const servers: ServerRow[] = [
    { name: 'sg-app-01', specs: '4 vCPU · 8 GB · Singapore', cpu: 62, ram: 48, status: 'online' },
    { name: 'sg-data-01', specs: '8 vCPU · 32 GB · Singapore', cpu: 31, ram: 71, status: 'online' },
    { name: 'sg-ctrl-01', specs: '4 vCPU · 8 GB · Singapore', cpu: 15, ram: 34, status: 'online' },
];

const deploys: DeployRow[] = [
    { domain: 'api.acme.co', branch: 'main', commit: 'a3f29c1', time: '2m ago', status: 'success' },
    { domain: 'shop.zeta.io', branch: 'prod', commit: '8bc41d0', time: '18m ago', status: 'success' },
    { domain: 'dash.beta.co', branch: 'main', commit: 'f1c88a2', time: '1h ago', status: 'failed' },
    { domain: 'app.servctl.com', branch: 'main', commit: '2de91b3', time: '3h ago', status: 'success' },
];

export default function Dashboard() {
    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Dashboard" />
            <div className="flex h-full flex-1 flex-col gap-6 p-6">
                <div className="flex items-center justify-between">
                    <div>
                        <h1 className="text-2xl font-bold tracking-tight">Dashboard</h1>
                        <p className="text-sm text-muted-foreground">Monitor your infrastructure at a glance.</p>
                    </div>
                    <Button asChild>
                        <Link href="/servers/create">
                            <Server className="mr-2 h-4 w-4" />
                            Add Server
                        </Link>
                    </Button>
                </div>

                <div className="grid gap-4 md:grid-cols-2 lg:grid-cols-4">
                    <StatsCard title="Total Servers" value="3" subtitle="All healthy" subtitleColor="text-green-500" icon={Server} />
                    <StatsCard title="Active Sites" value="12" subtitle="11 live · 1 staging" icon={Globe} />
                    <StatsCard title="Deployments" value="47" subtitle="+8 today" icon={Rocket} />
                    <StatsCard title="Uptime" value="99.9%" subtitle="Last 30 days" subtitleColor="text-green-500" icon={ShieldCheck} />
                </div>

                <div className="grid flex-1 gap-4 lg:grid-cols-2">
                    <Card className="flex flex-col">
                        <CardHeader className="flex flex-row items-center justify-between">
                            <CardTitle className="text-base font-semibold">Servers</CardTitle>
                            <Link href="/servers" className="text-sm font-medium text-primary">View all</Link>
                        </CardHeader>
                        <CardContent className="flex-1 p-0">
                            {servers.map((server) => (
                                <div key={server.name} className="flex items-center gap-3 border-b border-border px-6 py-3 last:border-0">
                                    <div className={`h-2 w-2 rounded-full ${server.status === 'online' ? 'bg-green-500' : 'bg-red-500'}`} />
                                    <div className="flex-1 min-w-0">
                                        <p className="text-sm font-medium font-mono">{server.name}</p>
                                        <p className="text-xs text-muted-foreground">{server.specs}</p>
                                    </div>
                                    <div className="flex gap-4 text-right">
                                        <div>
                                            <p className="text-sm font-medium font-mono">{server.cpu}%</p>
                                            <p className="text-[11px] text-muted-foreground">CPU</p>
                                        </div>
                                        <div>
                                            <p className={`text-sm font-medium font-mono ${server.ram > 70 ? 'text-amber-500' : ''}`}>{server.ram}%</p>
                                            <p className="text-[11px] text-muted-foreground">RAM</p>
                                        </div>
                                    </div>
                                </div>
                            ))}
                        </CardContent>
                    </Card>

                    <Card className="flex flex-col">
                        <CardHeader className="flex flex-row items-center justify-between">
                            <CardTitle className="text-base font-semibold">Recent Deployments</CardTitle>
                            <Link href="/deployments" className="text-sm font-medium text-primary">View all</Link>
                        </CardHeader>
                        <CardContent className="flex-1 p-0">
                            {deploys.map((deploy) => (
                                <div key={`${deploy.domain}-${deploy.commit}`} className="flex items-center gap-3 border-b border-border px-6 py-3 last:border-0">
                                    <div className={`h-2 w-2 rounded-full ${deploy.status === 'success' ? 'bg-green-500' : 'bg-red-500'}`} />
                                    <div className="flex-1 min-w-0">
                                        <p className="text-sm font-medium">{deploy.domain}</p>
                                        <p className="text-xs text-muted-foreground font-mono">{deploy.branch} · {deploy.commit}</p>
                                    </div>
                                    <span className="text-xs text-muted-foreground">{deploy.time}</span>
                                </div>
                            ))}
                        </CardContent>
                    </Card>
                </div>
            </div>
        </AppLayout>
    );
}
