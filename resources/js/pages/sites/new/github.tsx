import { Head, router, useForm } from '@inertiajs/react';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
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
import * as sitesRoutes from '@/routes/projects/sites';
import * as githubRoutes from '@/routes/projects/sites/github';

interface Server {
    id: number;
    name: string;
    ip: string;
}

interface Project {
    id: number;
    name: string;
}

interface Props {
    project: Project;
    servers: Server[];
    sourceProviders?: { id: number; name: string }[];
}

export default function GithubPage({ project, servers }: Props) {
    const { data, setData, post, processing } = useForm({
        server_id: '',
        repository: '',
        branch: 'main',
        domain: '',
    });

    function handleScan(e: React.FormEvent) {
        e.preventDefault();
        post(githubRoutes.scan.url(project.id));
    }

    return (
        <AppLayout>
            <Head title="GitHub Repo" />
            <div className="mx-auto max-w-2xl space-y-6 p-6">
                <div>
                    <h1 className="text-3xl font-bold tracking-tight">
                        Deploy from GitHub
                    </h1>
                    <p className="mt-1 text-sm text-muted-foreground">
                        Enter a repository URL to scan and deploy.
                    </p>
                </div>

                <form onSubmit={handleScan} className="space-y-4">
                    <div className="grid gap-4 sm:grid-cols-2">
                        <div className="space-y-2">
                            <Label>Server</Label>
                            <Select
                                value={data.server_id}
                                onValueChange={(v) => setData('server_id', v)}
                            >
                                <SelectTrigger>
                                    <SelectValue placeholder="Select a server" />
                                </SelectTrigger>
                                <SelectContent>
                                    {servers.map((s) => (
                                        <SelectItem
                                            key={s.id}
                                            value={String(s.id)}
                                        >
                                            {s.name} ({s.ip})
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        </div>
                        <div className="space-y-2">
                            <Label>Domain (optional)</Label>
                            <Input
                                placeholder="myapp.com"
                                value={data.domain}
                                onChange={(e) =>
                                    setData('domain', e.target.value)
                                }
                            />
                        </div>
                    </div>

                    <Card>
                        <CardHeader>
                            <CardTitle className="text-base">
                                Repository
                            </CardTitle>
                        </CardHeader>
                        <CardContent className="space-y-4">
                            <div className="space-y-2">
                                <Label>Repository URL</Label>
                                <Input
                                    placeholder="https://github.com/user/repo"
                                    value={data.repository}
                                    onChange={(e) =>
                                        setData('repository', e.target.value)
                                    }
                                />
                            </div>
                            <div className="space-y-2">
                                <Label>Branch</Label>
                                <Input
                                    placeholder="main"
                                    value={data.branch}
                                    onChange={(e) =>
                                        setData('branch', e.target.value)
                                    }
                                />
                            </div>
                        </CardContent>
                    </Card>

                    <div className="flex justify-between">
                        <Button
                            type="button"
                            variant="ghost"
                            onClick={() =>
                                router.visit(
                                    sitesRoutes.newMethod.url(project.id),
                                )
                            }
                        >
                            Back
                        </Button>
                        <Button
                            type="submit"
                            disabled={
                                !data.server_id ||
                                !data.repository ||
                                processing
                            }
                        >
                            Scan &amp; Continue
                        </Button>
                    </div>
                </form>
            </div>
        </AppLayout>
    );
}
