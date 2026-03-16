import { Head, Link, router } from '@inertiajs/react';
import { Plus } from 'lucide-react';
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

type Database = {
    id: number;
    name: string;
    type: string;
    server: Server;
};

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Databases', href: '/databases' },
];

export default function DatabasesIndex({
    databases,
}: {
    databases: Database[];
}) {
    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Databases" />
            <div className="flex h-full flex-1 flex-col gap-6 p-6">
                <div className="mb-6 flex items-start justify-between border-b border-border pb-6">
                    <div>
                        <h1 className="text-3xl font-bold tracking-tight">
                            Databases
                        </h1>
                        <p className="mt-1 text-sm text-muted-foreground">
                            Manage your databases across servers.
                        </p>
                    </div>
                    <Button asChild>
                        <Link href="/databases/create">
                            <Plus className="mr-2 h-4 w-4" />
                            Create Database
                        </Link>
                    </Button>
                </div>

                <Card>
                    <CardContent className="p-0">
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>Name</TableHead>
                                    <TableHead>Type</TableHead>
                                    <TableHead>Server</TableHead>
                                    <TableHead>Size</TableHead>
                                    <TableHead>Linked Site</TableHead>
                                    <TableHead className="text-right">
                                        Actions
                                    </TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {databases.length === 0 && (
                                    <TableRow>
                                        <TableCell
                                            colSpan={6}
                                            className="py-8 text-center text-muted-foreground"
                                        >
                                            No databases yet. Create your first
                                            database to get started.
                                        </TableCell>
                                    </TableRow>
                                )}
                                {databases.map((database) => (
                                    <TableRow
                                        key={database.id}
                                        className="cursor-pointer"
                                        onClick={() =>
                                            router.visit(
                                                `/databases/${database.id}`,
                                            )
                                        }
                                    >
                                        <TableCell className="font-mono font-medium">
                                            {database.name}
                                        </TableCell>
                                        <TableCell className="text-muted-foreground">
                                            {database.type}
                                        </TableCell>
                                        <TableCell className="font-mono text-muted-foreground">
                                            {database.server.name}
                                        </TableCell>
                                        <TableCell className="font-mono text-muted-foreground">
                                            &mdash;
                                        </TableCell>
                                        <TableCell className="text-primary">
                                            &mdash;
                                        </TableCell>
                                        <TableCell className="text-right">
                                            <Button variant="ghost" size="sm">
                                                View
                                            </Button>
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
