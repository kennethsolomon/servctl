import {
    Activity,
    CheckCircle,
    Cloud,
    Cog,
    Database,
    FolderOpen,
    Forward,
    Github,
    Globe,
    HardDrive,
    Inbox,
    Key,
    Link,
    Mail,
    Play,
    RefreshCw,
    Rocket,
    RotateCcw,
    Server,
    Settings,
    Shield,
    ShieldCheck,
    Trash2,
    Unlink,
    UserMinus,
    UserPlus,
    Variable,
    Wifi,
} from 'lucide-react';

export type ActionConfigEntry = {
    icon: typeof Activity;
    label: string;
    color: string;
};

export const actionConfig: Record<string, ActionConfigEntry> = {
    // Project
    'project.created': {
        icon: FolderOpen,
        label: 'Project created',
        color: 'text-green-500 bg-green-500/10',
    },
    'project.updated': {
        icon: FolderOpen,
        label: 'Project updated',
        color: 'text-blue-500 bg-blue-500/10',
    },
    'project.deleted': {
        icon: Trash2,
        label: 'Project deleted',
        color: 'text-red-500 bg-red-500/10',
    },
    // Server
    'server.created': {
        icon: Server,
        label: 'Server added',
        color: 'text-green-500 bg-green-500/10',
    },
    'server.updated': {
        icon: Server,
        label: 'Server updated',
        color: 'text-blue-500 bg-blue-500/10',
    },
    'server.deleted': {
        icon: Trash2,
        label: 'Server deleted',
        color: 'text-red-500 bg-red-500/10',
    },
    'server.connection_tested': {
        icon: Wifi,
        label: 'Connection tested',
        color: 'text-blue-500 bg-blue-500/10',
    },
    'server.bootstrap_started': {
        icon: Play,
        label: 'Bootstrap started',
        color: 'text-purple-500 bg-purple-500/10',
    },
    // Site
    'site.created': {
        icon: Globe,
        label: 'Site created',
        color: 'text-green-500 bg-green-500/10',
    },
    'site.updated': {
        icon: Settings,
        label: 'Site updated',
        color: 'text-blue-500 bg-blue-500/10',
    },
    'site.deleted': {
        icon: Trash2,
        label: 'Site deleted',
        color: 'text-red-500 bg-red-500/10',
    },
    'site.deployed': {
        icon: Rocket,
        label: 'Deployment started',
        color: 'text-blue-500 bg-blue-500/10',
    },
    'site.rollback': {
        icon: RotateCcw,
        label: 'Rollback triggered',
        color: 'text-amber-500 bg-amber-500/10',
    },
    'site.ssl_requested': {
        icon: ShieldCheck,
        label: 'SSL requested',
        color: 'text-blue-500 bg-blue-500/10',
    },
    'site.provisioned': {
        icon: CheckCircle,
        label: 'Site provisioned',
        color: 'text-green-500 bg-green-500/10',
    },
    // Deployment
    'deployment.created': {
        icon: Rocket,
        label: 'Deployment created',
        color: 'text-green-500 bg-green-500/10',
    },
    'deployment.updated': {
        icon: Rocket,
        label: 'Deployment updated',
        color: 'text-blue-500 bg-blue-500/10',
    },
    'deployment.deleted': {
        icon: Trash2,
        label: 'Deployment deleted',
        color: 'text-red-500 bg-red-500/10',
    },
    // Database
    'database.created': {
        icon: Database,
        label: 'Database created',
        color: 'text-green-500 bg-green-500/10',
    },
    'database.updated': {
        icon: Database,
        label: 'Database updated',
        color: 'text-blue-500 bg-blue-500/10',
    },
    'database.deleted': {
        icon: Trash2,
        label: 'Database deleted',
        color: 'text-red-500 bg-red-500/10',
    },
    'database.backup_started': {
        icon: HardDrive,
        label: 'Backup started',
        color: 'text-purple-500 bg-purple-500/10',
    },
    'database.restore_started': {
        icon: RotateCcw,
        label: 'Restore started',
        color: 'text-purple-500 bg-purple-500/10',
    },
    'database.linked_to_site': {
        icon: Link,
        label: 'Database linked',
        color: 'text-blue-500 bg-blue-500/10',
    },
    'database.unlinked_from_site': {
        icon: Unlink,
        label: 'Database unlinked',
        color: 'text-amber-500 bg-amber-500/10',
    },
    // Database User
    'database_user.created': {
        icon: UserPlus,
        label: 'DB user created',
        color: 'text-green-500 bg-green-500/10',
    },
    'database_user.updated': {
        icon: UserPlus,
        label: 'DB user updated',
        color: 'text-blue-500 bg-blue-500/10',
    },
    'database_user.deleted': {
        icon: UserMinus,
        label: 'DB user deleted',
        color: 'text-red-500 bg-red-500/10',
    },
    'database_user.password_reset': {
        icon: Key,
        label: 'Password reset',
        color: 'text-amber-500 bg-amber-500/10',
    },
    // Database Backup
    'database_backup.created': {
        icon: HardDrive,
        label: 'Backup created',
        color: 'text-green-500 bg-green-500/10',
    },
    'database_backup.deleted': {
        icon: Trash2,
        label: 'Backup deleted',
        color: 'text-red-500 bg-red-500/10',
    },
    // Mail Domain
    'mail_domain.created': {
        icon: Mail,
        label: 'Mail domain added',
        color: 'text-green-500 bg-green-500/10',
    },
    'mail_domain.updated': {
        icon: Mail,
        label: 'Mail domain updated',
        color: 'text-blue-500 bg-blue-500/10',
    },
    'mail_domain.deleted': {
        icon: Trash2,
        label: 'Mail domain deleted',
        color: 'text-red-500 bg-red-500/10',
    },
    'mail_domain.dns_verified': {
        icon: CheckCircle,
        label: 'DNS verified',
        color: 'text-green-500 bg-green-500/10',
    },
    'mail_domain.dkim_regenerated': {
        icon: RefreshCw,
        label: 'DKIM regenerated',
        color: 'text-amber-500 bg-amber-500/10',
    },
    'mail_domain.mode_changed': {
        icon: Settings,
        label: 'Mail mode changed',
        color: 'text-amber-500 bg-amber-500/10',
    },
    'mail_domain.spam_filtering_toggled': {
        icon: Shield,
        label: 'Spam filtering toggled',
        color: 'text-amber-500 bg-amber-500/10',
    },
    'mail_domain.webmail_toggled': {
        icon: Globe,
        label: 'Webmail toggled',
        color: 'text-amber-500 bg-amber-500/10',
    },
    // Mailbox
    'mailbox.created': {
        icon: Inbox,
        label: 'Mailbox created',
        color: 'text-green-500 bg-green-500/10',
    },
    'mailbox.updated': {
        icon: Inbox,
        label: 'Mailbox updated',
        color: 'text-blue-500 bg-blue-500/10',
    },
    'mailbox.deleted': {
        icon: Trash2,
        label: 'Mailbox deleted',
        color: 'text-red-500 bg-red-500/10',
    },
    // Mail Alias
    'mail_alias.created': {
        icon: Forward,
        label: 'Alias created',
        color: 'text-green-500 bg-green-500/10',
    },
    'mail_alias.deleted': {
        icon: Trash2,
        label: 'Alias deleted',
        color: 'text-red-500 bg-red-500/10',
    },
    // Provider Credential
    'provider_credential.created': {
        icon: Cloud,
        label: 'Provider added',
        color: 'text-green-500 bg-green-500/10',
    },
    'provider_credential.deleted': {
        icon: Trash2,
        label: 'Provider removed',
        color: 'text-red-500 bg-red-500/10',
    },
    // Source Provider
    'source_provider.created': {
        icon: Github,
        label: 'Provider connected',
        color: 'text-green-500 bg-green-500/10',
    },
    'source_provider.updated': {
        icon: Github,
        label: 'Provider updated',
        color: 'text-blue-500 bg-blue-500/10',
    },
    'source_provider.deleted': {
        icon: Trash2,
        label: 'Provider disconnected',
        color: 'text-red-500 bg-red-500/10',
    },
    'source_provider.connected': {
        icon: Github,
        label: 'GitHub connected',
        color: 'text-green-500 bg-green-500/10',
    },
    // Environment Variable
    'environment_variable.created': {
        icon: Variable,
        label: 'Env var added',
        color: 'text-green-500 bg-green-500/10',
    },
    'environment_variable.updated': {
        icon: Variable,
        label: 'Env var updated',
        color: 'text-blue-500 bg-blue-500/10',
    },
    'environment_variable.deleted': {
        icon: Trash2,
        label: 'Env var deleted',
        color: 'text-red-500 bg-red-500/10',
    },
    // Site Domain
    'site_domain.created': {
        icon: Globe,
        label: 'Domain added',
        color: 'text-green-500 bg-green-500/10',
    },
    'site_domain.deleted': {
        icon: Trash2,
        label: 'Domain removed',
        color: 'text-red-500 bg-red-500/10',
    },
    // Service
    'service.created': {
        icon: Cog,
        label: 'Service added',
        color: 'text-green-500 bg-green-500/10',
    },
    'service.updated': {
        icon: Cog,
        label: 'Service updated',
        color: 'text-blue-500 bg-blue-500/10',
    },
    'service.deleted': {
        icon: Trash2,
        label: 'Service removed',
        color: 'text-red-500 bg-red-500/10',
    },
};

