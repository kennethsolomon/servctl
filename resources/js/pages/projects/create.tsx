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
import { Textarea } from '@/components/ui/textarea';
import AppLayout from '@/layouts/app-layout';
import type { BreadcrumbItem } from '@/types';

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Projects', href: '/projects' },
    { title: 'New Project', href: '/projects/create' },
];

export default function CreateProject() {
    const { data, setData, post, processing, errors } = useForm({
        name: '',
        description: '',
        repository: '',
        default_branch: 'main',
    });

    function submit(e: FormEvent) {
        e.preventDefault();
        post('/projects');
    }

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="New Project" />
            <div className="flex h-full flex-1 flex-col gap-6 p-6">
                <div className="mb-6 flex items-start justify-between border-b border-border pb-6">
                    <div>
                        <h1 className="text-3xl font-bold tracking-tight">
                            New Project
                        </h1>
                        <p className="mt-1 text-sm text-muted-foreground">
                            Create a project to organize your sites, databases,
                            and deployments.
                        </p>
                    </div>
                </div>

                <Card className="max-w-xl">
                    <CardHeader>
                        <CardTitle>Project Details</CardTitle>
                        <CardDescription>
                            You can always change these settings later.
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
                                    placeholder="My App"
                                    required
                                    autoFocus
                                />
                                <InputError message={errors.name} />
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="description">
                                    Description (optional)
                                </Label>
                                <Textarea
                                    id="description"
                                    value={data.description}
                                    onChange={(e) =>
                                        setData('description', e.target.value)
                                    }
                                    placeholder="A brief description of your project"
                                    rows={3}
                                />
                                <InputError message={errors.description} />
                            </div>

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
                                    placeholder="main"
                                />
                                <InputError message={errors.default_branch} />
                            </div>

                            <div className="flex items-center gap-3 pt-2">
                                <Button variant="outline" asChild>
                                    <Link href="/projects">Cancel</Link>
                                </Button>
                                <LoadingButton
                                    type="submit"
                                    loading={processing}
                                >
                                    Create Project
                                </LoadingButton>
                            </div>
                        </form>
                    </CardContent>
                </Card>
            </div>
        </AppLayout>
    );
}
