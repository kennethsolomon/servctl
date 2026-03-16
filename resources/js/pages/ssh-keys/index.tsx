import { Head } from '@inertiajs/react';
import { Check, Copy, Key, Server as ServerIcon } from 'lucide-react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardHeader,
    CardTitle,
    CardDescription,
} from '@/components/ui/card';
import AppLayout from '@/layouts/app-layout';
import type { BreadcrumbItem } from '@/types';

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'SSH Keys', href: '/ssh-keys' },
];

type SshKey = {
    id: number;
    public_key: string;
    fingerprint: string;
    created_at: string;
};

type ServerWithKey = {
    id: number;
    name: string;
    ip: string;
    status: string;
    ssh_key: SshKey | null;
};

function CopyButton({ text }: { text: string }) {
    const [copied, setCopied] = useState(false);

    function handleCopy() {
        navigator.clipboard.writeText(text);
        setCopied(true);
        setTimeout(() => setCopied(false), 2000);
    }

    return (
        <Button variant="ghost" size="sm" onClick={handleCopy}>
            {copied ? (
                <Check className="h-4 w-4 text-green-500" />
            ) : (
                <Copy className="h-4 w-4" />
            )}
            <span className="ml-1">{copied ? 'Copied' : 'Copy'}</span>
        </Button>
    );
}

export default function SshKeysIndex({
    servers,
}: {
    servers: ServerWithKey[];
}) {
    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="SSH Keys" />
            <div className="flex h-full flex-1 flex-col gap-6 p-6">
                <div className="mb-6 flex items-start justify-between border-b border-border pb-6">
                    <div>
                        <h1 className="text-3xl font-bold tracking-tight">
                            SSH Keys
                        </h1>
                        <p className="mt-1 text-sm text-muted-foreground">
                            Public keys generated for each of your servers.
                        </p>
                    </div>
                </div>

                {servers.length === 0 ? (
                    <Card>
                        <CardContent className="flex items-center justify-center py-8 text-sm text-muted-foreground">
                            No servers yet. Add a server to generate an SSH key
                            pair.
                        </CardContent>
                    </Card>
                ) : (
                    servers.map((server) => (
                        <Card key={server.id}>
                            <CardHeader>
                                <div className="flex items-center gap-2">
                                    <ServerIcon className="h-4 w-4 text-muted-foreground" />
                                    <CardTitle className="text-base font-semibold">
                                        {server.name}
                                    </CardTitle>
                                </div>
                                <CardDescription>{server.ip}</CardDescription>
                            </CardHeader>
                            <CardContent>
                                {server.ssh_key ? (
                                    <div className="space-y-3">
                                        <div className="flex items-center gap-2 text-sm">
                                            <Key className="h-4 w-4 text-muted-foreground" />
                                            <span className="text-muted-foreground">
                                                Fingerprint:
                                            </span>
                                            <code className="font-mono text-xs">
                                                {server.ssh_key.fingerprint}
                                            </code>
                                        </div>
                                        <div>
                                            <div className="mb-1 flex items-center justify-between">
                                                <span className="text-sm text-muted-foreground">
                                                    Public Key
                                                </span>
                                                <CopyButton
                                                    text={
                                                        server.ssh_key
                                                            .public_key
                                                    }
                                                />
                                            </div>
                                            <pre className="overflow-x-auto rounded-md bg-muted p-3 font-mono text-xs break-all whitespace-pre-wrap">
                                                {server.ssh_key.public_key}
                                            </pre>
                                        </div>
                                        <p className="text-xs text-muted-foreground">
                                            Created{' '}
                                            {new Date(
                                                server.ssh_key.created_at,
                                            ).toLocaleDateString()}
                                        </p>
                                    </div>
                                ) : (
                                    <p className="text-sm text-muted-foreground">
                                        No SSH key generated for this server.
                                    </p>
                                )}
                            </CardContent>
                        </Card>
                    ))
                )}
            </div>
        </AppLayout>
    );
}
