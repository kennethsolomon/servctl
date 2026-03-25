import { Head, router, useForm } from '@inertiajs/react';
import { Check, ChevronsUpDown, Github } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';

import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import {
    Command,
    CommandEmpty,
    CommandGroup,
    CommandInput,
    CommandItem,
    CommandList,
} from '@/components/ui/command';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Popover,
    PopoverContent,
    PopoverTrigger,
} from '@/components/ui/popover';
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

type Server = { id: number; name: string; ip: string };
type Project = { id: number; name: string };
type SourceProvider = {
    id: number;
    provider: string;
    name: string;
    nickname: string | null;
};
type GitHubRepo = {
    id: number;
    full_name: string;
    default_branch: string;
    private: boolean;
};
type GitHubBranch = { name: string };

interface Props {
    project: Project;
    servers: Server[];
    sourceProviders: SourceProvider[];
}

export default function GithubPage({
    project,
    servers,
    sourceProviders,
}: Props) {
    const provider = sourceProviders[0] ?? null;

    const { data, setData, post, processing } = useForm({
        server_id: '',
        source_provider_id: provider ? String(provider.id) : '',
        repository: '',
        branch: '',
        domain: '',
    });

    const [repos, setRepos] = useState<GitHubRepo[]>([]);
    const [reposLoading, setReposLoading] = useState(false);
    const [reposError, setReposError] = useState(false);

    const [branches, setBranches] = useState<GitHubBranch[]>([]);
    const [branchesLoading, setBranchesLoading] = useState(false);
    const [branchesError, setBranchesError] = useState(false);

    const [repoOpen, setRepoOpen] = useState(false);
    const [selectedRepo, setSelectedRepo] = useState<GitHubRepo | null>(null);

    const branchAbortRef = useRef<AbortController | null>(null);

    const providerId = provider?.id ?? null;

    useEffect(() => {
        if (providerId === null) {
            return;
        }

        void (async () => {
            setReposLoading(true);
            setReposError(false);

            try {
                const res = await fetch(
                    `/source-providers/${providerId}/repositories`,
                );

                if (!res.ok) {
                    throw new Error('Failed to load');
                }

                const responseData = (await res.json()) as GitHubRepo[];

                setRepos(responseData);
                setReposLoading(false);
            } catch {
                setReposError(true);
                setReposLoading(false);
            }
        })();
    }, [providerId]);

    function handleRepoSelect(repo: GitHubRepo) {
        branchAbortRef.current?.abort();
        const controller = new AbortController();
        branchAbortRef.current = controller;

        setSelectedRepo(repo);
        setData('repository', repo.full_name);
        setData('branch', '');
        setBranchesError(false);
        setRepoOpen(false);

        /* v8 ignore start */
        if (!provider) {
            return;
        }
        /* v8 ignore stop */

        const [owner, repoName] = repo.full_name.split('/');

        setBranchesLoading(true);

        fetch(
            `/source-providers/${provider.id}/repos/${owner}/${repoName}/branches`,
            {
                signal: controller.signal,
            },
        )
            .then((res) => {
                if (!res.ok) {
                    throw new Error('Failed to load');
                }

                return res.json() as Promise<GitHubBranch[]>;
            })
            .then((branchData) => {
                setBranches(branchData);
                setBranchesLoading(false);
                setData('branch', repo.default_branch);
            })
            .catch((err: unknown) => {
                if (err instanceof Error && err.name === 'AbortError') {
                    return;
                }

                setBranchesLoading(false);
                setBranchesError(true);
            });
    }

    function handleSubmit(e: React.FormEvent) {
        e.preventDefault();
        post(githubRoutes.scan.url(project.id));
    }

    if (!provider) {
        return (
            <AppLayout>
                <Head title="Deploy from GitHub" />
                <div className="flex flex-col items-center justify-center px-4 py-16">
                    <Card className="w-full max-w-md text-center">
                        <CardHeader className="items-center">
                            <Github className="mb-2 size-10" />
                            <CardTitle>Deploy from GitHub</CardTitle>
                            <CardDescription>
                                Connect your account to browse and deploy
                                repositories.
                            </CardDescription>
                        </CardHeader>
                        <CardContent>
                            <Button asChild className="w-full">
                                <a href="/source-providers/connect/github">
                                    Connect GitHub Account
                                </a>
                            </Button>
                        </CardContent>
                    </Card>
                    <div className="mt-6 flex gap-4">
                        <Button
                            variant="ghost"
                            size="sm"
                            onClick={() =>
                                router.visit(
                                    sitesRoutes.newMethod.url(project.id),
                                )
                            }
                        >
                            Use a template instead
                        </Button>
                        <Button
                            variant="ghost"
                            size="sm"
                            onClick={() =>
                                router.visit(
                                    sitesRoutes.newMethod.url(project.id),
                                )
                            }
                        >
                            Upload ZIP instead
                        </Button>
                    </div>
                </div>
            </AppLayout>
        );
    }

    const canSubmit =
        !!data.server_id && !!data.repository && !!data.branch && !processing;

    return (
        <AppLayout>
            <Head title="Deploy from GitHub" />
            <div className="mx-auto max-w-2xl space-y-6 p-6">
                <div>
                    <h1 className="text-3xl font-bold tracking-tight">
                        Deploy from GitHub
                    </h1>
                </div>

                <form onSubmit={handleSubmit} className="space-y-4">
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

                    <p className="text-sm text-muted-foreground">
                        Connected as @{provider.nickname ?? provider.name}
                    </p>

                    <div className="space-y-2">
                        <Label>Repo</Label>
                        <Popover open={repoOpen} onOpenChange={setRepoOpen}>
                            <PopoverTrigger asChild>
                                <Button
                                    type="button"
                                    variant="outline"
                                    role="combobox"
                                    aria-expanded={repoOpen}
                                    className="w-full justify-between"
                                >
                                    {selectedRepo
                                        ? selectedRepo.full_name
                                        : 'Select a repository...'}
                                    <ChevronsUpDown className="ml-2 size-4 shrink-0 opacity-50" />
                                </Button>
                            </PopoverTrigger>
                            <PopoverContent
                                className="w-full p-0"
                                align="start"
                            >
                                <Command>
                                    <CommandInput placeholder="Search repositories..." />
                                    <CommandList>
                                        {reposLoading && (
                                            <CommandEmpty>
                                                Loading repositories...
                                            </CommandEmpty>
                                        )}
                                        {reposError && (
                                            <CommandEmpty>
                                                Failed to load repositories
                                            </CommandEmpty>
                                        )}
                                        {!reposLoading &&
                                            !reposError &&
                                            repos.length === 0 && (
                                                <CommandEmpty>
                                                    No repositories found.
                                                </CommandEmpty>
                                            )}
                                        {!reposLoading &&
                                            !reposError &&
                                            repos.length > 0 && (
                                                <CommandGroup>
                                                    {repos.map((repo) => (
                                                        <CommandItem
                                                            key={repo.id}
                                                            value={
                                                                repo.full_name
                                                            }
                                                            onSelect={() =>
                                                                handleRepoSelect(
                                                                    repo,
                                                                )
                                                            }
                                                        >
                                                            <Check
                                                                className={
                                                                    selectedRepo?.id ===
                                                                    repo.id
                                                                        ? 'opacity-100'
                                                                        : 'opacity-0'
                                                                }
                                                            />
                                                            {repo.full_name}
                                                            {repo.private && (
                                                                <span className="ml-auto text-xs text-muted-foreground">
                                                                    Private
                                                                </span>
                                                            )}
                                                        </CommandItem>
                                                    ))}
                                                </CommandGroup>
                                            )}
                                    </CommandList>
                                </Command>
                            </PopoverContent>
                        </Popover>
                    </div>

                    {selectedRepo && (
                        <div className="space-y-2">
                            <Label>Branch</Label>
                            <Select
                                value={data.branch}
                                onValueChange={(v) => setData('branch', v)}
                                disabled={branchesLoading || branchesError}
                            >
                                <SelectTrigger>
                                    <SelectValue
                                        placeholder={
                                            branchesLoading
                                                ? 'Loading...'
                                                : 'Select a branch...'
                                        }
                                    />
                                </SelectTrigger>
                                <SelectContent>
                                    {branches.map((b) => (
                                        <SelectItem key={b.name} value={b.name}>
                                            {b.name}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                            {branchesError && (
                                <p className="text-sm text-destructive">
                                    Failed to load branches. Try again.
                                </p>
                            )}
                        </div>
                    )}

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
                            name="scan-continue"
                            disabled={!canSubmit}
                        >
                            Scan &amp; Continue
                        </Button>
                    </div>
                </form>
            </div>
        </AppLayout>
    );
}
