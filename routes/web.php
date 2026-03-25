<?php

declare(strict_types=1);

use App\Http\Controllers\ActivityController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DatabaseController;
use App\Http\Controllers\DeployController;
use App\Http\Controllers\DeploySettingsController;
use App\Http\Controllers\DomainController;
use App\Http\Controllers\EnvController;
use App\Http\Controllers\FileController;
use App\Http\Controllers\MailController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\OnboardingController;
use App\Http\Controllers\ProjectController;
use App\Http\Controllers\ProviderController;
use App\Http\Controllers\RoadmapController;
use App\Http\Controllers\ServerController;
use App\Http\Controllers\SiteController;
use App\Http\Controllers\SourceProviderController;
use App\Http\Controllers\SshKeyController;
use App\Http\Controllers\TemplateController;
use App\Http\Controllers\UploadController;
use App\Http\Controllers\WaitlistController;
use App\Http\Controllers\WebhookController;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Support\Facades\Route;
use Laravel\Fortify\Features;

Route::inertia('/', 'welcome', [
    'canRegister' => Features::enabled(Features::registration()),
])->name('home');

Route::get('/roadmap', [RoadmapController::class, 'index'])->name('roadmap');
Route::post('/waitlist', [WaitlistController::class, 'store'])->middleware('throttle:5,1')->name('waitlist.store');
Route::get('/join/{token}', [WaitlistController::class, 'join'])->middleware(['signed', 'throttle:20,1'])->name('waitlist.join');

