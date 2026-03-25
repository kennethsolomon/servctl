import { Head, router, useForm } from '@inertiajs/react';
import {
    AlertTriangle,
    Check,
    ChevronDown,
    ChevronRight,
    Copy,
    Database as DatabaseIcon,
    Download,
    Eye,
    EyeOff,
    KeyRound,
    Link2,
    Loader2,
    Play,
    RefreshCw,
    RotateCcw,
    Trash2,
    Unlink,
    Upload,
    X,
} from 'lucide-react';
import { Fragment, useCallback, useEffect, useRef, useState } from 'react';
import type { FormEvent } from 'react';
import { ConfirmModal } from '@/components/confirm-modal';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import {
    Dialog,
    DialogContent,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';
import AppLayout from '@/layouts/app-layout';
import { getCsrfToken } from '@/lib/utils';
import type { BreadcrumbItem } from '@/types';

type Project = {
    id: number;
    name: string;
};

type Server = {
    id: number;
    name: string;
    ip: string;
};

type DbUser = {
    id: number;
    username: string;
};

type Backup = {
    id: number;
    filename: string | null;
    size_bytes: number | null;
    status: string;
    created_at: string;
};

type LinkedSite = {
    id: number;
    domain: string;
};

type Database = {
    id: number;
    name: string;
    type: string;
    status: string;
    backup_frequency: string;
    backup_retention_days: number;
    last_backup_at: string | null;
    server: Server;
    database_users: DbUser[];
    backups: Backup[];
    linked_site: LinkedSite | null;
};

type ConnectionInfo = {
    host: string;
    port: string;
    database: string;
    username: string;
};

type RevealedCredentials = {
    password: string;
    connection_string: string;
    laravel_env: string;
    database_url: string;
};

type Site = {
    id: number;
    domain: string;
};

type QueryResult = {
    columns: string[];
    rows: string[][];
    row_count: number;
    truncated: boolean;
    execution_time: number;
    message?: string;
};

type TableInfo = {
    name: string;
    rows: number;
    engine: string;
    size: number;
};

type ColumnInfo = {
    column: string;
    type: string;
    nullable: boolean;
    key: string;
    default: string;
    extra?: string;
};

function formatBytes(bytes: number | null): string {
    if (bytes == null) {
        return '-';
    }

    if (bytes < 1024) {
        return `${bytes} B`;
    }

    if (bytes < 1024 * 1024) {
        return `${(bytes / 1024).toFixed(1)} KB`;
    }

    return `${(bytes / (1024 * 1024)).toFixed(1)} MB`;
}

function formatDate(dateString: string | null): string {
    if (!dateString) {
        return '-';
    }

    const date = new Date(dateString);

    return date.toLocaleDateString('en-US', {
        month: 'short',
        day: 'numeric',
        hour: '2-digit',
        minute: '2-digit',
    });
}

function CopyButton({ text }: { text: string }) {
    const [copied, setCopied] = useState(false);

    function handleCopy() {
        navigator.clipboard.writeText(text);
        setCopied(true);
        setTimeout(() => setCopied(false), 2000);
    }

    return (
        <Button
            variant="ghost"
            size="sm"
            className="h-7 w-7 p-0"
            onClick={handleCopy}
        >
            {copied ? (
                <Check className="h-3.5 w-3.5 text-green-500" />
            ) : (
                <Copy className="h-3.5 w-3.5" />
            )}
        </Button>
    );
}

export default function DatabaseShow({
    project,
    database,
    connectionInfo,
    sites,
}: {
    project: Project;
    database: Database;
    connectionInfo: ConnectionInfo | null;
    sites: Site[];
}) {
    const [resetUserId, setResetUserId] = useState<number | null>(null);
    const [linkSiteOpen, setLinkSiteOpen] = useState(false);
    const [showPassword, setShowPassword] = useState(false);
    const [credentials, setCredentials] = useState<RevealedCredentials | null>(
        null,
    );
    const [loadingCredentials, setLoadingCredentials] = useState(false);

    // Management panel state
    const [importOpen, setImportOpen] = useState(false);
    const [importFile, setImportFile] = useState<File | null>(null);
    const [importing, setImporting] = useState(false);
    const [dragging, setDragging] = useState(false);
    const fileInputRef = useRef<HTMLInputElement>(null);

    const [importProgress, setImportProgress] = useState<{
        percent: number;
        stage: string;
        status: string;
    } | null>(null);
    const [dropExisting, setDropExisting] = useState(false);
    const [dropConfirmText, setDropConfirmText] = useState('');
    const [dropping, setDropping] = useState(false);

    const [query, setQuery] = useState('');
    const [queryResult, setQueryResult] = useState<QueryResult | null>(null);
    const [queryError, setQueryError] = useState<string | null>(null);
    const [queryLoading, setQueryLoading] = useState(false);

    const [tables, setTables] = useState<TableInfo[]>([]);
    const [tablesLoading, setTablesLoading] = useState(false);
    const [tablesError, setTablesError] = useState<string | null>(null);
    const [expandedTable, setExpandedTable] = useState<string | null>(null);
    const [tableStructures, setTableStructures] = useState<
        Record<string, ColumnInfo[]>
    >({});
    const [structureLoading, setStructureLoading] = useState<string | null>(
        null,
    );

    const p = `/projects/${project.id}/databases/${database.id}`;

    // Poll import progress from cache-backed endpoint
    useEffect(() => {
        if (
            !importProgress ||
            importProgress.status === 'completed' ||
            importProgress.status === 'failed'
        ) {
            return;
        }

        const interval = setInterval(async () => {
            try {
                const res = await fetch(`${p}/import-status`, {
                    headers: {
                        'X-XSRF-TOKEN': getCsrfToken(),
                        Accept: 'application/json',
                    },
                    credentials: 'same-origin',
                });

                if (res.ok) {
                    const data = await res.json();

                    if (data.status !== 'pending') {
                        setImportProgress(data);
                    }

                    if (
                        data.status === 'completed' ||
                        data.status === 'failed'
                    ) {
                        clearInterval(interval);
                        setTimeout(() => router.reload(), 2000);
                    }
                }
            } catch {
                // polling failure is non-critical
            }
        }, 1500);

        return () => clearInterval(interval);
        // eslint-disable-next-line react-hooks/exhaustive-deps -- only restart polling when status changes, not on every progress update
    }, [p, importProgress?.status]);

    async function revealCredentials() {
        if (credentials) {
            setShowPassword(!showPassword);

            return;
        }

        setLoadingCredentials(true);

        try {
            const res = await fetch(`${p}/credentials`, {
                headers: { 'X-XSRF-TOKEN': getCsrfToken() },
                credentials: 'same-origin',
            });

            if (res.ok) {
                const data = await res.json();
                setCredentials(data);
                setShowPassword(true);
            }
        } catch {
            // JSON parse error or network error — loading resets via finally
        } finally {
            setLoadingCredentials(false);
        }
    }

    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Projects', href: '/projects' },
        { title: project.name, href: `/projects/${project.id}` },
        { title: database.name, href: p },
    ];

    const userForm = useForm({
        username: '',
        password: '',
    });

    const resetForm = useForm({
        password: '',
    });

    const linkForm = useForm({
        site_id: '',
    });

    function handleAddUser(e: FormEvent) {
        e.preventDefault();
        userForm.post(`${p}/users`, {
            onSuccess: () => userForm.reset(),
        });
    }

    function handleResetPassword(e: FormEvent) {
        e.preventDefault();

        if (resetUserId == null) {
            return;
        }

        resetForm.post(`${p}/users/${resetUserId}/reset-password`, {
            onSuccess: () => {
                resetForm.reset();
                setResetUserId(null);
            },
        });
    }

    function handleBackup() {
        router.post(`${p}/backup`);
    }

    async function handleImport() {
        if (!importFile) {
            return;
        }

        setImporting(true);
        setImportOpen(false);
        setImportProgress({
            percent: 0,
            stage: 'Uploading file...',
            status: 'running',
        });

        const shouldDrop = dropExisting;
        const formData = new FormData();
        formData.append('file', importFile);
        formData.append('drop_existing', shouldDrop ? '1' : '0');

        try {
            const res = await fetch(`${p}/import`, {
                method: 'POST',
                headers: {
                    'X-XSRF-TOKEN': getCsrfToken(),
                    Accept: 'application/json',
                },
                credentials: 'same-origin',
                body: formData,
            });

            if (res.ok) {
                setImportProgress({
                    percent: -1,
                    stage: 'Importing...',
                    status: 'running',
                });
            } else {
                let errorMsg = `Upload failed (${res.status})`;

                try {
                    const data = await res.json();

                    if (data.errors) {
                        errorMsg = Object.values(data.errors).flat().join(', ');
                    } else if (data.error) {
                        errorMsg = data.error;
                    } else if (data.message) {
                        errorMsg = data.message;
                    }
                } catch {
                    // couldn't parse JSON
                }

                setImportProgress({
                    percent: 0,
                    stage: errorMsg,
                    status: 'failed',
                });
            }
        } catch (e) {
            setImportProgress({
                percent: 0,
                stage: `Upload failed — ${e instanceof Error ? e.message : 'network error'}`,
                status: 'failed',
            });
        } finally {
            setImporting(false);
            setImportFile(null);
            setDropExisting(false);
        }
    }

    function handleDrop() {
        setDropping(true);
        router.post(
            `${p}/drop`,
            {},
            {
                onFinish: () => {
                    setDropping(false);
                    setDropConfirmText('');
                },
            },
        );
    }

    const handleRunQuery = useCallback(async () => {
        if (!query.trim()) {
            return;
        }

        setQueryLoading(true);
        setQueryResult(null);
        setQueryError(null);

        try {
            const res = await fetch(`${p}/query`, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-XSRF-TOKEN': getCsrfToken(),
                    Accept: 'application/json',
                },
                credentials: 'same-origin',
                body: JSON.stringify({ query }),
            });

            const data = await res.json();

            if (!res.ok) {
                setQueryError(data.error ?? data.message ?? 'Query failed');
            } else if (data.message) {
                setQueryResult({
                    columns: [],
                    rows: [],
                    row_count: 0,
                    truncated: false,
                    execution_time: data.execution_time,
                    message: data.message,
                });
            } else {
                setQueryResult(data);
            }
        } catch {
            setQueryError('Failed to execute query');
        } finally {
            setQueryLoading(false);
        }
    }, [p, query]);

    const fetchTables = useCallback(async () => {
        setTablesLoading(true);
        setTablesError(null);

        try {
            const res = await fetch(`${p}/tables`, {
                headers: {
                    'X-XSRF-TOKEN': getCsrfToken(),
                    Accept: 'application/json',
                },
                credentials: 'same-origin',
            });

            if (res.ok) {
                setTables(await res.json());
            } else {
                setTablesError('Failed to load tables.');
            }
        } catch {
            setTablesError('Failed to connect to server.');
        } finally {
            setTablesLoading(false);
        }
    }, [p]);

    const fetchTableStructure = useCallback(
        async (tableName: string) => {
            if (expandedTable === tableName) {
                setExpandedTable(null);

                return;
            }

            setExpandedTable(tableName);

            if (tableStructures[tableName]) {
                return;
            }

            setStructureLoading(tableName);

            try {
                const res = await fetch(
                    `${p}/tables/${encodeURIComponent(tableName)}/structure`,
                    {
                        headers: {
                            'X-XSRF-TOKEN': getCsrfToken(),
                            Accept: 'application/json',
                        },
                        credentials: 'same-origin',
                    },
                );

                if (res.ok) {
                    const cols: ColumnInfo[] = await res.json();
                    setTableStructures((prev) => ({
                        ...prev,
                        [tableName]: cols,
                    }));
                }
            } catch {
                // silently fail
            } finally {
                setStructureLoading(null);
            }
        },
        [p, expandedTable, tableStructures],
    );

    function handleLinkSite(e: FormEvent) {
        e.preventDefault();
        linkForm.post(`${p}/link-site`, {
            onSuccess: () => {
                linkForm.reset();
                setLinkSiteOpen(false);
            },
        });
    }

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={database.name} />
            <div className="flex h-full flex-1 flex-col gap-6 p-6">
                <div className="mb-6 flex items-start justify-between border-b border-border pb-6">
                    <div className="flex items-center gap-3">
                        <h1 className="font-mono text-3xl font-bold tracking-tight">
                            {database.name}
                        </h1>
                        <Badge variant="outline">{database.type}</Badge>
                        <Badge
                            variant={
                                database.status === 'active'
                                    ? 'active'
                                    : database.status === 'failed'
                                      ? 'failed'
                                      : 'pending'
                            }
                        >
                            {database.status}
                        </Badge>
                        {database.linked_site && (
                            <Badge variant="secondary" className="gap-1">
                                <Link2 className="h-3 w-3" />
                                {database.linked_site.domain}
                            </Badge>
                        )}
                    </div>
                    <div className="flex items-center gap-2">
                        {database.linked_site ? (
                            <ConfirmModal
                                title="Unlink site"
                                description="The environment variables will be removed from the site."
                                confirmLabel="Unlink site"
                                variant="default"
                                onConfirm={() =>
                                    router.delete(`${p}/unlink-site`)
                                }
                                trigger={
                                    <Button variant="outline" size="sm">
                                        <Unlink className="mr-2 h-4 w-4" />
                                        Unlink Site
                                    </Button>
                                }
                            />
                        ) : (
                            <Button
                                variant="outline"
                                size="sm"
                                onClick={() => setLinkSiteOpen(true)}
                            >
                                <Link2 className="mr-2 h-4 w-4" />
                                Link to Site
                            </Button>
                        )}
                        <Button
                            variant="outline"
                            size="sm"
                            onClick={() => setImportOpen(true)}
                        >
                            <Upload className="mr-2 h-4 w-4" />
                            Import SQL
                        </Button>
                        <Button
                            variant="outline"
                            size="sm"
                            onClick={handleBackup}
                        >
                            <Download className="mr-2 h-4 w-4" />
                            Backup
                        </Button>
                        <ConfirmModal
                            title="Delete database"
                            description="This action cannot be undone. All data in this database will be permanently lost."
                            confirmLabel="Delete database"
                            onConfirm={() => router.delete(p)}
                            trigger={
                                <Button variant="destructive" size="sm">
                                    <Trash2 className="mr-2 h-4 w-4" />
                                    Delete
                                </Button>
                            }
                        />
                    </div>
                </div>

                {/* Import Progress Bar */}
                {importProgress && importProgress.status === 'running' && (
                    <Card>
                        <CardContent className="py-4">
                            <div className="flex items-center justify-between text-sm">
                                <div className="flex items-center gap-2">
                                    <Loader2 className="h-4 w-4 animate-spin" />
                                    <span>{importProgress.stage}</span>
                                </div>
                                <div className="flex items-center gap-3">
                                    {importProgress.percent >= 0 && (
                                        <span className="font-mono text-muted-foreground">
                                            {importProgress.percent}%
                                        </span>
                                    )}
                                    <Button
                                        variant="outline"
                                        size="sm"
                                        onClick={() => router.reload()}
                                    >
                                        <RefreshCw className="mr-1 h-3.5 w-3.5" />
                                        Refresh
                                    </Button>
                                    <Button
                                        variant="ghost"
                                        size="sm"
                                        className="h-6 w-6 p-0"
                                        onClick={() => setImportProgress(null)}
                                    >
                                        <X className="h-3.5 w-3.5" />
                                    </Button>
                                </div>
                            </div>
                            <div className="mt-2 h-2 w-full overflow-hidden rounded-full bg-muted">
                                {importProgress.percent >= 0 ? (
                                    <div
                                        className="h-full rounded-full bg-primary transition-all duration-500 ease-out"
                                        style={{
                                            width: `${importProgress.percent}%`,
                                        }}
                                    />
                                ) : (
                                    <div className="h-full w-1/3 animate-[indeterminate_1.5s_ease-in-out_infinite] rounded-full bg-primary" />
                                )}
                            </div>
                        </CardContent>
                    </Card>
                )}

                {importProgress && importProgress.status === 'completed' && (
                    <div className="flex items-center justify-between rounded-md border border-green-500/30 bg-green-500/10 p-3 text-sm text-green-700 dark:text-green-400">
                        <span>
                            <Check className="mr-1 inline h-4 w-4" />
                            {importProgress.stage}
                        </span>
                        <Button
                            variant="ghost"
                            size="sm"
                            className="h-6 w-6 p-0"
                            onClick={() => setImportProgress(null)}
                        >
                            <X className="h-3.5 w-3.5" />
                        </Button>
                    </div>
                )}

                {importProgress && importProgress.status === 'failed' && (
                    <div className="flex items-center justify-between rounded-md border border-red-500/30 bg-red-500/10 p-3 text-sm text-red-700 dark:text-red-400">
                        <span>
                            <AlertTriangle className="mr-1 inline h-4 w-4" />
                            {importProgress.stage}
                        </span>
                        <Button
                            variant="ghost"
                            size="sm"
                            className="h-6 w-6 p-0"
                            onClick={() => setImportProgress(null)}
                        >
                            <X className="h-3.5 w-3.5" />
                        </Button>
                    </div>
                )}

                {/* Connection Details Card */}
                {connectionInfo && (
                    <Card>
                        <CardHeader>
                            <CardTitle className="text-base font-semibold">
                                Connection Details
                            </CardTitle>
                        </CardHeader>
                        <CardContent className="space-y-4">
                            <div className="grid grid-cols-2 gap-4">
                                <ConnField
                                    label="Host"
                                    value={connectionInfo.host}
                                />
                                <ConnField
                                    label="Port"
                                    value={connectionInfo.port}
                                />
                                <ConnField
                                    label="Database"
                                    value={connectionInfo.database}
                                />
                                <ConnField
                                    label="Username"
                                    value={connectionInfo.username}
                                />
                            </div>
                            <div className="flex items-center justify-between rounded-md border border-border bg-muted/50 px-3 py-2">
                                <div>
                                    <span className="text-xs text-muted-foreground">
                                        Password
                                    </span>
                                    <p className="font-mono text-sm">
                                        {showPassword && credentials
                                            ? credentials.password
                                            : '\u2022'.repeat(16)}
                                    </p>
                                </div>
                                <div className="flex items-center gap-1">
                                    <Button
                                        variant="ghost"
                                        size="sm"
                                        className="h-7 w-7 p-0"
                                        onClick={revealCredentials}
                                        disabled={loadingCredentials}
                                    >
                                        {showPassword ? (
                                            <EyeOff className="h-3.5 w-3.5" />
                                        ) : (
                                            <Eye className="h-3.5 w-3.5" />
                                        )}
                                    </Button>
                                    {credentials && (
                                        <CopyButton
                                            text={credentials.password}
                                        />
                                    )}
                                </div>
                            </div>

                            {!credentials && (
                                <Button
                                    variant="outline"
                                    size="sm"
                                    onClick={revealCredentials}
                                    disabled={loadingCredentials}
                                    className="mt-2"
                                >
                                    <Eye className="mr-2 h-4 w-4" />
                                    {loadingCredentials
                                        ? 'Loading...'
                                        : 'Reveal Connection Details'}
                                </Button>
                            )}

                            {credentials && (
                                <Tabs defaultValue="laravel" className="mt-4">
                                    <TabsList>
                                        <TabsTrigger value="laravel">
                                            Laravel .env
                                        </TabsTrigger>
                                        <TabsTrigger value="url">
                                            DATABASE_URL
                                        </TabsTrigger>
                                        <TabsTrigger value="string">
                                            Connection String
                                        </TabsTrigger>
                                    </TabsList>
                                    <TabsContent value="laravel">
                                        <div className="relative">
                                            <pre className="overflow-x-auto rounded-md border border-border bg-zinc-950 p-4 font-mono text-xs text-zinc-300">
                                                {credentials.laravel_env}
                                            </pre>
                                            <div className="absolute top-2 right-2">
                                                <CopyButton
                                                    text={
                                                        credentials.laravel_env
                                                    }
                                                />
                                            </div>
                                        </div>
                                    </TabsContent>
                                    <TabsContent value="url">
                                        <div className="relative">
                                            <pre className="overflow-x-auto rounded-md border border-border bg-zinc-950 p-4 font-mono text-xs text-zinc-300">
                                                DATABASE_URL=
                                                {credentials.database_url}
                                            </pre>
                                            <div className="absolute top-2 right-2">
                                                <CopyButton
                                                    text={`DATABASE_URL=${credentials.database_url}`}
                                                />
                                            </div>
                                        </div>
                                    </TabsContent>
                                    <TabsContent value="string">
                                        <div className="relative">
                                            <pre className="overflow-x-auto rounded-md border border-border bg-zinc-950 p-4 font-mono text-xs text-zinc-300">
                                                {credentials.connection_string}
                                            </pre>
                                            <div className="absolute top-2 right-2">
                                                <CopyButton
                                                    text={
                                                        credentials.connection_string
                                                    }
                                                />
                                            </div>
                                        </div>
                                    </TabsContent>
                                </Tabs>
                            )}
                        </CardContent>
                    </Card>
                )}

                {/* Database Info Card */}
                <Card>
                    <CardHeader>
                        <CardTitle className="text-base font-semibold">
                            Database Info
                        </CardTitle>
                    </CardHeader>
                    <CardContent className="space-y-3">
                        <InfoRow label="Name" value={database.name} mono />
                        <InfoRow
                            label="Server"
                            value={database.server.name}
                            mono
                        />
                        <InfoRow label="Type" value={database.type} />
                        <InfoRow label="Status" value={database.status} />
                    </CardContent>
                </Card>

                {/* Users Card */}
                <Card>
                    <CardHeader>
                        <CardTitle className="text-base font-semibold">
                            Users
                        </CardTitle>
                    </CardHeader>
                    <CardContent className="space-y-6">
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>Username</TableHead>
                                    <TableHead className="text-right">
                                        Actions
                                    </TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {database.database_users.length === 0 && (
                                    <TableRow>
                                        <TableCell
                                            colSpan={2}
                                            className="py-8 text-center text-muted-foreground"
                                        >
                                            No users yet.
                                        </TableCell>
                                    </TableRow>
                                )}
                                {database.database_users.map((user) => (
                                    <TableRow key={user.id}>
                                        <TableCell className="font-mono font-medium">
                                            {user.username}
                                        </TableCell>
                                        <TableCell className="text-right">
                                            <div className="flex items-center justify-end gap-1">
                                                <Button
                                                    variant="ghost"
                                                    size="sm"
                                                    onClick={() =>
                                                        setResetUserId(user.id)
                                                    }
                                                >
                                                    <KeyRound className="mr-1 h-4 w-4" />
                                                    Reset Password
                                                </Button>
                                                <ConfirmModal
                                                    title="Delete user"
                                                    description={`Remove ${user.username} from this database. This cannot be undone.`}
                                                    confirmLabel="Delete user"
                                                    onConfirm={() =>
                                                        router.delete(
                                                            `${p}/users/${user.id}`,
                                                        )
                                                    }
                                                    trigger={
                                                        <Button
                                                            variant="ghost"
                                                            size="sm"
                                                        >
                                                            <Trash2 className="h-4 w-4" />
                                                        </Button>
                                                    }
                                                />
                                            </div>
                                        </TableCell>
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>

                        <div className="border-t border-border pt-6">
                            <h3 className="mb-4 text-sm font-medium">
                                Add User
                            </h3>
                            <form
                                onSubmit={handleAddUser}
                                className="flex items-end gap-3"
                            >
                                <div className="grid gap-2">
                                    <Label htmlFor="db-username">
                                        Username
                                    </Label>
                                    <Input
                                        id="db-username"
                                        value={userForm.data.username}
                                        onChange={(e) =>
                                            userForm.setData(
                                                'username',
                                                e.target.value,
                                            )
                                        }
                                        placeholder="db_user"
                                        className="w-48"
                                        required
                                    />
                                    <InputError
                                        message={userForm.errors.username}
                                    />
                                </div>
                                <div className="grid gap-2">
                                    <Label htmlFor="db-password">
                                        Password
                                    </Label>
                                    <Input
                                        id="db-password"
                                        type="password"
                                        value={userForm.data.password}
                                        onChange={(e) =>
                                            userForm.setData(
                                                'password',
                                                e.target.value,
                                            )
                                        }
                                        placeholder="Min 8 characters"
                                        className="w-48"
                                        required
                                    />
                                    <InputError
                                        message={userForm.errors.password}
                                    />
                                </div>
                                <Button
                                    type="submit"
                                    disabled={userForm.processing}
                                >
                                    Create User
                                </Button>
                            </form>
                        </div>
                    </CardContent>
                </Card>

                {/* Backup Schedule Card */}
                <Card>
                    <CardHeader>
                        <CardTitle className="text-base font-semibold">
                            Backup Schedule
                        </CardTitle>
                    </CardHeader>
                    <CardContent>
                        <form
                            onSubmit={(e) => {
                                e.preventDefault();
                                const form = e.currentTarget;
                                const formData = new FormData(form);
                                router.put(`${p}/backup-schedule`, {
                                    backup_frequency:
                                        formData.get('backup_frequency'),
                                    backup_retention_days: Number(
                                        formData.get('backup_retention_days'),
                                    ),
                                });
                            }}
                            className="flex flex-wrap items-end gap-4"
                        >
                            <div className="space-y-1">
                                <Label htmlFor="backup_frequency">
                                    Frequency
                                </Label>
                                <select
                                    id="backup_frequency"
                                    name="backup_frequency"
                                    defaultValue={database.backup_frequency}
                                    className="flex h-9 w-40 rounded-md border border-input bg-transparent px-3 py-1 text-sm shadow-xs outline-none focus:ring-1 focus:ring-ring"
                                >
                                    <option value="none">None</option>
                                    <option value="daily">Daily</option>
                                    <option value="weekly">Weekly</option>
                                </select>
                            </div>
                            <div className="space-y-1">
                                <Label htmlFor="backup_retention_days">
                                    Retention (days)
                                </Label>
                                <Input
                                    id="backup_retention_days"
                                    name="backup_retention_days"
                                    type="number"
                                    min={1}
                                    max={365}
                                    defaultValue={
                                        database.backup_retention_days
                                    }
                                    className="w-24"
                                />
                            </div>
                            <Button type="submit" variant="outline" size="sm">
                                Save Schedule
                            </Button>
                            {database.last_backup_at && (
                                <span className="text-xs text-muted-foreground">
                                    Last auto-backup:{' '}
                                    {new Date(
                                        database.last_backup_at,
                                    ).toLocaleString()}
                                </span>
                            )}
                        </form>
                    </CardContent>
                </Card>

                {/* Backups Card */}
                <Card>
                    <CardHeader className="flex flex-row items-center justify-between">
                        <CardTitle className="text-base font-semibold">
                            Backups
                        </CardTitle>
                        <Button
                            variant="outline"
                            size="sm"
                            onClick={handleBackup}
                        >
                            <Download className="mr-2 h-4 w-4" />
                            Backup Now
                        </Button>
                    </CardHeader>
                    <CardContent className="p-0">
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>Filename</TableHead>
                                    <TableHead>Size</TableHead>
                                    <TableHead>Status</TableHead>
                                    <TableHead>Created</TableHead>
                                    <TableHead className="text-right">
                                        Actions
                                    </TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {database.backups.length === 0 && (
                                    <TableRow>
                                        <TableCell
                                            colSpan={5}
                                            className="py-8 text-center text-muted-foreground"
                                        >
                                            No backups yet.
                                        </TableCell>
                                    </TableRow>
                                )}
                                {database.backups.map((backup) => (
                                    <TableRow key={backup.id}>
                                        <TableCell className="font-mono text-sm">
                                            {backup.filename ?? '-'}
                                        </TableCell>
                                        <TableCell className="text-muted-foreground">
                                            {formatBytes(backup.size_bytes)}
                                        </TableCell>
                                        <TableCell>
                                            <Badge
                                                variant={
                                                    backup.status ===
                                                        'completed' ||
                                                    backup.status === 'active'
                                                        ? 'active'
                                                        : backup.status ===
                                                            'failed'
                                                          ? 'failed'
                                                          : 'pending'
                                                }
                                            >
                                                {backup.status}
                                            </Badge>
                                        </TableCell>
                                        <TableCell className="text-muted-foreground">
                                            {formatDate(backup.created_at)}
                                        </TableCell>
                                        <TableCell className="text-right">
                                            <div className="flex items-center justify-end gap-1">
                                                {backup.status === 'completed' && (
                                                    <>
                                                        <Button
                                                            variant="ghost"
                                                            size="sm"
                                                            asChild
                                                        >
                                                            <a
                                                                href={`${p}/backups/${backup.id}/download`}
                                                            >
                                                                <Download className="mr-1 h-4 w-4" />
                                                                Download
                                                            </a>
                                                        </Button>
                                                        <ConfirmModal
                                                            title="Restore backup"
                                                            description="This will overwrite the current database with this backup. This action cannot be undone."
                                                            confirmLabel="Restore backup"
                                                            onConfirm={() =>
                                                                router.post(
                                                                    `${p}/backups/${backup.id}/restore`,
                                                                )
                                                            }
                                                            trigger={
                                                                <Button
                                                                    variant="ghost"
                                                                    size="sm"
                                                                >
                                                                    <RotateCcw className="mr-1 h-4 w-4" />
                                                                    Restore
                                                                </Button>
                                                            }
                                                        />
                                                    </>
                                                )}
                                                {backup.status === 'failed' && backup.error_message && (
                                                    <span className="text-xs text-red-500" title={backup.error_message}>
                                                        {backup.error_message.substring(0, 50)}...
                                                    </span>
                                                )}
                                                <ConfirmModal
                                                    title="Delete backup"
                                                    description="This will permanently delete this backup file from the server."
                                                    confirmLabel="Delete"
                                                    variant="destructive"
                                                    onConfirm={() =>
                                                        router.delete(
                                                            `${p}/backups/${backup.id}`,
                                                        )
                                                    }
                                                    trigger={
                                                        <Button
                                                            variant="ghost"
                                                            size="sm"
                                                            className="text-muted-foreground hover:text-destructive"
                                                        >
                                                            <Trash2 className="h-4 w-4" />
                                                        </Button>
                                                    }
                                                />
                                            </div>
                                        </TableCell>
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                    </CardContent>
                </Card>
                {/* Table Browser Card */}
                <Card>
                    <CardHeader className="flex flex-row items-center justify-between">
                        <CardTitle className="text-base font-semibold">
                            <DatabaseIcon className="mr-2 inline h-4 w-4" />
                            Tables
                        </CardTitle>
                        <Button
                            variant="outline"
                            size="sm"
                            onClick={fetchTables}
                            disabled={tablesLoading}
                        >
                            {tablesLoading ? (
                                <Loader2 className="mr-2 h-4 w-4 animate-spin" />
                            ) : (
                                <RefreshCw className="mr-2 h-4 w-4" />
                            )}
                            {tables.length > 0 ? 'Refresh' : 'Load Tables'}
                        </Button>
                    </CardHeader>
                    <CardContent className="p-0">
                        {tablesError && (
                            <div className="m-4 rounded-md border border-red-500/30 bg-red-500/10 p-3 text-sm text-red-700 dark:text-red-400">
                                {tablesError}
                            </div>
                        )}
                        {tables.length === 0 &&
                            !tablesLoading &&
                            !tablesError && (
                                <div className="py-8 text-center text-sm text-muted-foreground">
                                    Click &quot;Load Tables&quot; to browse
                                    database tables.
                                </div>
                            )}
                        {tables.length > 0 && (
                            <Table>
                                <TableHeader>
                                    <TableRow>
                                        <TableHead className="w-8"></TableHead>
                                        <TableHead>Table Name</TableHead>
                                        <TableHead>Rows</TableHead>
                                        {database.type === 'mysql' && (
                                            <TableHead>Engine</TableHead>
                                        )}
                                        {database.type === 'mysql' && (
                                            <TableHead>Size</TableHead>
                                        )}
                                        <TableHead className="text-right">
                                            Actions
                                        </TableHead>
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {tables.map((t) => (
                                        <Fragment key={t.name}>
                                            <TableRow
                                                className="cursor-pointer hover:bg-muted/50"
                                                onClick={() =>
                                                    fetchTableStructure(t.name)
                                                }
                                            >
                                                <TableCell className="w-8 px-2">
                                                    {expandedTable ===
                                                    t.name ? (
                                                        <ChevronDown className="h-4 w-4" />
                                                    ) : (
                                                        <ChevronRight className="h-4 w-4" />
                                                    )}
                                                </TableCell>
                                                <TableCell className="font-mono font-medium">
                                                    {t.name}
                                                </TableCell>
                                                <TableCell className="text-muted-foreground">
                                                    {t.rows.toLocaleString()}
                                                </TableCell>
                                                {database.type === 'mysql' && (
                                                    <TableCell className="text-muted-foreground">
                                                        {t.engine}
                                                    </TableCell>
                                                )}
                                                {database.type === 'mysql' && (
                                                    <TableCell className="text-muted-foreground">
                                                        {formatBytes(t.size)}
                                                    </TableCell>
                                                )}
                                                <TableCell className="text-right">
                                                    <ConfirmModal
                                                        title={`Drop table "${t.name}"`}
                                                        description="This will permanently delete this table and all its data. This cannot be undone."
                                                        confirmLabel="Drop table"
                                                        onConfirm={async () => {
                                                            await fetch(
                                                                `${p}/tables/${encodeURIComponent(t.name)}`,
                                                                {
                                                                    method: 'DELETE',
                                                                    headers: {
                                                                        'X-XSRF-TOKEN':
                                                                            getCsrfToken(),
                                                                        Accept: 'application/json',
                                                                    },
                                                                    credentials:
                                                                        'same-origin',
                                                                },
                                                            );
                                                            setTables((prev) =>
                                                                prev.filter(
                                                                    (tb) =>
                                                                        tb.name !==
                                                                        t.name,
                                                                ),
                                                            );
                                                        }}
                                                        trigger={
                                                            <Button
                                                                variant="ghost"
                                                                size="sm"
                                                                onClick={(e) =>
                                                                    e.stopPropagation()
                                                                }
                                                            >
                                                                <Trash2 className="h-4 w-4" />
                                                            </Button>
                                                        }
                                                    />
                                                </TableCell>
                                            </TableRow>
                                            {expandedTable === t.name && (
                                                <TableRow
                                                    key={`${t.name}-structure`}
                                                >
                                                    <TableCell
                                                        colSpan={
                                                            database.type ===
                                                            'mysql'
                                                                ? 6
                                                                : 4
                                                        }
                                                        className="bg-muted/30 p-0"
                                                    >
                                                        {structureLoading ===
                                                        t.name ? (
                                                            <div className="flex items-center justify-center py-4">
                                                                <Loader2 className="h-4 w-4 animate-spin" />
                                                            </div>
                                                        ) : tableStructures[
                                                              t.name
                                                          ] ? (
                                                            <div className="p-4">
                                                                <Table>
                                                                    <TableHeader>
                                                                        <TableRow>
                                                                            <TableHead>
                                                                                Column
                                                                            </TableHead>
                                                                            <TableHead>
                                                                                Type
                                                                            </TableHead>
                                                                            <TableHead>
                                                                                Nullable
                                                                            </TableHead>
                                                                            <TableHead>
                                                                                Key
                                                                            </TableHead>
                                                                            <TableHead>
                                                                                Default
                                                                            </TableHead>
                                                                            {database.type ===
                                                                                'mysql' && (
                                                                                <TableHead>
                                                                                    Extra
                                                                                </TableHead>
                                                                            )}
                                                                        </TableRow>
                                                                    </TableHeader>
                                                                    <TableBody>
                                                                        {tableStructures[
                                                                            t
                                                                                .name
                                                                        ].map(
                                                                            (
                                                                                col,
                                                                            ) => (
                                                                                <TableRow
                                                                                    key={
                                                                                        col.column
                                                                                    }
                                                                                >
                                                                                    <TableCell className="font-mono text-sm">
                                                                                        {
                                                                                            col.column
                                                                                        }
                                                                                    </TableCell>
                                                                                    <TableCell className="font-mono text-sm text-muted-foreground">
                                                                                        {
                                                                                            col.type
                                                                                        }
                                                                                    </TableCell>
                                                                                    <TableCell>
                                                                                        {col.nullable
                                                                                            ? 'YES'
                                                                                            : 'NO'}
                                                                                    </TableCell>
                                                                                    <TableCell className="font-mono">
                                                                                        {col.key ||
                                                                                            '-'}
                                                                                    </TableCell>
                                                                                    <TableCell className="font-mono text-sm text-muted-foreground">
                                                                                        {col.default ||
                                                                                            'NULL'}
                                                                                    </TableCell>
                                                                                    {database.type ===
                                                                                        'mysql' && (
                                                                                        <TableCell className="text-muted-foreground">
                                                                                            {col.extra ||
                                                                                                '-'}
                                                                                        </TableCell>
                                                                                    )}
                                                                                </TableRow>
                                                                            ),
                                                                        )}
                                                                    </TableBody>
                                                                </Table>
                                                            </div>
                                                        ) : null}
                                                    </TableCell>
                                                </TableRow>
                                            )}
                                        </Fragment>
                                    ))}
                                </TableBody>
                            </Table>
                        )}
                        {tables.length > 0 && (
                            <div className="border-t border-border px-4 py-2 text-xs text-muted-foreground">
                                {tables.length} table
                                {tables.length !== 1 ? 's' : ''}
                            </div>
                        )}
                    </CardContent>
                </Card>

                {/* SQL Query Runner Card */}
                <Card>
                    <CardHeader>
                        <CardTitle className="text-base font-semibold">
                            SQL Query Runner
                        </CardTitle>
                    </CardHeader>
                    <CardContent className="space-y-4">
                        <div className="relative">
                            <textarea
                                value={query}
                                onChange={(e) => setQuery(e.target.value)}
                                onKeyDown={(e) => {
                                    if (
                                        (e.metaKey || e.ctrlKey) &&
                                        e.key === 'Enter'
                                    ) {
                                        e.preventDefault();
                                        handleRunQuery();
                                    }
                                }}
                                placeholder="SELECT * FROM users LIMIT 10;"
                                className="w-full resize-y rounded-md border border-border bg-zinc-950 p-4 font-mono text-sm text-zinc-300 placeholder:text-zinc-600 focus:ring-2 focus:ring-ring focus:outline-none"
                                rows={4}
                            />
                        </div>
                        <div className="flex items-center justify-between">
                            <span className="text-xs text-muted-foreground">
                                {navigator.platform.includes('Mac')
                                    ? '⌘'
                                    : 'Ctrl'}
                                +Enter to execute
                            </span>
                            <div className="flex gap-2">
                                <Button
                                    variant="outline"
                                    size="sm"
                                    onClick={() => {
                                        setQuery('');
                                        setQueryResult(null);
                                        setQueryError(null);
                                    }}
                                >
                                    Clear
                                </Button>
                                <Button
                                    size="sm"
                                    onClick={handleRunQuery}
                                    disabled={queryLoading || !query.trim()}
                                >
                                    {queryLoading ? (
                                        <Loader2 className="mr-2 h-4 w-4 animate-spin" />
                                    ) : (
                                        <Play className="mr-2 h-4 w-4" />
                                    )}
                                    Execute
                                </Button>
                            </div>
                        </div>

                        {queryError && (
                            <div className="rounded-md border border-red-500/30 bg-red-500/10 p-4 font-mono text-sm text-red-700 dark:text-red-400">
                                {queryError}
                            </div>
                        )}

                        {queryResult?.message &&
                            !queryResult.columns.length && (
                                <div className="rounded-md border border-green-500/30 bg-green-500/10 p-3 text-sm text-green-700 dark:text-green-400">
                                    {queryResult.message} (
                                    {queryResult.execution_time}s)
                                </div>
                            )}

                        {queryResult && queryResult.columns.length > 0 && (
                            <div className="space-y-2">
                                <div className="flex items-center justify-between text-xs text-muted-foreground">
                                    <span>
                                        {queryResult.row_count} row
                                        {queryResult.row_count !== 1
                                            ? 's'
                                            : ''}{' '}
                                        ({queryResult.execution_time}s)
                                    </span>
                                    {queryResult.truncated && (
                                        <span className="text-amber-600 dark:text-amber-400">
                                            Results truncated to 1000 rows
                                        </span>
                                    )}
                                </div>
                                <div className="max-h-96 overflow-auto rounded-md border border-border">
                                    <Table>
                                        <TableHeader>
                                            <TableRow>
                                                {queryResult.columns.map(
                                                    (col) => (
                                                        <TableHead
                                                            key={col}
                                                            className="font-mono text-xs"
                                                        >
                                                            {col}
                                                        </TableHead>
                                                    ),
                                                )}
                                            </TableRow>
                                        </TableHeader>
                                        <TableBody>
                                            {queryResult.rows.map((row, i) => (
                                                <TableRow key={i}>
                                                    {row.map((cell, j) => (
                                                        <TableCell
                                                            key={j}
                                                            className="font-mono text-xs"
                                                        >
                                                            {cell === 'NULL' ? (
                                                                <span className="text-muted-foreground">
                                                                    NULL
                                                                </span>
                                                            ) : (
                                                                cell
                                                            )}
                                                        </TableCell>
                                                    ))}
                                                </TableRow>
                                            ))}
                                        </TableBody>
                                    </Table>
                                </div>
                            </div>
                        )}
                    </CardContent>
                </Card>

                {/* Danger Zone — Drop Database */}
                <Card className="border-red-500/30">
                    <CardHeader>
                        <CardTitle className="text-base font-semibold text-red-600 dark:text-red-400">
                            <AlertTriangle className="mr-2 inline h-4 w-4" />
                            Danger Zone
                        </CardTitle>
                    </CardHeader>
                    <CardContent className="space-y-4">
                        <p className="text-sm text-muted-foreground">
                            Drop all tables in{' '}
                            <span className="font-mono font-medium text-foreground">
                                {database.name}
                            </span>{' '}
                            and recreate the empty database. All data will be
                            permanently lost.
                        </p>
                        <div className="grid gap-2">
                            <Label htmlFor="drop-confirm">
                                Type{' '}
                                <span className="font-mono font-medium">
                                    {database.name}
                                </span>{' '}
                                to confirm
                            </Label>
                            <Input
                                id="drop-confirm"
                                value={dropConfirmText}
                                onChange={(e) =>
                                    setDropConfirmText(e.target.value)
                                }
                                placeholder={database.name}
                                className="max-w-sm font-mono"
                            />
                        </div>
                        <Button
                            variant="destructive"
                            size="sm"
                            disabled={
                                dropConfirmText !== database.name || dropping
                            }
                            onClick={handleDrop}
                        >
                            {dropping ? (
                                <Loader2 className="mr-2 h-4 w-4 animate-spin" />
                            ) : (
                                <Trash2 className="mr-2 h-4 w-4" />
                            )}
                            Drop Database
                        </Button>
                    </CardContent>
                </Card>
            </div>

            {/* Import SQL Dialog */}
            <Dialog open={importOpen} onOpenChange={setImportOpen}>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>Import SQL</DialogTitle>
                    </DialogHeader>
                    <div className="grid gap-4 py-4">
                        <div
                            className={`flex cursor-pointer flex-col items-center justify-center rounded-md border-2 border-dashed p-8 transition-colors ${
                                dragging
                                    ? 'border-primary bg-primary/5'
                                    : 'border-border hover:border-primary/50'
                            }`}
                            onClick={() => fileInputRef.current?.click()}
                            onDragOver={(e) => {
                                e.preventDefault();
                                setDragging(true);
                            }}
                            onDragLeave={() => setDragging(false)}
                            onDrop={(e) => {
                                e.preventDefault();
                                setDragging(false);
                                const file = e.dataTransfer.files[0];

                                if (
                                    file &&
                                    (file.name.endsWith('.sql') ||
                                        file.name.endsWith('.sql.gz') ||
                                        file.name.endsWith('.gz'))
                                ) {
                                    setImportFile(file);
                                }
                            }}
                        >
                            <Upload className="mb-2 h-8 w-8 text-muted-foreground" />
                            <p className="text-sm text-muted-foreground">
                                Drag & drop your{' '}
                                <span className="font-mono">.sql</span> or{' '}
                                <span className="font-mono">.sql.gz</span> file
                            </p>
                            <p className="text-xs text-muted-foreground">
                                or click to browse
                            </p>
                            <input
                                ref={fileInputRef}
                                type="file"
                                accept=".sql,.gz"
                                className="hidden"
                                onChange={(e) => {
                                    const file = e.target.files?.[0];

                                    if (file) {
                                        setImportFile(file);
                                    }
                                }}
                            />
                        </div>

                        {importFile && (
                            <div className="flex items-center justify-between rounded-md border border-border bg-muted/50 px-3 py-2">
                                <div className="flex items-center gap-2">
                                    <DatabaseIcon className="h-4 w-4 text-muted-foreground" />
                                    <span className="font-mono text-sm">
                                        {importFile.name}
                                    </span>
                                    <span className="text-xs text-muted-foreground">
                                        {formatBytes(importFile.size)}
                                    </span>
                                </div>
                                <Button
                                    variant="ghost"
                                    size="sm"
                                    className="h-6 w-6 p-0"
                                    onClick={() => setImportFile(null)}
                                >
                                    <X className="h-3.5 w-3.5" />
                                </Button>
                            </div>
                        )}

                        <label className="flex items-center gap-2 text-sm">
                            <input
                                type="checkbox"
                                checked={dropExisting}
                                onChange={(e) =>
                                    setDropExisting(e.target.checked)
                                }
                                className="rounded border-border"
                            />
                            Drop existing tables before import
                        </label>

                        <div className="rounded-md border border-amber-500/30 bg-amber-500/10 p-3 text-sm text-amber-700 dark:text-amber-400">
                            <AlertTriangle className="mr-1 inline h-4 w-4" />
                            {dropExisting
                                ? 'All existing tables will be dropped before importing. This cannot be undone.'
                                : 'This will execute all SQL statements in the file against your database.'}
                        </div>
                    </div>
                    <DialogFooter>
                        <Button
                            type="button"
                            variant="outline"
                            onClick={() => {
                                setImportOpen(false);
                                setImportFile(null);
                            }}
                        >
                            Cancel
                        </Button>
                        <Button
                            onClick={handleImport}
                            disabled={!importFile || importing}
                        >
                            {importing ? (
                                <Loader2 className="mr-2 h-4 w-4 animate-spin" />
                            ) : (
                                <Upload className="mr-2 h-4 w-4" />
                            )}
                            Import
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>

            {/* Reset Password Dialog */}
            <Dialog
                open={resetUserId !== null}
                onOpenChange={() => setResetUserId(null)}
            >
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>Reset Password</DialogTitle>
                    </DialogHeader>
                    <form onSubmit={handleResetPassword}>
                        <div className="grid gap-4 py-4">
                            <div className="grid gap-2">
                                <Label htmlFor="reset-password">
                                    New Password
                                </Label>
                                <Input
                                    id="reset-password"
                                    type="password"
                                    value={resetForm.data.password}
                                    onChange={(e) =>
                                        resetForm.setData(
                                            'password',
                                            e.target.value,
                                        )
                                    }
                                    placeholder="Min 8 characters"
                                    required
                                />
                                <InputError
                                    message={resetForm.errors.password}
                                />
                            </div>
                        </div>
                        <DialogFooter>
                            <Button
                                type="button"
                                variant="outline"
                                onClick={() => setResetUserId(null)}
                            >
                                Cancel
                            </Button>
                            <Button
                                type="submit"
                                disabled={resetForm.processing}
                            >
                                Update Password
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>

            {/* Link to Site Dialog */}
            <Dialog open={linkSiteOpen} onOpenChange={setLinkSiteOpen}>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>Link Database to Site</DialogTitle>
                    </DialogHeader>
                    <form onSubmit={handleLinkSite}>
                        <div className="grid gap-4 py-4">
                            <div className="grid gap-2">
                                <Label htmlFor="link-site">Select Site</Label>
                                <Select
                                    value={linkForm.data.site_id}
                                    onValueChange={(value) =>
                                        linkForm.setData('site_id', value)
                                    }
                                >
                                    <SelectTrigger>
                                        <SelectValue placeholder="Choose a site" />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {sites.map((site) => (
                                            <SelectItem
                                                key={site.id}
                                                value={String(site.id)}
                                            >
                                                {site.domain}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                                <InputError message={linkForm.errors.site_id} />
                            </div>
                        </div>
                        <DialogFooter>
                            <Button
                                type="button"
                                variant="outline"
                                onClick={() => setLinkSiteOpen(false)}
                            >
                                Cancel
                            </Button>
                            <Button
                                type="submit"
                                disabled={linkForm.processing}
                            >
                                Link
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        </AppLayout>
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

function ConnField({ label, value }: { label: string; value: string }) {
    return (
        <div className="flex items-center justify-between rounded-md border border-border bg-muted/50 px-3 py-2">
            <div>
                <span className="text-xs text-muted-foreground">{label}</span>
                <p className="font-mono text-sm">{value}</p>
            </div>
            <CopyButton text={value} />
        </div>
    );
}
