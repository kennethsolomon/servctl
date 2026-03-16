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

type Server = {
    id: number;
    name: string;
    ip: string;
};

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Email', href: '/mail' },
    { title: 'Add Domain', href: '/mail/domains/create' },
];

const mailModes = [
    {
        value: 'none',
        label: 'None',
        description: 'No mail services. DNS records shown for reference only.',
        ram: '0 MB',
    },
    {
        value: 'standard',
        label: 'Standard',
        description:
            'Send & receive email. Connect via Apple Mail, Thunderbird, etc.',
        ram: '~50 MB',
    },
    {
        value: 'full',
        label: 'Full',
        description: 'Standard + spam filtering via rspamd.',
        ram: '~250 MB',
    },
];

export default function CreateMailDomain({ servers }: { servers: Server[] }) {
    const { data, setData, post, processing, errors } = useForm({
        domain: '',
        server_id: '',
        mail_mode: 'none',
    });

    function submit(e: FormEvent) {
        e.preventDefault();
        post('/mail/domains');
    }

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Add Domain" />
            <div className="flex h-full flex-1 flex-col gap-6 p-6">
                <div className="flex items-start justify-between pb-6 border-b border-border mb-6">
                    <div>
                        <h1 className="text-3xl font-bold tracking-tight">
                            Add Domain
                        </h1>
                        <p className="text-sm text-muted-foreground mt-1">
                            Add a new mail domain to your account.
                        </p>
                    </div>
                </div>

                <Card className="max-w-xl">
                    <CardHeader>
                        <CardTitle>Domain Details</CardTitle>
                        <CardDescription>
                            Configure your new mail domain.
                        </CardDescription>
                    </CardHeader>
                    <CardContent>
                        <form onSubmit={submit} className="space-y-6">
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
                                <Label htmlFor="server_id">Mail Server</Label>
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
                                <Label>Mail Mode</Label>
                                <div className="space-y-3">
                                    {mailModes.map((mode) => (
                                        <label
                                            key={mode.value}
                                            className={`flex cursor-pointer items-start gap-3 rounded-lg border p-3 transition-colors ${
                                                data.mail_mode === mode.value
                                                    ? 'border-blue-500/50 bg-blue-500/5'
                                                    : 'border-border hover:bg-muted/50'
                                            }`}
                                        >
                                            <input
                                                type="radio"
                                                name="mail_mode"
                                                value={mode.value}
                                                checked={
                                                    data.mail_mode ===
                                                    mode.value
                                                }
                                                onChange={(e) =>
                                                    setData(
                                                        'mail_mode',
                                                        e.target.value,
                                                    )
                                                }
                                                className="mt-1"
                                            />
                                            <div className="flex-1">
                                                <div className="flex items-center justify-between">
                                                    <span className="text-sm font-medium">
                                                        {mode.label}
                                                    </span>
                                                    <span className="font-mono text-xs text-muted-foreground">
                                                        {mode.ram} RAM
                                                    </span>
                                                </div>
                                                <p className="mt-0.5 text-xs text-muted-foreground">
                                                    {mode.description}
                                                </p>
                                            </div>
                                        </label>
                                    ))}
                                </div>
                                <InputError message={errors.mail_mode} />
                            </div>

                            <div className="flex items-center gap-3 pt-2">
                                <Button variant="outline" asChild>
                                    <Link href="/mail">Cancel</Link>
                                </Button>
                                <LoadingButton
                                    type="submit"
                                    loading={processing}
                                >
                                    Add Domain
                                </LoadingButton>
                            </div>
                        </form>
                    </CardContent>
                </Card>
            </div>
        </AppLayout>
    );
}
