<?php

declare(strict_types=1);

use App\Http\Controllers\ActivityController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\OnboardingController;
use App\Http\Controllers\DatabaseController;
use App\Http\Controllers\DeployController;
use App\Http\Controllers\DeploySettingsController;
use App\Http\Controllers\DomainController;
use App\Http\Controllers\EnvController;
use App\Http\Controllers\MailController;
use App\Http\Controllers\ProviderController;
use App\Http\Controllers\ServerController;
use App\Http\Controllers\SiteController;
use App\Http\Controllers\SshKeyController;
use App\Http\Controllers\WebhookController;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Support\Facades\Route;
use Laravel\Fortify\Features;

Route::inertia('/', 'welcome', [
    'canRegister' => Features::enabled(Features::registration()),
])->name('home');

Route::middleware(['auth', 'verified'])->scopeBindings()->group(function () {
    Route::get('dashboard', [DashboardController::class, 'index'])->name('dashboard');

    Route::get('servers', [ServerController::class, 'index'])->name('servers.index');
    Route::get('servers/create', [ServerController::class, 'create'])->name('servers.create');
    Route::post('servers', [ServerController::class, 'store'])->name('servers.store');
    Route::get('servers/{server}', [ServerController::class, 'show'])->name('servers.show');
    Route::post('servers/{server}/test-connection', [ServerController::class, 'testConnection'])->middleware('throttle:10,1')->name('servers.test-connection');
    Route::post('servers/{server}/bootstrap', [ServerController::class, 'bootstrap'])->middleware('throttle:5,1')->name('servers.bootstrap');
    Route::post('servers/{server}/refresh-services', [ServerController::class, 'refreshServices'])->name('servers.refresh-services');
    Route::delete('servers/{server}', [ServerController::class, 'destroy'])->name('servers.destroy');

    Route::get('sites', [SiteController::class, 'index'])->name('sites.index');
    Route::get('sites/create', [SiteController::class, 'create'])->name('sites.create');
    Route::post('sites', [SiteController::class, 'store'])->name('sites.store');
    Route::get('sites/{site}', [SiteController::class, 'show'])->name('sites.show');
    Route::delete('sites/{site}', [SiteController::class, 'destroy'])->name('sites.destroy');

    Route::post('sites/{site}/deploy', [DeployController::class, 'deploy'])->middleware('throttle:30,1')->name('sites.deploy');
    Route::get('sites/{site}/deployments/{deployment}', [DeployController::class, 'show'])->name('deployments.show');
    Route::post('sites/{site}/deployments/{deployment}/rollback', [DeployController::class, 'rollback'])->name('deployments.rollback');

    Route::post('sites/{site}/worker/start', [SiteController::class, 'startWorker'])->name('sites.worker.start');
    Route::post('sites/{site}/worker/stop', [SiteController::class, 'stopWorker'])->name('sites.worker.stop');
    Route::post('sites/{site}/scheduler/enable', [SiteController::class, 'enableScheduler'])->name('sites.scheduler.enable');
    Route::post('sites/{site}/scheduler/disable', [SiteController::class, 'disableScheduler'])->name('sites.scheduler.disable');

    Route::get('sites/{site}/env', [EnvController::class, 'index'])->name('sites.env.index');
    Route::post('sites/{site}/env', [EnvController::class, 'store'])->name('sites.env.store');
    Route::put('sites/{site}/env/{environmentVariable}', [EnvController::class, 'update'])->name('sites.env.update');
    Route::delete('sites/{site}/env/{environmentVariable}', [EnvController::class, 'destroy'])->name('sites.env.destroy');

    Route::post('sites/{site}/provision', [SiteController::class, 'provision'])->name('sites.provision');
    Route::post('sites/{site}/check-dns', [SiteController::class, 'checkDns'])->name('sites.check-dns');
    Route::post('sites/{site}/request-ssl', [SiteController::class, 'requestSsl'])->name('sites.request-ssl');

    Route::get('sites/{site}/settings', [SiteController::class, 'settings'])->name('sites.settings');
    Route::put('sites/{site}/settings', [SiteController::class, 'updateSettings'])->name('sites.settings.update');

    Route::get('sites/{site}/domains', [DomainController::class, 'index'])->name('sites.domains.index');
    Route::post('sites/{site}/domains', [DomainController::class, 'store'])->name('sites.domains.store');
    Route::put('sites/{site}/domains/{siteDomain}', [DomainController::class, 'update'])->name('sites.domains.update');
    Route::delete('sites/{site}/domains/{siteDomain}', [DomainController::class, 'destroy'])->name('sites.domains.destroy');

    Route::post('sites/{site}/env/bulk', [EnvController::class, 'bulkStore'])->name('sites.env.bulk');

    Route::get('servers/{server}/metrics', [ServerController::class, 'metrics'])->name('servers.metrics');

    Route::get('databases', [DatabaseController::class, 'index'])->name('databases.index');
    Route::get('databases/create', [DatabaseController::class, 'create'])->name('databases.create');
    Route::post('databases', [DatabaseController::class, 'store'])->name('databases.store');
    Route::get('databases/{database}', [DatabaseController::class, 'show'])->name('databases.show');
    Route::delete('databases/{database}', [DatabaseController::class, 'destroy'])->name('databases.destroy');
    Route::post('databases/{database}/users', [DatabaseController::class, 'storeUser'])->name('databases.users.store');
    Route::delete('databases/{database}/users/{databaseUser}', [DatabaseController::class, 'destroyUser'])->name('databases.users.destroy');
    Route::post('databases/{database}/users/{databaseUser}/reset-password', [DatabaseController::class, 'resetPassword'])->name('databases.users.reset-password');
    Route::post('databases/{database}/link-site', [DatabaseController::class, 'linkSite'])->name('databases.link-site');
    Route::post('databases/{database}/backup', [DatabaseController::class, 'backup'])->name('databases.backup');
    Route::post('databases/{database}/backups/{databaseBackup}/restore', [DatabaseController::class, 'restore'])->name('databases.backups.restore');

    Route::get('providers', [ProviderController::class, 'index'])->name('providers.index');
    Route::post('providers', [ProviderController::class, 'store'])->name('providers.store');
    Route::delete('providers/{providerCredential}', [ProviderController::class, 'destroy'])->name('providers.destroy');
    Route::post('providers/create-server', [ProviderController::class, 'createServer'])->middleware('throttle:5,1')->name('providers.create-server');

    Route::get('activity', [ActivityController::class, 'index'])->name('activity.index');
    Route::get('ssh-keys', [SshKeyController::class, 'index'])->name('ssh-keys.index');
    Route::get('deployments', [DeployController::class, 'index'])->name('deployments.index');

    Route::get('mail', [MailController::class, 'index'])->name('mail.index');
    Route::get('mail/domains/create', [MailController::class, 'createDomain'])->name('mail.create-domain');
    Route::post('mail/domains', [MailController::class, 'storeDomain'])->name('mail.store-domain');
    Route::get('mail/domains/{mailDomain}', [MailController::class, 'showDomain'])->name('mail.show-domain');
    Route::delete('mail/domains/{mailDomain}', [MailController::class, 'destroyDomain'])->name('mail.destroy-domain');
    Route::post('mail/domains/{mailDomain}/verify-dns', [MailController::class, 'verifyDns'])->name('mail.verify-dns');
    Route::post('mail/domains/{mailDomain}/mailboxes', [MailController::class, 'storeMailbox'])->name('mail.store-mailbox');
    Route::delete('mail/domains/{mailDomain}/mailboxes/{mailbox}', [MailController::class, 'destroyMailbox'])->name('mail.destroy-mailbox');
    Route::post('mail/domains/{mailDomain}/aliases', [MailController::class, 'storeAlias'])->name('mail.store-alias');
    Route::delete('mail/domains/{mailDomain}/aliases/{mailAlias}', [MailController::class, 'destroyAlias'])->name('mail.destroy-alias');

    Route::put('sites/{site}/repository', [SiteController::class, 'updateRepository'])->name('sites.repository.update');

    Route::get('sites/{site}/deploy-settings', [DeploySettingsController::class, 'show'])->name('sites.deploy-settings');
    Route::put('sites/{site}/deploy-settings', [DeploySettingsController::class, 'update'])->name('sites.deploy-settings.update');
    Route::post('sites/{site}/deploy-settings/regenerate-secret', [DeploySettingsController::class, 'regenerateWebhookSecret'])->name('sites.deploy-settings.regenerate-secret');

    Route::get('onboarding', [OnboardingController::class, 'index'])->name('onboarding');
    Route::post('onboarding/server', [OnboardingController::class, 'storeServer'])->name('onboarding.server');
    Route::post('onboarding/site', [OnboardingController::class, 'storeSite'])->name('onboarding.site');
    Route::post('onboarding/complete', [OnboardingController::class, 'complete'])->name('onboarding.complete');
});

Route::post('api/webhooks/github/{site}', [WebhookController::class, 'github'])
    ->withoutMiddleware(VerifyCsrfToken::class)
    ->middleware('throttle:60,1')
    ->name('webhooks.github');

require __DIR__.'/settings.php';
