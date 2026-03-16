import { Head, Link } from '@inertiajs/react';
import { WaitlistForm } from '@/components/waitlist-form';
import LandingLayout from '@/layouts/landing-layout';

// --- Feature grid data ---
const FEATURES = [
    {
        icon: '⬡',
        title: 'Sites & Deployments',
        description: 'Git-based deployments with zero-downtime rollbacks.',
    },
    {
        icon: '⬡',
        title: 'Databases',
        description: 'MySQL and PostgreSQL with automated backups.',
    },
    {
        icon: '⬡',
        title: 'Workers & Schedulers',
        description: 'Queue workers and cron jobs managed from one place.',
    },
    {
        icon: '⬡',
        title: 'Email Server',
        description: 'Full mail stack — DKIM, spam filtering, webmail.',
    },
    {
        icon: '⬡',
        title: 'SSL Certificates',
        description: "Let's Encrypt auto-renew, zero config.",
    },
    {
        icon: '⬡',
        title: 'Server Monitoring',
        description: 'Real-time CPU, RAM, and disk metrics via Reverb.',
    },
    {
        icon: '⬡',
        title: 'Cloud Providers',
        description: 'DigitalOcean, Vultr, Hetzner, or bring your own VPS.',
    },
    {
        icon: '⬡',
        title: 'Activity Log',
        description: 'Full audit trail across all resources and actions.',
    },
] as const;

const STATS = [
    { value: '10,000+', label: 'Servers managed' },
    { value: '99.9%', label: 'Uptime SLA' },
    { value: '<60s', label: 'Deploy time' },
    { value: '5', label: 'Cloud providers' },
] as const;

// --- Terminal lines for Deploy section ---
const TERMINAL_LINES = [
    { delay: '0ms', content: '$ git push origin main', type: 'cmd' },
    { delay: '400ms', content: '→ Fetching repository…', type: 'info' },
    { delay: '800ms', content: '→ Installing dependencies…', type: 'info' },
    { delay: '1200ms', content: '→ Building assets…', type: 'info' },
    { delay: '1600ms', content: '→ Reloading PHP-FPM…', type: 'info' },
    { delay: '2000ms', content: '✓ Deploy complete in 34s', type: 'success' },
] as const;

