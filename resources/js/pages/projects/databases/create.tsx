import { Head, Link, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import InputError from '@/components/input-error';
import LoadingButton from '@/components/loading-button';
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
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import AppLayout from '@/layouts/app-layout';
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

export default function CreateDatabase({
    project,
    servers,
}: {
    project: Project;
    servers: Server[];
}) {
    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Projects', href: '/projects' },
        { title: project.name, href: `/projects/${project.id}` },
        {
            title: 'New Database',
            href: `/projects/${project.id}/databases/create`,
        },
    ];

    const { data, setData, post, processing, errors } = useForm({
        server_id: '',
        name: '',
        type: '',
    });

    function submit(e: FormEvent) {
        e.preventDefault();
        post(`/projects/${project.id}/databases`);
    }

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Create Database" />
            <div className="flex h-full flex-1 flex-col gap-6 p-6">
                <div className="flex items-start justify-between pb-6 border-b border-border mb-6">
                    <div>
                        <h1 className="text-3xl font-bold tracking-tight">
                            Create Database
                        </h1>
                        <p className="text-sm text-muted-foreground mt-1">
                            Create a new database on one of your servers.
                        </p>
                    </div>
                </div>

                <Card className="max-w-xl">
                    <CardHeader>
                        <CardTitle>Database Details</CardTitle>
                        <CardDescription>
                            Configure your new database.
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
                                <Label htmlFor="name">Database Name</Label>
                                <Input
                                    id="name"
                                    value={data.name}
                                    onChange={(e) =>
                                        setData('name', e.target.value)
                                    }
                                    placeholder="my_database"
                                    required
                                />
                                <InputError message={errors.name} />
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
                                        <SelectValue placeholder="Select database type" />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="mysql">
                                            MySQL
                                        </SelectItem>
                                        <SelectItem value="postgresql">
                                            PostgreSQL
                                        </SelectItem>
                                    </SelectContent>
                                </Select>
                                <InputError message={errors.type} />
                            </div>

                            <div className="flex items-center gap-3 pt-2">
                                <Button variant="outline" asChild>
                                    <Link href={`/projects/${project.id}`}>
                                        Cancel
                                    </Link>
                                </Button>
                                <LoadingButton
                                    type="submit"
                                    loading={processing}
                                >
                                    Create Database
                                </LoadingButton>
                            </div>
                        </form>
                    </CardContent>
                </Card>
            </div>
        </AppLayout>
    );
}
