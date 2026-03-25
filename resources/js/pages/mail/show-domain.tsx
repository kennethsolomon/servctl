import { Head, router, useForm, usePage } from '@inertiajs/react';
import {
    Globe,
    Key,
    Loader2,
    Mail,
    RefreshCw,
    Shield,
    ShieldOff,
    Trash2,
    WifiOff,
} from 'lucide-react';
import { useEffect } from 'react';
import type { FormEvent } from 'react';
import { ConfirmModal } from '@/components/confirm-modal';
import InputError from '@/components/input-error';
import LoadingButton from '@/components/loading-button';
import { Badge } from '@/components/ui/badge';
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
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import AppLayout from '@/layouts/app-layout';
import type { BreadcrumbItem } from '@/types';

type Server = {
    id: number;
    name: string;
    ip: string;
    status: string;
};

type Mailbox = {
    id: number;
    email: string;
    quota_mb: number;
    status: string;
    status_message: string | null;
};

type MailAlias = {
    id: number;
    source: string;
    destination: string;
};

type MailDomain = {
    id: number;
    domain: string;
    status: string;
    dns_verified: boolean;
    dkim_key: string | null;
    mail_mode: 'none' | 'standard' | 'full';
    mail_server_provisioned: boolean;
    webmail_enabled: boolean;
    spam_filtering_enabled: boolean;
    server: Server | null;
    mailboxes: Mailbox[];
    mail_aliases: MailAlias[];
};

