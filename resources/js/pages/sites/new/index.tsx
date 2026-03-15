import { Head, router } from '@inertiajs/react';
import AppLayout from '@/layouts/app-layout';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Button } from '@/components/ui/button';
import { LayoutGrid, Github, Upload } from 'lucide-react';
import { route } from '@/wayfinder';

interface Project {
    id: number;
    name: string;
}

interface Props {
    project: Project;
}

export default function NewSitePage({ project }: Props) {
    return (
        <AppLayout>
            <Head title="New Site" />
            <div className="mx-auto max-w-3xl space-y-6 p-6">
                <div>
                    <h1 className="text-2xl font-bold">New Site</h1>
                    <p className="text-muted-foreground mt-1 text-sm">
                        Choose how you want to deploy your application.
                    </p>
                </div>

                <div className="grid gap-4 sm:grid-cols-3">
                    <Card
                        className="cursor-pointer transition-colors hover:border-primary/50"
                        onClick={() => router.visit(route('projects.templates.index', { project: project.id }))}
                    >
                        <CardHeader className="pb-2">
                            <LayoutGrid className="mb-2 h-8 w-8 text-blue-500" />
                            <CardTitle className="text-base">App Template</CardTitle>
                        </CardHeader>
                        <CardContent>
                            <CardDescription>
                                Deploy WordPress, Laravel, Next.js, and more with one click.
                            </CardDescription>
                        </CardContent>
                    </Card>

                    <Card
                        className="cursor-pointer transition-colors hover:border-primary/50"
                        onClick={() => router.visit(route('projects.sites.github', { project: project.id }))}
                    >
                        <CardHeader className="pb-2">
                            <Github className="mb-2 h-8 w-8" />
                            <CardTitle className="text-base">GitHub Repo</CardTitle>
                        </CardHeader>
                        <CardContent>
                            <CardDescription>
                                Connect a GitHub repository and deploy from any branch.
                            </CardDescription>
                        </CardContent>
                    </Card>

                    <Card
                        className="cursor-pointer transition-colors hover:border-primary/50"
                        onClick={() => router.visit(route('projects.sites.upload', { project: project.id }))}
                    >
                        <CardHeader className="pb-2">
                            <Upload className="mb-2 h-8 w-8 text-green-500" />
                            <CardTitle className="text-base">Upload ZIP</CardTitle>
                        </CardHeader>
                        <CardContent>
                            <CardDescription>
                                Upload a .zip file of your application to deploy.
                            </CardDescription>
                        </CardContent>
                    </Card>
                </div>

                <div className="text-center">
                    <Button
                        variant="link"
                        className="text-muted-foreground text-sm"
                        onClick={() => router.visit(route('projects.sites.create', { project: project.id }))}
                    >
                        Advanced setup (manual configuration)
                    </Button>
                </div>
            </div>
        </AppLayout>
    );
}
