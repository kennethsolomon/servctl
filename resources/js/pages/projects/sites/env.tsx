import { Head, router, useForm, usePage } from '@inertiajs/react';
import { Eye, EyeOff, FileText, Pencil, Plus, Trash2, X } from 'lucide-react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import { ConfirmModal } from '@/components/confirm-modal';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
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

type EnvVar = {
    id: number;
    key: string;
    value: string;
};

type Site = {
    id: number;
    domain: string;
};

type Project = {
    id: number;
    name: string;
};

export default function ProjectSiteEnv({
    project,
    site,
    envVars,
}: {
    project: Project;
    site: Site;
    envVars: EnvVar[];
}) {
    const { flash } = usePage<{ flash: { message: string | null } }>().props;
    const p = `/projects/${project.id}/sites/${site.id}`;
    const [showValues, setShowValues] = useState<Record<number, boolean>>({});
    const [editingId, setEditingId] = useState<number | null>(null);
    const [showAddForm, setShowAddForm] = useState(false);
    const [showBulkEdit, setShowBulkEdit] = useState(false);
    const bulkForm = useForm({
        content: envVars.map((v) => `${v.key}=${v.value}`).join('\n'),
    });

    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Projects', href: '/projects' },
        { title: project.name, href: `/projects/${project.id}` },
        { title: site.domain, href: p },
        { title: 'Environment', href: `${p}/env` },
    ];

    const addForm = useForm({ key: '', value: '' });
    const editForm = useForm({ value: '' });

    function handleAdd(e: FormEvent) {
        e.preventDefault();
        addForm.post(`${p}/env`, {
            onSuccess: () => {
                addForm.reset();
                setShowAddForm(false);
            },
        });
    }

    function handleUpdate(e: FormEvent, envVar: EnvVar) {
        e.preventDefault();
        editForm.put(`${p}/env/${envVar.id}`, {
            onSuccess: () => {
                setEditingId(null);
                editForm.reset();
            },
        });
    }

    function handleDelete(envVar: EnvVar) {
        router.delete(`${p}/env/${envVar.id}`);
    }

    function startEditing(envVar: EnvVar) {
        setEditingId(envVar.id);
        editForm.setData('value', envVar.value);
    }

    function toggleShowValue(id: number) {
        setShowValues((prev) => ({ ...prev, [id]: !prev[id] }));
    }

    function handleBulkSave(e: FormEvent) {
        e.preventDefault();
        bulkForm.post(`${p}/env/bulk`, {
            onSuccess: () => setShowBulkEdit(false),
        });
    }

    function openBulkEdit() {
        bulkForm.setData(
            'content',
            envVars.map((v) => `${v.key}=${v.value}`).join('\n'),
        );
        setShowBulkEdit(true);
    }

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={`${site.domain} - Environment`} />
            <div className="flex h-full flex-1 flex-col gap-6 p-6">
                <div className="mb-6 flex items-start justify-between border-b border-border pb-6">
                    <div>
                        <h1 className="text-3xl font-bold tracking-tight">
                            Environment Variables
                        </h1>
                        <p className="mt-1 text-sm text-muted-foreground">
                            Manage environment variables for{' '}
                            <span className="font-mono">{site.domain}</span>.
                        </p>
                    </div>
                    <div className="flex items-center gap-4">
                        <div className="flex items-center gap-2 text-sm text-muted-foreground">
                            <a href={p} className="hover:text-foreground">
                                Overview
                            </a>
                            <span>|</span>
                            <a
                                href={`${p}/domains`}
                                className="hover:text-foreground"
                            >
                                Domains
                            </a>
                            <span>|</span>
                            <span className="font-medium text-foreground">
                                Environment
                            </span>
                            <span>|</span>
                            <a
                                href={`${p}/settings`}
                                className="hover:text-foreground"
                            >
                                Settings
                            </a>
                        </div>
                        <Button
                            variant="outline"
                            size="sm"
                            onClick={openBulkEdit}
                        >
                            <FileText className="mr-2 h-4 w-4" />
                            Bulk Edit
                        </Button>
                        <Button
                            size="sm"
                            onClick={() => setShowAddForm(!showAddForm)}
                        >
                            <Plus className="mr-2 h-4 w-4" />
                            Add Variable
                        </Button>
                    </div>
                </div>

                {flash?.message && (
                    <div className="rounded-md border border-blue-500/30 bg-blue-500/10 p-3 text-sm text-blue-700 dark:text-blue-400">
                        {flash.message}
                    </div>
                )}

                {envVars.length > 0 &&
                    envVars.some(
                        (v) => v.key === 'APP_ENV' && v.value === 'production',
                    ) &&
                    envVars.some((v) => v.key === 'DB_CONNECTION') && (
                        <div className="rounded-md border border-amber-500/30 bg-amber-500/10 p-3 text-sm text-amber-700 dark:text-amber-400">
                            Default Laravel environment variables have been set.
                            Update DB_* settings if you're using a database,
                            then deploy.
                        </div>
                    )}

                {showAddForm && (
                    <Card>
                        <CardHeader>
                            <CardTitle className="text-base font-semibold">
                                Add Variable
                            </CardTitle>
                        </CardHeader>
                        <CardContent>
                            <form
                                onSubmit={handleAdd}
                                className="flex items-start gap-3"
                            >
                                <div className="grid flex-1 gap-1">
                                    <Input
                                        value={addForm.data.key}
                                        onChange={(e) =>
                                            addForm.setData(
                                                'key',
                                                e.target.value,
                                            )
                                        }
                                        placeholder="KEY_NAME"
                                        className="font-mono"
                                    />
                                    <InputError message={addForm.errors.key} />
                                </div>
                                <div className="grid flex-1 gap-1">
                                    <Input
                                        value={addForm.data.value}
                                        onChange={(e) =>
                                            addForm.setData(
                                                'value',
                                                e.target.value,
                                            )
                                        }
                                        placeholder="value"
                                    />
                                    <InputError
                                        message={addForm.errors.value}
                                    />
                                </div>
                                <Button
                                    type="submit"
                                    disabled={addForm.processing}
                                >
                                    Save
                                </Button>
                                <Button
                                    type="button"
                                    variant="outline"
                                    onClick={() => setShowAddForm(false)}
                                >
                                    <X className="h-4 w-4" />
                                </Button>
                            </form>
                        </CardContent>
                    </Card>
                )}

                {showBulkEdit && (
                    <Card>
                        <CardHeader>
                            <CardTitle className="text-base font-semibold">
                                Bulk Edit
                            </CardTitle>
                        </CardHeader>
                        <CardContent>
                            <form
                                onSubmit={handleBulkSave}
                                className="space-y-3"
                            >
                                <textarea
                                    value={bulkForm.data.content}
                                    onChange={(e) =>
                                        bulkForm.setData(
                                            'content',
                                            e.target.value,
                                        )
                                    }
                                    className="w-full rounded-md border border-input bg-background px-3 py-2 font-mono text-sm ring-offset-background placeholder:text-muted-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:outline-none"
                                    rows={12}
                                    placeholder="KEY=value&#10;ANOTHER_KEY=another_value"
                                />
                                <InputError message={bulkForm.errors.content} />
                                <div className="flex items-center gap-2">
                                    <Button
                                        type="submit"
                                        disabled={bulkForm.processing}
                                    >
                                        Save All
                                    </Button>
                                    <Button
                                        type="button"
                                        variant="outline"
                                        onClick={() => setShowBulkEdit(false)}
                                    >
                                        Cancel
                                    </Button>
                                </div>
                            </form>
                        </CardContent>
                    </Card>
                )}

                <Card>
                    <CardContent className="p-0">
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>Key</TableHead>
                                    <TableHead>Value</TableHead>
                                    <TableHead className="w-32 text-right">
                                        Actions
                                    </TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {envVars.length === 0 && (
                                    <TableRow>
                                        <TableCell
                                            colSpan={3}
                                            className="py-8 text-center text-muted-foreground"
                                        >
                                            No environment variables yet.
                                        </TableCell>
                                    </TableRow>
                                )}
                                {envVars.map((envVar) => (
                                    <TableRow key={envVar.id}>
                                        <TableCell className="font-mono text-sm">
                                            {envVar.key}
                                        </TableCell>
                                        <TableCell>
                                            {editingId === envVar.id ? (
                                                <form
                                                    onSubmit={(e) =>
                                                        handleUpdate(e, envVar)
                                                    }
                                                    className="flex items-center gap-2"
                                                >
                                                    <Input
                                                        value={
                                                            editForm.data.value
                                                        }
                                                        onChange={(e) =>
                                                            editForm.setData(
                                                                'value',
                                                                e.target.value,
                                                            )
                                                        }
                                                        className="h-8"
                                                        autoFocus
                                                    />
                                                    <Button
                                                        type="submit"
                                                        size="sm"
                                                        disabled={
                                                            editForm.processing
                                                        }
                                                    >
                                                        Save
                                                    </Button>
                                                    <Button
                                                        type="button"
                                                        size="sm"
                                                        variant="outline"
                                                        onClick={() =>
                                                            setEditingId(null)
                                                        }
                                                    >
                                                        <X className="h-3 w-3" />
                                                    </Button>
                                                </form>
                                            ) : (
                                                <div className="flex items-center gap-2">
                                                    <span className="font-mono text-sm text-muted-foreground">
                                                        {showValues[envVar.id]
                                                            ? envVar.value
                                                            : '••••••••'}
                                                    </span>
                                                    <Button
                                                        variant="ghost"
                                                        size="sm"
                                                        className="h-6 w-6 p-0"
                                                        onClick={() =>
                                                            toggleShowValue(
                                                                envVar.id,
                                                            )
                                                        }
                                                    >
                                                        {showValues[
                                                            envVar.id
                                                        ] ? (
                                                            <EyeOff className="h-3 w-3" />
                                                        ) : (
                                                            <Eye className="h-3 w-3" />
                                                        )}
                                                    </Button>
                                                </div>
                                            )}
                                        </TableCell>
                                        <TableCell className="text-right">
                                            {editingId !== envVar.id && (
                                                <div className="flex items-center justify-end gap-1">
                                                    <Button
                                                        variant="ghost"
                                                        size="sm"
                                                        className="h-7 w-7 p-0"
                                                        onClick={() =>
                                                            startEditing(envVar)
                                                        }
                                                    >
                                                        <Pencil className="h-3 w-3" />
                                                    </Button>
                                                    <ConfirmModal
                                                        title={`Delete "${envVar.key}"?`}
                                                        variant="destructive"
                                                        confirmLabel="Delete"
                                                        onConfirm={() =>
                                                            handleDelete(envVar)
                                                        }
                                                        trigger={
                                                            <Button
                                                                variant="ghost"
                                                                size="sm"
                                                                className="h-7 w-7 p-0 text-destructive hover:text-destructive"
                                                            >
                                                                <Trash2 className="h-3 w-3" />
                                                            </Button>
                                                        }
                                                    />
                                                </div>
                                            )}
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
