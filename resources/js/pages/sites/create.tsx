import { Head, Link, useForm } from '@inertiajs/react';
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
import AppLayout from '@/layouts/app-layout';
import type { BreadcrumbItem } from '@/types';

type Server = {
    id: number;
    name: string;
    ip: string;
};

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Sites', href: '/sites' },
    { title: 'Create Site', href: '/sites/create' },
];

export default function CreateSite({ servers }: { servers: Server[] }) {
    const { data, setData, post, processing, errors } = useForm({
        server_id: '',
        domain: '',
        type: '',
        php_version: '',
        repository: '',
        branch: 'main',
    });

    function submit(e: FormEvent) {
        e.preventDefault();
        post('/sites');
    }

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Create Site" />
            <div className="flex h-full flex-1 flex-col gap-6 p-6">
                <div className="flex items-start justify-between pb-6 border-b border-border mb-6">
                    <div>
                        <h1 className="text-3xl font-bold tracking-tight">
                            Create Site
                        </h1>
                        <p className="text-sm text-muted-foreground mt-1">
                            Deploy a new site to one of your servers.
                        </p>
                    </div>
                </div>

                <Card className="max-w-xl">
                    <CardHeader>
                        <CardTitle>Site Details</CardTitle>
                        <CardDescription>
                            Configure your new site deployment.
                        </CardDescription>
                    </CardHeader>
                    <CardContent>
                        <form onSubmit={submit} className="space-y-6">
                            <div className="grid gap-2">
                                <Label htmlFor="server_id">Server</Label>
                                <Select
                                    value={data.server_id}
                                    onValueChange={(value) =>
                                        setData('server_id', value)
                                    }
                                >
                                    <SelectTrigger className="w-full">
                                        <SelectValue placeholder="Select a server" />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {servers.map((server) => (
                                            <SelectItem
                                                key={server.id}
                                                value={String(server.id)}
                                            >
                                                {server.name} ({server.ip})
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                                <InputError message={errors.server_id} />
                            </div>

                            <div className="grid gap-2">
                                <Label
                                    htmlFor="domain"
                                    className="font-normal text-muted-foreground"
                                >
                                    Domain (optional)
                                </Label>
                                <Input
                                    id="domain"
                                    value={data.domain}
                                    onChange={(e) =>
                                        setData('domain', e.target.value)
                                    }
                                    placeholder="mysite.com"
                                    className="border-border/60"
                                />
                                <p className="text-xs text-muted-foreground">
                                    Leave blank to access your site via the
                                    server's IP address. You can add a domain
                                    later.
                                </p>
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
                                        <SelectItem value="laravel-echo">
                                            Laravel + Echo/Reverb
                                        </SelectItem>
                                        <SelectItem value="nextjs">
                                            Next.js
                                        </SelectItem>
                                        <SelectItem value="nuxtjs">
                                            Nuxt.js
                                        </SelectItem>
                                        <SelectItem value="nodejs">
                                            Node.js
                                        </SelectItem>
                                        <SelectItem value="static">
                                            Static Site
                                        </SelectItem>
                                    </SelectContent>
                                </Select>
                                <InputError message={errors.type} />
                            </div>

                            {(data.type === 'laravel' ||
                                data.type === 'laravel-echo') && (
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
                                <Label htmlFor="repository">
                                    Repository URL (optional)
                                </Label>
                                <Input
                                    id="repository"
                                    value={data.repository}
                                    onChange={(e) =>
                                        setData('repository', e.target.value)
                                    }
                                    placeholder="https://github.com/user/repo"
                                />
                                <InputError message={errors.repository} />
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

                            <div className="flex items-center gap-3 pt-2">
                                <Button variant="outline" asChild>
                                    <Link href="/sites">Cancel</Link>
                                </Button>
                                <Button type="submit" disabled={processing}>
                                    Create Site
                                </Button>
                            </div>
                        </form>
                    </CardContent>
                </Card>
            </div>
        </AppLayout>
    );
}
