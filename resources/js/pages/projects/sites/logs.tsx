import { Head } from '@inertiajs/react';
import { FileText, Loader2, RefreshCw } from 'lucide-react';
import { useCallback, useEffect, useRef, useState } from 'react';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import AppLayout from '@/layouts/app-layout';
import type { BreadcrumbItem } from '@/types';

type Server = {
    id: number;
    name: string;
    ip: string;
};

type Site = {
    id: number;
    domain: string;
    type: string;
    server: Server;
};

type Project = {
    id: number;
    name: string;
};

type LogFile = {
    key: string;
    label: string;
    description: string;
};

function getCsrfToken(): string {
    const token = document.cookie
        .split('; ')
        .find((row) => row.startsWith('XSRF-TOKEN='))
        ?.split('=')[1];

    return token ? decodeURIComponent(token) : '';
}

const logFiles: LogFile[] = [
    {
        key: 'laravel',
        label: 'Laravel',
        description: 'storage/logs/laravel.log',
    },
    {
        key: 'nginx-access',
        label: 'Nginx Access',
        description: '/var/log/nginx/access.log',
    },
    {
        key: 'nginx-error',
        label: 'Nginx Error',
        description: '/var/log/nginx/error.log',
    },
    {
        key: 'supervisor-reverb',
        label: 'Reverb',
        description: 'Reverb WebSocket server log',
    },
    {
        key: 'supervisor-worker',
        label: 'Queue Worker',
        description: 'Queue worker process log',
    },
];