export default function Welcome() {
    return (
        <LandingLayout>
            <Head title="servctl — Mission control for your servers" />

            {/* ═══════════════════════════════════════
                HERO
            ═══════════════════════════════════════ */}
            <section
                className="relative flex min-h-[780px] flex-col items-center justify-center overflow-hidden px-6 text-center"
                style={{
                    background:
                        'radial-gradient(ellipse 80% 60% at 50% 0%, oklch(0.22 0.06 220 / 0.5) 0%, oklch(0.09 0.015 240) 70%)',
                }}
            >
                {/* Dot grid */}
                <div
                    className="pointer-events-none absolute inset-0"
                    style={{
                        backgroundImage:
                            'radial-gradient(oklch(0.22 0.025 240) 1px, transparent 1px)',
                        backgroundSize: '32px 32px',
                    }}
                />

                {/* Scan beam */}
                <div className="animate-scan-beam pointer-events-none absolute top-0 right-0 left-0 h-px bg-[var(--primary-bright)]/40" />

                {/* Badge */}
                <div className="relative mb-8 inline-flex items-center gap-2 rounded-full border border-[var(--primary)]/30 bg-[var(--primary-deep)]/30 px-4 py-1.5">
                    <span className="h-1.5 w-1.5 rounded-full bg-[var(--primary-bright)]" />
                    <span className="font-mono text-xs font-semibold tracking-widest text-[var(--primary-bright)] uppercase">
                        Bring your own VPS
                    </span>
                </div>

                {/* Headline */}
                <h1 className="relative font-display text-6xl leading-tight font-bold tracking-tight md:text-7xl lg:text-8xl">
                    <span className="block text-[var(--foreground)]">
                        Your infrastructure.
                    </span>
                    <span className="block text-[var(--primary-bright)]">
                        Your control.
                    </span>
                </h1>

                {/* Subheadline */}
                <p className="relative mt-6 max-w-xl text-lg text-[var(--muted-foreground)] md:text-xl">
                    Deploy sites, manage databases, monitor servers — all from
                    one command center. No agents. Just SSH.
                </p>

                {/* Waitlist form */}
                <div className="relative mt-10 w-full max-w-md">
                    <WaitlistForm />
                </div>

                {/* Roadmap link */}
                <Link
                    href="/roadmap"
                    className="relative mt-4 text-sm text-[var(--muted-foreground)] transition-colors hover:text-[var(--foreground)]"
                >
                    View Roadmap →
                </Link>

                {/* Trust line */}
                <p className="relative mt-6 text-xs text-[var(--muted-foreground)]/60">
                    No credit card required · First 100 users get lifetime
                    pricing
                </p>
            </section>

            {/* ═══════════════════════════════════════
                STEP 01 — CONNECT
            ═══════════════════════════════════════ */}
            <section id="connect" className="mx-auto max-w-7xl px-6 py-32">
                <div className="grid grid-cols-1 items-center gap-16 md:grid-cols-2">
                    {/* Text */}
                    <div>
                        <p className="font-mono text-xs font-semibold tracking-widest text-[var(--primary)] uppercase">
                            Step 01
                        </p>
                        <h2 className="mt-4 font-display text-4xl font-bold tracking-tight text-[var(--foreground)] md:text-5xl">
                            Connect your server in seconds.
                        </h2>
                        <p className="mt-6 text-lg text-[var(--muted-foreground)]">
                            Paste your VPS IP, select your SSH key, and servctl
                            handles the rest. No agents, no bloatware — just a
                            secure SSH connection.
                        </p>
                    </div>

                    {/* Browser chrome mockup */}
                    <div className="animate-float-panel">
                        <div className="overflow-hidden rounded-2xl border border-[var(--border)] bg-[var(--surface)] shadow-2xl">
                            {/* Browser bar */}
                            <div className="flex items-center gap-2 border-b border-[var(--border)] bg-[var(--surface-raised)] px-4 py-3">
                                <span className="h-3 w-3 rounded-full bg-red-500/60" />
                                <span className="h-3 w-3 rounded-full bg-yellow-500/60" />
                                <span className="h-3 w-3 rounded-full bg-green-500/60" />
                                <div className="ml-4 flex-1 rounded bg-[var(--background)] px-3 py-1 text-xs text-[var(--muted-foreground)]">
                                    app.servctl.com/servers/new
                                </div>
                            </div>
                            {/* Form content */}
                            <div className="space-y-4 p-6">
                                <div>
                                    <label className="mb-1.5 block text-xs text-[var(--muted-foreground)]">
                                        Server Name
                                    </label>
                                    <div className="rounded-lg border border-[var(--border)] bg-[var(--background)] px-3 py-2 text-sm text-[var(--foreground)]">
                                        prod-web-01
                                    </div>
                                </div>
                                <div>
                                    <label className="mb-1.5 block text-xs text-[var(--muted-foreground)]">
                                        IP Address
                                    </label>
                                    <div className="rounded-lg border border-[var(--border)] bg-[var(--background)] px-3 py-2 font-mono text-sm text-[var(--foreground)]">
                                        192.168.1.100
                                    </div>
                                </div>
                                <div>
                                    <label className="mb-1.5 block text-xs text-[var(--muted-foreground)]">
                                        SSH Key
                                    </label>
                                    <div className="rounded-lg border border-[var(--border)] bg-[var(--background)] px-3 py-2 text-sm text-[var(--muted-foreground)]">
                                        ~/.ssh/id_ed25519
                                    </div>
                                </div>
                                <button className="w-full rounded-lg bg-[var(--primary)] py-2.5 text-sm font-semibold text-white">
                                    Test Connection
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
            </section>

            {/* ═══════════════════════════════════════
                STEP 02 — DEPLOY
            ═══════════════════════════════════════ */}
            <section id="deploy" className="mx-auto max-w-7xl px-6 py-16">
                <div className="grid grid-cols-1 items-center gap-16 md:grid-cols-2">
                    {/* Terminal panel */}
                    <div
                        className="animate-float-panel order-2 md:order-1"
                        style={{ animationDelay: '1s' }}
                    >
                        <div className="overflow-hidden rounded-2xl border border-[var(--border)] bg-[var(--background)] shadow-2xl">
                            {/* Terminal bar */}
                            <div className="flex items-center gap-2 border-b border-[var(--border)] bg-[var(--surface)] px-4 py-3">
                                <span className="h-3 w-3 rounded-full bg-red-500/60" />
                                <span className="h-3 w-3 rounded-full bg-yellow-500/60" />
                                <span className="h-3 w-3 rounded-full bg-green-500/60" />
                                <span className="ml-4 font-mono text-xs text-[var(--muted-foreground)]">
                                    Deploy Log
                                </span>
                            </div>
                            {/* Lines */}
                            <div className="space-y-2 p-6 font-mono text-sm">
                                {TERMINAL_LINES.map((line) => (
                                    <p
                                        key={line.delay}
                                        className="terminal-line"
                                        style={
                                            {
                                                '--delay': line.delay,
                                            } as React.CSSProperties
                                        }
                                    >
                                        <span
                                            className={
                                                line.type === 'cmd'
                                                    ? 'text-[var(--primary-bright)]'
                                                    : line.type === 'success'
                                                      ? 'text-[var(--success)]'
                                                      : 'text-[var(--muted-foreground)]'
                                            }
                                        >
                                            {line.content}
                                        </span>
                                    </p>
                                ))}
                            </div>
                        </div>
                    </div>

                    {/* Text */}
                    <div className="order-1 md:order-2">
                        <p className="font-mono text-xs font-semibold tracking-widest text-[var(--primary)] uppercase">
                            Step 02
                        </p>
                        <h2 className="mt-4 font-display text-4xl font-bold tracking-tight text-[var(--foreground)] md:text-5xl">
                            Deploy with a git push.
                        </h2>
                        <p className="mt-6 text-lg text-[var(--muted-foreground)]">
                            Connect your GitHub or GitLab repo. Push to deploy.
                            servctl handles build steps, queue workers,
                            migrations, and cache clearing automatically.
                        </p>
                    </div>
                </div>
            </section>

            {/* ═══════════════════════════════════════
                FEATURE GRID
            ═══════════════════════════════════════ */}
            <section className="mx-auto max-w-7xl px-6 py-32">
                <div className="mb-16 text-center">
                    <h2 className="font-display text-4xl font-bold tracking-tight text-[var(--foreground)] md:text-5xl">
                        Everything your server needs.
                    </h2>
                    <p className="mt-4 text-lg text-[var(--muted-foreground)]">
                        One dashboard. No more juggling 12 tools.
                    </p>
                </div>

                <div className="grid grid-cols-2 gap-4 lg:grid-cols-4">
                    {FEATURES.map((feature) => (
                        <div
                            key={feature.title}
                            className="group rounded-xl border border-[var(--border)] bg-[var(--surface)] p-5 transition-all duration-200 hover:border-t-[var(--primary)] hover:bg-[var(--surface-raised)]"
                        >
                            <p className="font-display text-base font-semibold text-[var(--foreground)]">
                                {feature.title}
                            </p>
                            <p className="mt-2 text-sm text-[var(--muted-foreground)]">
                                {feature.description}
                            </p>
                        </div>
                    ))}
                </div>
            </section>

            {/* ═══════════════════════════════════════
                STATS BAR
            ═══════════════════════════════════════ */}
            <section className="border-y border-[var(--border)] bg-[var(--surface)]">
                <div className="mx-auto grid max-w-7xl grid-cols-2 divide-x divide-[var(--border)] md:grid-cols-4">
                    {STATS.map((stat) => (
                        <div
                            key={stat.label}
                            className="px-8 py-10 text-center"
                        >
                            <p className="font-display text-4xl font-bold text-[var(--primary-bright)]">
                                {stat.value}
                            </p>
                            <p className="mt-2 text-sm text-[var(--muted-foreground)]">
                                {stat.label}
                            </p>
                        </div>
                    ))}
                </div>
            </section>

            {/* ═══════════════════════════════════════
                CTA BANNER
            ═══════════════════════════════════════ */}
            <section
                className="relative overflow-hidden px-6 py-32 text-center"
                style={{
                    background:
                        'radial-gradient(ellipse 60% 80% at 50% 100%, oklch(0.22 0.06 220 / 0.4) 0%, oklch(0.09 0.015 240) 70%)',
                }}
            >
                <h2 className="font-display text-5xl font-bold tracking-tight text-[var(--foreground)] md:text-6xl">
                    Your next server is waiting.
                </h2>
                <p className="mx-auto mt-6 max-w-lg text-lg text-[var(--muted-foreground)]">
                    Connect your VPS. Deploy in minutes. No agents. No overhead.
                    Just SSH.
                </p>

                <div className="mx-auto mt-10 max-w-md">
                    <WaitlistForm submitLabel="Get Early Access" />
                </div>

                <p className="mt-6 text-xs text-[var(--muted-foreground)]/60">
                    No credit card required · First 100 users get lifetime
                    pricing
                </p>
            </section>
        </LandingLayout>
    );
}
