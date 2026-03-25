import { Head, router, useForm, usePage } from '@inertiajs/react';
import { Lock, Plus, Trash2 } from 'lucide-react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import { ConfirmModal } from '@/components/confirm-modal';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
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

type SiteDomain = {
    id: number;
    domain: string;
    is_primary: boolean;
    force_https: boolean;
    www_redirect: boolean;
    ssl_status: string;
};

type Site = {
    id: number;
    domain: string;
};

type Project = {
    id: number;
    name: string;
};

type BadgeVariant = 'active' | 'failed' | 'pending' | 'inactive';
const sslBadgeVariantMap: Record<string, BadgeVariant> = {
    active: 'active',
    pending: 'pending',
    failed: 'failed',
};

function toSslBadgeVariant(status: string): BadgeVariant {
    return sslBadgeVariantMap[status] ?? 'inactive';
}

export default function ProjectSiteDomains({
    project,
    site,
    domains,
}: {
    project: Project;
    site: Site;
    domains: SiteDomain[];
}) {
    const { flash } = usePage<{ flash: { message: string | null } }>().props;
    const p = `/projects/${project.id}/sites/${site.id}`;
    const [showAddForm, setShowAddForm] = useState(false);

    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Projects', href: '/projects' },
        { title: project.name, href: `/projects/${project.id}` },
        { title: site.domain, href: p },
        { title: 'Domains', href: `${p}/domains` },
    ];

    const addForm = useForm({ domain: '' });

    function handleAdd(e: FormEvent) {
        e.preventDefault();
        addForm.post(`${p}/domains`, {
            onSuccess: () => {
                addForm.reset();
                setShowAddForm(false);
            },
        });
    }

    function handleToggle(
        siteDomain: SiteDomain,
        field: 'force_https' | 'www_redirect' | 'is_primary',
    ) {
        router.put(`${p}/domains/${siteDomain.id}`, {
            [field]: !siteDomain[field],
        });
    }

    function handleDelete(siteDomain: SiteDomain) {
        router.delete(`${p}/domains/${siteDomain.id}`);
    }

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={`${site.domain} - Domains`} />
            <div className="flex h-full flex-1 flex-col gap-6 p-6">
                <div className="mb-6 flex items-start justify-between border-b border-border pb-6">
                    <div>
                        <h1 className="text-3xl font-bold tracking-tight">
                            Domains
                        </h1>
                        <p className="mt-1 text-sm text-muted-foreground">
                            Manage domains for{' '}
                            <span className="font-mono">{site.domain}</span>.
                        </p>
                    </div>
                    <div className="flex items-center gap-4">
                        <div className="flex items-center gap-2 text-sm text-muted-foreground">
                            <a href={p} className="hover:text-foreground">
                                Overview
                            </a>
                            <span>|</span>
                            <span className="font-medium text-foreground">
                                Domains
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
                        <Button
                            size="sm"
                            onClick={() => setShowAddForm(!showAddForm)}
                        >
                            <Plus className="mr-2 h-4 w-4" />
                            Add Domain
                        </Button>
                    </div>
                </div>

                {flash?.message && (
                    <div className="rounded-md border border-blue-500/30 bg-blue-500/10 p-3 text-sm text-blue-700 dark:text-blue-400">
                        {flash.message}
                    </div>
                )}

                {showAddForm && (
                    <Card>
                        <CardHeader>
                            <CardTitle className="text-base font-semibold">
                                Add Domain
                            </CardTitle>
                        </CardHeader>
                        <CardContent>
                            <form
                                onSubmit={handleAdd}
                                className="flex items-start gap-3"
                            >
                                <div className="grid flex-1 gap-1">
                                    <Input
                                        value={addForm.data.domain}
                                        onChange={(e) =>
                                            addForm.setData(
                                                'domain',
                                                e.target.value,
                                            )
                                        }
                                        placeholder="subdomain.example.com"
                                    />
                                    <InputError
                                        message={addForm.errors.domain}
                                    />
                                </div>
                                <Button
                                    type="submit"
                                    disabled={addForm.processing}
                                >
                                    Add
                                </Button>
                                <Button
                                    type="button"
                                    variant="outline"
                                    onClick={() => setShowAddForm(false)}
                                >
                                    Cancel
                                </Button>
                            </form>
                        </CardContent>
                    </Card>
                )}

                <Card>
                    <CardContent className="p-0">
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>Domain</TableHead>
                                    <TableHead>Primary</TableHead>
                                    <TableHead>Force HTTPS</TableHead>
                                    <TableHead>WWW Redirect</TableHead>
                                    <TableHead>SSL Status</TableHead>
                                    <TableHead className="w-16 text-right">
                                        Actions
                                    </TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {domains.length === 0 && (
                                    <TableRow>
                                        <TableCell
                                            colSpan={6}
                                            className="py-8 text-center text-muted-foreground"
                                        >
                                            No domains configured yet.
                                        </TableCell>
                                    </TableRow>
                                )}
                                {domains.map((siteDomain) => (
                                    <TableRow key={siteDomain.id}>
                                        <TableCell className="font-mono text-sm">
                                            {siteDomain.domain}
                                        </TableCell>
                                        <TableCell>
                                            <Button
                                                variant={
                                                    siteDomain.is_primary
                                                        ? 'default'
                                                        : 'outline'
                                                }
                                                size="sm"
                                                className="h-7 text-xs"
                                                onClick={() =>
                                                    handleToggle(
                                                        siteDomain,
                                                        'is_primary',
                                                    )
                                                }
                                            >
                                                {siteDomain.is_primary
                                                    ? 'Primary'
                                                    : 'Set Primary'}
                                            </Button>
                                        </TableCell>
                                        <TableCell>
                                            <Button
                                                variant={
                                                    siteDomain.force_https
                                                        ? 'default'
                                                        : 'outline'
                                                }
                                                size="sm"
                                                className="h-7 text-xs"
                                                onClick={() =>
                                                    handleToggle(
                                                        siteDomain,
                                                        'force_https',
                                                    )
                                                }
                                            >
                                                {siteDomain.force_https
                                                    ? 'On'
                                                    : 'Off'}
                                            </Button>
                                        </TableCell>
                                        <TableCell>
                                            <Button
                                                variant={
                                                    siteDomain.www_redirect
                                                        ? 'default'
                                                        : 'outline'
                                                }
                                                size="sm"
                                                className="h-7 text-xs"
                                                onClick={() =>
                                                    handleToggle(
                                                        siteDomain,
                                                        'www_redirect',
                                                    )
                                                }
                                            >
                                                {siteDomain.www_redirect
                                                    ? 'On'
                                                    : 'Off'}
                                            </Button>
                                        </TableCell>
                                        <TableCell>
                                            <div className="flex items-center gap-2">
                                                <Badge
                                                    variant={toSslBadgeVariant(
                                                        siteDomain.ssl_status,
                                                    )}
                                                >
                                                    {siteDomain.ssl_status}
                                                </Badge>
                                                {siteDomain.ssl_status !== 'active' && (
                                                    <Button
                                                        variant="ghost"
                                                        size="sm"
                                                        className="h-6 px-2 text-xs"
                                                        onClick={() =>
                                                            router.post(
                                                                `/projects/${project.id}/sites/${site.id}/domains/${siteDomain.id}/request-ssl`,
                                                            )
                                                        }
                                                    >
                                                        <Lock className="mr-1 h-3 w-3" />
                                                        Request SSL
                                                    </Button>
                                                )}
                                            </div>
                                        </TableCell>
                                        <TableCell className="text-right">
                                            <ConfirmModal
                                                title={`Delete domain "${siteDomain.domain}"?`}
                                                variant="destructive"
                                                confirmLabel="Delete"
                                                onConfirm={() =>
                                                    handleDelete(siteDomain)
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
