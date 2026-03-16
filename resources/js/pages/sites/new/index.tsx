import { Head, router } from '@inertiajs/react';
import { LayoutGrid, Github, Upload } from 'lucide-react';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import AppLayout from '@/layouts/app-layout';
import * as sitesRoutes from '@/routes/projects/sites';
import * as templatesRoutes from '@/routes/projects/templates';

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
                    <h1 className="text-3xl font-bold tracking-tight">
                        New Site
                    </h1>
                    <p className="mt-1 text-sm text-muted-foreground">
                        Choose how you want to deploy your application.
                    </p>
                </div>

                <div className="grid gap-4 sm:grid-cols-3">
                    <Card
                        className="cursor-pointer transition-colors hover:border-[var(--border-active)]"
                        onClick={() =>
                            router.visit(templatesRoutes.index.url(project.id))
                        }
                    >
                        <CardHeader className="pb-2">
                            <LayoutGrid className="mb-2 h-8 w-8 text-blue-500" />
                            <CardTitle className="text-base">
                                App Template
                            </CardTitle>
                        </CardHeader>
                        <CardContent>
                            <CardDescription>
                                Deploy WordPress, Laravel, Next.js, and more
                                with one click.
                            </CardDescription>
                        </CardContent>
                    </Card>

                    <Card
                        className="cursor-pointer transition-colors hover:border-[var(--border-active)]"
                        onClick={() =>
                            router.visit(sitesRoutes.github.url(project.id))
                        }
                    >
                        <CardHeader className="pb-2">
                            <Github className="mb-2 h-8 w-8" />
                            <CardTitle className="text-base">
                                GitHub Repo
                            </CardTitle>
                        </CardHeader>
                        <CardContent>
                            <CardDescription>
                                Connect a GitHub repository and deploy from any
                                branch.
                            </CardDescription>
                        </CardContent>
                    </Card>

                    <Card
                        className="cursor-pointer transition-colors hover:border-[var(--border-active)]"
                        onClick={() =>
                            router.visit(sitesRoutes.upload.url(project.id))
                        }
                    >
                        <CardHeader className="pb-2">
                            <Upload className="mb-2 h-8 w-8 text-green-500" />
                            <CardTitle className="text-base">
                                Upload ZIP
                            </CardTitle>
                        </CardHeader>
                        <CardContent>
                            <CardDescription>
                                Upload a .zip file of your application to
                                deploy.
                            </CardDescription>
                        </CardContent>
                    </Card>
                </div>

                <div className="text-center">
                    <Button
                        variant="link"
                        className="text-sm text-muted-foreground"
                        onClick={() =>
                            router.visit(sitesRoutes.create.url(project.id))
                        }
                    >
                        Advanced setup (manual configuration)
                    </Button>
                </div>
            </div>
        </AppLayout>
    );
}
