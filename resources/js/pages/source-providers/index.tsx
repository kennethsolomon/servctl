import { Head, router } from '@inertiajs/react';
import { Github, Trash2 } from 'lucide-react';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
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

type SourceProvider = {
    id: number;
    provider: string;
    name: string;
    nickname: string | null;
    created_at: string;
};

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Source Providers', href: '/source-providers' },
];

export default function SourceProvidersIndex({
    providers,
}: {
    providers: SourceProvider[];
}) {
    function disconnect(id: number) {
        router.delete(`/source-providers/${id}`);
    }

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Source Providers" />
            <div className="flex h-full flex-1 flex-col gap-6 p-6">
                <div className="flex items-start justify-between pb-6 border-b border-border mb-6">
                    <div>
                        <h1 className="text-3xl font-bold tracking-tight">
                            Source Providers
                        </h1>
                        <p className="text-sm text-muted-foreground mt-1">
                            Connect your Git accounts to browse and select
                            repositories.
                        </p>
                    </div>
                </div>

                <Card>
                    <CardHeader>
                        <CardTitle>Connected Accounts</CardTitle>
                        <CardDescription>
                            Your linked source control providers.
                        </CardDescription>
                    </CardHeader>
                    <CardContent className="p-0">
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>Provider</TableHead>
                                    <TableHead>Account</TableHead>
                                    <TableHead>Username</TableHead>
                                    <TableHead className="text-right">
                                        Actions
                                    </TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {providers.length === 0 && (
                                    <TableRow>
                                        <TableCell
                                            colSpan={4}
                                            className="py-8 text-center text-muted-foreground"
                                        >
                                            No accounts connected yet. Connect
                                            GitHub below.
                                        </TableCell>
                                    </TableRow>
                                )}
                                {providers.map((provider) => (
                                    <TableRow key={provider.id}>
                                        <TableCell className="font-medium">
                                            <div className="flex items-center gap-2">
                                                <Github className="h-4 w-4 text-muted-foreground" />
                                                GitHub
                                            </div>
                                        </TableCell>
                                        <TableCell>{provider.name}</TableCell>
                                        <TableCell className="text-muted-foreground">
                                            {provider.nickname ?? '-'}
                                        </TableCell>
                                        <TableCell className="text-right">
                                            <Button
                                                variant="ghost"
                                                size="sm"
                                                onClick={() =>
                                                    disconnect(provider.id)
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
                        <CardTitle>Connect Provider</CardTitle>
                        <CardDescription>
                            Link a Git provider to browse repositories when
                            creating sites.
                        </CardDescription>
                    </CardHeader>
                    <CardContent>
                        <Button asChild>
                            <a href="/source-providers/connect/github">
                                <Github className="mr-2 h-4 w-4" />
                                Connect GitHub
                            </a>
                        </Button>
                    </CardContent>
                </Card>
            </div>
        </AppLayout>
    );
}
