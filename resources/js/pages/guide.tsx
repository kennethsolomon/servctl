import { Head } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import AppLayout from '@/layouts/app-layout';
import type { BreadcrumbItem } from '@/types';

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Guide', href: '/guide' }];

const sections = [
    { id: 'getting-started', title: 'Getting Started' },
    { id: 'servers', title: 'Servers (BYOV)' },
    { id: 'providers', title: 'Cloud Providers' },
    { id: 'projects', title: 'Projects' },
    { id: 'sites', title: 'Sites' },
    { id: 'deployments', title: 'Deployments' },
    { id: 'env-vars', title: 'Environment Variables' },
    { id: 'databases', title: 'Databases' },
    { id: 'workers', title: 'Workers & Schedulers' },
    { id: 'domains', title: 'Domains & SSL' },
    { id: 'github', title: 'GitHub Integration' },
    { id: 'email', title: 'Email' },
];

function Step({ n, children }: { n: number; children: React.ReactNode }) {
    return (
        <div className="flex gap-3">
            <div className="flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-primary/10 text-xs font-bold text-primary">
                {n}
            </div>
            <p className="text-sm leading-relaxed text-muted-foreground">
                {children}
            </p>
        </div>
    );
}

function Kbd({ children }: { children: React.ReactNode }) {
    return (
        <span className="rounded border border-border bg-muted px-1.5 py-0.5 font-mono text-xs">
            {children}
        </span>
    );
}

function Ref({ children }: { children: React.ReactNode }) {
    return <strong className="text-foreground">{children}</strong>;
}