export const defaultActionConfig: ActionConfigEntry = {
    icon: Activity,
    label: 'Unknown action',
    color: 'text-muted-foreground bg-muted',
};

export const resourceTypeLabels: Record<string, string> = {
    project: 'Project',
    server: 'Server',
    site: 'Site',
    deployment: 'Deployment',
    database: 'Database',
    database_user: 'Database User',
    database_backup: 'Database Backup',
    mail_domain: 'Mail Domain',
    mailbox: 'Mailbox',
    mail_alias: 'Mail Alias',
    source_provider: 'Source Provider',
    provider_credential: 'Provider',
    environment_variable: 'Env Variable',
    site_domain: 'Site Domain',
    service: 'Service',
};

export const actionTypeLabels: Record<string, string> = {
    created: 'Created',
    updated: 'Updated',
    deleted: 'Deleted',
    deployed: 'Deployed',
    rollback: 'Rollback',
    connection_tested: 'Connection Tested',
    bootstrap_started: 'Bootstrap Started',
    ssl_requested: 'SSL Requested',
    provisioned: 'Provisioned',
    backup_started: 'Backup Started',
    restore_started: 'Restore Started',
    linked_to_site: 'Linked to Site',
    unlinked_from_site: 'Unlinked from Site',
    password_reset: 'Password Reset',
    dns_verified: 'DNS Verified',
    dkim_regenerated: 'DKIM Regenerated',
    mode_changed: 'Mode Changed',
    spam_filtering_toggled: 'Spam Toggled',
    webmail_toggled: 'Webmail Toggled',
    connected: 'Connected',
};
