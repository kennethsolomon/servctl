import { Head } from '@inertiajs/react';
import {
    Loader2,
    Terminal as TerminalIcon,
    Trash2,
    Download,
} from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import type { FormEvent, KeyboardEvent } from 'react';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { getCsrfToken } from '@/lib/utils';
import type { BreadcrumbItem } from '@/types';

type Project = { id: number; name: string };
type Server = {
    id: number;
    name: string;
    ip: string;
    ssh_user: string;
    os: string | null;
};
type Site = {
    id: number;
    domain: string;
    type: string;
    server: Server;
};

type HistoryEntry = {
    command: string;
    output: string;
    exit_code: number;
    duration: number;
    timestamp: string;
};

function formatDuration(ms: number): string {
    if (ms < 1000) {
        return `${ms}ms`;
    }

    return `${(ms / 1000).toFixed(1)}s`;
}

function now(): string {
    return new Date().toLocaleTimeString('en-US', { hour12: false });
}

const QUICK_COMMANDS_BY_TYPE: Record<string, { label: string; cmd: string }[]> =
    {
        laravel: [
            { label: 'php artisan', cmd: 'php artisan' },
            { label: 'composer', cmd: 'composer' },
            { label: 'npm run', cmd: 'npm run' },
            { label: 'logs', cmd: 'tail -50 storage/logs/laravel.log' },
            { label: 'migrate:status', cmd: 'php artisan migrate:status' },
            { label: 'queue:restart', cmd: 'php artisan queue:restart' },
            { label: '.env', cmd: 'cat .env' },
            { label: 'disk', cmd: 'df -h /' },
        ],
        'laravel-echo': [
            { label: 'php artisan', cmd: 'php artisan' },
            { label: 'composer', cmd: 'composer' },
            { label: 'npm run', cmd: 'npm run' },
            { label: 'logs', cmd: 'tail -50 storage/logs/laravel.log' },
            { label: 'migrate:status', cmd: 'php artisan migrate:status' },
            { label: 'queue:restart', cmd: 'php artisan queue:restart' },
            { label: 'reverb', cmd: 'supervisorctl status' },
            { label: '.env', cmd: 'cat .env' },
        ],
        nextjs: [
            { label: 'npm run', cmd: 'npm run' },
            { label: 'pm2', cmd: 'pm2' },
            { label: 'pm2 status', cmd: 'pm2 status' },
            { label: 'pm2 logs', cmd: 'pm2 logs --nostream --lines 50' },
            { label: 'node', cmd: 'node' },
            { label: '.env', cmd: 'cat .env.local 2>/dev/null || cat .env' },
            { label: 'disk', cmd: 'df -h /' },
        ],
        nuxtjs: [
            { label: 'npm run', cmd: 'npm run' },
            { label: 'pm2', cmd: 'pm2' },
            { label: 'pm2 status', cmd: 'pm2 status' },
            { label: 'pm2 logs', cmd: 'pm2 logs --nostream --lines 50' },
            { label: 'node', cmd: 'node' },
            { label: '.env', cmd: 'cat .env' },
            { label: 'disk', cmd: 'df -h /' },
        ],
        nodejs: [
            { label: 'npm run', cmd: 'npm run' },
            { label: 'pm2', cmd: 'pm2' },
            { label: 'pm2 status', cmd: 'pm2 status' },
            { label: 'pm2 logs', cmd: 'pm2 logs --nostream --lines 50' },
            { label: 'node', cmd: 'node' },
            { label: '.env', cmd: 'cat .env' },
            { label: 'disk', cmd: 'df -h /' },
        ],
        static: [
            { label: 'npm run', cmd: 'npm run' },
            { label: 'ls', cmd: 'ls -la' },
            { label: 'disk', cmd: 'df -h /' },
            { label: 'nginx', cmd: 'systemctl status nginx --no-pager -l' },
        ],
        wordpress: [
            { label: 'wp', cmd: 'wp' },
            { label: 'wp plugin list', cmd: 'wp plugin list' },
            { label: 'wp theme list', cmd: 'wp theme list' },
            {
                label: 'php-fpm',
                cmd: 'systemctl status php*-fpm --no-pager -l',
            },
            { label: 'disk', cmd: 'df -h /' },
            { label: 'nginx', cmd: 'systemctl status nginx --no-pager -l' },
        ],
    };

const DEFAULT_QUICK_COMMANDS = [
    { label: 'ls', cmd: 'ls -la' },
    { label: '.env', cmd: 'cat .env' },
    { label: 'disk', cmd: 'df -h /' },
    { label: 'nginx', cmd: 'systemctl status nginx --no-pager -l' },
];

