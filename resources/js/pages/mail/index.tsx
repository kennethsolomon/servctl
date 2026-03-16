import { Head, Link, router } from '@inertiajs/react';
import { Loader2, Plus } from 'lucide-react';
import { useEffect } from 'react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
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

type Server = {
    id: number;
    name: string;
};

type MailDomain = {
    id: number;
    domain: string;
    status: string;
    dns_verified: boolean;
    mail_mode: 'none' | 'standard' | 'full';
    mailboxes_count: number;
    server: Server | null;
};

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Email', href: '/mail' },
];

export default function MailIndex({ mailDomains }: { mailDomains: MailDomain[] }) {
    const hasProvisioning = mailDomains.some((d) => d.status === 'provisioning');

    useEffect(() => {
        if (!hasProvisioning) {
return;
}

        const interval = setInterval(() => {
            router.reload({ only: ['mailDomains'] });
        }, 5000);

        return () => clearInterval(interval);
    }, [hasProvisioning]);

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Email" />
            <div className="flex h-full flex-1 flex-col gap-6 p-6">
                <div className="flex items-center justify-between">
                    <div>
                        <h1 className="text-2xl font-bold tracking-tight">Email</h1>
                        <p className="text-sm text-muted-foreground">Manage your mail domains and mailboxes.</p>
                    </div>
                    <Button asChild>
                        <Link href="/mail/domains/create">
                            <Plus className="mr-2 h-4 w-4" />
                            Add Domain
                        </Link>
                    </Button>
                </div>

                <Card>
                    <CardContent className="p-0">
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>Domain</TableHead>
                                    <TableHead>Server</TableHead>
                                    <TableHead>Mode</TableHead>
                                    <TableHead>Mailboxes</TableHead>
                                    <TableHead>DNS Status</TableHead>
                                    <TableHead>Status</TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {mailDomains.length === 0 && (
                                    <TableRow>
                                        <TableCell colSpan={6} className="text-center text-muted-foreground py-8">
                                            No mail domains yet. Add your first domain to get started.
                                        </TableCell>
                                    </TableRow>
                                )}
                                {mailDomains.map((mailDomain) => (
                                    <TableRow
                                        key={mailDomain.id}
                                        className="cursor-pointer"
                                        onClick={() => window.location.href = `/mail/domains/${mailDomain.id}`}
                                    >
                                        <TableCell className="font-medium">{mailDomain.domain}</TableCell>
                                        <TableCell className="font-mono text-muted-foreground">
                                            {mailDomain.server?.name ?? '-'}
                                        </TableCell>
                                        <TableCell>
                                            <Badge variant="outline" className="capitalize">{mailDomain.mail_mode}</Badge>
                                        </TableCell>
                                        <TableCell className="text-muted-foreground">{mailDomain.mailboxes_count}</TableCell>
                                        <TableCell>
                                            {mailDomain.dns_verified ? (
                                                <Badge className="border-green-500/30 bg-green-500/10 text-green-700 dark:text-green-400">
                                                    Verified
                                                </Badge>
                                            ) : (
                                                <Badge className="border-yellow-500/30 bg-yellow-500/10 text-yellow-700 dark:text-yellow-400">
                                                    Unverified
                                                </Badge>
                                            )}
                                        </TableCell>
                                        <TableCell>
                                            <MailDomainStatusBadge status={mailDomain.status} />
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

function MailDomainStatusBadge({ status }: { status: string }) {
    if (status === 'provisioning') {
        return (
            <Badge className="border-blue-500/30 bg-blue-500/10 text-blue-700 dark:text-blue-400">
                <Loader2 className="mr-1 h-3 w-3 animate-spin" />
                provisioning
            </Badge>
        );
    }

    if (status === 'active') {
        return (
            <Badge className="border-green-500/30 bg-green-500/10 text-green-700 dark:text-green-400">
                active
            </Badge>
        );
    }

    if (status === 'failed') {
        return (
            <Badge className="border-red-500/30 bg-red-500/10 text-red-700 dark:text-red-400">
                failed
            </Badge>
        );
    }

    return <Badge variant="outline">{status}</Badge>;
}
