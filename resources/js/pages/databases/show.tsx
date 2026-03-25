import { Head, router, useForm, usePage } from '@inertiajs/react';
import {
    Download,
    KeyRound,
    Link2,
    RotateCcw,
    Trash2,
    WifiOff,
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
    DialogHeader,
    DialogTitle,
    DialogFooter,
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
import AppLayout from '@/layouts/app-layout';
import type { BreadcrumbItem } from '@/types';

type Server = {
    id: number;
    name: string;
    ip: string;
    status: string;
};

type DatabaseUser = {
    id: number;
    username: string;
    created_at: string;
};

type DatabaseBackup = {
    id: number;
    filename: string | null;
    size_bytes: number | null;
    status: string;
    created_at: string;
};

type Site = {
    id: number;
    domain: string;
};

type Database = {
    id: number;
    name: string;
    type: string;
    status: string;
    created_at: string;
    server: Server;
    database_users: DatabaseUser[];
    backups: DatabaseBackup[];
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

export default function DatabaseShow({
    database,
    sites,
}: {
    database: Database;
    sites: Site[];
}) {
    const { flash } = usePage<{ flash: { message: string | null } }>().props;
    const isServerOffline = database.server.status === 'offline';
    const [resetUserId, setResetUserId] = useState<number | null>(null);
    const [linkSiteOpen, setLinkSiteOpen] = useState(false);

    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Databases', href: '/databases' },
        { title: database.name, href: `/databases/${database.id}` },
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

    function handleDelete() {
        router.delete(`/databases/${database.id}`);
    }

    function handleAddUser(e: FormEvent) {
        e.preventDefault();
        userForm.post(`/databases/${database.id}/users`, {
            onSuccess: () => userForm.reset(),
        });
    }

    function handleDeleteUser(userId: number) {
        router.delete(`/databases/${database.id}/users/${userId}`);
    }

    function handleResetPassword(e: FormEvent) {
        e.preventDefault();

        if (resetUserId == null) {
            return;
        }

        resetForm.post(
            `/databases/${database.id}/users/${resetUserId}/reset-password`,
            {
                onSuccess: () => {
                    resetForm.reset();
                    setResetUserId(null);
                },
            },
        );
    }

    function handleBackup() {
        router.post(`/databases/${database.id}/backup`);
    }

    function handleRestore(backupId: number) {
        router.post(`/databases/${database.id}/backups/${backupId}/restore`);
    }

    function handleLinkSite(e: FormEvent) {
        e.preventDefault();
        linkForm.post(`/databases/${database.id}/link-site`, {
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
                    </div>
                    <div className="flex items-center gap-2">
                        <Button
                            variant="outline"
                            size="sm"
                            onClick={() => setLinkSiteOpen(true)}
                        >
                            <Link2 className="mr-2 h-4 w-4" />
                            Link to Site
                        </Button>
                        <Button
                            variant="outline"
                            size="sm"
                            onClick={handleBackup}
                            disabled={isServerOffline}
                        >
                            <Download className="mr-2 h-4 w-4" />
                            Backup
                        </Button>
                        <ConfirmModal
                            title="Delete database"
                            description="This will permanently delete the database and all associated data. This action cannot be undone."
                            confirmLabel="Delete database"
                            onConfirm={handleDelete}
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

                {isServerOffline && (
                    <div className="flex items-center gap-2 rounded-md border border-red-500/30 bg-red-500/10 p-3 text-sm text-red-700 dark:text-red-400">
                        <WifiOff className="h-4 w-4 shrink-0" />
                        Server is offline — actions that require SSH are
                        disabled.
                    </div>
                )}

                <Card>
                    <CardHeader>
                        <CardTitle className="text-base font-semibold">
                            Database Info
                        </CardTitle>
                    </CardHeader>
                    <CardContent className="space-y-3">
                        <InfoRow
                            label="Server"
                            value={database.server.name}
                            mono
                        />
                        <InfoRow label="Type" value={database.type} />
                        <InfoRow label="Status" value={database.status} />
                        <InfoRow
                            label="Created"
                            value={formatDate(database.created_at)}
                        />
                    </CardContent>
                </Card>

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
                                                    disabled={isServerOffline}
                                                    onClick={() =>
                                                        setResetUserId(user.id)
                                                    }
                                                >
                                                    <KeyRound className="mr-1 h-4 w-4" />
                                                    Reset Password
                                                </Button>
                                                <ConfirmModal
                                                    title="Delete user"
                                                    description="This will permanently remove the database user."
                                                    confirmLabel="Delete user"
                                                    onConfirm={() =>
                                                        handleDeleteUser(
                                                            user.id,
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
                                    disabled={
                                        userForm.processing || isServerOffline
                                    }
                                >
                                    Create User
                                </Button>
                            </form>
                        </div>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader className="flex flex-row items-center justify-between">
                        <CardTitle className="text-base font-semibold">
                            Backups
                        </CardTitle>
                        <Button
                            variant="outline"
                            size="sm"
                            onClick={handleBackup}
                            disabled={isServerOffline}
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
                                                    variant="default"
                                                    onConfirm={() =>
                                                        handleRestore(backup.id)
                                                    }
                                                    trigger={
                                                        <Button
                                                            variant="ghost"
                                                            size="sm"
                                                            disabled={
                                                                isServerOffline
                                                            }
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
                                disabled={
                                    resetForm.processing || isServerOffline
                                }
                            >
                                Update Password
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>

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
