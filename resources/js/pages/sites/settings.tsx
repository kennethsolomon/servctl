import { Head, router, useForm, usePage } from '@inertiajs/react';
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
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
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
    status: string;
    php_version: string | null;
    web_root: string | null;
    branch: string | null;
    server: Server;
};

type LinkedDatabase = {
    id: number;
    name: string;
    type: string;
} | null;

export default function SiteSettings({
    site,
    linkedDatabase,
}: {
    site: Site;
    linkedDatabase: LinkedDatabase;
}) {
    const { flash } = usePage<{ flash: { message: string | null } }>().props;
    const [deleteDatabase, setDeleteDatabase] = useState(false);

    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Sites', href: '/sites' },
        { title: site.domain, href: `/sites/${site.id}` },
        { title: 'Settings', href: `/sites/${site.id}/settings` },
    ];

    const { data, setData, put, processing, errors } = useForm({
        domain: site.domain,
        type: site.type,
        php_version: site.php_version ?? '',
        web_root: site.web_root ?? '',
        branch: site.branch ?? '',
    });

    function handleSubmit(e: FormEvent) {
        e.preventDefault();
        put(`/sites/${site.id}/settings`);
    }

    function handleDelete() {
        router.delete(`/sites/${site.id}`, {
            data: {
                delete_database: deleteDatabase,
                confirmed_name: site.domain,
            },
        });
    }

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={`${site.domain} - Settings`} />
            <div className="flex h-full flex-1 flex-col gap-6 p-6">
                <div className="mb-6 flex items-start justify-between border-b border-border pb-6">
                    <div>
                        <h1 className="text-3xl font-bold tracking-tight">
                            Settings
                        </h1>
                        <p className="mt-1 text-sm text-muted-foreground">
                            Configure settings for{' '}
                            <span className="font-mono">{site.domain}</span>.
                        </p>
                    </div>
                    <div className="flex items-center gap-2 text-sm text-muted-foreground">
                        <a
                            href={`/sites/${site.id}`}
                            className="hover:text-foreground"
                        >
                            Overview
                        </a>
                        <span>|</span>
                        <a
                            href={`/sites/${site.id}/domains`}
                            className="hover:text-foreground"
                        >
                            Domains
                        </a>
                        <span>|</span>
                        <a
                            href={`/sites/${site.id}/env`}
                            className="hover:text-foreground"
                        >
                            Environment
                        </a>
                        <span>|</span>
                        <span className="font-medium text-foreground">
                            Settings
                        </span>
                    </div>
                </div>

                {flash?.message && (
                    <div className="rounded-md border border-blue-500/30 bg-blue-500/10 p-3 text-sm text-blue-700 dark:text-blue-400">
                        {flash.message}
                    </div>
                )}

                <Card className="max-w-xl">
                    <CardHeader>
                        <CardTitle>Site Configuration</CardTitle>
                        <CardDescription>
                            Update your site settings.
                        </CardDescription>
                    </CardHeader>
                    <CardContent>
                        <form onSubmit={handleSubmit} className="space-y-6">
                            <div className="grid gap-2">
                                <Label htmlFor="domain">Domain</Label>
                                <Input
                                    id="domain"
                                    value={data.domain}
                                    onChange={(e) =>
                                        setData('domain', e.target.value)
                                    }
                                    placeholder="example.com"
                                    required
                                />
                                <InputError message={errors.domain} />
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="type">Type</Label>
                                <Select
                                    value={data.type}
                                    onValueChange={(value) =>
                                        setData('type', value)
                                    }
                                >
                                    <SelectTrigger className="w-full">
                                        <SelectValue placeholder="Select site type" />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="laravel">
                                            Laravel
                                        </SelectItem>
                                        <SelectItem value="nodejs">
                                            Node.js
                                        </SelectItem>
                                        <SelectItem value="static">
                                            Static
                                        </SelectItem>
                                    </SelectContent>
                                </Select>
                                <InputError message={errors.type} />
                            </div>

                            {data.type === 'laravel' && (
                                <div className="grid gap-2">
                                    <Label htmlFor="php_version">
                                        PHP Version
                                    </Label>
                                    <Input
                                        id="php_version"
                                        value={data.php_version}
                                        onChange={(e) =>
                                            setData(
                                                'php_version',
                                                e.target.value,
                                            )
                                        }
                                        placeholder="8.3"
                                    />
                                    <InputError message={errors.php_version} />
                                </div>
                            )}

                            <div className="grid gap-2">
                                <Label htmlFor="web_root">Web Root</Label>
                                <Input
                                    id="web_root"
                                    value={data.web_root}
                                    onChange={(e) =>
                                        setData('web_root', e.target.value)
                                    }
                                    placeholder="/public"
                                />
                                <InputError message={errors.web_root} />
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="branch">Branch</Label>
                                <Input
                                    id="branch"
                                    value={data.branch}
                                    onChange={(e) =>
                                        setData('branch', e.target.value)
                                    }
                                    placeholder="main"
                                />
                                <InputError message={errors.branch} />
                            </div>

                            <Button type="submit" disabled={processing}>
                                Save Changes
                            </Button>
                        </form>
                    </CardContent>
                </Card>

                <Card className="max-w-xl border-red-500/30">
                    <CardHeader>
                        <CardTitle className="text-red-600 dark:text-red-400">
                            Danger Zone
                        </CardTitle>
                        <CardDescription>
                            Irreversible actions for this site.
                        </CardDescription>
                    </CardHeader>
                    <CardContent>
                        <div className="flex items-center justify-between">
                            <div>
                                <p className="text-sm font-medium">
                                    Delete this site
                                </p>
                                <p className="text-sm text-muted-foreground">
                                    Once deleted, all site data will be
                                    permanently removed.
                                </p>
                            </div>
                            <ConfirmModal
                                title="Delete site"
                                description="This will stop the site, remove all server files, nginx config, and workers. This action cannot be undone."
                                confirmText={site.domain}
                                confirmLabel="Delete site"
                                variant="destructive"
                                trigger={
                                    <Button variant="destructive" size="sm">
                                        Delete Site
                                    </Button>
                                }
                                onConfirm={handleDelete}
                                onClose={() => setDeleteDatabase(false)}
                            >
                                {linkedDatabase && (
                                    <div className="flex items-center gap-2">
                                        <Checkbox
                                            id="delete-database"
                                            checked={deleteDatabase}
                                            onCheckedChange={(checked) =>
                                                setDeleteDatabase(
                                                    checked === true,
                                                )
                                            }
                                        />
                                        <Label
                                            htmlFor="delete-database"
                                            className="text-sm"
                                        >
                                            Also delete linked database{' '}
                                            <span className="font-mono font-semibold">
                                                {linkedDatabase.name}
                                            </span>{' '}
                                            ({linkedDatabase.type})
                                        </Label>
                                    </div>
                                )}
                            </ConfirmModal>
                        </div>
                    </CardContent>
                </Card>
            </div>
        </AppLayout>
    );
}