export default function ShowMailDomain({
    mailDomain,
}: {
    mailDomain: MailDomain;
}) {
    const { flash } = usePage<{ flash: { message: string | null } }>().props;

    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Email', href: '/mail' },
        { title: mailDomain.domain, href: `/mail/domains/${mailDomain.id}` },
    ];

    const mailboxForm = useForm({
        email: '',
        password: '',
        quota_mb: '1024',
    });

    const aliasForm = useForm({
        source: '',
        destination: '',
    });

    const modeForm = useForm({
        mail_mode: mailDomain.mail_mode,
    });

    const isNoneMode = mailDomain.mail_mode === 'none';
    const isActive = mailDomain.status === 'active';
    const isProvisioning = mailDomain.status === 'provisioning';
    const canManageMail = !isNoneMode && isActive;
    const serverIp = mailDomain.server?.ip ?? 'YOUR_SERVER_IP';
    const isServerOffline = mailDomain.server?.status === 'offline';

    // Check if anything is still provisioning
    const hasProvisioningMailbox = mailDomain.mailboxes.some(
        (m) => m.status === 'provisioning',
    );
    const needsPolling = isProvisioning || hasProvisioningMailbox;

    // Auto-refresh every 5s while provisioning
    useEffect(() => {
        if (!needsPolling) {
            return;
        }

        const interval = setInterval(() => {
            router.reload({ only: ['mailDomain'] });
        }, 5000);

        return () => clearInterval(interval);
    }, [needsPolling]);

    function handleVerifyDns() {
        router.post(`/mail/domains/${mailDomain.id}/verify-dns`);
    }

    function handleUpdateMode(e: FormEvent) {
        e.preventDefault();
        modeForm.put(`/mail/domains/${mailDomain.id}/mail-mode`);
    }

    function handleAddMailbox(e: FormEvent) {
        e.preventDefault();
        mailboxForm.post(`/mail/domains/${mailDomain.id}/mailboxes`, {
            onSuccess: () => mailboxForm.reset(),
        });
    }

    function handleDeleteMailbox(mailboxId: number) {
        router.delete(`/mail/domains/${mailDomain.id}/mailboxes/${mailboxId}`);
    }

    function handleAddAlias(e: FormEvent) {
        e.preventDefault();
        aliasForm.post(`/mail/domains/${mailDomain.id}/aliases`, {
            onSuccess: () => aliasForm.reset(),
        });
    }

    function handleDeleteAlias(aliasId: number) {
        router.delete(`/mail/domains/${mailDomain.id}/aliases/${aliasId}`);
    }

    function handleToggleSpam() {
        router.post(`/mail/domains/${mailDomain.id}/spam-filtering/toggle`);
    }

    function handleToggleWebmail() {
        if (mailDomain.webmail_enabled) {
            router.delete(`/mail/domains/${mailDomain.id}/webmail/disable`);
        } else {
            router.post(`/mail/domains/${mailDomain.id}/webmail/enable`);
        }
    }

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={mailDomain.domain} />
            <div className="flex h-full flex-1 flex-col gap-6 p-6">
                {/* Header */}
                <div className="mb-6 flex items-start justify-between border-b border-border pb-6">
                    <div className="flex items-center gap-3">
                        <h1 className="font-mono text-3xl font-bold tracking-tight">
                            {mailDomain.domain}
                        </h1>
                        <StatusBadge status={mailDomain.status} />
                        {mailDomain.dns_verified && (
                            <Badge variant="active">DNS Verified</Badge>
                        )}
                    </div>
                    <div className="flex items-center gap-2">
                        <Button
                            variant="outline"
                            size="sm"
                            onClick={handleVerifyDns}
                        >
                            <RefreshCw className="mr-2 h-4 w-4" />
                            Verify DNS
                        </Button>
                        <ConfirmModal
                            title="Delete mail domain"
                            description="All mailboxes and aliases will be permanently removed. This action cannot be undone."
                            confirmLabel="Delete"
                            variant="destructive"
                            trigger={
                                <Button variant="destructive" size="sm">
                                    <Trash2 className="mr-2 h-4 w-4" />
                                    Delete
                                </Button>
                            }
                            onConfirm={() =>
                                router.delete(`/mail/domains/${mailDomain.id}`)
                            }
                        />
                    </div>
                </div>

                {flash?.message && (
                    <div className="rounded-md border border-blue-500/30 bg-blue-500/10 p-3 text-sm text-blue-700 dark:text-blue-400">
                        {flash.message}
                    </div>
                )}

                {isServerOffline && (
                    <div className="flex items-center gap-2 rounded-md border border-red-500/30 bg-red-500/10 p-3 text-sm text-red-700 dark:text-red-400">
                        <WifiOff className="h-4 w-4 shrink-0" />
                        Server is offline — actions that require SSH are
                        disabled.
                    </div>
                )}

                {isProvisioning && (
                    <div className="flex items-center gap-3 rounded-md border border-yellow-500/30 bg-yellow-500/10 p-3 text-sm text-yellow-700 dark:text-yellow-400">
                        <Loader2 className="h-4 w-4 animate-spin" />
                        Mail server is being provisioned on your VPS. This may
                        take a few minutes. This page will update automatically.
                    </div>
                )}

                {hasProvisioningMailbox && !isProvisioning && (
                    <div className="flex items-center gap-3 rounded-md border border-blue-500/30 bg-blue-500/10 p-3 text-sm text-blue-700 dark:text-blue-400">
                        <Loader2 className="h-4 w-4 animate-spin" />
                        Mailbox provisioning in progress. This page will update
                        automatically.
                    </div>
                )}

                {mailDomain.status === 'failed' && (
                    <div className="rounded-md border border-red-500/30 bg-red-500/10 p-3 text-sm text-red-700 dark:text-red-400">
                        Mail server provisioning failed. Try switching the mail
                        mode to re-provision.
                    </div>
                )}

                {/* Mail Mode Card */}
                <Card>
                    <CardHeader>
                        <CardTitle className="text-base font-semibold">
                            Mail Mode
                        </CardTitle>
                    </CardHeader>
                    <CardContent>
                        <form
                            onSubmit={handleUpdateMode}
                            className="flex items-end gap-3"
                        >
                            <div className="grid max-w-xs flex-1 gap-2">
                                <Select
                                    value={modeForm.data.mail_mode}
                                    onValueChange={(value) =>
                                        modeForm.setData(
                                            'mail_mode',
                                            value as MailDomain['mail_mode'],
                                        )
                                    }
                                >
                                    <SelectTrigger>
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="none">
                                            None — No mail services (0 MB)
                                        </SelectItem>
                                        <SelectItem value="standard">
                                            Standard — Send & receive (~50 MB)
                                        </SelectItem>
                                        <SelectItem value="full">
                                            Full — Standard + spam filter (~250
                                            MB)
                                        </SelectItem>
                                    </SelectContent>
                                </Select>
                            </div>
                            {modeForm.data.mail_mode !==
                                mailDomain.mail_mode && (
                                <Button
                                    type="submit"
                                    size="sm"
                                    disabled={modeForm.processing}
                                >
                                    Update Mode
                                </Button>
                            )}
                        </form>
                        <p className="mt-2 text-xs text-muted-foreground">
                            {mailDomain.mail_mode === 'none' &&
                                'Mail services are disabled. Switch to Standard or Full to enable.'}
                            {mailDomain.mail_mode === 'standard' &&
                                'Postfix + Dovecot + OpenDKIM installed. Connect via IMAP/SMTP.'}
                            {mailDomain.mail_mode === 'full' &&
                                'Full mail stack with rspamd spam filtering enabled.'}
                        </p>
                    </CardContent>
                </Card>

                {/* DNS Configuration */}
                <Card>
                    <CardHeader>
                        <CardTitle className="text-base font-semibold">
                            DNS Configuration
                        </CardTitle>
                    </CardHeader>
                    <CardContent className="space-y-4">
                        <p className="text-sm text-muted-foreground">
                            Add the following DNS records to your domain
                            registrar to enable mail services.
                        </p>
                        <div className="space-y-3">
                            <DnsRecord
                                type="A"
                                name={`mail.${mailDomain.domain}`}
                                value={serverIp}
                            />
                            <DnsRecord
                                type="MX"
                                name="@"
                                value={`10 mail.${mailDomain.domain}`}
                            />
                            <DnsRecord
                                type="TXT"
                                name="@"
                                value={`v=spf1 a mx ip4:${serverIp} -all`}
                            />
                            {mailDomain.dkim_key && (
                                <div className="space-y-2">
                                    <DnsRecord
                                        type="TXT"
                                        name="default._domainkey"
                                        value={mailDomain.dkim_key}
                                    />
                                    <ConfirmModal
                                        title="Regenerate DKIM keys"
                                        description="You will need to update your DNS records after regeneration. Mail signing will be disrupted until DNS propagates."
                                        confirmLabel="Regenerate"
                                        variant="default"
                                        trigger={
                                            <Button
                                                variant="ghost"
                                                size="sm"
                                                disabled={isServerOffline}
                                            >
                                                <Key className="mr-2 h-3 w-3" />
                                                Regenerate DKIM
                                            </Button>
                                        }
                                        onConfirm={() =>
                                            router.post(
                                                `/mail/domains/${mailDomain.id}/regenerate-dkim`,
                                            )
                                        }
                                    />
                                </div>
                            )}
                            <DnsRecord
                                type="TXT"
                                name="_dmarc"
                                value={`v=DMARC1; p=quarantine; rua=mailto:postmaster@${mailDomain.domain}`}
                            />
                        </div>
                    </CardContent>
                </Card>

                {/* Client Connection Info — only when mail is active */}
                {canManageMail && (
                    <Card>
                        <CardHeader>
                            <CardTitle className="flex items-center gap-2 text-base font-semibold">
                                <Mail className="h-4 w-4" />
                                Client Connection Info
                            </CardTitle>
                        </CardHeader>
                        <CardContent>
                            <p className="mb-3 text-sm text-muted-foreground">
                                Use these settings in Apple Mail, Thunderbird,
                                or any email client.
                            </p>
                            <div className="grid gap-3 sm:grid-cols-2">
                                <div className="space-y-1.5 rounded-md border border-border bg-muted p-3">
                                    <div className="text-xs font-medium text-muted-foreground">
                                        IMAP Server (Incoming)
                                    </div>
                                    <div className="flex items-center justify-between">
                                        <span className="text-xs text-muted-foreground">
                                            Server
                                        </span>
                                        <code className="font-mono text-sm">
                                            mail.{mailDomain.domain}
                                        </code>
                                    </div>
                                    <div className="flex items-center justify-between">
                                        <span className="text-xs text-muted-foreground">
                                            Port
                                        </span>
                                        <code className="font-mono text-sm">
                                            993
                                        </code>
                                    </div>
                                    <div className="flex items-center justify-between">
                                        <span className="text-xs text-muted-foreground">
                                            Encryption
                                        </span>
                                        <span className="text-sm">SSL/TLS</span>
                                    </div>
                                </div>
                                <div className="space-y-1.5 rounded-md border border-border bg-muted p-3">
                                    <div className="text-xs font-medium text-muted-foreground">
                                        SMTP Server (Outgoing)
                                    </div>
                                    <div className="flex items-center justify-between">
                                        <span className="text-xs text-muted-foreground">
                                            Server
                                        </span>
                                        <code className="font-mono text-sm">
                                            mail.{mailDomain.domain}
                                        </code>
                                    </div>
                                    <div className="flex items-center justify-between">
                                        <span className="text-xs text-muted-foreground">
                                            Port
                                        </span>
                                        <code className="font-mono text-sm">
                                            587
                                        </code>
                                    </div>
                                    <div className="flex items-center justify-between">
                                        <span className="text-xs text-muted-foreground">
                                            Encryption
                                        </span>
                                        <span className="text-sm">
                                            STARTTLS
                                        </span>
                                    </div>
                                </div>
                            </div>
                            <p className="mt-3 text-xs text-muted-foreground">
                                Username: your full email address (e.g., user@
                                {mailDomain.domain})
                            </p>
                        </CardContent>
                    </Card>
                )}

                {/* Spam Filtering & Webmail — only when not None */}
                {!isNoneMode && (
                    <div className="grid gap-6 sm:grid-cols-2">
                        <Card>
                            <CardHeader>
                                <CardTitle className="flex items-center gap-2 text-base font-semibold">
                                    <Shield className="h-4 w-4" />
                                    Spam Filtering
                                </CardTitle>
                            </CardHeader>
                            <CardContent>
                                <div className="flex items-center justify-between">
                                    <div>
                                        <p className="text-sm">
                                            {mailDomain.spam_filtering_enabled ? (
                                                <span className="text-green-600 dark:text-green-400">
                                                    rspamd active
                                                </span>
                                            ) : (
                                                <span className="text-muted-foreground">
                                                    Disabled
                                                </span>
                                            )}
                                        </p>
                                        <p className="mt-1 text-xs text-muted-foreground">
                                            {mailDomain.spam_filtering_enabled
                                                ? 'Filtering inbound mail. Uses ~200MB RAM.'
                                                : 'Enable to filter spam on inbound mail (~200MB RAM).'}
                                        </p>
                                    </div>
                                    <Button
                                        variant={
                                            mailDomain.spam_filtering_enabled
                                                ? 'outline'
                                                : 'default'
                                        }
                                        size="sm"
                                        onClick={handleToggleSpam}
                                        disabled={isServerOffline}
                                    >
                                        {mailDomain.spam_filtering_enabled ? (
                                            <>
                                                <ShieldOff className="mr-2 h-4 w-4" />
                                                Disable
                                            </>
                                        ) : (
                                            <>
                                                <Shield className="mr-2 h-4 w-4" />
                                                Enable
                                            </>
                                        )}
                                    </Button>
                                </div>
                            </CardContent>
                        </Card>

                        <Card>
                            <CardHeader>
                                <CardTitle className="flex items-center gap-2 text-base font-semibold">
                                    <Globe className="h-4 w-4" />
                                    Webmail
                                </CardTitle>
                            </CardHeader>
                            <CardContent>
                                <div className="flex items-center justify-between">
                                    <div>
                                        <p className="text-sm">
                                            {mailDomain.webmail_enabled ? (
                                                <a
                                                    href={`https://mail.${mailDomain.domain}`}
                                                    target="_blank"
                                                    rel="noopener noreferrer"
                                                    className="text-blue-600 hover:underline dark:text-blue-400"
                                                >
                                                    mail.{mailDomain.domain}
                                                </a>
                                            ) : (
                                                <span className="text-muted-foreground">
                                                    Disabled
                                                </span>
                                            )}
                                        </p>
                                        <p className="mt-1 text-xs text-muted-foreground">
                                            {mailDomain.webmail_enabled
                                                ? 'Roundcube webmail is active.'
                                                : 'Enable to install Roundcube webmail.'}
                                        </p>
                                    </div>
                                    <Button
                                        variant={
                                            mailDomain.webmail_enabled
                                                ? 'outline'
                                                : 'default'
                                        }
                                        size="sm"
                                        onClick={handleToggleWebmail}
                                        disabled={isServerOffline}
                                    >
                                        {mailDomain.webmail_enabled
                                            ? 'Disable'
                                            : 'Enable'}
                                    </Button>
                                </div>
                            </CardContent>
                        </Card>
                    </div>
                )}

                {/* Mailboxes — only when not None */}
                {!isNoneMode && (
                    <Card>
                        <CardHeader>
                            <CardTitle className="text-base font-semibold">
                                Mailboxes
                            </CardTitle>
                        </CardHeader>
                        <CardContent className="space-y-6">
                            <Table>
                                <TableHeader>
                                    <TableRow>
                                        <TableHead>Email</TableHead>
                                        <TableHead>Quota</TableHead>
                                        <TableHead>Status</TableHead>
                                        <TableHead className="text-right">
                                            Actions
                                        </TableHead>
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {mailDomain.mailboxes.length === 0 && (
                                        <TableRow>
                                            <TableCell
                                                colSpan={4}
                                                className="py-8 text-center text-muted-foreground"
                                            >
                                                No mailboxes yet.
                                            </TableCell>
                                        </TableRow>
                                    )}
                                    {mailDomain.mailboxes.map((mailbox) => (
                                        <TableRow key={mailbox.id}>
                                            <TableCell className="font-mono font-medium">
                                                {mailbox.email}
                                            </TableCell>
                                            <TableCell className="text-muted-foreground">
                                                {mailbox.quota_mb} MB
                                            </TableCell>
                                            <TableCell>
                                                <div className="flex items-center gap-2">
                                                    <MailboxStatusBadge
                                                        status={mailbox.status}
                                                    />
                                                    {mailbox.status_message && (
                                                        <span className="text-xs text-muted-foreground">
                                                            {
                                                                mailbox.status_message
                                                            }
                                                        </span>
                                                    )}
                                                </div>
                                            </TableCell>
                                            <TableCell className="text-right">
                                                <ConfirmModal
                                                    title="Delete mailbox"
                                                    description={`${mailbox.email} will be permanently removed along with all its messages.`}
                                                    confirmLabel="Delete"
                                                    variant="destructive"
                                                    trigger={
                                                        <Button
                                                            variant="ghost"
                                                            size="sm"
                                                            disabled={
                                                                isServerOffline
                                                            }
                                                        >
                                                            <Trash2 className="h-4 w-4" />
                                                        </Button>
                                                    }
                                                    onConfirm={() =>
                                                        handleDeleteMailbox(
                                                            mailbox.id,
                                                        )
                                                    }
                                                />
                                            </TableCell>
                                        </TableRow>
                                    ))}
                                </TableBody>
                            </Table>

                            {canManageMail && (
                                <div className="border-t border-border pt-6">
                                    <h3 className="mb-4 text-sm font-medium">
                                        Add Mailbox
                                    </h3>
                                    <form
                                        onSubmit={handleAddMailbox}
                                        className="flex items-end gap-3"
                                    >
                                        <div className="grid gap-2">
                                            <Label htmlFor="mailbox-email">
                                                Email prefix
                                            </Label>
                                            <div className="flex items-center gap-1">
                                                <Input
                                                    id="mailbox-email"
                                                    value={
                                                        mailboxForm.data.email
                                                    }
                                                    onChange={(e) =>
                                                        mailboxForm.setData(
                                                            'email',
                                                            e.target.value,
                                                        )
                                                    }
                                                    placeholder="user"
                                                    className="w-40"
                                                    required
                                                />
                                                <span className="text-sm text-muted-foreground">
                                                    @{mailDomain.domain}
                                                </span>
                                            </div>
                                            <InputError
                                                message={
                                                    mailboxForm.errors.email
                                                }
                                            />
                                        </div>
                                        <div className="grid gap-2">
                                            <Label htmlFor="mailbox-password">
                                                Password
                                            </Label>
                                            <Input
                                                id="mailbox-password"
                                                type="password"
                                                value={
                                                    mailboxForm.data.password
                                                }
                                                onChange={(e) =>
                                                    mailboxForm.setData(
                                                        'password',
                                                        e.target.value,
                                                    )
                                                }
                                                placeholder="Min 8 characters"
                                                className="w-48"
                                                required
                                            />
                                            <InputError
                                                message={
                                                    mailboxForm.errors.password
                                                }
                                            />
                                        </div>
                                        <div className="grid gap-2">
                                            <Label htmlFor="mailbox-quota">
                                                Quota (MB)
                                            </Label>
                                            <Input
                                                id="mailbox-quota"
                                                type="number"
                                                value={
                                                    mailboxForm.data.quota_mb
                                                }
                                                onChange={(e) =>
                                                    mailboxForm.setData(
                                                        'quota_mb',
                                                        e.target.value,
                                                    )
                                                }
                                                className="w-28"
                                            />
                                            <InputError
                                                message={
                                                    mailboxForm.errors.quota_mb
                                                }
                                            />
                                        </div>
                                        <LoadingButton
                                            type="submit"
                                            loading={mailboxForm.processing}
                                            disabled={isServerOffline}
                                        >
                                            Add
                                        </LoadingButton>
                                    </form>
                                </div>
                            )}

                            {!isActive && !isNoneMode && (
                                <p className="text-sm text-yellow-600 dark:text-yellow-400">
                                    Mail server is provisioning. Mailbox
                                    creation will be available once the server
                                    is active.
                                </p>
                            )}
                        </CardContent>
                    </Card>
                )}

                {/* Aliases — only when not None */}
                {!isNoneMode && (
                    <Card>
                        <CardHeader>
                            <CardTitle className="text-base font-semibold">
                                Aliases
                            </CardTitle>
                        </CardHeader>
                        <CardContent className="space-y-6">
                            <Table>
                                <TableHeader>
                                    <TableRow>
                                        <TableHead>Source</TableHead>
                                        <TableHead>Destination</TableHead>
                                        <TableHead className="text-right">
                                            Actions
                                        </TableHead>
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {mailDomain.mail_aliases.length === 0 && (
                                        <TableRow>
                                            <TableCell
                                                colSpan={3}
                                                className="py-8 text-center text-muted-foreground"
                                            >
                                                No aliases yet.
                                            </TableCell>
                                        </TableRow>
                                    )}
                                    {mailDomain.mail_aliases.map((alias) => (
                                        <TableRow key={alias.id}>
                                            <TableCell className="font-mono font-medium">
                                                {alias.source}
                                            </TableCell>
                                            <TableCell className="font-mono text-muted-foreground">
                                                {alias.destination}
                                            </TableCell>
                                            <TableCell className="text-right">
                                                <ConfirmModal
                                                    title="Delete alias"
                                                    description={`The alias ${alias.source} → ${alias.destination} will be permanently removed.`}
                                                    confirmLabel="Delete"
                                                    variant="destructive"
                                                    trigger={
                                                        <Button
                                                            variant="ghost"
                                                            size="sm"
                                                            disabled={
                                                                isServerOffline
                                                            }
                                                        >
                                                            <Trash2 className="h-4 w-4" />
                                                        </Button>
                                                    }
                                                    onConfirm={() =>
                                                        handleDeleteAlias(
                                                            alias.id,
                                                        )
                                                    }
                                                />
                                            </TableCell>
                                        </TableRow>
                                    ))}
                                </TableBody>
                            </Table>

                            {canManageMail && (
                                <div className="border-t border-border pt-6">
                                    <h3 className="mb-4 text-sm font-medium">
                                        Add Alias
                                    </h3>
                                    <form
                                        onSubmit={handleAddAlias}
                                        className="flex items-end gap-3"
                                    >
                                        <div className="grid gap-2">
                                            <Label htmlFor="alias-source">
                                                Source
                                            </Label>
                                            <Input
                                                id="alias-source"
                                                value={aliasForm.data.source}
                                                onChange={(e) =>
                                                    aliasForm.setData(
                                                        'source',
                                                        e.target.value,
                                                    )
                                                }
                                                placeholder={`info@${mailDomain.domain}`}
                                                className="w-56"
                                                required
                                            />
                                            <InputError
                                                message={
                                                    aliasForm.errors.source
                                                }
                                            />
                                        </div>
                                        <div className="grid gap-2">
                                            <Label htmlFor="alias-destination">
                                                Destination
                                            </Label>
                                            <Input
                                                id="alias-destination"
                                                type="email"
                                                value={
                                                    aliasForm.data.destination
                                                }
                                                onChange={(e) =>
                                                    aliasForm.setData(
                                                        'destination',
                                                        e.target.value,
                                                    )
                                                }
                                                placeholder="user@example.com"
                                                className="w-56"
                                                required
                                            />
                                            <InputError
                                                message={
                                                    aliasForm.errors.destination
                                                }
                                            />
                                        </div>
                                        <LoadingButton
                                            type="submit"
                                            loading={aliasForm.processing}
                                            disabled={isServerOffline}
                                        >
                                            Add
                                        </LoadingButton>
                                    </form>
                                </div>
                            )}
                        </CardContent>
                    </Card>
                )}

                {/* None mode info */}
                {isNoneMode && (
                    <Card>
                        <CardContent className="py-8">
                            <div className="text-center text-muted-foreground">
                                <Mail className="mx-auto mb-3 h-8 w-8 opacity-50" />
                                <p className="text-sm">
                                    Mail services are disabled for this domain.
                                </p>
                                <p className="mt-1 text-xs">
                                    Switch to Standard or Full mode to enable
                                    mailboxes, aliases, and email
                                    sending/receiving.
                                </p>
                            </div>
                        </CardContent>
                    </Card>
                )}
            </div>
        </AppLayout>
    );
}

