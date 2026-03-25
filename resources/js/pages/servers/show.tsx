import { Head, router, usePage } from '@inertiajs/react';
import Echo from 'laravel-echo';
import {
    AlertTriangle,
    Check,
    Copy,
    Cpu,
    HardDrive,
    Loader2,
    Lock,
    MemoryStick,
    Plus,
    RefreshCw,
    RotateCw,
    Shield,
    Terminal,
    Trash2,
    Wifi,
    WifiOff,
    Play,
    X,
} from 'lucide-react';
import Pusher from 'pusher-js';
import React, { useCallback, useEffect, useRef, useState } from 'react';
import { ConfirmModal } from '@/components/confirm-modal';
import type { Status } from '@/components/status-dot';
import { StatusDot } from '@/components/status-dot';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Progress } from '@/components/ui/progress';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import AppLayout from '@/layouts/app-layout';
import { getCsrfToken } from '@/lib/utils';
import type { BreadcrumbItem } from '@/types';

declare global {
    interface Window {
        Pusher: typeof Pusher;
    }
}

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

type SshKey = {
    id: number;
    public_key: string;
    fingerprint: string;
};

type Server = {
    id: number;
    name: string;
    ip: string;
    ssh_port: number;
    ssh_user: string;
    status: string;
    bootstrap_log: string | null;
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
    ssh_key: SshKey | null;
};

type SslCertificate = {
    domain: string;
    expiry: string;
    days_remaining: number;
    status: string;
};

type FirewallRule = {
    number: number;
    to: string;
    action: string;
    from: string;
};

type FirewallData = {
    status: string;
    rules: FirewallRule[];
};

const FIREWALL_PRESETS = [
    { label: 'HTTP', port: 80, protocol: 'tcp' },
    { label: 'HTTPS', port: 443, protocol: 'tcp' },
    { label: 'SSH', port: 22, protocol: 'tcp' },
    { label: 'MySQL', port: 3306, protocol: 'tcp' },
    { label: 'PostgreSQL', port: 5432, protocol: 'tcp' },
    { label: 'Redis', port: 6379, protocol: 'tcp' },
] as const;

type BootstrapLogEvent = {
    server_id: number;
    log_line: string;
    status: string;
};

type ServiceStatusEvent = {
    server_id: number;
    services: Service[];
};

