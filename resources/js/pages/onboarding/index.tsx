import { Head, Link, router } from '@inertiajs/react';
import {
    ArrowRight,
    Check,
    CheckCircle2,
    ExternalLink,
    FileCode,
    Globe,
    Loader2,
    RefreshCw,
    Server,
    Terminal,
    Triangle,
} from 'lucide-react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

type ServerData = {
    id: number;
    name: string;
    ip: string;
    ssh_port: number;
    ssh_user: string;
    status: string;
    os: string | null;
    cpu: number | null;
    ram: number | null;
};

type SiteData = {
    id: number;
    domain: string;
    type: string;
    server: ServerData;
};

type DeploymentData = {
    id: number;
    status: string;
};

type AppType = {
    value: string;
    label: string;
    desc: string;
    icon: React.ComponentType<{ className?: string }>;
};

const appTypes: AppType[] = [
    {
        value: 'laravel',
        label: 'Laravel',
        desc: 'Laravel with PHP-FPM + Nginx',
        icon: FileCode,
    },
    {
        value: 'nextjs',
        label: 'Next.js',
        desc: 'React framework with SSR',
        icon: Triangle,
    },
    {
        value: 'nuxtjs',
        label: 'Nuxt.js',
        desc: 'Vue framework with SSR',
        icon: Triangle,
    },
    {
        value: 'nodejs',
        label: 'Node.js',
        desc: 'Generic Node.js application',
        icon: Terminal,
    },
    {
        value: 'static',
        label: 'Static',
        desc: 'HTML/CSS/JS static site',
        icon: Globe,
    },
];

function getCsrfToken(): string {
    const token = document.cookie
        .split('; ')
        .find((row) => row.startsWith('XSRF-TOKEN='))
        ?.split('=')[1];

    return token ? decodeURIComponent(token) : '';
}

function ProgressBar({ currentStep }: { currentStep: number }) {
    const steps = ['Connect Server', 'Create Site', 'All Set'];

    return (
        <div className="w-full">
            <div className="flex items-center justify-between">
                {steps.map((label, i) => {
                    const stepNum = i + 1;
                    const isComplete = currentStep > stepNum;
                    const isCurrent = currentStep === stepNum;

                    return (
                        <div key={label} className="flex flex-1 items-center">
                            <div className="flex flex-col items-center gap-1.5">
                                <div
                                    className={`flex h-8 w-8 items-center justify-center rounded-full text-sm font-medium transition-colors ${
                                        isComplete
                                            ? 'text-white'
                                            : isCurrent
                                              ? 'bg-primary text-primary-foreground'
                                              : 'bg-muted text-muted-foreground'
                                    }`}
                                    style={
                                        isComplete
                                            ? {
                                                  backgroundColor:
                                                      'var(--success)',
                                              }
                                            : undefined
                                    }
                                >
                                    {isComplete ? (
                                        <Check className="h-4 w-4" />
                                    ) : (
                                        stepNum
                                    )}
                                </div>
                                <span
                                    className={`text-xs font-medium ${
                                        isCurrent
                                            ? 'text-[var(--primary)]'
                                            : 'text-muted-foreground'
                                    }`}
                                >
                                    {label}
                                </span>
                            </div>
                            {i < steps.length - 1 && (
                                <div
                                    className={`mx-3 h-px flex-1 transition-colors ${
                                        currentStep > stepNum
                                            ? 'bg-[var(--success)]'
                                            : 'bg-border'
                                    }`}
                                />
                            )}
                        </div>
                    );
                })}
            </div>
        </div>
    );
}

