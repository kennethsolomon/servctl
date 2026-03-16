import { Head, router, useForm } from '@inertiajs/react';
import { Cloud, Trash2 } from 'lucide-react';
import type { FormEvent } from 'react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardHeader,
    CardTitle,
    CardDescription,
} from '@/components/ui/card';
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

type Credential = {
    id: number;
    provider: string;
    label: string | null;
    masked_key: string;
};

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Cloud Providers', href: '/providers' },
];

const providerLabels: Record<string, string> = {
    digitalocean: 'DigitalOcean',
    vultr: 'Vultr',
    hetzner: 'Hetzner',
};

export default function ProvidersIndex({
    credentials,
}: {
    credentials: Credential[];
}) {
    const addForm = useForm({
        provider: '',
        api_key: '',
        label: '',
    });

    const serverForm = useForm({
        provider_credential_id: '',
        region: '',
        plan: '',
        name: '',
    });

    function submitCredential(e: FormEvent) {
        e.preventDefault();
        addForm.post('/providers', {
            onSuccess: () => addForm.reset(),
        });
    }

    function submitServer(e: FormEvent) {
        e.preventDefault();
        serverForm.post('/providers/create-server', {
            onSuccess: () => serverForm.reset(),
        });
    }

    function deleteCredential(id: number) {
        router.delete(`/providers/${id}`);
    }

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Cloud Providers" />
            <div className="flex h-full flex-1 flex-col gap-6 p-6">
                <div className="mb-6 flex items-start justify-between border-b border-border pb-6">
                    <div>
                        <h1 className="text-3xl font-bold tracking-tight">
                            Cloud Providers
                        </h1>
                        <p className="mt-1 text-sm text-muted-foreground">
                            Manage your cloud provider API credentials and
                            provision servers.
                        </p>
                    </div>
                </div>

                <Card>
                    <CardHeader>
                        <CardTitle>Saved Credentials</CardTitle>
                        <CardDescription>
                            Your stored provider API keys.
                        </CardDescription>
                    </CardHeader>
                    <CardContent className="p-0">
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>Provider</TableHead>
                                    <TableHead>Label</TableHead>
                                    <TableHead>API Key</TableHead>
                                    <TableHead className="text-right">
                                        Actions
                                    </TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {credentials.length === 0 && (
                                    <TableRow>
                                        <TableCell
                                            colSpan={4}
                                            className="py-8 text-center text-muted-foreground"
                                        >
                                            No credentials saved yet. Add a
                                            provider below.
                                        </TableCell>
                                    </TableRow>
                                )}
                                {credentials.map((credential) => (
                                    <TableRow key={credential.id}>
                                        <TableCell className="font-medium">
                                            <div className="flex items-center gap-2">
                                                <Cloud className="h-4 w-4 text-muted-foreground" />
                                                {providerLabels[
                                                    credential.provider
                                                ] ?? credential.provider}
                                            </div>
                                        </TableCell>
                                        <TableCell className="text-muted-foreground">
                                            {credential.label ?? '-'}
                                        </TableCell>
                                        <TableCell className="font-mono text-muted-foreground">
                                            {credential.masked_key}
                                        </TableCell>
                                        <TableCell className="text-right">
                                            <Button
                                                variant="ghost"
                                                size="sm"
                                                onClick={() =>
                                                    deleteCredential(
                                                        credential.id,
                                                    )
                                                }
                                            >
                                                <Trash2 className="h-4 w-4" />
                                            </Button>
                                        </TableCell>
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                    </CardContent>
                </Card>

                <Card className="max-w-xl">
                    <CardHeader>
                        <CardTitle>Add Provider</CardTitle>
                        <CardDescription>
                            Store a new cloud provider API key.
                        </CardDescription>
                    </CardHeader>
                    <CardContent>
                        <form onSubmit={submitCredential} className="space-y-6">
                            <div className="grid gap-2">
                                <Label htmlFor="provider">Provider</Label>
                                <Select
                                    value={addForm.data.provider}
                                    onValueChange={(value) =>
                                        addForm.setData('provider', value)
                                    }
                                >
                                    <SelectTrigger className="w-full">
                                        <SelectValue placeholder="Select a provider" />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="digitalocean">
                                            DigitalOcean
                                        </SelectItem>
                                        <SelectItem value="vultr">
                                            Vultr
                                        </SelectItem>
                                        <SelectItem value="hetzner">
                                            Hetzner
                                        </SelectItem>
                                    </SelectContent>
                                </Select>
                                <InputError message={addForm.errors.provider} />
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="api_key">API Key</Label>
                                <Input
                                    id="api_key"
                                    type="password"
                                    value={addForm.data.api_key}
                                    onChange={(e) =>
                                        addForm.setData(
                                            'api_key',
                                            e.target.value,
                                        )
                                    }
                                    placeholder="Enter your API key"
                                    required
                                />
                                <InputError message={addForm.errors.api_key} />
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="label">Label</Label>
                                <Input
                                    id="label"
                                    value={addForm.data.label}
                                    onChange={(e) =>
                                        addForm.setData('label', e.target.value)
                                    }
                                    placeholder="e.g. Production, Staging"
                                />
                                <InputError message={addForm.errors.label} />
                            </div>

                            <Button type="submit" disabled={addForm.processing}>
                                Save
                            </Button>
                        </form>
                    </CardContent>
                </Card>

                <Card className="max-w-xl">
                    <CardHeader>
                        <CardTitle>Create Server</CardTitle>
                        <CardDescription>
                            Provision a new server using a saved provider
                            credential.
                        </CardDescription>
                    </CardHeader>
                    <CardContent>
                        <form onSubmit={submitServer} className="space-y-6">
                            <div className="grid gap-2">
                                <Label htmlFor="provider_credential_id">
                                    Provider Credential
                                </Label>
                                <Select
                                    value={
                                        serverForm.data.provider_credential_id
                                    }
                                    onValueChange={(value) =>
                                        serverForm.setData(
                                            'provider_credential_id',
                                            value,
                                        )
                                    }
                                >
                                    <SelectTrigger className="w-full">
                                        <SelectValue placeholder="Select a credential" />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {credentials.map((credential) => (
                                            <SelectItem
                                                key={credential.id}
                                                value={String(credential.id)}
                                            >
                                                {providerLabels[
                                                    credential.provider
                                                ] ?? credential.provider}
                                                {credential.label
                                                    ? ` - ${credential.label}`
                                                    : ''}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                                <InputError
                                    message={
                                        serverForm.errors.provider_credential_id
                                    }
                                />
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="region">Region</Label>
                                <Input
                                    id="region"
                                    value={serverForm.data.region}
                                    onChange={(e) =>
                                        serverForm.setData(
                                            'region',
                                            e.target.value,
                                        )
                                    }
                                    placeholder="e.g. nyc1, ewr, fsn1"
                                    required
                                />
                                <InputError
                                    message={serverForm.errors.region}
                                />
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="plan">Plan</Label>
                                <Input
                                    id="plan"
                                    value={serverForm.data.plan}
                                    onChange={(e) =>
                                        serverForm.setData(
                                            'plan',
                                            e.target.value,
                                        )
                                    }
                                    placeholder="e.g. s-1vcpu-1gb, vc2-1c-1gb, cx22"
                                    required
                                />
                                <InputError message={serverForm.errors.plan} />
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="server_name">Server Name</Label>
                                <Input
                                    id="server_name"
                                    value={serverForm.data.name}
                                    onChange={(e) =>
                                        serverForm.setData(
                                            'name',
                                            e.target.value,
                                        )
                                    }
                                    placeholder="my-server"
                                    required
                                />
                                <InputError message={serverForm.errors.name} />
                            </div>

                            <Button
                                type="submit"
                                disabled={serverForm.processing}
                            >
                                Create Server
                            </Button>
                        </form>
                    </CardContent>
                </Card>
            </div>
        </AppLayout>
    );
}