function DnsRecord({
    type,
    name,
    value,
}: {
    type: string;
    name: string;
    value: string;
}) {
    return (
        <div className="rounded-md border border-border bg-muted p-3">
            <div className="mb-1 flex items-center gap-2">
                <Badge variant="outline" className="text-xs">
                    {type}
                </Badge>
                <span className="font-mono text-sm font-medium">{name}</span>
            </div>
            <code className="font-mono text-xs break-all text-muted-foreground">
                {value}
            </code>
        </div>
    );
}

function StatusBadge({ status }: { status: string }) {
    const variant =
        status === 'active'
            ? 'active'
            : status === 'failed'
              ? 'failed'
              : 'pending';

    return (
        <Badge variant={variant as 'active' | 'failed' | 'pending'}>
            {status}
        </Badge>
    );
}

function MailboxStatusBadge({ status }: { status: string }) {
    if (status === 'provisioning') {
        return (
            <Badge variant="pending">
                <Loader2 className="mr-1 h-3 w-3 animate-spin" />
                provisioning
            </Badge>
        );
    }

    const variant =
        status === 'active'
            ? 'active'
            : status === 'failed'
              ? 'failed'
              : 'inactive';

    return (
        <Badge variant={variant as 'active' | 'failed' | 'inactive'}>
            {status}
        </Badge>
    );
}