export default function Guide() {
    const [activeSection, setActiveSection] = useState('getting-started');

    useEffect(() => {
        const observer = new IntersectionObserver(
            (entries) => {
                for (const entry of entries) {
                    if (entry.isIntersecting) {
                        setActiveSection(entry.target.id);
                    }
                }
            },
            { rootMargin: '-20% 0px -70% 0px' },
        );

        for (const section of sections) {
            const el = document.getElementById(section.id);

            if (el) {
                observer.observe(el);
            }
        }

        return () => observer.disconnect();
    }, []);

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Guide" />
            <div className="flex h-full flex-1 gap-6 p-6">
                {/* Content */}
                <div className="max-w-3xl flex-1 space-y-8">
                    <div>
                        <h1 className="text-2xl font-bold tracking-tight">
                            Guide
                        </h1>
                        <p className="mt-1 text-sm text-muted-foreground">
                            Everything you need to know to manage your servers,
                            deploy applications, and run databases with servctl.
                        </p>
                    </div>

                    {/* Getting Started */}
                    <Card id="getting-started">
                        <CardHeader>
                            <CardTitle className="text-lg">
                                Getting Started
                            </CardTitle>
                        </CardHeader>
                        <CardContent className="space-y-4">
                            <p className="text-sm text-muted-foreground">
                                servctl lets you manage servers, deploy
                                applications, and run databases from a single
                                dashboard. Here's how to get up and running.
                            </p>
                            <Step n={1}>
                                <Ref>Register</Ref> for an account at the login
                                page. You'll need a name, email, and password.
                            </Step>
                            <Step n={2}>
                                After registering, you'll see the{' '}
                                <Ref>onboarding wizard</Ref>. You can either
                                connect your first server now, or click{' '}
                                <Ref>Skip</Ref> in the top-right to go straight
                                to the dashboard.
                            </Step>
                            <Step n={3}>
                                From the dashboard, the typical flow is:{' '}
                                <Ref>Add a Server</Ref> (infrastructure) &rarr;{' '}
                                <Ref>Create a Project</Ref> (organize your app)
                                &rarr; <Ref>Create a Site</Ref> (deploy to the
                                server) &rarr; <Ref>Deploy</Ref>.
                            </Step>
                        </CardContent>
                    </Card>

                    {/* Servers */}
                    <Card id="servers">
                        <CardHeader>
                            <CardTitle className="text-lg">
                                Servers (Bring Your Own VPS)
                            </CardTitle>
                        </CardHeader>
                        <CardContent className="space-y-4">
                            <p className="text-sm text-muted-foreground">
                                Connect any Ubuntu VPS from any provider.
                                servctl will install its SSH key, detect specs,
                                and manage the server for you.
                            </p>
                            <Step n={1}>
                                Go to <Ref>Servers &rarr; Add Server</Ref>.
                                Enter a name, IP address, SSH port (default 22),
                                and SSH user (default root).
                            </Step>
                            <Step n={2}>
                                Enter the server's <Ref>root password</Ref>.
                                servctl uses it once to install its SSH key,
                                then discards it. The password is never stored.
                            </Step>
                            <Step n={3}>
                                Click <Ref>Connect Server</Ref>. servctl will
                                generate a 4096-bit RSA key pair, install the
                                public key via SSH, and test the connection.
                            </Step>
                            <Step n={4}>
                                Once connected, the server is automatically{' '}
                                <Ref>bootstrapped</Ref> &mdash; OS, CPU, RAM,
                                and disk are detected and saved.
                            </Step>
                            <Step n={5}>
                                View your server on the <Ref>Server Detail</Ref>{' '}
                                page. You'll see resource usage (CPU, RAM,
                                disk), running services (nginx, MySQL, etc.),
                                and sites deployed to it.
                            </Step>
                            <div className="rounded-md border border-amber-500/20 bg-amber-500/5 p-3 text-sm text-amber-600 dark:text-amber-400">
                                <strong>Requirement:</strong> Your server must
                                run Ubuntu (20.04 or later) and have nginx
                                installed. servctl manages nginx configs for
                                your sites.
                            </div>
                        </CardContent>
                    </Card>

                    {/* Providers */}
                    <Card id="providers">
                        <CardHeader>
                            <CardTitle className="text-lg">
                                Cloud Providers
                            </CardTitle>
                        </CardHeader>
                        <CardContent className="space-y-4">
                            <p className="text-sm text-muted-foreground">
                                Instead of bringing your own server, you can
                                provision one directly from DigitalOcean, Vultr,
                                or Hetzner.
                            </p>
                            <Step n={1}>
                                Go to{' '}
                                <Ref>
                                    Infrastructure &rarr; Servers &rarr; Add
                                    Server
                                </Ref>
                                , or navigate to the <Ref>Providers</Ref> page
                                from the sidebar.
                            </Step>
                            <Step n={2}>
                                <Ref>Add your API key</Ref> for the provider
                                (DigitalOcean, Vultr, or Hetzner). Give it a
                                label so you can identify it later. The key is
                                encrypted at rest.
                            </Step>
                            <Step n={3}>
                                Click <Ref>Create Server</Ref>. Select the
                                provider, region, and plan. servctl will call
                                the provider API to create the server.
                            </Step>
                            <Step n={4}>
                                servctl polls the provider until the server is
                                ready, then <Ref>automatically bootstraps</Ref>{' '}
                                it (installs SSH key, detects specs, installs
                                dependencies).
                            </Step>
                        </CardContent>
                    </Card>

                    {/* Projects */}
                    <Card id="projects">
                        <CardHeader>
                            <CardTitle className="text-lg">Projects</CardTitle>
                        </CardHeader>
                        <CardContent className="space-y-4">
                            <p className="text-sm text-muted-foreground">
                                Projects are the primary way to organize your
                                work. A project groups related sites, databases,
                                and deployments together.
                            </p>
                            <Step n={1}>
                                Go to <Ref>Projects &rarr; New Project</Ref>.
                                Enter a name, optional description, repository
                                URL, and default branch.
                            </Step>
                            <Step n={2}>
                                The <Ref>Project Overview</Ref> page shows all
                                sites, recent deployments, and databases within
                                the project.
                            </Step>
                            <Step n={3}>
                                Use <Ref>Settings</Ref> (gear icon) to update
                                the project name, description, or repository.
                                Use <Ref>Delete</Ref> to remove the project
                                (sites and databases are unlinked, not deleted).
                            </Step>
                        </CardContent>
                    </Card>

                    {/* Sites */}
                    <Card id="sites">
                        <CardHeader>
                            <CardTitle className="text-lg">Sites</CardTitle>
                        </CardHeader>
                        <CardContent className="space-y-4">
                            <p className="text-sm text-muted-foreground">
                                A site is a deployed application. Each site
                                lives on a server and belongs to a project.
                                Supported types: Laravel, Next.js, Nuxt.js,
                                Node.js, and static sites.
                            </p>
                            <Step n={1}>
                                From your project page, click{' '}
                                <Ref>Add Site</Ref>. Select a server, choose the
                                site type, and optionally enter a domain and
                                repository URL.
                            </Step>
                            <Step n={2}>
                                servctl will <Ref>provision</Ref> the site on
                                the server &mdash; creating the directory
                                structure (<Kbd>/home/deploy/{'<domain>'}/</Kbd>
                                ), generating an nginx config, and reloading
                                nginx.
                            </Step>
                            <Step n={3}>
                                If you provided a repository, the first{' '}
                                <Ref>deployment</Ref> starts automatically.
                                Otherwise, connect a repo from the site detail
                                page.
                            </Step>
                            <Step n={4}>
                                The <Ref>Site Detail</Ref> page has tabs for
                                Overview, Domains, Environment, and Settings.
                                The overview shows Domain &amp; SSL status, site
                                info, repository settings, deployments, and
                                worker/scheduler controls.
                            </Step>
                            <Step n={5}>
                                If no domain is set, your site is accessible via
                                the server's IP address. Add a custom domain in{' '}
                                <Ref>Settings</Ref>.
                            </Step>
                        </CardContent>
                    </Card>

                    {/* Deployments */}
                    <Card id="deployments">
                        <CardHeader>
                            <CardTitle className="text-lg">
                                Deployments
                            </CardTitle>
                        </CardHeader>
                        <CardContent className="space-y-4">
                            <p className="text-sm text-muted-foreground">
                                Deployments clone your code, run build commands,
                                and symlink the release for zero-downtime
                                updates.
                            </p>
                            <Step n={1}>
                                From the site detail page, click{' '}
                                <Ref>Deploy Now</Ref>. A new deployment is
                                created and queued.
                            </Step>
                            <Step n={2}>
                                The <Ref>Deploy Log</Ref> page shows real-time
                                output in a terminal view. Commands appear in
                                green (<Kbd>$</Kbd>), output in gray. Powered by
                                Laravel Reverb WebSockets.
                            </Step>
                            <Step n={3}>
                                The deploy process: clone/pull the repo &rarr;
                                run <Kbd>composer install</Kbd> &rarr; run{' '}
                                <Kbd>npm build</Kbd> &rarr; run migrations
                                &rarr; symlink <Kbd>current</Kbd> &rarr; restart
                                services.
                            </Step>
                            <Step n={4}>
                                To <Ref>rollback</Ref>, open a successful
                                deployment and click <Ref>Rollback</Ref>. This
                                re-symlinks the previous release directory
                                &mdash; instant rollback, no rebuild.
                            </Step>
                            <Step n={5}>
                                Customize the deploy script in{' '}
                                <Ref>Deploy Settings</Ref>. You can also
                                configure linked directories (e.g.,{' '}
                                <Kbd>storage</Kbd>) and linked files (e.g.,{' '}
                                <Kbd>.env</Kbd>) that persist across releases.
                            </Step>
                            <Step n={6}>
                                View all deployments across all sites from the{' '}
                                <Ref>Deployments</Ref> page in the sidebar.
                            </Step>
                        </CardContent>
                    </Card>

                    {/* Env Vars */}
                    <Card id="env-vars">
                        <CardHeader>
                            <CardTitle className="text-lg">
                                Environment Variables
                            </CardTitle>
                        </CardHeader>
                        <CardContent className="space-y-4">
                            <p className="text-sm text-muted-foreground">
                                Environment variables are encrypted at rest and
                                decrypted only when displayed or synced to the
                                server. Default Laravel variables (APP_KEY,
                                APP_ENV, etc.) are set automatically when a site
                                is created.
                            </p>
                            <Step n={1}>
                                Go to your site &rarr; <Ref>Environment</Ref>{' '}
                                tab. You'll see all variables with values masked
                                by default.
                            </Step>
                            <Step n={2}>
                                Click the <Ref>eye icon</Ref> to reveal a value.
                                Click the <Ref>pencil icon</Ref> to edit inline.
                                Click the <Ref>trash icon</Ref> to delete.
                            </Step>
                            <Step n={3}>
                                Click <Ref>Add Variable</Ref> to add a single
                                key-value pair, or <Ref>Bulk Edit</Ref> to paste
                                an entire <Kbd>.env</Kbd> file (KEY=value
                                format, one per line).
                            </Step>
                        </CardContent>
                    </Card>

                    {/* Databases */}
                    <Card id="databases">
                        <CardHeader>
                            <CardTitle className="text-lg">Databases</CardTitle>
                        </CardHeader>
                        <CardContent className="space-y-4">
                            <p className="text-sm text-muted-foreground">
                                Create MySQL or PostgreSQL databases on your
                                servers. Manage users, link credentials to
                                sites, and run backups.
                            </p>
                            <Step n={1}>
                                From your project page, click <Ref>Add</Ref> in
                                the Databases section. Select a server, enter a
                                database name, and choose MySQL or PostgreSQL.
                            </Step>
                            <Step n={2}>
                                servctl SSHes into the server and runs{' '}
                                <Kbd>CREATE DATABASE</Kbd>. The database appears
                                with status "active" once created.
                            </Step>
                            <Step n={3}>
                                On the database detail page,{' '}
                                <Ref>add a user</Ref> with a username and
                                password. servctl creates the user on the server
                                and grants full privileges on the database.
                            </Step>
                            <Step n={4}>
                                Click <Ref>Link to Site</Ref> to automatically
                                set <Kbd>DB_CONNECTION</Kbd>, <Kbd>DB_HOST</Kbd>
                                , <Kbd>DB_DATABASE</Kbd>, <Kbd>DB_USERNAME</Kbd>
                                , and <Kbd>DB_PASSWORD</Kbd> as environment
                                variables on a site.
                            </Step>
                            <Step n={5}>
                                Use <Ref>Backup</Ref> to create a{' '}
                                <Kbd>mysqldump</Kbd> / <Kbd>pg_dump</Kbd>{' '}
                                compressed backup. Use <Ref>Restore</Ref> to
                                restore from a previous backup.
                            </Step>
                        </CardContent>
                    </Card>

                    {/* Workers */}
                    <Card id="workers">
                        <CardHeader>
                            <CardTitle className="text-lg">
                                Workers & Schedulers
                            </CardTitle>
                        </CardHeader>
                        <CardContent className="space-y-4">
                            <p className="text-sm text-muted-foreground">
                                Manage Laravel queue workers and task schedulers
                                directly from the site detail page.
                            </p>
                            <Step n={1}>
                                On the site detail page, scroll to{' '}
                                <Ref>Workers &amp; Schedulers</Ref>. The queue
                                worker shows its connection, queue name, and
                                retry count.
                            </Step>
                            <Step n={2}>
                                Click <Ref>Start</Ref> to start the queue worker
                                via SSH. Click <Ref>Stop</Ref> to stop it. The
                                worker runs <Kbd>php artisan queue:work</Kbd> on
                                the server.
                            </Step>
                            <Step n={3}>
                                The <Ref>Task Scheduler</Ref> manages a cron
                                entry that runs{' '}
                                <Kbd>php artisan schedule:run</Kbd> every
                                minute. Click <Ref>Enable</Ref> to add the cron
                                entry, <Ref>Disable</Ref> to remove it.
                            </Step>
                        </CardContent>
                    </Card>

                    {/* Domains */}
                    <Card id="domains">
                        <CardHeader>
                            <CardTitle className="text-lg">
                                Domains & SSL
                            </CardTitle>
                        </CardHeader>
                        <CardContent className="space-y-4">
                            <p className="text-sm text-muted-foreground">
                                Add custom domains to your sites, configure
                                HTTPS, and manage SSL certificates via Let's
                                Encrypt.
                            </p>
                            <Step n={1}>
                                Go to your site &rarr; <Ref>Domains</Ref> tab.
                                Click <Ref>Add Domain</Ref> and enter your
                                domain (e.g., <Kbd>myapp.com</Kbd>).
                            </Step>
                            <Step n={2}>
                                Configure your DNS: add an <Ref>A record</Ref>{' '}
                                pointing your domain to the server's IP address.
                                The site detail page shows the exact DNS record
                                to create.
                            </Step>
                            <Step n={3}>
                                Click <Ref>Check DNS</Ref> on the site overview.
                                Once verified, click <Ref>Enable SSL</Ref> to
                                request a free certificate from Let's Encrypt
                                via certbot.
                            </Step>
                            <Step n={4}>
                                On the Domains page, toggle{' '}
                                <Ref>Force HTTPS</Ref> to redirect all HTTP
                                traffic to HTTPS. Toggle <Ref>WWW Redirect</Ref>{' '}
                                to redirect www to non-www (or vice versa). Set
                                a domain as <Ref>Primary</Ref>.
                            </Step>
                        </CardContent>
                    </Card>

                    {/* GitHub */}
                    <Card id="github">
                        <CardHeader>
                            <CardTitle className="text-lg">
                                GitHub Integration
                            </CardTitle>
                        </CardHeader>
                        <CardContent className="space-y-4">
                            <p className="text-sm text-muted-foreground">
                                Connect your GitHub account to browse and select
                                repositories, or set up webhooks for automatic
                                deployments on push.
                            </p>
                            <Step n={1}>
                                <strong>Option A &mdash; OAuth:</strong> When
                                creating a site, click <Ref>Connect GitHub</Ref>
                                . Authorize the OAuth app, then browse your
                                repositories from a dropdown. Selecting a repo
                                auto-fills the URL and branch.
                            </Step>
                            <Step n={2}>
                                <strong>Option B &mdash; Manual:</strong> Paste
                                your repository URL directly (e.g.,{' '}
                                <Kbd>https://github.com/user/repo</Kbd>) and set
                                the branch.
                            </Step>
                            <Step n={3}>
                                To enable <Ref>auto-deploy on push</Ref>, go to
                                your site &rarr; <Ref>Deploy Settings</Ref>.
                                Copy the <Ref>Webhook URL</Ref> and{' '}
                                <Ref>Secret</Ref>.
                            </Step>
                            <Step n={4}>
                                In your GitHub repo, go to{' '}
                                <Ref>
                                    Settings &rarr; Webhooks &rarr; Add webhook
                                </Ref>
                                . Set the Payload URL, Content type to{' '}
                                <Kbd>application/json</Kbd>, and paste the
                                secret. Select "Just the push event."
                            </Step>
                            <Step n={5}>
                                Now every push to the configured branch will
                                automatically trigger a deployment. The webhook
                                verifies the HMAC-SHA256 signature for security.
                            </Step>
                            <div className="rounded-md border border-blue-500/20 bg-blue-500/5 p-3 text-sm text-blue-600 dark:text-blue-400">
                                <strong>Setup:</strong> To use GitHub OAuth, set{' '}
                                <Kbd>GITHUB_CLIENT_ID</Kbd> and{' '}
                                <Kbd>GITHUB_CLIENT_SECRET</Kbd> in your{' '}
                                <Kbd>.env</Kbd>. Create an OAuth App at
                                github.com/settings/developers with callback URL{' '}
                                <Kbd>
                                    {'<your-app-url>'}
                                    /source-providers/callback/github
                                </Kbd>
                                .
                            </div>
                        </CardContent>
                    </Card>

                    {/* Email */}
                    <Card id="email">
                        <CardHeader>
                            <CardTitle className="text-lg">Email</CardTitle>
                        </CardHeader>
                        <CardContent className="space-y-4">
                            <p className="text-sm text-muted-foreground">
                                Host email on your servers with custom domains,
                                mailboxes, and aliases.
                            </p>
                            <Step n={1}>
                                Go to <Ref>Email</Ref> in the sidebar. Click{' '}
                                <Ref>Add Domain</Ref> and enter your mail domain
                                (e.g., <Kbd>mail.example.com</Kbd>). Select the
                                server to host it on.
                            </Step>
                            <Step n={2}>
                                Configure DNS records as shown (MX, SPF, DKIM).
                                Click <Ref>Verify DNS</Ref> to confirm your
                                records are correct.
                            </Step>
                            <Step n={3}>
                                Once verified, <Ref>create mailboxes</Ref>{' '}
                                (e.g., <Kbd>hello@example.com</Kbd>) with a
                                password and quota. Create <Ref>aliases</Ref> to
                                forward mail between addresses.
                            </Step>
                        </CardContent>
                    </Card>
                </div>

                {/* Table of Contents */}
                <nav className="hidden w-56 shrink-0 xl:block">
                    <div className="sticky top-6">
                        <p className="mb-3 text-xs font-semibold tracking-wider text-muted-foreground uppercase">
                            On this page
                        </p>
                        <ul className="space-y-1">
                            {sections.map((section) => (
                                <li key={section.id}>
                                    <a
                                        href={`#${section.id}`}
                                        className={`block rounded-md px-3 py-1.5 text-sm transition-colors ${
                                            activeSection === section.id
                                                ? 'bg-primary/10 font-medium text-primary'
                                                : 'text-muted-foreground hover:text-foreground'
                                        }`}
                                    >
                                        {section.title}
                                    </a>
                                </li>
                            ))}
                        </ul>
                    </div>
                </nav>
            </div>
        </AppLayout>
    );
}
