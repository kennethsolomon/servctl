import { Head, router, useForm, usePage } from '@inertiajs/react';
import {
    Check,
    Copy,
    Download,
    Eye,
    EyeOff,
    KeyRound,
    Link2,
    Unlink,
    RotateCcw,
    Trash2,
} from 'lucide-react';
import { useState } from 'react';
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
    const { flash } = usePage<{ flash: { message: string | null } }>().props;
    const [resetUserId, setResetUserId] = useState<number | null>(null);
    const [linkSiteOpen, setLinkSiteOpen] = useState(false);
    const [showPassword, setShowPassword] = useState(false);
    const [credentials, setCredentials] = useState<RevealedCredentials | null>(
        null,
    );
    const [loadingCredentials, setLoadingCredentials] = useState(false);

    const p = `/projects/${project.id}/databases/${database.id}`;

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

                {flash?.message && (
                    <div className="rounded-md border border-blue-500/30 bg-blue-500/10 p-3 text-sm text-blue-700 dark:text-blue-400">
                        {flash.message}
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
                                            {backup.status === 'completed' && (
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
                                            )}
                                        </TableCell>
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                    </CardContent>
                </Card>
            </div>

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
