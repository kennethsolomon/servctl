import { Head, Link, useForm, usePage } from '@inertiajs/react';
import type { FormEvent } from 'react';
import InputError from '@/components/input-error';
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
import { Textarea } from '@/components/ui/textarea';
import AppLayout from '@/layouts/app-layout';
import type { BreadcrumbItem } from '@/types';

type Project = {
    id: number;
    name: string;
    description: string | null;
    repository: string | null;
    default_branch: string;
    status: string;
};

export default function EditProject({ project }: { project: Project }) {
    const { flash } = usePage<{ flash: { message: string | null } }>().props;

    const { data, setData, put, processing, errors } = useForm({
        name: project.name,
        description: project.description ?? '',
        repository: project.repository ?? '',
        default_branch: project.default_branch,
    });

    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Projects', href: '/projects' },
        { title: project.name, href: `/projects/${project.id}` },
        { title: 'Settings', href: `/projects/${project.id}/edit` },
    ];

    function submit(e: FormEvent) {
        e.preventDefault();
        put(`/projects/${project.id}`);
    }

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={`${project.name} — Settings`} />
            <div className="flex h-full flex-1 flex-col gap-6 p-6">
                <div className="mb-6 flex items-start justify-between border-b border-border pb-6">
                    <div>
                        <h1 className="text-3xl font-bold tracking-tight">
                            Project Settings
                        </h1>
                        <p className="mt-1 text-sm text-muted-foreground">
                            Update your project configuration.
                        </p>
                    </div>
                </div>

                {flash?.message && (
                    <div className="rounded-md border border-blue-500/30 bg-blue-500/10 p-3 text-sm text-blue-700 dark:text-blue-400">
                        {flash.message}
                    </div>
                )}

                <Card className="max-w-xl">
                    <CardHeader>
                        <CardTitle>Project Details</CardTitle>
                        <CardDescription>
                            General project information.
                        </CardDescription>
                    </CardHeader>
                    <CardContent>
                        <form onSubmit={submit} className="space-y-6">
                            <div className="grid gap-2">
                                <Label htmlFor="name">Project Name</Label>
                                <Input
                                    id="name"
                                    value={data.name}
                                    onChange={(e) =>
                                        setData('name', e.target.value)
                                    }
                                    required
                                />
                                <InputError message={errors.name} />
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="description">Description</Label>
                                <Textarea
                                    id="description"
                                    value={data.description}
                                    onChange={(e) =>
                                        setData('description', e.target.value)
                                    }
                                    rows={3}
                                />
                                <InputError message={errors.description} />
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="repository">
                                    Repository URL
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
                                <Label htmlFor="default_branch">
                                    Default Branch
                                </Label>
                                <Input
                                    id="default_branch"
                                    value={data.default_branch}
                                    onChange={(e) =>
                                        setData(
                                            'default_branch',
                                            e.target.value,
                                        )
                                    }
                                />
                                <InputError message={errors.default_branch} />
                            </div>

                            <div className="flex items-center gap-3 pt-2">
                                <Button variant="outline" asChild>
                                    <Link href={`/projects/${project.id}`}>
                                        Cancel
                                    </Link>
                                </Button>
                                <Button type="submit" disabled={processing}>
                                    Save Changes
                                </Button>
                            </div>
                        </form>
                    </CardContent>
                </Card>
            </div>
        </AppLayout>
    );
}
