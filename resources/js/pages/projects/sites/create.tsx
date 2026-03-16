import { Head, Link, useForm } from '@inertiajs/react';
import { Database, Github } from 'lucide-react';
import { useCallback, useEffect, useState } from 'react';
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
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Switch } from '@/components/ui/switch';
import AppLayout from '@/layouts/app-layout';
import type { BreadcrumbItem } from '@/types';

type Server = {
    id: number;
    name: string;
    ip: string;
};

type Project = {
    id: number;
    name: string;
};

type SourceProvider = {
    id: number;
    provider: string;
    name: string;
    nickname: string | null;
};

type GitHubRepo = {
    id: number;
    full_name: string;
    clone_url: string;
    default_branch: string;
    private: boolean;
};

export default function CreateSite({
    project,
    servers,
    sourceProviders,
}: {
    project: Project;
    servers: Server[];
    sourceProviders: SourceProvider[];
}) {
    const { data, setData, post, processing, errors } = useForm({
        server_id: '',
        domain: '',
        type: '',
        php_version: '',
        repository: '',
        branch: 'main',
        create_database: false,
        database_name: '',
        database_type: 'mysql',
    });

    const [selectedProviderId, setSelectedProviderId] = useState('');
    const [repos, setRepos] = useState<GitHubRepo[]>([]);
    const [loadingRepos, setLoadingRepos] = useState(false);

    const fetchRepos = useCallback(async (providerId: string) => {
        if (!providerId) {
            setRepos([]);

            return;
        }

        setLoadingRepos(true);

        try {
            const response = await fetch(
                `/source-providers/${providerId}/repositories`,
            );

            if (response.ok) {
                const data = await response.json();
                setRepos(data);
            }
        } finally {
            setLoadingRepos(false);
        }
    }, []);

    useEffect(() => {
        if (selectedProviderId) {
            fetchRepos(selectedProviderId);
        }
    }, [selectedProviderId, fetchRepos]);

    function selectRepo(repoFullName: string) {
        const repo = repos.find((r) => r.full_name === repoFullName);

        if (repo) {
            setData((prev) => ({
                ...prev,
                repository: repo.clone_url,
                branch: repo.default_branch,
            }));
        }
    }

    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Projects', href: '/projects' },
        { title: project.name, href: `/projects/${project.id}` },
        { title: 'New Site', href: `/projects/${project.id}/sites/create` },
    ];

    function submit(e: FormEvent) {
        e.preventDefault();
        post(`/projects/${project.id}/sites`);
    }

    const githubProviders = sourceProviders.filter(
        (p) => p.provider === 'github',
    );

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Create Site" />
            <div className="flex h-full flex-1 flex-col gap-6 p-6">
                <div className="flex items-start justify-between pb-6 border-b border-border mb-6">
                    <div>
                        <h1 className="text-3xl font-bold tracking-tight">
                            Add Site to {project.name}
                        </h1>
                        <p className="text-sm text-muted-foreground mt-1">
                            Deploy a new site to one of your servers.
                        </p>
                    </div>
                </div>

                <Card className="max-w-xl">
                    <CardHeader>
                        <CardTitle>Site Details</CardTitle>
                        <CardDescription>
                            Configure your new site deployment.
                        </CardDescription>
                    </CardHeader>
                    <CardContent>
                        <form onSubmit={submit} className="space-y-6">
                            <div className="grid gap-2">
                                <Label htmlFor="server_id">Server</Label>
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
                                <Label
                                    htmlFor="domain"
                                    className="font-normal text-muted-foreground"
                                >
                                    Domain (optional)
                                </Label>
                                <Input
                                    id="domain"
                                    value={data.domain}
                                    onChange={(e) =>
                                        setData('domain', e.target.value)
                                    }
                                    placeholder="mysite.com"
                                    className="border-border/60"
                                />
                                <p className="text-xs text-muted-foreground">
                                    Leave blank to access your site via the
                                    server's IP address.
                                </p>
                                <InputError message={errors.domain} />
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="type">Type</Label>
                                <Select
                                    value={data.type}
                                    onValueChange={(value) =>
                                        setData('type', value)
                                    }
                                >
                                    <SelectTrigger className="w-full">
                                        <SelectValue placeholder="Select site type" />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="laravel">
                                            Laravel
                                        </SelectItem>
                                        <SelectItem value="laravel-echo">
                                            Laravel + Echo/Reverb
                                        </SelectItem>
                                        <SelectItem value="nextjs">
                                            Next.js
                                        </SelectItem>
                                        <SelectItem value="nuxtjs">
                                            Nuxt.js
                                        </SelectItem>
                                        <SelectItem value="nodejs">
                                            Node.js
                                        </SelectItem>
                                        <SelectItem value="static">
                                            Static Site
                                        </SelectItem>
                                    </SelectContent>
                                </Select>
                                <InputError message={errors.type} />
                            </div>

                            {(data.type === 'laravel' ||
                                data.type === 'laravel-echo') && (
                                <div className="grid gap-2">
                                    <Label htmlFor="php_version">
                                        PHP Version
                                    </Label>
                                    <Input
                                        id="php_version"
                                        value={data.php_version}
                                        onChange={(e) =>
                                            setData(
                                                'php_version',
                                                e.target.value,
                                            )
                                        }
                                        placeholder="8.3"
                                    />
                                    <InputError message={errors.php_version} />
                                </div>
                            )}

                            <div className="space-y-4 rounded-md border p-4">
                                <div className="flex items-center justify-between">
                                    <Label className="text-base font-medium">
                                        Repository
                                    </Label>
                                    {githubProviders.length === 0 && (
                                        <Button
                                            variant="outline"
                                            size="sm"
                                            asChild
                                        >
                                            <a href="/source-providers/connect/github">
                                                <Github className="mr-2 h-4 w-4" />
                                                Connect GitHub
                                            </a>
                                        </Button>
                                    )}
                                </div>

                                {githubProviders.length > 0 && (
                                    <>
                                        <div className="grid gap-2">
                                            <Label htmlFor="source_provider">
                                                GitHub Account
                                            </Label>
                                            <Select
                                                value={selectedProviderId}
                                                onValueChange={
                                                    setSelectedProviderId
                                                }
                                            >
                                                <SelectTrigger className="w-full">
                                                    <SelectValue placeholder="Select a GitHub account" />
                                                </SelectTrigger>
                                                <SelectContent>
                                                    {githubProviders.map(
                                                        (provider) => (
                                                            <SelectItem
                                                                key={
                                                                    provider.id
                                                                }
                                                                value={String(
                                                                    provider.id,
                                                                )}
                                                            >
                                                                <div className="flex items-center gap-2">
                                                                    <Github className="h-4 w-4" />
                                                                    {provider.nickname ??
                                                                        provider.name}
                                                                </div>
                                                            </SelectItem>
                                                        ),
                                                    )}
                                                </SelectContent>
                                            </Select>
                                        </div>

                                        {selectedProviderId && (
                                            <div className="grid gap-2">
                                                <Label htmlFor="repo_select">
                                                    Repository
                                                </Label>
                                                {loadingRepos ? (
                                                    <p className="text-sm text-muted-foreground">
                                                        Loading repositories...
                                                    </p>
                                                ) : (
                                                    <Select
                                                        onValueChange={
                                                            selectRepo
                                                        }
                                                    >
                                                        <SelectTrigger className="w-full">
                                                            <SelectValue placeholder="Select a repository" />
                                                        </SelectTrigger>
                                                        <SelectContent>
                                                            {repos.map(
                                                                (repo) => (
                                                                    <SelectItem
                                                                        key={
                                                                            repo.id
                                                                        }
                                                                        value={
                                                                            repo.full_name
                                                                        }
                                                                    >
                                                                        {
                                                                            repo.full_name
                                                                        }
                                                                        {repo.private
                                                                            ? ' (private)'
                                                                            : ''}
                                                                    </SelectItem>
                                                                ),
                                                            )}
                                                        </SelectContent>
                                                    </Select>
                                                )}
                                            </div>
                                        )}
                                    </>
                                )}

                                <div className="grid gap-2">
                                    <Label htmlFor="repository">
                                        Repository URL{' '}
                                        {githubProviders.length > 0
                                            ? ''
                                            : '(optional)'}
                                    </Label>
                                    <Input
                                        id="repository"
                                        value={data.repository}
                                        onChange={(e) =>
                                            setData(
                                                'repository',
                                                e.target.value,
                                            )
                                        }
                                        placeholder="https://github.com/user/repo"
                                    />
                                    <InputError message={errors.repository} />
                                </div>

                                <div className="grid gap-2">
                                    <Label htmlFor="branch">Branch</Label>
                                    <Input
                                        id="branch"
                                        value={data.branch}
                                        onChange={(e) =>
                                            setData('branch', e.target.value)
                                        }
                                        placeholder="main"
                                    />
                                    <InputError message={errors.branch} />
                                </div>
                            </div>

                            {/* Database */}
                            <div className="space-y-4 rounded-md border p-4">
                                <div className="flex items-center justify-between">
                                    <div className="flex items-center gap-2">
                                        <Database className="h-4 w-4 text-muted-foreground" />
                                        <Label className="text-base font-medium">
                                            Database
                                        </Label>
                                    </div>
                                    <Switch
                                        checked={data.create_database}
                                        onCheckedChange={(checked) => {
                                            setData((prev) => ({
                                                ...prev,
                                                create_database: checked,
                                                database_name:
                                                    checked &&
                                                    !prev.database_name
                                                        ? prev.domain
                                                              .replace(
                                                                  /[^a-zA-Z0-9]/g,
                                                                  '_',
                                                              )
                                                              .replace(
                                                                  /^_+|_+$/g,
                                                                  '',
                                                              )
                                                              .slice(0, 32) ||
                                                          'app_db'
                                                        : prev.database_name,
                                            }));
                                        }}
                                    />
                                </div>
                                <p className="text-xs text-muted-foreground">
                                    Create a database and link it to this site.
                                    A user and password will be auto-generated.
                                </p>

                                {data.create_database && (
                                    <>
                                        <div className="grid gap-2">
                                            <Label htmlFor="database_name">
                                                Database Name
                                            </Label>
                                            <Input
                                                id="database_name"
                                                value={data.database_name}
                                                onChange={(e) =>
                                                    setData(
                                                        'database_name',
                                                        e.target.value,
                                                    )
                                                }
                                                placeholder="my_database"
                                            />
                                            <InputError
                                                message={errors.database_name}
                                            />
                                        </div>

                                        <div className="grid gap-2">
                                            <Label htmlFor="database_type">
                                                Database Type
                                            </Label>
                                            <Select
                                                value={data.database_type}
                                                onValueChange={(value) =>
                                                    setData(
                                                        'database_type',
                                                        value,
                                                    )
                                                }
                                            >
                                                <SelectTrigger className="w-full">
                                                    <SelectValue />
                                                </SelectTrigger>
                                                <SelectContent>
                                                    <SelectItem value="mysql">
                                                        MySQL
                                                    </SelectItem>
                                                    <SelectItem value="postgresql">
                                                        PostgreSQL
                                                    </SelectItem>
                                                </SelectContent>
                                            </Select>
                                            <InputError
                                                message={errors.database_type}
                                            />
                                        </div>
                                    </>
                                )}
                            </div>

                            <div className="flex items-center gap-3 pt-2">
                                <Button variant="outline" asChild>
                                    <Link href={`/projects/${project.id}`}>
                                        Cancel
                                    </Link>
                                </Button>
                                <LoadingButton
                                    type="submit"
                                    loading={processing}
                                >
                                    Create Site
                                </LoadingButton>
                            </div>
                        </form>
                    </CardContent>
                </Card>
            </div>
        </AppLayout>
    );
}