export default function OnboardingIndex() {
    const [step, setStep] = useState(1);

    // Step 1 state
    const [serverForm, setServerForm] = useState({
        name: '',
        ip: '',
        ssh_port: '22',
        ssh_user: 'root',
        root_password: '',
    });
    const [serverErrors, setServerErrors] = useState<Record<string, string>>(
        {},
    );
    const [serverLoading, setServerLoading] = useState(false);
    const [serverResult, setServerResult] = useState<{
        success: boolean;
        message: string;
    } | null>(null);
    const [createdServer, setCreatedServer] = useState<ServerData | null>(null);

    // Step 2 state
    const [siteForm, setSiteForm] = useState({
        type: '',
        repository: '',
        branch: 'main',
        domain: '',
    });
    const [siteErrors, setSiteErrors] = useState<Record<string, string>>({});
    const [siteLoading, setSiteLoading] = useState(false);
    const [siteLoadingStep, setSiteLoadingStep] = useState('');
    const [createdSite, setCreatedSite] = useState<SiteData | null>(null);
    const [createdDeployment, setCreatedDeployment] =
        useState<DeploymentData | null>(null);

    function handleServerSubmit(e: FormEvent) {
        e.preventDefault();
        setServerLoading(true);
        setServerResult(null);
        setServerErrors({});

        fetch('/onboarding/server', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-XSRF-TOKEN': getCsrfToken(),
                Accept: 'application/json',
            },
            credentials: 'same-origin',
            body: JSON.stringify({
                ...serverForm,
                ssh_port: parseInt(serverForm.ssh_port, 10),
            }),
        })
            .then(async (res) => {
                const data = await res.json();

                if (!res.ok) {
                    if (res.status === 422 && data.errors) {
                        const flattened: Record<string, string> = {};

                        for (const [key, messages] of Object.entries(
                            data.errors,
                        )) {
                            flattened[key] = (messages as string[])[0];
                        }

                        setServerErrors(flattened);
                    } else {
                        setServerResult({
                            success: false,
                            message: data.message || 'Something went wrong.',
                        });
                    }

                    return;
                }

                setCreatedServer(data.server);

                if (data.connection?.success) {
                    setServerResult({
                        success: true,
                        message: `Connected! Server is being bootstrapped.`,
                    });
                    setTimeout(() => setStep(2), 1500);
                } else {
                    setServerResult({
                        success: false,
                        message:
                            data.connection?.message ||
                            'Could not connect to server. Check credentials and try again.',
                    });
                }
            })
            .catch(() => {
                setServerResult({
                    success: false,
                    message: 'Network error. Please try again.',
                });
            })
            .finally(() => {
                setServerLoading(false);
            });
    }

    function handleSiteSubmit(e: FormEvent) {
        e.preventDefault();

        if (!createdServer) {
            return;
        }

        setSiteLoading(true);
        setSiteErrors({});
        setSiteLoadingStep('Creating site...');

        setTimeout(() => setSiteLoadingStep('Setting up environment...'), 1500);
        setTimeout(() => setSiteLoadingStep('Deploying...'), 3000);

        fetch('/onboarding/site', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-XSRF-TOKEN': getCsrfToken(),
                Accept: 'application/json',
            },
            credentials: 'same-origin',
            body: JSON.stringify({
                server_id: createdServer.id,
                domain: siteForm.domain || null,
                type: siteForm.type,
                repository: siteForm.repository || null,
                branch: siteForm.branch || 'main',
            }),
        })
            .then(async (res) => {
                const data = await res.json();

                if (!res.ok) {
                    if (res.status === 422 && data.errors) {
                        const flattened: Record<string, string> = {};

                        for (const [key, messages] of Object.entries(
                            data.errors,
                        )) {
                            flattened[key] = (messages as string[])[0];
                        }

                        setSiteErrors(flattened);
                    }

                    return;
                }

                setCreatedSite(data.site);
                setCreatedDeployment(data.deployment);
                setTimeout(() => setStep(3), 500);
            })
            .catch(() => {
                setSiteErrors({ type: 'Network error. Please try again.' });
            })
            .finally(() => {
                setSiteLoading(false);
                setSiteLoadingStep('');
            });
    }

    function handleComplete() {
        router.post('/onboarding/complete');
    }

    return (
        <div className="flex min-h-svh flex-col bg-background">
            <Head title="Get Started" />

            {/* Header */}
            <header className="flex items-center justify-between border-b border-border px-6 py-4">
                <Link
                    href="/"
                    className="flex items-center gap-2.5 font-medium"
                >
                    <div className="flex h-9 w-9 items-center justify-center rounded-lg bg-primary text-primary-foreground">
                        <span className="font-mono text-lg font-bold">S</span>
                    </div>
                    <span className="font-mono text-xl font-semibold">
                        servctl
                    </span>
                </Link>
                <button
                    type="button"
                    onClick={() => router.post('/onboarding/skip')}
                    className="text-sm text-muted-foreground transition-colors hover:text-foreground"
                >
                    Skip
                </button>
            </header>

            {/* Content */}
            <main className="flex flex-1 flex-col items-center px-6 py-12">
                <div className="w-full max-w-2xl space-y-10">
                    <ProgressBar currentStep={step} />

                    {/* Step 1: Connect Server */}
                    {step === 1 && (
                        <div className="space-y-6">
                            <div className="space-y-2">
                                <h1 className="text-2xl font-bold tracking-tight">
                                    Let's connect your first server
                                </h1>
                                <p className="text-muted-foreground">
                                    Enter your server details and we'll handle
                                    the rest.
                                </p>
                            </div>

                            <Card>
                                <CardContent className="pt-6">
                                    <form
                                        onSubmit={handleServerSubmit}
                                        className="space-y-5"
                                    >
                                        <div className="grid gap-2">
                                            <Label htmlFor="server-name">
                                                Server Name
                                            </Label>
                                            <Input
                                                id="server-name"
                                                value={serverForm.name}
                                                onChange={(e) =>
                                                    setServerForm((f) => ({
                                                        ...f,
                                                        name: e.target.value,
                                                    }))
                                                }
                                                placeholder="my-server"
                                                required
                                                disabled={serverLoading}
                                            />
                                            <InputError
                                                message={serverErrors.name}
                                            />
                                        </div>

                                        <div className="grid gap-2">
                                            <Label htmlFor="server-ip">
                                                IP Address
                                            </Label>
                                            <Input
                                                id="server-ip"
                                                value={serverForm.ip}
                                                onChange={(e) =>
                                                    setServerForm((f) => ({
                                                        ...f,
                                                        ip: e.target.value,
                                                    }))
                                                }
                                                placeholder="123.456.789.0"
                                                required
                                                disabled={serverLoading}
                                            />
                                            <InputError
                                                message={serverErrors.ip}
                                            />
                                        </div>

                                        <div className="grid grid-cols-2 gap-4">
                                            <div className="grid gap-2">
                                                <Label htmlFor="ssh-port">
                                                    SSH Port
                                                </Label>
                                                <Input
                                                    id="ssh-port"
                                                    type="number"
                                                    value={serverForm.ssh_port}
                                                    onChange={(e) =>
                                                        setServerForm((f) => ({
                                                            ...f,
                                                            ssh_port:
                                                                e.target.value,
                                                        }))
                                                    }
                                                    placeholder="22"
                                                    min={1}
                                                    max={65535}
                                                    required
                                                    disabled={serverLoading}
                                                />
                                                <InputError
                                                    message={
                                                        serverErrors.ssh_port
                                                    }
                                                />
                                            </div>

                                            <div className="grid gap-2">
                                                <Label htmlFor="ssh-user">
                                                    SSH User
                                                </Label>
                                                <Input
                                                    id="ssh-user"
                                                    value={serverForm.ssh_user}
                                                    onChange={(e) =>
                                                        setServerForm((f) => ({
                                                            ...f,
                                                            ssh_user:
                                                                e.target.value,
                                                        }))
                                                    }
                                                    placeholder="root"
                                                    required
                                                    disabled={serverLoading}
                                                />
                                                <InputError
                                                    message={
                                                        serverErrors.ssh_user
                                                    }
                                                />
                                            </div>
                                        </div>

                                        <div className="grid gap-2">
                                            <Label htmlFor="root-password">
                                                Root Password
                                            </Label>
                                            <Input
                                                id="root-password"
                                                type="password"
                                                value={serverForm.root_password}
                                                onChange={(e) =>
                                                    setServerForm((f) => ({
                                                        ...f,
                                                        root_password:
                                                            e.target.value,
                                                    }))
                                                }
                                                placeholder="Optional"
                                                disabled={serverLoading}
                                            />
                                            <p className="text-xs text-muted-foreground">
                                                We'll use this once to install
                                                our SSH key, then discard it.
                                            </p>
                                            <InputError
                                                message={
                                                    serverErrors.root_password
                                                }
                                            />
                                        </div>

                                        {serverResult && (
                                            <div
                                                className={`flex items-start gap-3 rounded-md border p-4 text-sm ${
                                                    serverResult.success
                                                        ? 'border-green-500/30 bg-green-500/10 text-green-700 dark:text-green-400'
                                                        : 'border-red-500/30 bg-red-500/10 text-red-700 dark:text-red-400'
                                                }`}
                                            >
                                                {serverResult.success ? (
                                                    <CheckCircle2 className="mt-0.5 h-4 w-4 shrink-0" />
                                                ) : (
                                                    <RefreshCw className="mt-0.5 h-4 w-4 shrink-0" />
                                                )}
                                                <span>
                                                    {serverResult.message}
                                                </span>
                                            </div>
                                        )}

                                        <Button
                                            type="submit"
                                            className="w-full"
                                            disabled={
                                                serverLoading ||
                                                serverResult?.success === true
                                            }
                                        >
                                            {serverLoading ? (
                                                <>
                                                    <Loader2 className="mr-2 h-4 w-4 animate-spin" />
                                                    Connecting and setting up
                                                    SSH key...
                                                </>
                                            ) : serverResult?.success ? (
                                                <>
                                                    <Check className="mr-2 h-4 w-4" />
                                                    Connected
                                                </>
                                            ) : (
                                                <>
                                                    <Server className="mr-2 h-4 w-4" />
                                                    Connect Server
                                                </>
                                            )}
                                        </Button>
                                    </form>
                                </CardContent>
                            </Card>
                        </div>
                    )}

                    {/* Step 2: Create Site */}
                    {step === 2 && (
                        <div className="space-y-6">
                            <div className="space-y-2">
                                <h1 className="text-2xl font-bold tracking-tight">
                                    Deploy your application
                                </h1>
                                <p className="text-muted-foreground">
                                    Tell us about your project and we'll set
                                    everything up.
                                </p>
                            </div>

                            <Card>
                                <CardContent className="pt-6">
                                    <form
                                        onSubmit={handleSiteSubmit}
                                        className="space-y-6"
                                    >
                                        {/* App Type Selection */}
                                        <div className="grid gap-3">
                                            <Label>App Type</Label>
                                            <div className="grid grid-cols-2 gap-3 sm:grid-cols-3">
                                                {appTypes.map((type) => {
                                                    const Icon = type.icon;
                                                    const selected =
                                                        siteForm.type ===
                                                        type.value;

                                                    return (
                                                        <button
                                                            key={type.value}
                                                            type="button"
                                                            onClick={() =>
                                                                setSiteForm(
                                                                    (f) => ({
                                                                        ...f,
                                                                        type: type.value,
                                                                    }),
                                                                )
                                                            }
                                                            disabled={
                                                                siteLoading
                                                            }
                                                            className={`flex flex-col items-center gap-2 rounded-lg border-2 p-4 text-center transition-all hover:border-primary/50 ${
                                                                selected
                                                                    ? 'border-primary bg-primary/5'
                                                                    : 'border-border'
                                                            }`}
                                                        >
                                                            <Icon
                                                                className={`h-6 w-6 ${
                                                                    selected
                                                                        ? 'text-primary'
                                                                        : 'text-muted-foreground'
                                                                }`}
                                                            />
                                                            <div>
                                                                <p className="text-sm font-medium">
                                                                    {type.label}
                                                                </p>
                                                                <p className="text-[11px] text-muted-foreground">
                                                                    {type.desc}
                                                                </p>
                                                            </div>
                                                        </button>
                                                    );
                                                })}
                                            </div>
                                            <InputError
                                                message={siteErrors.type}
                                            />
                                        </div>

                                        <div className="grid gap-2">
                                            <Label htmlFor="repository">
                                                GitHub Repository
                                            </Label>
                                            <Input
                                                id="repository"
                                                value={siteForm.repository}
                                                onChange={(e) =>
                                                    setSiteForm((f) => ({
                                                        ...f,
                                                        repository:
                                                            e.target.value,
                                                    }))
                                                }
                                                placeholder="https://github.com/user/repo"
                                                disabled={siteLoading}
                                            />
                                            <InputError
                                                message={siteErrors.repository}
                                            />
                                        </div>

                                        <div className="grid gap-2">
                                            <Label htmlFor="branch">
                                                Branch
                                            </Label>
                                            <Input
                                                id="branch"
                                                value={siteForm.branch}
                                                onChange={(e) =>
                                                    setSiteForm((f) => ({
                                                        ...f,
                                                        branch: e.target.value,
                                                    }))
                                                }
                                                placeholder="main"
                                                disabled={siteLoading}
                                            />
                                            <InputError
                                                message={siteErrors.branch}
                                            />
                                        </div>

                                        <div className="grid gap-2">
                                            <Label htmlFor="domain">
                                                Domain (optional)
                                            </Label>
                                            <Input
                                                id="domain"
                                                value={siteForm.domain}
                                                onChange={(e) =>
                                                    setSiteForm((f) => ({
                                                        ...f,
                                                        domain: e.target.value,
                                                    }))
                                                }
                                                placeholder="mysite.com"
                                                disabled={siteLoading}
                                            />
                                            <p className="text-xs text-muted-foreground">
                                                Leave blank to access via server
                                                IP.
                                            </p>
                                            <InputError
                                                message={siteErrors.domain}
                                            />
                                        </div>

                                        {siteLoading && siteLoadingStep && (
                                            <div className="flex items-center gap-3 rounded-md border border-blue-500/30 bg-blue-500/10 p-4 text-sm text-blue-700 dark:text-blue-400">
                                                <Loader2 className="h-4 w-4 shrink-0 animate-spin" />
                                                <span>{siteLoadingStep}</span>
                                            </div>
                                        )}

                                        <Button
                                            type="submit"
                                            className="w-full"
                                            disabled={
                                                siteLoading || !siteForm.type
                                            }
                                        >
                                            {siteLoading ? (
                                                <>
                                                    <Loader2 className="mr-2 h-4 w-4 animate-spin" />
                                                    Deploying...
                                                </>
                                            ) : (
                                                <>
                                                    <ArrowRight className="mr-2 h-4 w-4" />
                                                    Deploy Site
                                                </>
                                            )}
                                        </Button>
                                    </form>
                                </CardContent>
                            </Card>
                        </div>
                    )}

                    {/* Step 3: Complete */}
                    {step === 3 && (
                        <div className="space-y-8">
                            {/* Celebration */}
                            <div className="flex flex-col items-center space-y-4 text-center">
                                <div
                                    className="flex h-16 w-16 items-center justify-center rounded-full"
                                    style={{
                                        backgroundColor:
                                            'color-mix(in oklch, var(--success) 10%, transparent)',
                                    }}
                                >
                                    <CheckCircle2
                                        className="h-10 w-10"
                                        style={{ color: 'var(--success)' }}
                                    />
                                </div>
                                <h1 className="text-2xl font-bold tracking-tight">
                                    You're All Set!
                                </h1>
                                <p className="max-w-md text-muted-foreground">
                                    Your server is connected and your site is
                                    being deployed. Here's what you need to
                                    know.
                                </p>
                            </div>

                            {/* Site URL */}
                            <Card>
                                <CardContent className="pt-6">
                                    <div className="flex items-start gap-4">
                                        <div className="flex h-10 w-10 shrink-0 items-center justify-center rounded-lg bg-primary/10">
                                            <Globe className="h-5 w-5 text-primary" />
                                        </div>
                                        <div className="space-y-1">
                                            <p className="font-medium">
                                                Your site URL
                                            </p>
                                            {siteForm.domain ? (
                                                <p className="text-sm text-muted-foreground">
                                                    Your site will be available
                                                    at{' '}
                                                    <span className="font-mono font-medium text-foreground">
                                                        https://
                                                        {siteForm.domain}
                                                    </span>{' '}
                                                    once DNS is configured.
                                                </p>
                                            ) : (
                                                <p className="text-sm text-muted-foreground">
                                                    Your site is available at{' '}
                                                    <span className="font-mono font-medium text-foreground">
                                                        http://
                                                        {createdServer?.ip}
                                                    </span>
                                                </p>
                                            )}
                                        </div>
                                    </div>
                                </CardContent>
                            </Card>

                            {/* DNS Setup */}
                            {siteForm.domain && createdServer && (
                                <Card>
                                    <CardContent className="pt-6">
                                        <div className="space-y-4">
                                            <div className="flex items-start gap-4">
                                                <div className="flex h-10 w-10 shrink-0 items-center justify-center rounded-lg bg-amber-500/10">
                                                    <ExternalLink className="h-5 w-5 text-amber-500" />
                                                </div>
                                                <div className="space-y-1">
                                                    <p className="font-medium">
                                                        Set Up DNS
                                                    </p>
                                                    <p className="text-sm text-muted-foreground">
                                                        Point your domain's A
                                                        record to{' '}
                                                        <span className="font-mono font-medium text-foreground">
                                                            {createdServer.ip}
                                                        </span>
                                                    </p>
                                                </div>
                                            </div>

                                            <div className="overflow-hidden rounded-md border border-border">
                                                <table className="w-full text-sm">
                                                    <thead>
                                                        <tr className="border-b border-border bg-muted/50">
                                                            <th className="px-4 py-2.5 text-left font-medium text-muted-foreground">
                                                                Type
                                                            </th>
                                                            <th className="px-4 py-2.5 text-left font-medium text-muted-foreground">
                                                                Name
                                                            </th>
                                                            <th className="px-4 py-2.5 text-left font-medium text-muted-foreground">
                                                                Value
                                                            </th>
                                                        </tr>
                                                    </thead>
                                                    <tbody>
                                                        <tr>
                                                            <td className="px-4 py-2.5 font-mono font-medium">
                                                                A
                                                            </td>
                                                            <td className="px-4 py-2.5 font-mono">
                                                                @
                                                            </td>
                                                            <td className="px-4 py-2.5 font-mono">
                                                                {
                                                                    createdServer.ip
                                                                }
                                                            </td>
                                                        </tr>
                                                    </tbody>
                                                </table>
                                            </div>
                                        </div>
                                    </CardContent>
                                </Card>
                            )}

                            {/* Actions */}
                            <div className="flex flex-col items-center gap-3 sm:flex-row sm:justify-center">
                                <Button onClick={handleComplete} size="lg">
                                    Go to Dashboard
                                    <ArrowRight className="ml-2 h-4 w-4" />
                                </Button>
                                {createdSite && createdDeployment && (
                                    <Button variant="outline" size="lg" asChild>
                                        <Link
                                            href={`/sites/${createdSite.id}/deployments/${createdDeployment.id}`}
                                        >
                                            View Deployment Log
                                        </Link>
                                    </Button>
                                )}
                            </div>
                        </div>
                    )}
                </div>
            </main>
        </div>
    );
}