export default function ServerShow({ server }: { server: Server }) {
    const { flash } = usePage<{ flash: { message: string | null } }>().props;
    const [copied, setCopied] = useState(false);
    const [testingConnection, setTestingConnection] = useState(false);
    const [connectionResult, setConnectionResult] = useState<{
        success: boolean;
        message: string;
    } | null>(null);
    const [bootstrapping, setBootstrapping] = useState(false);
    const [rebooting, setRebooting] = useState(false);
    const [refreshingServices, setRefreshingServices] = useState(false);
    const [echoServices, setEchoServices] = useState<Service[] | null>(null);
    const [bootstrapLines, setBootstrapLines] = useState<string[]>([]);
    const [currentStatus, setCurrentStatus] = useState(server.status);
    const [metricsHistory, setMetricsHistory] = useState<
        {
            recorded_at: string;
            cpu_percent: number;
            ram_percent: number;
            disk_percent: number;
        }[]
    >([]);
    const [metricsLoading, setMetricsLoading] = useState(false);
    const [firewallData, setFirewallData] = useState<FirewallData | null>(null);
    const [firewallLoading, setFirewallLoading] = useState(false);
    const [firewallError, setFirewallError] = useState<string | null>(null);
    const [fwPort, setFwPort] = useState('');
    const [fwProtocol, setFwProtocol] = useState('tcp');
    const [fwAction, setFwAction] = useState('allow');
    const [fwSourceIp, setFwSourceIp] = useState('');
    const [fwSubmitting, setFwSubmitting] = useState(false);
    const bootstrapTerminalRef = useRef<HTMLDivElement>(null);

    const fetchFirewallRules = useCallback(async () => {
        setFirewallLoading(true);
        setFirewallError(null);

        try {
            const res = await fetch(`/servers/${server.id}/firewall`, {
                headers: {
                    Accept: 'application/json',
                    'X-XSRF-TOKEN': getCsrfToken(),
                },
                credentials: 'same-origin',
            });

            if (res.ok) {
                setFirewallData(await res.json());
            } else {
                setFirewallError('Could not load firewall rules.');
            }
        } catch {
            setFirewallError('Could not connect to server.');
        } finally {
            setFirewallLoading(false);
        }
    }, [server.id]);

    const fetchMetrics = useCallback(async () => {
        setMetricsLoading(true);

        try {
            const res = await fetch(`/servers/${server.id}/metrics`, {
                headers: {
                    Accept: 'application/json',
                    'X-XSRF-TOKEN': getCsrfToken(),
                },
                credentials: 'same-origin',
            });

            if (res.ok) {
                setMetricsHistory(await res.json());
            }
        } catch {
            // silent
        } finally {
            setMetricsLoading(false);
        }
    }, [server.id]);

    const [sslCerts, setSslCerts] = useState<SslCertificate[]>([]);
    const [sslLoading, setSslLoading] = useState(false);

    const fetchSslCerts = useCallback(async () => {
        setSslLoading(true);

        try {
            const res = await fetch(`/servers/${server.id}/ssl-certificates`, {
                headers: {
                    Accept: 'application/json',
                    'X-XSRF-TOKEN': getCsrfToken(),
                },
                credentials: 'same-origin',
            });

            if (res.ok) {
                const data = await res.json();
                setSslCerts(data.certificates ?? []);
            }
        } catch {
            // silent
        } finally {
            setSslLoading(false);
        }
    }, [server.id]);

    useEffect(() => {
        fetchMetrics();
        fetchSslCerts();
        fetchFirewallRules();
    }, []); // eslint-disable-line react-hooks/exhaustive-deps

    async function firewallAction(
        url: string,
        method: string,
        body?: Record<string, unknown>,
    ) {
        setFwSubmitting(true);

        try {
            const res = await fetch(url, {
                method,
                headers: {
                    'Content-Type': 'application/json',
                    'X-XSRF-TOKEN': getCsrfToken(),
                    Accept: 'application/json',
                },
                credentials: 'same-origin',
                body: body ? JSON.stringify(body) : undefined,
            });

            if (!res.ok) {
                const data = await res.json().catch(() => ({}));
                setFirewallError(data.error || 'Operation failed.');
            }

            await fetchFirewallRules();
        } catch {
            setFirewallError('Request failed.');
        } finally {
            setFwSubmitting(false);
        }
    }

    function handleAddFirewallRule(
        port: number,
        protocol: string,
        action: string,
        sourceIp?: string,
    ) {
        firewallAction(`/servers/${server.id}/firewall`, 'POST', {
            port,
            protocol,
            action,
            source_ip: sourceIp || null,
        });
    }

    function handleDeleteFirewallRule(number: number) {
        firewallAction(`/servers/${server.id}/firewall`, 'DELETE', { number });
    }

    function handleToggleFirewall(enable: boolean) {
        firewallAction(`/servers/${server.id}/firewall/toggle`, 'POST', {
            enable,
        });
    }

    async function manageService(serviceName: string, action: string) {
        try {
            await fetch(`/servers/${server.id}/services/manage`, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-XSRF-TOKEN': getCsrfToken(),
                    Accept: 'application/json',
                },
                credentials: 'same-origin',
                body: JSON.stringify({ service: serviceName, action }),
            });
            router.reload();
        } catch {
            // silent
        }
    }

    const reloadTimerRef = useRef<ReturnType<typeof setTimeout> | null>(null);

    // Consolidated Echo subscription — single WS connection for all channels
    useEffect(() => {
        window.Pusher = Pusher;

        const echo = new Echo({
            broadcaster: 'reverb',
            key: import.meta.env.VITE_REVERB_APP_KEY,
            wsHost: import.meta.env.VITE_REVERB_HOST,
            wsPort: import.meta.env.VITE_REVERB_PORT ?? 80,
            wssPort: import.meta.env.VITE_REVERB_PORT ?? 443,
            forceTLS:
                (import.meta.env.VITE_REVERB_SCHEME ?? 'https') === 'https',
            enabledTransports: ['ws', 'wss'],
        });

        const servicesChannel = echo.private(`server.${server.id}.services`);
        servicesChannel.listen(
            '.App\\Events\\ServiceStatusUpdated',
            (event: ServiceStatusEvent) => {
                setEchoServices(event.services);
            },
        );

        // Bootstrap subscription only needed while provisioning
        const isProvisioning =
            currentStatus === 'provisioning' || currentStatus === 'pending';

        if (isProvisioning) {
            const bootstrapChannel = echo.private(
                `server.${server.id}.bootstrap`,
            );
            bootstrapChannel.listen(
                '.App\\Events\\BootstrapLogUpdated',
                (event: BootstrapLogEvent) => {
                    if (event.log_line) {
                        setBootstrapLines((prev) => [...prev, event.log_line]);
                    }

                    setCurrentStatus(event.status);

                    if (
                        event.status === 'active' ||
                        event.status === 'failed'
                    ) {
                        reloadTimerRef.current = setTimeout(
                            () => router.reload(),
                            1500,
                        );
                    }
                },
            );
        }

        return () => {
            if (reloadTimerRef.current) {
                clearTimeout(reloadTimerRef.current);
            }

            servicesChannel.stopListening('.App\\Events\\ServiceStatusUpdated');
            echo.leave(`server.${server.id}.services`);

            if (isProvisioning) {
                echo.leave(`server.${server.id}.bootstrap`);
            }

            echo.disconnect();
        };
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [server.id]); // currentStatus checked at mount — reload brings fresh component state

    // Auto-scroll bootstrap terminal
    useEffect(() => {
        if (bootstrapTerminalRef.current) {
            bootstrapTerminalRef.current.scrollTop =
                bootstrapTerminalRef.current.scrollHeight;
        }
    }, [bootstrapLines]);

    // Polling fallback every 30 seconds
    useEffect(() => {
        const interval = setInterval(() => {
            router.reload({ only: ['server'] });
        }, 30000);

        return () => clearInterval(interval);
    }, []);

    // Use Echo-pushed services if available, otherwise fall back to server prop
    const services = echoServices ?? server.services;

    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Servers', href: '/servers' },
        { title: server.name, href: `/servers/${server.id}` },
    ];

    function handleTestConnection() {
        setTestingConnection(true);
        setConnectionResult(null);

        fetch(`/servers/${server.id}/test-connection`, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-XSRF-TOKEN': getCsrfToken(),
                Accept: 'application/json',
            },
            credentials: 'same-origin',
        })
            .then((res) => res.json())
            .then((data) => {
                setConnectionResult(data);
            })
            .catch(() => {
                setConnectionResult({
                    success: false,
                    message: 'Request failed.',
                });
            })
            .finally(() => {
                setTestingConnection(false);
            });
    }

    function handleBootstrap() {
        setBootstrapping(true);
        router.post(
            `/servers/${server.id}/bootstrap`,
            {},
            {
                onFinish: () => setBootstrapping(false),
            },
        );
    }

    function handleReboot() {
        setRebooting(true);
        router.post(
            `/servers/${server.id}/reboot`,
            {},
            {
                onFinish: () => setRebooting(false),
            },
        );
    }

    function handleRefreshServices() {
        setRefreshingServices(true);
        router.post(
            `/servers/${server.id}/refresh-services`,
            {},
            {
                onFinish: () => setRefreshingServices(false),
            },
        );
    }

    function handleCopyPublicKey() {
        if (server.ssh_key?.public_key) {
            navigator.clipboard.writeText(server.ssh_key.public_key);
            setCopied(true);
            setTimeout(() => setCopied(false), 2000);
        }
    }

    const [cleanupSsh, setCleanupSsh] = useState(false);

    const validStatuses = new Set([
        'active',
        'online',
        'pending',
        'failed',
        'offline',
        'inactive',
        'provisioning',
        'deleting',
        'destroy_failed',
    ]);

    const isServerOffline = server.status === 'offline';
    const isDeleting = server.status === 'deleting';
    const isDestroyFailed = server.status === 'destroy_failed';
    const isProviderServer = server.provider !== null;

    const cpuUsage = server.cpu_usage ?? 0;
    const ramUsage = server.ram_usage ?? 0;
    const diskUsage = server.disk_usage ?? 0;

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={server.name} />
            <div className="flex h-full flex-1 flex-col gap-6 p-6">
                <div className="mb-6 flex items-start justify-between border-b border-border pb-6">
                    <div className="flex items-center gap-3">
                        <h1 className="font-mono text-3xl font-bold tracking-tight">
                            {server.name}
                        </h1>
                        <StatusDot
                            status={
                                (validStatuses.has(server.status)
                                    ? server.status
                                    : 'inactive') as Status
                            }
                        />
                        <Badge variant="outline">{server.status}</Badge>
                    </div>
                    <div className="flex items-center gap-2">
                        {server.status === 'pending' && (
                            <>
                                <Button
                                    variant="outline"
                                    size="sm"
                                    onClick={handleTestConnection}
                                    disabled={testingConnection}
                                >
                                    {testingConnection ? (
                                        <Loader2 className="mr-2 h-4 w-4 animate-spin" />
                                    ) : (
                                        <Wifi className="mr-2 h-4 w-4" />
                                    )}
                                    Test Connection
                                </Button>
                                <Button
                                    variant="outline"
                                    size="sm"
                                    onClick={handleBootstrap}
                                    disabled={bootstrapping}
                                >
                                    {bootstrapping ? (
                                        <Loader2 className="mr-2 h-4 w-4 animate-spin" />
                                    ) : (
                                        <Play className="mr-2 h-4 w-4" />
                                    )}
                                    Bootstrap
                                </Button>
                            </>
                        )}
                        <Button
                            variant="outline"
                            size="sm"
                            onClick={() =>
                                router.visit(`/servers/${server.id}/terminal`)
                            }
                            disabled={isServerOffline || isDeleting}
                        >
                            <Terminal className="mr-2 h-4 w-4" />
                            Terminal
                        </Button>
                        <ConfirmModal
                            title="Reboot server"
                            description="This will immediately reboot the server. All running processes will be interrupted. Sites and services will be unavailable until the server comes back online."
                            confirmLabel="Reboot server"
                            variant="destructive"
                            trigger={
                                <Button
                                    variant="outline"
                                    size="sm"
                                    disabled={
                                        isServerOffline ||
                                        isDeleting ||
                                        rebooting
                                    }
                                >
                                    {rebooting ? (
                                        <Loader2 className="mr-2 h-4 w-4 animate-spin" />
                                    ) : (
                                        <RotateCw className="mr-2 h-4 w-4" />
                                    )}
                                    Reboot
                                </Button>
                            }
                            onConfirm={handleReboot}
                        />
                        <ConfirmModal
                            title={
                                isProviderServer
                                    ? 'Destroy server'
                                    : 'Remove from servctl'
                            }
                            description={
                                isProviderServer
                                    ? `This will permanently destroy the server on ${server.provider}, stop billing, and delete all sites, databases, and mail domains. This cannot be undone.`
                                    : 'This removes the server from servctl. Your VPS will continue running.'
                            }
                            confirmText={server.name}
                            confirmLabel={
                                isProviderServer
                                    ? 'Destroy server'
                                    : 'Remove server'
                            }
                            variant="destructive"
                            trigger={
                                <Button
                                    variant="destructive"
                                    size="sm"
                                    disabled={isDeleting}
                                >
                                    <Trash2 className="mr-2 h-4 w-4" />
                                    {isProviderServer ? 'Destroy' : 'Remove'}
                                </Button>
                            }
                            onConfirm={() =>
                                router.delete(`/servers/${server.id}`, {
                                    data: {
                                        confirmed_name: server.name,
                                        cleanup_ssh: cleanupSsh,
                                    },
                                })
                            }
                            onClose={() => setCleanupSsh(false)}
                        >
                            {!isProviderServer && (
                                <div className="flex items-center gap-2">
                                    <Checkbox
                                        id="cleanup-ssh"
                                        checked={cleanupSsh}
                                        onCheckedChange={(checked) =>
                                            setCleanupSsh(checked === true)
                                        }
                                    />
                                    <Label
                                        htmlFor="cleanup-ssh"
                                        className="text-sm"
                                    >
                                        Also clean up server files via SSH
                                    </Label>
                                </div>
                            )}
                        </ConfirmModal>
                    </div>
                </div>

                {connectionResult && (
                    <div
                        className={`rounded-md border p-3 text-sm ${connectionResult.success ? 'border-green-500/30 bg-green-500/10 text-green-700 dark:text-green-400' : 'border-red-500/30 bg-red-500/10 text-red-700 dark:text-red-400'}`}
                    >
                        {connectionResult.message}
                    </div>
                )}

                {isServerOffline && (
                    <div className="flex items-center gap-2 rounded-md border border-red-500/30 bg-red-500/10 p-3 text-sm text-red-700 dark:text-red-400">
                        <WifiOff className="h-4 w-4 shrink-0" />
                        Server is offline — actions that require SSH are
                        disabled. The server status will automatically update
                        when connectivity is restored.
                    </div>
                )}

                {isDeleting && (
                    <div className="flex items-center gap-2 rounded-md border border-amber-500/30 bg-amber-500/10 p-3 text-sm text-amber-700 dark:text-amber-400">
                        <Loader2 className="h-4 w-4 shrink-0 animate-spin" />
                        Server is being destroyed. The VPS and all associated
                        resources will be removed shortly.
                    </div>
                )}

                {isDestroyFailed && (
                    <div className="flex items-center justify-between rounded-md border border-red-500/30 bg-red-500/10 p-3 text-sm text-red-700 dark:text-red-400">
                        <div className="flex items-center gap-2">
                            <AlertTriangle className="h-4 w-4 shrink-0" />
                            Server destruction failed. The VPS may still be
                            running on {server.provider}.
                        </div>
                        <Button
                            variant="destructive"
                            size="sm"
                            onClick={() =>
                                router.post(
                                    `/servers/${server.id}/retry-destroy`,
                                )
                            }
                        >
                            Retry
                        </Button>
                    </div>
                )}

                {flash?.message && (
                    <div className="rounded-md border border-blue-500/30 bg-blue-500/10 p-3 text-sm text-blue-700 dark:text-blue-400">
                        {flash.message}
                    </div>
                )}

                {cpuUsage > 80 && (
                    <div className="rounded-md border border-red-500/30 bg-red-500/10 p-3 text-sm text-red-700 dark:text-red-400">
                        CPU usage is critically high at {cpuUsage}%.
                    </div>
                )}
                {ramUsage > 85 && (
                    <div className="rounded-md border border-red-500/30 bg-red-500/10 p-3 text-sm text-red-700 dark:text-red-400">
                        Memory usage is critically high at {ramUsage}%.
                    </div>
                )}
                {diskUsage > 80 && (
                    <div className="rounded-md border border-amber-500/30 bg-amber-500/10 p-3 text-sm text-amber-700 dark:text-amber-400">
                        Disk usage is high at {diskUsage}%.
                    </div>
                )}

                {/* Bootstrap Log */}
                {(currentStatus === 'provisioning' ||
                    currentStatus === 'pending' ||
                    server.bootstrap_log) && (
                    <Card>
                        <CardHeader className="flex flex-row items-center justify-between">
                            <CardTitle className="text-base font-semibold">
                                Bootstrap Log
                            </CardTitle>
                            {(currentStatus === 'provisioning' ||
                                currentStatus === 'pending') && (
                                <div className="flex items-center gap-2 text-sm text-blue-600 dark:text-blue-400">
                                    <Loader2 className="h-4 w-4 animate-spin" />
                                    <span>Bootstrapping...</span>
                                </div>
                            )}
                            {currentStatus === 'active' && (
                                <Badge variant="active">Complete</Badge>
                            )}
                            {currentStatus === 'failed' && (
                                <Badge variant="failed">Failed</Badge>
                            )}
                        </CardHeader>
                        <CardContent>
                            <div
                                ref={bootstrapTerminalRef}
                                className="max-h-[400px] overflow-y-auto rounded-lg bg-[#000] p-4 font-mono text-xs leading-relaxed"
                            >
                                {bootstrapLines.length > 0 ? (
                                    bootstrapLines.map((line, i) => (
                                        <div
                                            key={i}
                                            className="text-muted-foreground"
                                        >
                                            {line}
                                        </div>
                                    ))
                                ) : server.bootstrap_log ? (
                                    server.bootstrap_log
                                        .split('\n')
                                        .filter(Boolean)
                                        .map((line, i) => (
                                            <div
                                                key={i}
                                                className="text-muted-foreground"
                                            >
                                                {line}
                                            </div>
                                        ))
                                ) : (
                                    <div className="flex items-center justify-center gap-2 py-4">
                                        <Loader2 className="h-4 w-4 animate-spin text-yellow-500" />
                                        <span className="text-muted-foreground">
                                            Waiting for bootstrap to start...
                                        </span>
                                    </div>
                                )}
                            </div>
                        </CardContent>
                    </Card>
                )}

                <div className="grid gap-4 md:grid-cols-3">
                    <ResourceCard
                        title="CPU Usage"
                        value={`${cpuUsage}%`}
                        progress={cpuUsage}
                        icon={Cpu}
                        color={cpuUsage > 80 ? 'red' : 'blue'}
                    />
                    <ResourceCard
                        title="Memory"
                        value={`${ramUsage}%`}
                        subtitle={
                            server.ram ? `${server.ram} MB total` : undefined
                        }
                        progress={ramUsage}
                        icon={MemoryStick}
                        color={
                            ramUsage > 85
                                ? 'red'
                                : ramUsage > 60
                                  ? 'amber'
                                  : 'green'
                        }
                    />
                    <ResourceCard
                        title="Disk"
                        value={`${diskUsage}%`}
                        subtitle={
                            server.disk ? `${server.disk} GB total` : undefined
                        }
                        progress={diskUsage}
                        icon={HardDrive}
                        color={diskUsage > 80 ? 'amber' : 'green'}
                    />
                </div>

                {/* Metrics History Charts */}
                {metricsHistory.length > 1 && (
                    <Card>
                        <CardHeader className="flex flex-row items-center justify-between">
                            <CardTitle className="text-base font-semibold">
                                Resource History (24h)
                            </CardTitle>
                            <Button
                                variant="ghost"
                                size="sm"
                                onClick={fetchMetrics}
                                disabled={metricsLoading}
                            >
                                <RefreshCw
                                    className={`h-3.5 w-3.5 ${metricsLoading ? 'animate-spin' : ''}`}
                                />
                            </Button>
                        </CardHeader>
                        <CardContent>
                            <div className="grid gap-6 md:grid-cols-3">
                                <MetricsChart
                                    label="CPU"
                                    data={metricsHistory.map(
                                        (m) => m.cpu_percent,
                                    )}
                                    color="#3b82f6"
                                />
                                <MetricsChart
                                    label="Memory"
                                    data={metricsHistory.map(
                                        (m) => m.ram_percent,
                                    )}
                                    color="#22c55e"
                                />
                                <MetricsChart
                                    label="Disk"
                                    data={metricsHistory.map(
                                        (m) => m.disk_percent,
                                    )}
                                    color="#f59e0b"
                                />
                            </div>
                        </CardContent>
                    </Card>
                )}

                <div className="grid gap-4 lg:grid-cols-2">
                    <Card>
                        <CardHeader>
                            <CardTitle className="text-base font-semibold">
                                Server Info
                            </CardTitle>
                        </CardHeader>
                        <CardContent className="space-y-3">
                            <InfoRow
                                label="IP Address"
                                value={server.ip}
                                mono
                            />
                            <InfoRow label="OS" value={server.os ?? '-'} />
                            <InfoRow
                                label="Region"
                                value={server.region ?? '-'}
                            />
                            <InfoRow
                                label="Provider"
                                value={server.provider ?? '-'}
                            />
                            <InfoRow
                                label="Uptime"
                                value={server.uptime ?? '-'}
                            />
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader>
                            <CardTitle className="text-base font-semibold">
                                Sites on this server
                            </CardTitle>
                        </CardHeader>
                        <CardContent className="p-0">
                            {server.sites.length === 0 && (
                                <p className="px-6 pb-6 text-sm text-muted-foreground">
                                    No sites deployed on this server.
                                </p>
                            )}
                            {server.sites.map((site) => {
                                const siteStatus = isServerOffline
                                    ? 'offline'
                                    : validStatuses.has(site.status)
                                      ? site.status
                                      : 'inactive';

                                return (
                                    <div
                                        key={site.id}
                                        className="flex items-center gap-3 border-b border-border px-6 py-3 last:border-0"
                                    >
                                        <StatusDot
                                            status={siteStatus as Status}
                                        />
                                        <span className="text-sm font-medium">
                                            {site.domain}
                                        </span>
                                    </div>
                                );
                            })}
                        </CardContent>
                    </Card>
                </div>

                <Card>
                    <CardHeader className="flex flex-row items-center justify-between">
                        <CardTitle className="text-base font-semibold">
                            Services
                        </CardTitle>
                        <Button
                            variant="outline"
                            size="sm"
                            onClick={handleRefreshServices}
                            disabled={refreshingServices}
                        >
                            {refreshingServices ? (
                                <Loader2 className="mr-2 h-4 w-4 animate-spin" />
                            ) : (
                                <RefreshCw className="mr-2 h-4 w-4" />
                            )}
                            Refresh
                        </Button>
                    </CardHeader>
                    <CardContent>
                        {services.length === 0 ? (
                            <p className="text-sm text-muted-foreground">
                                No service data. Click Refresh to check
                                services.
                            </p>
                        ) : (
                            <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                                {services.map((service) => {
                                    const badgeVariant: Record<
                                        string,
                                        'active' | 'failed' | 'inactive'
                                    > = {
                                        active: 'active',
                                        inactive: 'failed',
                                        'not-installed': 'inactive',
                                    };

                                    return (
                                        <div
                                            key={service.id ?? service.name}
                                            className="flex items-center justify-between rounded-md border border-border p-3"
                                        >
                                            <div className="flex items-center gap-2">
                                                <StatusDot
                                                    status={
                                                        (validStatuses.has(
                                                            service.status,
                                                        )
                                                            ? service.status
                                                            : 'inactive') as Status
                                                    }
                                                />
                                                <span className="text-sm font-medium capitalize">
                                                    {service.name}
                                                </span>
                                            </div>
                                            <div className="flex items-center gap-2">
                                                <Badge
                                                    variant={
                                                        badgeVariant[
                                                            service.status
                                                        ] ?? 'inactive'
                                                    }
                                                >
                                                    {service.status}
                                                </Badge>
                                                {service.status !==
                                                    'not-installed' && (
                                                    <div className="flex gap-1">
                                                        {service.status ===
                                                            'inactive' && (
                                                            <button
                                                                onClick={() =>
                                                                    manageService(
                                                                        service.name,
                                                                        'start',
                                                                    )
                                                                }
                                                                className="rounded px-1.5 py-0.5 text-[10px] text-green-400 hover:bg-green-500/10"
                                                            >
                                                                Start
                                                            </button>
                                                        )}
                                                        {service.status ===
                                                            'active' && (
                                                            <>
                                                                <button
                                                                    onClick={() =>
                                                                        manageService(
                                                                            service.name,
                                                                            'restart',
                                                                        )
                                                                    }
                                                                    className="rounded px-1.5 py-0.5 text-[10px] text-blue-400 hover:bg-blue-500/10"
                                                                >
                                                                    Restart
                                                                </button>
                                                                <button
                                                                    onClick={() =>
                                                                        manageService(
                                                                            service.name,
                                                                            'stop',
                                                                        )
                                                                    }
                                                                    className="rounded px-1.5 py-0.5 text-[10px] text-red-400 hover:bg-red-500/10"
                                                                >
                                                                    Stop
                                                                </button>
                                                            </>
                                                        )}
                                                    </div>
                                                )}
                                            </div>
                                        </div>
                                    );
                                })}
                            </div>
                        )}
                    </CardContent>
                </Card>

                {/* SSL Certificates Card */}
                <Card>
                    <CardHeader className="flex flex-row items-center justify-between">
                        <CardTitle className="flex items-center gap-2 text-base font-semibold">
                            <Lock className="h-4 w-4" />
                            SSL Certificates
                        </CardTitle>
                        <Button
                            variant="ghost"
                            size="sm"
                            onClick={fetchSslCerts}
                            disabled={sslLoading}
                        >
                            <RefreshCw
                                className={`h-3.5 w-3.5 ${sslLoading ? 'animate-spin' : ''}`}
                            />
                        </Button>
                    </CardHeader>
                    <CardContent>
                        {sslLoading && sslCerts.length === 0 && (
                            <div className="flex items-center justify-center gap-2 py-4">
                                <Loader2 className="h-4 w-4 animate-spin" />
                                <span className="text-sm text-muted-foreground">
                                    Loading certificates...
                                </span>
                            </div>
                        )}
                        {!sslLoading && sslCerts.length === 0 && (
                            <p className="text-sm text-muted-foreground">
                                No SSL certificates found on this server.
                            </p>
                        )}
                        {sslCerts.length > 0 && (
                            <div className="rounded-md border border-border">
                                <table className="w-full text-sm">
                                    <thead>
                                        <tr className="border-b border-border text-left text-xs text-muted-foreground">
                                            <th className="px-3 py-2">
                                                Domain
                                            </th>
                                            <th className="px-3 py-2">
                                                Expires
                                            </th>
                                            <th className="px-3 py-2">
                                                Status
                                            </th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {sslCerts.map((cert) => (
                                            <tr
                                                key={cert.domain}
                                                className="border-b border-border last:border-0"
                                            >
                                                <td className="px-3 py-2 font-mono text-xs">
                                                    {cert.domain}
                                                </td>
                                                <td className="px-3 py-2 text-xs">
                                                    {cert.expiry} ({cert.days_remaining}d)
                                                </td>
                                                <td className="px-3 py-2">
                                                    <Badge
                                                        variant={
                                                            cert.status === 'active'
                                                                ? 'active'
                                                                : cert.status === 'warning'
                                                                  ? 'outline'
                                                                  : 'failed'
                                                        }
                                                    >
                                                        {cert.status === 'active'
                                                            ? `${cert.days_remaining}d`
                                                            : cert.status === 'warning'
                                                              ? `${cert.days_remaining}d`
                                                              : cert.status}
                                                    </Badge>
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        )}
                    </CardContent>
                </Card>

                {/* Firewall Card */}
                <Card>
                    <CardHeader className="flex flex-row items-center justify-between">
                        <CardTitle className="flex items-center gap-2 text-base font-semibold">
                            <Shield className="h-4 w-4" />
                            Firewall
                        </CardTitle>
                        <div className="flex items-center gap-2">
                            {firewallData && (
                                <Badge
                                    variant={
                                        firewallData.status === 'active'
                                            ? 'active'
                                            : 'failed'
                                    }
                                >
                                    {firewallData.status}
                                </Badge>
                            )}
                            {firewallData && (
                                <ConfirmModal
                                    title={
                                        firewallData.status === 'active'
                                            ? 'Disable firewall'
                                            : 'Enable firewall'
                                    }
                                    description={
                                        firewallData.status === 'active'
                                            ? 'Disabling the firewall removes all protection. All ports will be exposed.'
                                            : 'Enable the firewall to protect your server.'
                                    }
                                    confirmLabel={
                                        firewallData.status === 'active'
                                            ? 'Disable'
                                            : 'Enable'
                                    }
                                    variant={
                                        firewallData.status === 'active'
                                            ? 'destructive'
                                            : 'default'
                                    }
                                    trigger={
                                        <Button
                                            variant="outline"
                                            size="sm"
                                            disabled={
                                                isServerOffline ||
                                                isDeleting ||
                                                fwSubmitting
                                            }
                                        >
                                            {firewallData.status === 'active'
                                                ? 'Disable'
                                                : 'Enable'}
                                        </Button>
                                    }
                                    onConfirm={() =>
                                        handleToggleFirewall(
                                            firewallData.status !== 'active',
                                        )
                                    }
                                />
                            )}
                            <Button
                                variant="ghost"
                                size="sm"
                                onClick={fetchFirewallRules}
                                disabled={firewallLoading}
                            >
                                <RefreshCw
                                    className={`h-3.5 w-3.5 ${firewallLoading ? 'animate-spin' : ''}`}
                                />
                            </Button>
                        </div>
                    </CardHeader>
                    <CardContent className="space-y-4">
                        {firewallLoading && !firewallData && (
                            <div className="flex items-center justify-center gap-2 py-4">
                                <Loader2 className="h-4 w-4 animate-spin" />
                                <span className="text-sm text-muted-foreground">
                                    Loading firewall rules...
                                </span>
                            </div>
                        )}

                        {firewallError && (
                            <div className="flex items-center justify-between rounded-md border border-red-500/30 bg-red-500/10 p-2 text-sm text-red-700 dark:text-red-400">
                                <span>{firewallError}</span>
                                <button
                                    onClick={() => setFirewallError(null)}
                                    className="text-red-400 hover:text-red-300"
                                >
                                    <X className="h-3.5 w-3.5" />
                                </button>
                            </div>
                        )}

                        {firewallData && firewallData.status === 'active' && (
                            <>
                                {/* Preset Buttons */}
                                <div className="flex flex-wrap gap-2">
                                    {FIREWALL_PRESETS.map((preset) => (
                                        <Button
                                            key={preset.label}
                                            variant="outline"
                                            size="sm"
                                            disabled={
                                                isServerOffline ||
                                                isDeleting ||
                                                fwSubmitting
                                            }
                                            onClick={() =>
                                                handleAddFirewallRule(
                                                    preset.port,
                                                    preset.protocol,
                                                    'allow',
                                                )
                                            }
                                        >
                                            <Plus className="mr-1 h-3 w-3" />
                                            {preset.label} ({preset.port})
                                        </Button>
                                    ))}
                                </div>

                                {/* Add Rule Form */}
                                <div className="flex flex-wrap items-end gap-2 rounded-md border border-border p-3">
                                    <div className="min-w-[80px] flex-1">
                                        <Label className="mb-1 text-xs">
                                            Port
                                        </Label>
                                        <Input
                                            type="number"
                                            min={1}
                                            max={65535}
                                            placeholder="8080"
                                            value={fwPort}
                                            onChange={(e) =>
                                                setFwPort(e.target.value)
                                            }
                                            disabled={
                                                isServerOffline || isDeleting
                                            }
                                        />
                                    </div>
                                    <div className="w-[100px]">
                                        <Label className="mb-1 text-xs">
                                            Protocol
                                        </Label>
                                        <Select
                                            value={fwProtocol}
                                            onValueChange={setFwProtocol}
                                        >
                                            <SelectTrigger>
                                                <SelectValue />
                                            </SelectTrigger>
                                            <SelectContent>
                                                <SelectItem value="tcp">
                                                    TCP
                                                </SelectItem>
                                                <SelectItem value="udp">
                                                    UDP
                                                </SelectItem>
                                                <SelectItem value="both">
                                                    Both
                                                </SelectItem>
                                            </SelectContent>
                                        </Select>
                                    </div>
                                    <div className="w-[100px]">
                                        <Label className="mb-1 text-xs">
                                            Action
                                        </Label>
                                        <Select
                                            value={fwAction}
                                            onValueChange={setFwAction}
                                        >
                                            <SelectTrigger>
                                                <SelectValue />
                                            </SelectTrigger>
                                            <SelectContent>
                                                <SelectItem value="allow">
                                                    Allow
                                                </SelectItem>
                                                <SelectItem value="deny">
                                                    Deny
                                                </SelectItem>
                                            </SelectContent>
                                        </Select>
                                    </div>
                                    <div className="min-w-[120px] flex-1">
                                        <Label className="mb-1 text-xs">
                                            Source IP (optional)
                                        </Label>
                                        <Input
                                            placeholder="0.0.0.0/0"
                                            value={fwSourceIp}
                                            onChange={(e) =>
                                                setFwSourceIp(e.target.value)
                                            }
                                            disabled={
                                                isServerOffline || isDeleting
                                            }
                                        />
                                    </div>
                                    <Button
                                        size="sm"
                                        disabled={
                                            !fwPort ||
                                            isServerOffline ||
                                            isDeleting ||
                                            fwSubmitting
                                        }
                                        onClick={() => {
                                            handleAddFirewallRule(
                                                parseInt(fwPort, 10),
                                                fwProtocol,
                                                fwAction,
                                                fwSourceIp,
                                            );
                                            setFwPort('');
                                            setFwSourceIp('');
                                        }}
                                    >
                                        {fwSubmitting ? (
                                            <Loader2 className="h-4 w-4 animate-spin" />
                                        ) : (
                                            <Plus className="h-4 w-4" />
                                        )}
                                    </Button>
                                </div>

                                {/* Rules Table */}
                                {firewallData.rules.length === 0 ? (
                                    <p className="text-sm text-muted-foreground">
                                        No firewall rules configured.
                                    </p>
                                ) : (
                                    <div className="rounded-md border border-border">
                                        <table className="w-full text-sm">
                                            <thead>
                                                <tr className="border-b border-border text-left text-xs text-muted-foreground">
                                                    <th className="px-3 py-2">
                                                        #
                                                    </th>
                                                    <th className="px-3 py-2">
                                                        To
                                                    </th>
                                                    <th className="px-3 py-2">
                                                        Action
                                                    </th>
                                                    <th className="px-3 py-2">
                                                        From
                                                    </th>
                                                    <th className="px-3 py-2" />
                                                </tr>
                                            </thead>
                                            <tbody>
                                                {firewallData.rules.map(
                                                    (rule) => (
                                                        <tr
                                                            key={rule.number}
                                                            className="border-b border-border last:border-0"
                                                        >
                                                            <td className="px-3 py-2 font-mono text-xs text-muted-foreground">
                                                                {rule.number}
                                                            </td>
                                                            <td className="px-3 py-2 font-mono">
                                                                {rule.to}
                                                            </td>
                                                            <td className="px-3 py-2">
                                                                <Badge
                                                                    variant={
                                                                        rule.action.includes(
                                                                            'ALLOW',
                                                                        )
                                                                            ? 'active'
                                                                            : 'failed'
                                                                    }
                                                                >
                                                                    {
                                                                        rule.action
                                                                    }
                                                                </Badge>
                                                            </td>
                                                            <td className="px-3 py-2 font-mono text-xs">
                                                                {rule.from}
                                                            </td>
                                                            <td className="px-3 py-2 text-right">
                                                                <ConfirmModal
                                                                    title="Delete firewall rule"
                                                                    description={`Delete rule ${rule.number}: ${rule.action} ${rule.to} from ${rule.from}`}
                                                                    confirmLabel="Delete rule"
                                                                    variant="destructive"
                                                                    trigger={
                                                                        <button
                                                                            className="rounded p-1 text-muted-foreground hover:bg-destructive/10 hover:text-destructive"
                                                                            disabled={
                                                                                isServerOffline ||
                                                                                isDeleting ||
                                                                                fwSubmitting
                                                                            }
                                                                        >
                                                                            <Trash2 className="h-3.5 w-3.5" />
                                                                        </button>
                                                                    }
                                                                    onConfirm={() =>
                                                                        handleDeleteFirewallRule(
                                                                            rule.number,
                                                                        )
                                                                    }
                                                                />
                                                            </td>
                                                        </tr>
                                                    ),
                                                )}
                                            </tbody>
                                        </table>
                                    </div>
                                )}
                            </>
                        )}

                        {firewallData && firewallData.status === 'inactive' && (
                            <p className="text-sm text-muted-foreground">
                                Firewall is disabled. Enable it to manage rules.
                            </p>
                        )}
                    </CardContent>
                </Card>

                {server.ssh_key && (
                    <Card>
                        <CardHeader className="flex flex-row items-center justify-between">
                            <CardTitle className="text-base font-semibold">
                                Public SSH Key
                            </CardTitle>
                            <Button
                                variant="outline"
                                size="sm"
                                onClick={handleCopyPublicKey}
                            >
                                {copied ? (
                                    <Check className="mr-2 h-4 w-4" />
                                ) : (
                                    <Copy className="mr-2 h-4 w-4" />
                                )}
                                {copied ? 'Copied' : 'Copy'}
                            </Button>
                        </CardHeader>
                        <CardContent>
                            <p className="mb-2 text-xs text-muted-foreground">
                                Add this key to your server's{' '}
                                <code className="rounded bg-muted px-1 py-0.5">
                                    ~/.ssh/authorized_keys
                                </code>{' '}
                                file.
                            </p>
                            <textarea
                                readOnly
                                value={server.ssh_key.public_key}
                                rows={4}
                                className="w-full rounded-md border border-border bg-muted p-3 font-mono text-xs text-foreground focus:outline-none"
                            />
                            {server.ssh_key.fingerprint && (
                                <p className="mt-2 text-xs text-muted-foreground">
                                    Fingerprint:{' '}
                                    <span className="font-mono">
                                        {server.ssh_key.fingerprint}
                                    </span>
                                </p>
                            )}
                        </CardContent>
                    </Card>
                )}
            </div>
        </AppLayout>
    );
}

function MetricsChart({
    label,
    data,
    color,
}: {
    label: string;
    data: number[];
    color: string;
}) {
    if (data.length < 2) {
        return null;
    }

    const max = Math.max(...data, 100);
    const width = 300;
    const height = 80;
    const points = data.map((v, i) => ({
        x: (i / (data.length - 1)) * width,
        y: height - (v / max) * height,
    }));
    const pathD = points
        .map((p, i) => `${i === 0 ? 'M' : 'L'} ${p.x} ${p.y}`)
        .join(' ');
    const areaD = `${pathD} L ${width} ${height} L 0 ${height} Z`;
    const current = data[data.length - 1];
    const avg = Math.round(data.reduce((a, b) => a + b, 0) / data.length);

    return (
        <div>
            <div className="mb-1 flex items-baseline justify-between">
                <span className="text-xs font-medium text-muted-foreground">
                    {label}
                </span>
                <span className="font-mono text-xs" style={{ color }}>
                    {current.toFixed(1)}%
                </span>
            </div>
            <svg
                viewBox={`0 0 ${width} ${height}`}
                className="w-full"
                preserveAspectRatio="none"
            >
                <path d={areaD} fill={color} fillOpacity="0.1" />
                <path
                    d={pathD}
                    fill="none"
                    stroke={color}
                    strokeWidth="1.5"
                    strokeLinejoin="round"
                />
            </svg>
            <div className="mt-1 flex justify-between text-[10px] text-muted-foreground/50">
                <span>avg: {avg}%</span>
                <span>{data.length} samples</span>
            </div>
        </div>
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
    color: 'blue' | 'amber' | 'green' | 'red';
}) {
    const colorMap = {
        blue: '[&_[data-slot=progress-indicator]]:bg-blue-500 bg-blue-500/20',
        amber: '[&_[data-slot=progress-indicator]]:bg-amber-500 bg-amber-500/20',
        green: '[&_[data-slot=progress-indicator]]:bg-green-500 bg-green-500/20',
        red: '[&_[data-slot=progress-indicator]]:bg-red-500 bg-red-500/20',
    };

    return (
        <Card>
            <CardHeader className="flex flex-row items-center justify-between pb-2">
                <CardTitle className="text-sm font-medium text-muted-foreground">
                    {title}
                </CardTitle>
                <Icon className="h-4 w-4 text-muted-foreground" />
            </CardHeader>
            <CardContent className="space-y-2">
                <div className="font-mono text-2xl font-bold tracking-tight">
                    {value}
                </div>
                {subtitle && (
                    <p className="text-xs text-muted-foreground">{subtitle}</p>
                )}
                <Progress value={progress} className={colorMap[color]} />
            </CardContent>
        </Card>
    );
}

function InfoRow({
    label,
    value,
    mono,
}: {
    label: string;
    value: string;
    mono?: boolean;
}) {
    return (
        <div className="flex items-center justify-between text-sm">
            <span className="text-muted-foreground">{label}</span>
            <span className={mono ? 'font-mono' : ''}>{value}</span>
        </div>
    );
}
