import { Head, router, useForm, usePage } from '@inertiajs/react';
import { Plus, RefreshCw, Trash2 } from 'lucide-react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import { ConfirmModal } from '@/components/confirm-modal';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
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
    deploy_script: string | null;
    linked_dirs: string[] | null;
    linked_files: string[] | null;
    server: Server;
};

type Project = {
    id: number;
    name: string;
};

const DEFAULT_DEPLOY_SCRIPT = `mkdir -p /home/deploy/{domain}/releases/{deployment_id}
git clone -b {branch} {repository} /home/deploy/{domain}/releases/{deployment_id}
cd /home/deploy/{domain}/releases/{deployment_id} && composer install --no-dev --optimize-autoloader 2>&1
ln -sfn /home/deploy/{domain}/releases/{deployment_id} /home/deploy/{domain}/current`;

export default function ProjectDeploySettings({
    project,
    site,
    webhookUrl,
    webhookSecret,
}: {
    project: Project;
    site: Site;
    webhookUrl: string;
    webhookSecret: string | null;
}) {
    const { flash } = usePage<{ flash: { message: string | null } }>().props;
    const p = `/projects/${project.id}/sites/${site.id}`;
    const [newDir, setNewDir] = useState('');
    const [newFile, setNewFile] = useState('');
    const [showSecret, setShowSecret] = useState(false);

    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Projects', href: '/projects' },
        { title: project.name, href: `/projects/${project.id}` },
        { title: site.domain, href: p },
        { title: 'Deploy Settings', href: `${p}/deploy-settings` },
    ];

    const form = useForm({
        deploy_script: site.deploy_script ?? '',
        linked_dirs: site.linked_dirs ?? ['storage', 'bootstrap/cache'],
        linked_files: site.linked_files ?? ['.env'],
    });

    function handleSubmit(e: FormEvent) {
        e.preventDefault();
        form.put(`${p}/deploy-settings`);
    }

    function addDir() {
        const trimmed = newDir.trim();

        if (trimmed && !form.data.linked_dirs.includes(trimmed)) {
            form.setData('linked_dirs', [...form.data.linked_dirs, trimmed]);
            setNewDir('');
        }
    }

    function removeDir(dir: string) {
        form.setData(
            'linked_dirs',
            form.data.linked_dirs.filter((d) => d !== dir),
        );
    }

    function addFile() {
        const trimmed = newFile.trim();

        if (trimmed && !form.data.linked_files.includes(trimmed)) {
            form.setData('linked_files', [...form.data.linked_files, trimmed]);
            setNewFile('');
        }
    }

    function removeFile(file: string) {
        form.setData(
            'linked_files',
            form.data.linked_files.filter((f) => f !== file),
        );
    }

    function handleRegenerateSecret() {
        router.post(`${p}/deploy-settings/regenerate-secret`);
    }

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={`${site.domain} - Deploy Settings`} />
            <div className="flex h-full flex-1 flex-col gap-6 p-6">
                <div className="mb-6 flex items-start justify-between border-b border-border pb-6">
                    <div>
                        <h1 className="text-3xl font-bold tracking-tight">
                            Deploy Settings
                        </h1>
                        <p className="mt-1 text-sm text-muted-foreground">
                            Configure deployment behavior for{' '}
                            <span className="font-mono">{site.domain}</span>.
                        </p>
                    </div>
                </div>

                {flash?.message && (
                    <div className="rounded-md border border-blue-500/30 bg-blue-500/10 p-3 text-sm text-blue-700 dark:text-blue-400">
                        {flash.message}
                    </div>
                )}

                <form onSubmit={handleSubmit} className="space-y-6">
                    <Card>
                        <CardHeader>
                            <CardTitle className="text-base font-semibold">
                                Deploy Script
                            </CardTitle>
                            <CardDescription>
                                Custom commands to run during deployment. Leave
                                empty to use the default script.
                            </CardDescription>
                        </CardHeader>
                        <CardContent>
                            <textarea
                                value={form.data.deploy_script}
                                onChange={(e) =>
                                    form.setData(
                                        'deploy_script',
                                        e.target.value,
                                    )
                                }
                                placeholder={DEFAULT_DEPLOY_SCRIPT}
                                rows={10}
                                className="w-full rounded-md border border-input bg-transparent px-3 py-2 font-mono text-sm shadow-xs transition-[color,box-shadow] outline-none placeholder:text-muted-foreground focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50"
                            />
                            <InputError message={form.errors.deploy_script} />
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader>
                            <CardTitle className="text-base font-semibold">
                                Linked Directories
                            </CardTitle>
                            <CardDescription>
                                Directories to symlink from shared/ to each
                                release. Persists data across deployments.
                            </CardDescription>
                        </CardHeader>
                        <CardContent className="space-y-3">
                            {form.data.linked_dirs.map((dir) => (
                                <div
                                    key={dir}
                                    className="flex items-center gap-2"
                                >
                                    <span className="flex-1 rounded-md border px-3 py-1.5 font-mono text-sm">
                                        {dir}
                                    </span>
                                    <Button
                                        type="button"
                                        variant="ghost"
                                        size="sm"
                                        className="h-8 w-8 p-0"
                                        onClick={() => removeDir(dir)}
                                    >
                                        <Trash2 className="h-3.5 w-3.5 text-destructive" />
                                    </Button>
                                </div>
                            ))}
                            <div className="flex items-center gap-2">
                                <Input
                                    value={newDir}
                                    onChange={(e) => setNewDir(e.target.value)}
                                    placeholder="e.g. storage/logs"
                                    className="font-mono text-sm"
                                    onKeyDown={(e) => {
                                        if (e.key === 'Enter') {
                                            e.preventDefault();
                                            addDir();
                                        }
                                    }}
                                />
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                    onClick={addDir}
                                >
                                    <Plus className="mr-1 h-3.5 w-3.5" />
                                    Add
                                </Button>
                            </div>
                            <InputError message={form.errors.linked_dirs} />
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader>
                            <CardTitle className="text-base font-semibold">
                                Linked Files
                            </CardTitle>
                            <CardDescription>
                                Files to symlink from shared/ to each release.
                                Persists config across deployments.
                            </CardDescription>
                        </CardHeader>
                        <CardContent className="space-y-3">
                            {form.data.linked_files.map((file) => (
                                <div
                                    key={file}
                                    className="flex items-center gap-2"
                                >
                                    <span className="flex-1 rounded-md border px-3 py-1.5 font-mono text-sm">
                                        {file}
                                    </span>
                                    <Button
                                        type="button"
                                        variant="ghost"
                                        size="sm"
                                        className="h-8 w-8 p-0"
                                        onClick={() => removeFile(file)}
                                    >
                                        <Trash2 className="h-3.5 w-3.5 text-destructive" />
                                    </Button>
                                </div>
                            ))}
                            <div className="flex items-center gap-2">
                                <Input
                                    value={newFile}
                                    onChange={(e) => setNewFile(e.target.value)}
                                    placeholder="e.g. .env"
                                    className="font-mono text-sm"
                                    onKeyDown={(e) => {
                                        if (e.key === 'Enter') {
                                            e.preventDefault();
                                            addFile();
                                        }
                                    }}
                                />
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                    onClick={addFile}
                                >
                                    <Plus className="mr-1 h-3.5 w-3.5" />
                                    Add
                                </Button>
                            </div>
                            <InputError message={form.errors.linked_files} />
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader>
                            <CardTitle className="text-base font-semibold">
                                Webhook
                            </CardTitle>
                            <CardDescription>
                                Add this URL as a webhook in your GitHub repo
                                settings to enable auto-deploy on push.
                            </CardDescription>
                        </CardHeader>
                        <CardContent className="space-y-4">
                            <div className="grid gap-2">
                                <Label>Webhook URL</Label>
                                <div className="flex items-center gap-2">
                                    <Input
                                        value={webhookUrl}
                                        readOnly
                                        className="font-mono text-sm"
                                    />
                                    <Button
                                        type="button"
                                        variant="outline"
                                        size="sm"
                                        onClick={() =>
                                            navigator.clipboard.writeText(
                                                webhookUrl,
                                            )
                                        }
                                    >
                                        Copy
                                    </Button>
                                </div>
                            </div>
                            <div className="grid gap-2">
                                <Label>Webhook Secret</Label>
                                <div className="flex items-center gap-2">
                                    <Input
                                        value={
                                            webhookSecret
                                                ? showSecret
                                                    ? webhookSecret
                                                    : '••••••••••••••••••••'
                                                : 'Not generated'
                                        }
                                        readOnly
                                        className="font-mono text-sm"
                                    />
                                    {webhookSecret && (
                                        <Button
                                            type="button"
                                            variant="outline"
                                            size="sm"
                                            onClick={() =>
                                                setShowSecret(!showSecret)
                                            }
                                        >
                                            {showSecret ? 'Hide' : 'Show'}
                                        </Button>
                                    )}
                                    <ConfirmModal
                                        title={
                                            webhookSecret
                                                ? 'Regenerate webhook secret?'
                                                : 'Generate webhook secret?'
                                        }
                                        description={
                                            webhookSecret
                                                ? 'You will need to update the secret in your GitHub repo settings.'
                                                : undefined
                                        }
                                        confirmLabel={
                                            webhookSecret
                                                ? 'Regenerate'
                                                : 'Generate'
                                        }
                                        onConfirm={handleRegenerateSecret}
                                        trigger={
                                            <Button
                                                type="button"
                                                variant="outline"
                                                size="sm"
                                            >
                                                <RefreshCw className="mr-1 h-3.5 w-3.5" />
                                                {webhookSecret
                                                    ? 'Regenerate'
                                                    : 'Generate'}
                                            </Button>
                                        }
                                    />
                                </div>
                            </div>
                            <p className="text-xs text-muted-foreground">
                                In your GitHub repo, go to Settings &gt;
                                Webhooks &gt; Add webhook. Set the Payload URL
                                to the webhook URL above, Content type to
                                application/json, and the Secret to the webhook
                                secret. Select "Just the push event."
                            </p>
                        </CardContent>
                    </Card>

                    <div className="flex items-center gap-3">
                        <Button
                            type="button"
                            variant="outline"
                            onClick={() => router.visit(p)}
                        >
                            Cancel
                        </Button>
                        <Button type="submit" disabled={form.processing}>
                            Save
                        </Button>
                    </div>
                </form>
            </div>
        </AppLayout>
    );
}
