import { Head, Link, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle, CardDescription } from '@/components/ui/card';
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
    { title: 'Email', href: '/mail' },
    { title: 'Add Domain', href: '/mail/domains/create' },
];

export default function CreateMailDomain({ servers }: { servers: Server[] }) {
    const { data, setData, post, processing, errors } = useForm({
        domain: '',
        server_id: '',
    });

    function submit(e: FormEvent) {
        e.preventDefault();
        post('/mail/domains');
    }

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Add Domain" />
            <div className="flex h-full flex-1 flex-col gap-6 p-6">
                <div>
                    <h1 className="text-2xl font-bold tracking-tight">Add Domain</h1>
                    <p className="text-sm text-muted-foreground">Add a new mail domain to your account.</p>
                </div>

                <Card className="max-w-xl">
                    <CardHeader>
                        <CardTitle>Domain Details</CardTitle>
                        <CardDescription>Configure your new mail domain.</CardDescription>
                    </CardHeader>
                    <CardContent>
                        <form onSubmit={submit} className="space-y-6">
                            <div className="grid gap-2">
                                <Label htmlFor="domain">Domain</Label>
                                <Input
                                    id="domain"
                                    value={data.domain}
                                    onChange={(e) => setData('domain', e.target.value)}
                                    placeholder="example.com"
                                    required
                                />
                                <InputError message={errors.domain} />
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="server_id">Mail Server</Label>
                                <Select value={data.server_id} onValueChange={(value) => setData('server_id', value)}>
                                    <SelectTrigger className="w-full">
                                        <SelectValue placeholder="Select a server" />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {servers.map((server) => (
                                            <SelectItem key={server.id} value={String(server.id)}>
                                                {server.name} ({server.ip})
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                                <InputError message={errors.server_id} />
                            </div>

                            <div className="flex items-center gap-3 pt-2">
                                <Button variant="outline" asChild>
                                    <Link href="/mail">Cancel</Link>
                                </Button>
                                <Button type="submit" disabled={processing}>
                                    Add Domain
                                </Button>
                            </div>
                        </form>
                    </CardContent>
                </Card>
            </div>
        </AppLayout>
    );
}