export default function SiteLogs({
    project,
    site,
}: {
    project: Project;
    site: Site;
}) {
    const [activeLog, setActiveLog] = useState('laravel');
    const [output, setOutput] = useState('');
    const [logPath, setLogPath] = useState('');
    const [loading, setLoading] = useState(false);
    const [autoRefresh, setAutoRefresh] = useState(false);
    const terminalRef = useRef<HTMLDivElement>(null);
    const intervalRef = useRef<ReturnType<typeof setInterval> | null>(null);

    const p = `/projects/${project.id}/sites/${site.id}`;

    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Projects', href: '/projects' },
        { title: project.name, href: `/projects/${project.id}` },
        { title: site.domain, href: p },
        { title: 'Logs', href: `${p}/logs` },
    ];

    const fetchLog = useCallback(
        async (file: string) => {
            setLoading(true);

            try {
                const response = await fetch(
                    `${p}/logs/tail?file=${file}&lines=200`,
                    {
                        headers: {
                            'X-XSRF-TOKEN': getCsrfToken(),
                            Accept: 'application/json',
                        },
                        credentials: 'same-origin',
                    },
                );

                if (response.ok) {
                    const data = await response.json();
                    setOutput(data.output ?? '');
                    setLogPath(data.path ?? '');
                }
            } finally {
                setLoading(false);
            }
        },
        [p],
    );

    useEffect(() => {
        fetchLog(activeLog);
    }, [activeLog, fetchLog]);

    useEffect(() => {
        if (terminalRef.current) {
            terminalRef.current.scrollTop = terminalRef.current.scrollHeight;
        }
    }, [output]);

    useEffect(() => {
        if (autoRefresh) {
            intervalRef.current = setInterval(() => {
                fetchLog(activeLog);
            }, 3000);
        }

        return () => {
            if (intervalRef.current) {
                clearInterval(intervalRef.current);
                intervalRef.current = null;
            }
        };
    }, [autoRefresh, activeLog, fetchLog]);

    const activeFile = logFiles.find((f) => f.key === activeLog);

    // Filter log files based on site type
    const availableLogs = logFiles.filter((f) => {
        if (
            f.key === 'laravel' &&
            !['laravel', 'laravel-echo'].includes(site.type)
        ) {
            return false;
        }

        return true;
    });

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={`Logs — ${site.domain}`} />
            <div className="flex h-full flex-1 flex-col gap-4 p-6">
                <div className="mb-6 flex items-start justify-between border-b border-border pb-6">
                    <div className="flex items-center gap-3">
                        <FileText className="h-5 w-5 text-muted-foreground" />
                        <div>
                            <h1 className="text-3xl font-bold tracking-tight">
                                Logs
                            </h1>
                            <p className="mt-1 text-sm text-muted-foreground">
                                <span className="font-mono">{site.domain}</span>{' '}
                                on {site.server.name}
                            </p>
                        </div>
                    </div>
                    <div className="flex items-center gap-4">
                        <div className="flex items-center gap-2 text-sm text-muted-foreground">
                            <a href={p} className="hover:text-foreground">
                                Overview
                            </a>
                            <span>|</span>
                            <span className="font-medium text-foreground">
                                Logs
                            </span>
                            <span>|</span>
                            <a
                                href={`${p}/env`}
                                className="hover:text-foreground"
                            >
                                Environment
                            </a>
                            <span>|</span>
                            <a
                                href={`${p}/settings`}
                                className="hover:text-foreground"
                            >
                                Settings
                            </a>
                        </div>
                    </div>
                </div>

                <div className="flex flex-1 gap-4">
                    {/* Sidebar */}
                    <div className="w-48 shrink-0 space-y-1">
                        {availableLogs.map((file) => (
                            <button
                                key={file.key}
                                onClick={() => setActiveLog(file.key)}
                                className={`w-full rounded-md px-3 py-2 text-left text-sm transition-colors ${
                                    activeLog === file.key
                                        ? 'bg-primary/10 font-medium text-primary'
                                        : 'text-muted-foreground hover:bg-muted hover:text-foreground'
                                }`}
                            >
                                {file.label}
                            </button>
                        ))}
                    </div>

                    {/* Log viewer */}
                    <Card className="flex flex-1 flex-col">
                        <CardHeader className="flex flex-row items-center justify-between py-3">
                            <div>
                                <CardTitle className="text-sm font-medium">
                                    {activeFile?.label}
                                </CardTitle>
                                <p className="mt-0.5 font-mono text-xs text-muted-foreground">
                                    {logPath}
                                </p>
                            </div>
                            <div className="flex items-center gap-2">
                                <Button
                                    variant={
                                        autoRefresh ? 'default' : 'outline'
                                    }
                                    size="sm"
                                    onClick={() => setAutoRefresh(!autoRefresh)}
                                >
                                    {autoRefresh && (
                                        <Loader2 className="mr-1.5 h-3 w-3 animate-spin" />
                                    )}
                                    {autoRefresh ? 'Live' : 'Auto-refresh'}
                                </Button>
                                <Button
                                    variant="outline"
                                    size="sm"
                                    onClick={() => fetchLog(activeLog)}
                                    disabled={loading}
                                >
                                    <RefreshCw
                                        className={`mr-1.5 h-3 w-3 ${loading ? 'animate-spin' : ''}`}
                                    />
                                    Refresh
                                </Button>
                            </div>
                        </CardHeader>
                        <CardContent className="flex-1 p-0">
                            <div
                                ref={terminalRef}
                                className="h-[calc(100vh-280px)] overflow-y-auto rounded-b-lg bg-[#0a0a0a] p-4 font-mono text-xs leading-relaxed"
                            >
                                {loading && !output ? (
                                    <div className="flex items-center justify-center gap-2 py-8">
                                        <Loader2 className="h-4 w-4 animate-spin text-yellow-500" />
                                        <span className="text-muted-foreground">
                                            Loading log...
                                        </span>
                                    </div>
                                ) : output ? (
                                    output.split('\n').map((line, i) => (
                                        <div
                                            key={i}
                                            className={lineColor(line)}
                                        >
                                            {line}
                                        </div>
                                    ))
                                ) : (
                                    <div className="py-8 text-center text-muted-foreground">
                                        Log file is empty or does not exist yet.
                                    </div>
                                )}
                            </div>
                        </CardContent>
                    </Card>
                </div>
            </div>
        </AppLayout>
    );
}

function lineColor(line: string): string {
    if (/\b(ERROR|EMERGENCY|ALERT|CRITICAL)\b/i.test(line)) {
        return 'text-red-400';
    }

    if (/\b(WARNING|WARN)\b/i.test(line)) {
        return 'text-yellow-400';
    }

    if (/\b(INFO)\b/i.test(line)) {
        return 'text-blue-400';
    }

    if (/\b(DEBUG)\b/i.test(line)) {
        return 'text-green-400';
    }

    if (/\b(500|502|503|504|404|403|401)\b/.test(line)) {
        return 'text-red-400';
    }

    if (/^\[.*\]\s/.test(line)) {
        return 'text-muted-foreground';
    }

    return 'text-muted-foreground';
}
