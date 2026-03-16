import { Head, Link, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import InputError from '@/components/input-error';
import LoadingButton from '@/components/loading-button';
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
import AppLayout from '@/layouts/app-layout';
import type { BreadcrumbItem } from '@/types';

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Servers', href: '/servers' },
    { title: 'Add Server', href: '/servers/create' },
];

export default function CreateServer() {
    const { data, setData, post, processing, errors } = useForm({
        name: '',
        ip: '',
        ssh_port: '22',
        ssh_user: 'root',
        root_password: '',
        provider: '',
    });

    function submit(e: FormEvent) {
        e.preventDefault();
        post('/servers');
    }

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Add Server" />
            <div className="flex h-full flex-1 flex-col gap-6 p-6">
                <div className="mb-6 flex items-start justify-between border-b border-border pb-6">
                    <div>
                        <h1 className="text-3xl font-bold tracking-tight">
                            Add Server
                        </h1>
                        <p className="mt-1 text-sm text-muted-foreground">
                            Connect a new server to your infrastructure.
                        </p>
                    </div>
                </div>

                <Card className="max-w-xl">
                    <CardHeader>
                        <CardTitle>Server Details</CardTitle>
                        <CardDescription>
                            Enter the connection details for your server.
                        </CardDescription>
                    </CardHeader>
                    <CardContent>
                        <form onSubmit={submit} className="space-y-6">
                            <div className="grid gap-2">
                                <Label htmlFor="name">Server Name</Label>
                                <Input
                                    id="name"
                                    value={data.name}
                                    onChange={(e) =>
                                        setData('name', e.target.value)
                                    }
                                    placeholder="sg-app-01"
                                    required
                                />
                                <InputError message={errors.name} />
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="ip">IP Address</Label>
                                <Input
                                    id="ip"
                                    value={data.ip}
                                    onChange={(e) =>
                                        setData('ip', e.target.value)
                                    }
                                    placeholder="192.168.1.1"
                                    required
                                />
                                <InputError message={errors.ip} />
                            </div>

                            <div className="grid grid-cols-2 gap-4">
                                <div className="grid gap-2">
                                    <Label htmlFor="ssh_port">SSH Port</Label>
                                    <Input
                                        id="ssh_port"
                                        type="number"
                                        value={data.ssh_port}
                                        onChange={(e) =>
                                            setData('ssh_port', e.target.value)
                                        }
                                        placeholder="22"
                                        min={1}
                                        max={65535}
                                        required
                                    />
                                    <InputError message={errors.ssh_port} />
                                </div>

                                <div className="grid gap-2">
                                    <Label htmlFor="ssh_user">SSH User</Label>
                                    <Input
                                        id="ssh_user"
                                        value={data.ssh_user}
                                        onChange={(e) =>
                                            setData('ssh_user', e.target.value)
                                        }
                                        placeholder="root"
                                        required
                                    />
                                    <InputError message={errors.ssh_user} />
                                </div>
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="root_password">
                                    Root Password
                                </Label>
                                <Input
                                    id="root_password"
                                    type="password"
                                    value={data.root_password}
                                    onChange={(e) =>
                                        setData('root_password', e.target.value)
                                    }
                                    placeholder="Optional — used once to install SSH key"
                                />
                                <p className="text-xs text-muted-foreground">
                                    We'll use this once to install our SSH key,
                                    then discard it. If left blank, you'll need
                                    to manually add the public key to your
                                    server.
                                </p>
                                <InputError message={errors.root_password} />
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="provider">
                                    Provider (optional)
                                </Label>
                                <Select
                                    value={data.provider}
                                    onValueChange={(value) =>
                                        setData('provider', value)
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
                                        <SelectItem value="custom">
                                            Custom / Other
                                        </SelectItem>
                                    </SelectContent>
                                </Select>
                                <InputError message={errors.provider} />
                            </div>

                            <div className="flex items-center gap-3 pt-2">
                                <Button variant="outline" asChild>
                                    <Link href="/servers">Cancel</Link>
                                </Button>
                                <LoadingButton
                                    type="submit"
                                    loading={processing}
                                >
                                    Add Server
                                </LoadingButton>
                            </div>
                        </form>
                    </CardContent>
                </Card>
            </div>
        </AppLayout>
    );
}