Route::middleware(['auth', 'verified'])->scopeBindings()->group(function () {
    Route::get('dashboard', [DashboardController::class, 'index'])->name('dashboard');
    Route::inertia('guide', 'guide')->name('guide');

    // ── Projects ────────────────────────────────────────────────
    Route::get('projects', [ProjectController::class, 'index'])->name('projects.index');
    Route::get('projects/create', [ProjectController::class, 'create'])->name('projects.create');
    Route::post('projects', [ProjectController::class, 'store'])->name('projects.store');
    Route::get('projects/{project}', [ProjectController::class, 'show'])->name('projects.show');
    Route::get('projects/{project}/edit', [ProjectController::class, 'edit'])->name('projects.edit');
    Route::put('projects/{project}', [ProjectController::class, 'update'])->name('projects.update');
    Route::delete('projects/{project}', [ProjectController::class, 'destroy'])->name('projects.destroy');

    // ── Project > Sites (New Site flow) ─────────────────────────
    Route::get('projects/{project}/sites/new', [SiteController::class, 'showNew'])->name('projects.sites.new');
    Route::get('projects/{project}/sites/new/templates', [TemplateController::class, 'index'])->name('projects.templates.index');
    Route::post('projects/{project}/sites/new/templates/scan', [TemplateController::class, 'scan'])->name('projects.templates.scan');
    Route::get('projects/{project}/sites/new/github', [SiteController::class, 'showGithub'])->name('projects.sites.github');
    Route::post('projects/{project}/sites/new/github/scan', [SiteController::class, 'scanGithub'])->name('projects.sites.github.scan');
    Route::get('projects/{project}/sites/new/upload', [UploadController::class, 'show'])->name('projects.sites.upload');
    Route::post('projects/{project}/sites/new/upload/scan', [UploadController::class, 'scan'])->name('projects.sites.upload.scan');
    Route::get('projects/{project}/sites/new/plan', [SiteController::class, 'showPlan'])->name('projects.sites.plan');
    Route::post('projects/{project}/sites/new/deploy', [SiteController::class, 'deployFromPlan'])->name('projects.sites.deploy-from-plan');

    // ── Project > Sites ─────────────────────────────────────────
    Route::get('projects/{project}/sites/create', [SiteController::class, 'create'])->name('projects.sites.create');
    Route::post('projects/{project}/sites', [SiteController::class, 'store'])->name('projects.sites.store');
    Route::get('projects/{project}/sites/{site}', [SiteController::class, 'show'])->name('projects.sites.show');
    Route::delete('projects/{project}/sites/{site}', [SiteController::class, 'destroy'])->name('projects.sites.destroy');

    Route::post('projects/{project}/sites/{site}/deploy', [DeployController::class, 'deploy'])->middleware('throttle:30,1')->name('projects.sites.deploy');
    Route::get('projects/{project}/sites/{site}/deployments/{deployment}', [DeployController::class, 'show'])->name('projects.deployments.show');
    Route::post('projects/{project}/sites/{site}/deployments/{deployment}/rollback', [DeployController::class, 'rollback'])->name('projects.deployments.rollback');

    Route::put('projects/{project}/sites/{site}/worker/settings', [SiteController::class, 'updateWorkerSettings'])->name('projects.sites.worker.settings');
    Route::post('projects/{project}/sites/{site}/worker/start', [SiteController::class, 'startWorker'])->name('projects.sites.worker.start');
    Route::post('projects/{project}/sites/{site}/worker/stop', [SiteController::class, 'stopWorker'])->name('projects.sites.worker.stop');
    Route::post('projects/{project}/sites/{site}/scheduler/enable', [SiteController::class, 'enableScheduler'])->name('projects.sites.scheduler.enable');
    Route::post('projects/{project}/sites/{site}/scheduler/disable', [SiteController::class, 'disableScheduler'])->name('projects.sites.scheduler.disable');

    Route::get('projects/{project}/sites/{site}/env', [EnvController::class, 'index'])->name('projects.sites.env.index');
    Route::post('projects/{project}/sites/{site}/env', [EnvController::class, 'store'])->name('projects.sites.env.store');
    Route::put('projects/{project}/sites/{site}/env/{environmentVariable}', [EnvController::class, 'update'])->name('projects.sites.env.update');
    Route::delete('projects/{project}/sites/{site}/env/{environmentVariable}', [EnvController::class, 'destroy'])->name('projects.sites.env.destroy');
    Route::post('projects/{project}/sites/{site}/env/bulk', [EnvController::class, 'bulkStore'])->name('projects.sites.env.bulk');

    Route::post('projects/{project}/sites/{site}/provision', [SiteController::class, 'provision'])->name('projects.sites.provision');
    Route::post('projects/{project}/sites/{site}/check-dns', [SiteController::class, 'checkDns'])->name('projects.sites.check-dns');
    Route::post('projects/{project}/sites/{site}/request-ssl', [SiteController::class, 'requestSsl'])->name('projects.sites.request-ssl');

    Route::get('projects/{project}/sites/{site}/settings', [SiteController::class, 'settings'])->name('projects.sites.settings');
    Route::put('projects/{project}/sites/{site}/settings', [SiteController::class, 'updateSettings'])->name('projects.sites.settings.update');

    Route::get('projects/{project}/sites/{site}/domains', [DomainController::class, 'index'])->name('projects.sites.domains.index');
    Route::post('projects/{project}/sites/{site}/domains', [DomainController::class, 'store'])->name('projects.sites.domains.store');
    Route::put('projects/{project}/sites/{site}/domains/{siteDomain}', [DomainController::class, 'update'])->name('projects.sites.domains.update');
    Route::delete('projects/{project}/sites/{site}/domains/{siteDomain}', [DomainController::class, 'destroy'])->name('projects.sites.domains.destroy');
    Route::post('projects/{project}/sites/{site}/domains/{siteDomain}/request-ssl', [DomainController::class, 'requestSsl'])->name('projects.sites.domains.request-ssl');

    Route::get('projects/{project}/sites/{site}/logs', [SiteController::class, 'logs'])->name('projects.sites.logs');
    Route::get('projects/{project}/sites/{site}/logs/tail', [SiteController::class, 'tailLog'])->name('projects.sites.logs.tail');
    Route::get('projects/{project}/sites/{site}/terminal', [SiteController::class, 'terminal'])->name('projects.sites.terminal');
    Route::get('projects/{project}/sites/{site}/file-manager', [SiteController::class, 'files'])->name('projects.sites.files');
    Route::get('projects/{project}/sites/{site}/activity', [ActivityController::class, 'forSite'])->name('projects.sites.activity');
    Route::put('projects/{project}/sites/{site}/repository', [SiteController::class, 'updateRepository'])->name('projects.sites.repository.update');
    Route::post('projects/{project}/sites/{site}/database', [SiteController::class, 'createDatabase'])->middleware('throttle:5,1')->name('projects.sites.database.create');

    // ── Project > Sites > Files ─────────────────────────────────
    Route::get('projects/{project}/sites/{site}/files', [FileController::class, 'list'])->name('projects.sites.files.list');
    Route::get('projects/{project}/sites/{site}/files/read', [FileController::class, 'read'])->name('projects.sites.files.read');
    Route::put('projects/{project}/sites/{site}/files/write', [FileController::class, 'write'])->name('projects.sites.files.write');
    Route::post('projects/{project}/sites/{site}/files/upload', [FileController::class, 'upload'])->name('projects.sites.files.upload');
    Route::delete('projects/{project}/sites/{site}/files', [FileController::class, 'delete'])->name('projects.sites.files.delete');
    Route::post('projects/{project}/sites/{site}/files/directory', [FileController::class, 'createDirectory'])->name('projects.sites.files.directory');
    Route::put('projects/{project}/sites/{site}/files/rename', [FileController::class, 'rename'])->name('projects.sites.files.rename');
    Route::get('projects/{project}/sites/{site}/files/download', [FileController::class, 'download'])->name('projects.sites.files.download');

    Route::get('projects/{project}/sites/{site}/deploy-settings', [DeploySettingsController::class, 'show'])->name('projects.sites.deploy-settings');
    Route::put('projects/{project}/sites/{site}/deploy-settings', [DeploySettingsController::class, 'update'])->name('projects.sites.deploy-settings.update');
    Route::post('projects/{project}/sites/{site}/deploy-settings/regenerate-secret', [DeploySettingsController::class, 'regenerateWebhookSecret'])->name('projects.sites.deploy-settings.regenerate-secret');

    // ── Project > Databases ─────────────────────────────────────
    Route::get('projects/{project}/databases/create', [DatabaseController::class, 'create'])->name('projects.databases.create');
    Route::post('projects/{project}/databases', [DatabaseController::class, 'store'])->name('projects.databases.store');
    Route::get('projects/{project}/databases/{database}', [DatabaseController::class, 'show'])->name('projects.databases.show');
    Route::delete('projects/{project}/databases/{database}', [DatabaseController::class, 'destroy'])->name('projects.databases.destroy');
    Route::post('projects/{project}/databases/{database}/users', [DatabaseController::class, 'storeUser'])->name('projects.databases.users.store');
    Route::delete('projects/{project}/databases/{database}/users/{databaseUser}', [DatabaseController::class, 'destroyUser'])->name('projects.databases.users.destroy');
    Route::post('projects/{project}/databases/{database}/users/{databaseUser}/reset-password', [DatabaseController::class, 'resetPassword'])->name('projects.databases.users.reset-password');
    Route::get('projects/{project}/databases/{database}/credentials', [DatabaseController::class, 'revealCredentials'])->middleware('throttle:10,1')->name('projects.databases.credentials');
    Route::post('projects/{project}/databases/{database}/link-site', [DatabaseController::class, 'linkSite'])->name('projects.databases.link-site');
    Route::delete('projects/{project}/databases/{database}/unlink-site', [DatabaseController::class, 'unlinkSite'])->name('projects.databases.unlink-site');
    Route::post('projects/{project}/databases/{database}/backup', [DatabaseController::class, 'backup'])->name('projects.databases.backup');
    Route::post('projects/{project}/databases/{database}/backups/{databaseBackup}/restore', [DatabaseController::class, 'restore'])->name('projects.databases.backups.restore');
    Route::delete('projects/{project}/databases/{database}/backups/{databaseBackup}', [DatabaseController::class, 'deleteBackup'])->name('projects.databases.backups.destroy');
    Route::get('projects/{project}/databases/{database}/backups/{databaseBackup}/download', [DatabaseController::class, 'downloadBackup'])->name('projects.databases.backups.download');
    Route::put('projects/{project}/databases/{database}/backup-schedule', [DatabaseController::class, 'updateBackupSchedule'])->name('projects.databases.backup-schedule');
    Route::post('projects/{project}/databases/{database}/import', [DatabaseController::class, 'import'])->name('projects.databases.import');
    Route::get('projects/{project}/databases/{database}/import-status', [DatabaseController::class, 'importStatus'])->name('projects.databases.import-status');
    Route::post('projects/{project}/databases/{database}/drop', [DatabaseController::class, 'dropAllTables'])->middleware('throttle:5,1')->name('projects.databases.drop');
    Route::post('projects/{project}/databases/{database}/query', [DatabaseController::class, 'runQuery'])->middleware('throttle:30,1')->name('projects.databases.query');
    Route::get('projects/{project}/databases/{database}/tables', [DatabaseController::class, 'tables'])->name('projects.databases.tables');
    Route::delete('projects/{project}/databases/{database}/tables/{table}', [DatabaseController::class, 'dropTable'])->name('projects.databases.tables.drop');
    Route::get('projects/{project}/databases/{database}/tables/{table}/structure', [DatabaseController::class, 'tableStructure'])->name('projects.databases.tables.structure');

    // ── Infrastructure (Servers) ────────────────────────────────
    Route::get('servers', [ServerController::class, 'index'])->name('servers.index');
    Route::get('servers/create', [ServerController::class, 'create'])->name('servers.create');
    Route::post('servers', [ServerController::class, 'store'])->name('servers.store');
    Route::get('servers/{server}', [ServerController::class, 'show'])->name('servers.show');
    Route::post('servers/{server}/test-connection', [ServerController::class, 'testConnection'])->middleware('throttle:10,1')->name('servers.test-connection');
    Route::post('servers/{server}/bootstrap', [ServerController::class, 'bootstrap'])->middleware('throttle:5,1')->name('servers.bootstrap');
    Route::post('servers/{server}/reboot', [ServerController::class, 'reboot'])->middleware('throttle:5,1')->name('servers.reboot');
    Route::post('servers/{server}/refresh-services', [ServerController::class, 'refreshServices'])->name('servers.refresh-services');
    Route::post('servers/{server}/services/manage', [ServerController::class, 'manageService'])->middleware('throttle:10,1')->name('servers.services.manage');
    Route::get('servers/{server}/terminal', [ServerController::class, 'terminal'])->name('servers.terminal');
    Route::post('servers/{server}/terminal', [ServerController::class, 'executeCommand'])->middleware('throttle:60,1')->name('servers.execute-command');
    Route::delete('servers/{server}', [ServerController::class, 'destroy'])->name('servers.destroy');
    Route::post('servers/{server}/retry-destroy', [ServerController::class, 'retryDestroy'])->middleware('throttle:5,1')->name('servers.retry-destroy');
    Route::get('servers/{server}/metrics', [ServerController::class, 'metrics'])->name('servers.metrics');
    Route::get('servers/{server}/ssl-certificates', [ServerController::class, 'sslCertificates'])->name('servers.ssl-certificates');
    Route::get('servers/{server}/firewall', [ServerController::class, 'firewallRules'])->name('servers.firewall');
    Route::post('servers/{server}/firewall', [ServerController::class, 'addFirewallRule'])->middleware('throttle:10,1')->name('servers.firewall.add');
    Route::delete('servers/{server}/firewall', [ServerController::class, 'deleteFirewallRule'])->middleware('throttle:10,1')->name('servers.firewall.delete');
    Route::post('servers/{server}/firewall/toggle', [ServerController::class, 'toggleFirewall'])->middleware('throttle:5,1')->name('servers.firewall.toggle');

    // ── Infrastructure (Providers) ──────────────────────────────
    Route::get('providers', [ProviderController::class, 'index'])->name('providers.index');
    Route::post('providers', [ProviderController::class, 'store'])->name('providers.store');
    Route::delete('providers/{providerCredential}', [ProviderController::class, 'destroy'])->name('providers.destroy');
    Route::post('providers/create-server', [ProviderController::class, 'createServer'])->middleware('throttle:5,1')->name('providers.create-server');

    // ── Global views ────────────────────────────────────────────
    Route::get('activity', [ActivityController::class, 'index'])->middleware('throttle:60,1')->name('activity.index');

    // ── Notifications ─────────────────────────────────────────
    Route::get('notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::post('notifications/{id}/read', [NotificationController::class, 'markAsRead'])->name('notifications.read');
    Route::post('notifications/read-all', [NotificationController::class, 'markAllAsRead'])->name('notifications.read-all');
    Route::get('ssh-keys', [SshKeyController::class, 'index'])->name('ssh-keys.index');
    Route::get('deployments', [DeployController::class, 'index'])->name('deployments.index');

    // ── Mail ────────────────────────────────────────────────────
    Route::get('mail', [MailController::class, 'index'])->name('mail.index');
    Route::get('mail/domains/create', [MailController::class, 'createDomain'])->name('mail.create-domain');
    Route::post('mail/domains', [MailController::class, 'storeDomain'])->name('mail.store-domain')->middleware('throttle:10,1');
    Route::get('mail/domains/{mailDomain}', [MailController::class, 'showDomain'])->name('mail.show-domain');
    Route::delete('mail/domains/{mailDomain}', [MailController::class, 'destroyDomain'])->name('mail.destroy-domain');
    Route::post('mail/domains/{mailDomain}/verify-dns', [MailController::class, 'verifyDns'])->name('mail.verify-dns');
    Route::post('mail/domains/{mailDomain}/mailboxes', [MailController::class, 'storeMailbox'])->name('mail.store-mailbox')->middleware('throttle:10,1');
    Route::delete('mail/domains/{mailDomain}/mailboxes/{mailbox}', [MailController::class, 'destroyMailbox'])->name('mail.destroy-mailbox');
    Route::post('mail/domains/{mailDomain}/aliases', [MailController::class, 'storeAlias'])->name('mail.store-alias')->middleware('throttle:10,1');
    Route::delete('mail/domains/{mailDomain}/aliases/{mailAlias}', [MailController::class, 'destroyAlias'])->name('mail.destroy-alias');
    Route::post('mail/domains/{mailDomain}/regenerate-dkim', [MailController::class, 'regenerateDkim'])->name('mail.regenerate-dkim')->middleware('throttle:5,1');
    Route::put('mail/domains/{mailDomain}/mail-mode', [MailController::class, 'updateMailMode'])->name('mail.update-mail-mode')->middleware('throttle:5,1');
    Route::post('mail/domains/{mailDomain}/spam-filtering/toggle', [MailController::class, 'toggleSpamFiltering'])->name('mail.toggle-spam-filtering')->middleware('throttle:5,1');
    Route::post('mail/domains/{mailDomain}/webmail/enable', [MailController::class, 'enableWebmail'])->name('mail.enable-webmail')->middleware('throttle:5,1');
    Route::delete('mail/domains/{mailDomain}/webmail/disable', [MailController::class, 'disableWebmail'])->name('mail.disable-webmail')->middleware('throttle:5,1');

    // ── Onboarding ──────────────────────────────────────────────
    Route::get('onboarding', [OnboardingController::class, 'index'])->name('onboarding');
    Route::post('onboarding/server', [OnboardingController::class, 'storeServer'])->name('onboarding.server');
    Route::post('onboarding/site', [OnboardingController::class, 'storeSite'])->name('onboarding.site');
    Route::post('onboarding/skip', [OnboardingController::class, 'skip'])->name('onboarding.skip');
    Route::post('onboarding/complete', [OnboardingController::class, 'complete'])->name('onboarding.complete');

    // ── Source Providers (GitHub OAuth) ──────────────────────────
    Route::get('source-providers', [SourceProviderController::class, 'index'])->name('source-providers.index');
    Route::get('source-providers/connect/{provider}', [SourceProviderController::class, 'redirect'])->name('source-providers.redirect');
    Route::get('source-providers/callback/{provider}', [SourceProviderController::class, 'callback'])->name('source-providers.callback');
    Route::get('source-providers/{sourceProvider}/repositories', [SourceProviderController::class, 'repositories'])->name('source-providers.repositories');
    Route::get('source-providers/{sourceProvider}/repos/{owner}/{repo}/branches', [SourceProviderController::class, 'branches'])->name('source-providers.branches');
    Route::delete('source-providers/{sourceProvider}', [SourceProviderController::class, 'destroy'])->name('source-providers.destroy');
});

Route::post('api/webhooks/github/{site}', [WebhookController::class, 'github'])
    ->withoutMiddleware(VerifyCsrfToken::class)
    ->middleware('throttle:60,1')
    ->name('webhooks.github');

require __DIR__.'/settings.php';