export default function SiteTerminal({
    project,
    site,
    initialCwd,
}: {
    project: Project;
    site: Site;
    initialCwd: string;
}) {
    const server = site.server;
    const storageKey = `servctl-terminal-site-${site.id}`;
    const quickCommands =
        QUICK_COMMANDS_BY_TYPE[site.type] ?? DEFAULT_QUICK_COMMANDS;

    function loadState() {
        try {
            const saved = sessionStorage.getItem(storageKey);

            if (saved) {
                return JSON.parse(saved);
            }
        } catch {
            /* sessionStorage unavailable */
        }

        return null;
    }

    const saved = loadState();

    const [command, setCommand] = useState('');
    const [history, setHistory] = useState<HistoryEntry[]>(
        saved?.history ?? [],
    );
    const [commandHistory, setCommandHistory] = useState<string[]>(
        saved?.commandHistory ?? [],
    );
    const [historyIndex, setHistoryIndex] = useState(-1);
    const [running, setRunning] = useState(false);
    const [runningCommand, setRunningCommand] = useState('');
    const [cwd, setCwd] = useState(saved?.cwd ?? initialCwd);
    const terminalRef = useRef<HTMLDivElement>(null);
    const inputRef = useRef<HTMLInputElement>(null);

    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Projects', href: '/projects' },
        { title: project.name, href: `/projects/${project.id}` },
        {
            title: site.domain,
            href: `/projects/${project.id}/sites/${site.id}`,
        },
        {
            title: 'Terminal',
            href: `/projects/${project.id}/sites/${site.id}/terminal`,
        },
    ];

    useEffect(() => {
        try {
            sessionStorage.setItem(
                storageKey,
                JSON.stringify({ history, commandHistory, cwd }),
            );
        } catch {
            /* sessionStorage unavailable */
        }
    }, [history, commandHistory, cwd, storageKey]);

    useEffect(() => {
        if (terminalRef.current) {
            terminalRef.current.scrollTop = terminalRef.current.scrollHeight;
        }
    }, [history, running]);

    useEffect(() => {
        inputRef.current?.focus();
    }, []);

    async function executeCommand(cmd: string) {
        cmd = cmd.trim();

        if (!cmd || running) {
            return;
        }

        setCommand('');
        setRunning(true);
        setRunningCommand(cmd);
        setCommandHistory((prev) => {
            if (prev[prev.length - 1] === cmd) {
                return prev;
            }

            return [...prev, cmd];
        });
        setHistoryIndex(-1);

        const startTime = performance.now();

        try {
            const quotedCwd = `'${cwd.replace(/'/g, "'\\''")}'`;
            const fullCmd = `cd ${quotedCwd} && ${cmd} && pwd`;

            const response = await fetch(`/servers/${server.id}/terminal`, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-XSRF-TOKEN': getCsrfToken(),
                    Accept: 'application/json',
                },
                credentials: 'same-origin',
                body: JSON.stringify({ command: fullCmd }),
            });

            const data = await response.json();
            const duration = Math.round(performance.now() - startTime);

            let output = data.output ?? '';
            const exitCode = data.exit_code ?? 0;

            if (exitCode === 0 && output) {
                const lines = output.trimEnd().split('\n');
                const lastLine = lines[lines.length - 1];

                if (
                    lastLine.startsWith('/') &&
                    !cmd.startsWith('cat ') &&
                    !cmd.startsWith('echo ') &&
                    !/[;&|`$<>\\!"{}()*?[\]]/.test(lastLine)
                ) {
                    setCwd(lastLine);
                    output = lines.slice(0, -1).join('\n');
                }
            }

            if (cmd === 'clear') {
                setHistory([]);
                setRunning(false);
                setRunningCommand('');

                return;
            }

            setHistory((prev) => [
                ...prev,
                {
                    command: cmd,
                    output,
                    exit_code: exitCode,
                    duration,
                    timestamp: now(),
                },
            ]);
        } catch {
            setHistory((prev) => [
                ...prev,
                {
                    command: cmd,
                    output: 'Network error. Could not reach the server.',
                    exit_code: 1,
                    duration: Math.round(performance.now() - startTime),
                    timestamp: now(),
                },
            ]);
        } finally {
            setRunning(false);
            setRunningCommand('');
            inputRef.current?.focus();
        }
    }

    function handleSubmit(e: FormEvent) {
        e.preventDefault();
        executeCommand(command);
    }

    function handleKeyDown(e: KeyboardEvent<HTMLInputElement>) {
        if (e.key === 'ArrowUp') {
            e.preventDefault();

            if (commandHistory.length === 0) {
                return;
            }

            const newIndex =
                historyIndex === -1
                    ? commandHistory.length - 1
                    : Math.max(0, historyIndex - 1);
            setHistoryIndex(newIndex);
            setCommand(commandHistory[newIndex]);
        } else if (e.key === 'ArrowDown') {
            e.preventDefault();

            if (historyIndex === -1) {
                return;
            }

            const newIndex = historyIndex + 1;

            if (newIndex >= commandHistory.length) {
                setHistoryIndex(-1);
                setCommand('');
            } else {
                setHistoryIndex(newIndex);
                setCommand(commandHistory[newIndex]);
            }
        } else if (e.key === 'l' && e.ctrlKey) {
            e.preventDefault();
            setHistory([]);
            setCommandHistory([]);
            setCwd(initialCwd);
            sessionStorage.removeItem(storageKey);
        } else if (
            e.key === 'c' &&
            e.ctrlKey &&
            !window.getSelection()?.toString()
        ) {
            e.preventDefault();

            if (running) {
                return;
            }

            setCommand('');
        } else if (e.key === 'Tab') {
            e.preventDefault();
            const partial = command.trim();

            if (partial) {
                const match = quickCommands.find((qc) =>
                    qc.cmd.startsWith(partial),
                );

                if (match) {
                    setCommand(match.cmd);
                }
            }
        }
    }

    function handleExport() {
        const content = history
            .map((e) => `$ ${e.command}\n${e.output}`)
            .join('\n\n');
        const blob = new Blob([content], { type: 'text/plain' });
        const url = URL.createObjectURL(blob);
        const a = document.createElement('a');
        a.href = url;
        a.download = `terminal-${site.domain}-${new Date().toISOString().slice(0, 10)}.txt`;
        a.click();
        URL.revokeObjectURL(url);
    }

    const prompt = `${server.ssh_user}@${server.name}`;
    const shortCwd = cwd.replace(/^\/root$/, '~').replace(/^\/root\//, '~/');

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={`Terminal — ${site.domain}`} />
            <div className="flex h-full flex-1 flex-col gap-3 p-6">
                <div className="mb-6 flex items-start justify-between border-b border-border pb-6">
                    <div className="flex items-center gap-3">
                        <TerminalIcon className="h-5 w-5 text-muted-foreground" />
                        <div>
                            <h1 className="text-3xl font-bold tracking-tight">
                                Terminal
                            </h1>
                            <p className="mt-1 text-xs text-muted-foreground">
                                {site.domain} — {server.ssh_user}@{server.ip}
                            </p>
                        </div>
                    </div>
                    <div className="flex items-center gap-2">
                        <Button
                            variant="ghost"
                            size="sm"
                            onClick={handleExport}
                            disabled={history.length === 0}
                        >
                            <Download className="mr-1.5 h-3.5 w-3.5" />
                            Export
                        </Button>
                        <Button
                            variant="ghost"
                            size="sm"
                            onClick={() => {
                                setHistory([]);
                                setCommandHistory([]);
                                setCwd(initialCwd);
                                sessionStorage.removeItem(storageKey);
                            }}
                        >
                            <Trash2 className="mr-1.5 h-3.5 w-3.5" />
                            Clear
                        </Button>
                    </div>
                </div>

                <div className="flex flex-wrap items-center gap-1.5">
                    <span className="mr-1 text-xs text-muted-foreground">
                        Quick:
                    </span>
                    {quickCommands.map((qc) => (
                        <button
                            key={qc.label}
                            onClick={() => executeCommand(qc.cmd)}
                            disabled={running}
                            className="rounded border border-border bg-muted/50 px-2 py-0.5 font-mono text-xs text-muted-foreground transition-colors hover:bg-muted hover:text-foreground disabled:opacity-50"
                        >
                            {qc.label}
                        </button>
                    ))}
                </div>

                <div
                    ref={terminalRef}
                    className="min-h-0 flex-1 overflow-y-auto rounded-lg border border-border bg-[#0a0a0a] p-4 font-mono text-[13px] leading-[1.6]"
                    onClick={() => inputRef.current?.focus()}
                >
                    {history.length === 0 && !running && (
                        <div className="mb-4 space-y-1 text-muted-foreground">
                            <div className="font-bold text-[var(--primary-bright)]">
                                servctl terminal
                            </div>
                            <div>
                                Connected to{' '}
                                <span className="font-medium text-green-400">
                                    {site.domain}
                                </span>{' '}
                                on {server.name} ({server.ip})
                            </div>
                            <div className="text-xs">
                                Working directory:{' '}
                                <span className="text-blue-400">
                                    {initialCwd}
                                </span>
                            </div>
                            <div className="mt-2 border-t border-border/30 pt-2 text-xs">
                                <span className="text-muted-foreground/70">
                                    Shortcuts:{' '}
                                </span>
                                <span className="text-muted-foreground/50">
                                    Arrow Up/Down
                                </span>{' '}
                                history
                                <span className="text-muted-foreground/30">
                                    {' '}
                                    |{' '}
                                </span>
                                <span className="text-muted-foreground/50">
                                    Ctrl+L
                                </span>{' '}
                                clear
                                <span className="text-muted-foreground/30">
                                    {' '}
                                    |{' '}
                                </span>
                                <span className="text-muted-foreground/50">
                                    Ctrl+C
                                </span>{' '}
                                cancel input
                                <span className="text-muted-foreground/30">
                                    {' '}
                                    |{' '}
                                </span>
                                <span className="text-muted-foreground/50">
                                    Tab
                                </span>{' '}
                                autocomplete
                            </div>
                        </div>
                    )}

                    {history.map((entry, i) => (
                        <div key={i} className="group mb-2">
                            <div className="flex items-baseline">
                                <span className="text-green-500">{prompt}</span>
                                <span className="text-muted-foreground/60">
                                    :
                                </span>
                                <span className="text-blue-400">
                                    {shortCwd}
                                </span>
                                <span className="text-muted-foreground/60">
                                    ${' '}
                                </span>
                                <span className="text-foreground">
                                    {entry.command}
                                </span>
                                <span className="ml-auto shrink-0 pl-4 text-[10px] text-muted-foreground/40 opacity-0 transition-opacity group-hover:opacity-100">
                                    {entry.timestamp} ·{' '}
                                    {formatDuration(entry.duration)}
                                    {entry.exit_code !== 0 && (
                                        <span className="ml-1 text-red-500">
                                            exit {entry.exit_code}
                                        </span>
                                    )}
                                </span>
                            </div>
                            {entry.output && (
                                <pre
                                    className={`mt-0.5 text-[12px] leading-[1.5] break-words whitespace-pre-wrap ${entry.exit_code !== 0 ? 'text-red-400' : 'text-muted-foreground/80'}`}
                                >
                                    {entry.output}
                                </pre>
                            )}
                        </div>
                    ))}

                    {running && (
                        <div className="mb-2">
                            <div className="flex items-baseline">
                                <span className="text-green-500">{prompt}</span>
                                <span className="text-muted-foreground/60">
                                    :
                                </span>
                                <span className="text-blue-400">
                                    {shortCwd}
                                </span>
                                <span className="text-muted-foreground/60">
                                    ${' '}
                                </span>
                                <span className="text-foreground">
                                    {runningCommand}
                                </span>
                            </div>
                            <div className="mt-1 ml-1 flex items-center gap-2">
                                <Loader2 className="h-3 w-3 animate-spin text-yellow-500" />
                                <span className="text-xs text-yellow-500/70">
                                    executing...
                                </span>
                            </div>
                        </div>
                    )}

                    {!running && (
                        <form
                            onSubmit={handleSubmit}
                            className="flex items-baseline"
                        >
                            <span className="text-green-500">{prompt}</span>
                            <span className="text-muted-foreground/60">:</span>
                            <span className="text-blue-400">{shortCwd}</span>
                            <span className="text-muted-foreground/60">$ </span>
                            <input
                                ref={inputRef}
                                type="text"
                                value={command}
                                onChange={(e) => setCommand(e.target.value)}
                                onKeyDown={handleKeyDown}
                                className="flex-1 bg-transparent text-foreground caret-green-500 outline-none"
                                autoComplete="off"
                                spellCheck={false}
                                autoFocus
                            />
                        </form>
                    )}
                </div>

                <div className="flex items-center justify-between px-1 font-mono text-[10px] text-muted-foreground/50">
                    <span>
                        {server.ssh_user}@{server.ip}:{shortCwd}
                    </span>
                    <span>
                        {history.length} command
                        {history.length !== 1 ? 's' : ''} ·{' '}
                        {commandHistory.length} in history
                    </span>
                </div>
            </div>
        </AppLayout>
    );
}
