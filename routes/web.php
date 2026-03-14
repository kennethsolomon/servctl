<?php

use App\Http\Controllers\ActivityController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DatabaseController;
use App\Http\Controllers\DeployController;
use App\Http\Controllers\EnvController;
use App\Http\Controllers\MailController;
use App\Http\Controllers\ProviderController;
use App\Http\Controllers\ServerController;
use App\Http\Controllers\SiteController;
use App\Http\Controllers\SshKeyController;
use Illuminate\Support\Facades\Route;
use Laravel\Fortify\Features;

Route::inertia('/', 'welcome', [
    'canRegister' => Features::enabled(Features::registration()),
])->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('dashboard', [DashboardController::class, 'index'])->name('dashboard');

    Route::get('servers', [ServerController::class, 'index'])->name('servers.index');
    Route::get('servers/create', [ServerController::class, 'create'])->name('servers.create');
    Route::post('servers', [ServerController::class, 'store'])->name('servers.store');
    Route::get('servers/{server}', [ServerController::class, 'show'])->name('servers.show');
    Route::post('servers/{server}/test-connection', [ServerController::class, 'testConnection'])->name('servers.test-connection');
    Route::post('servers/{server}/bootstrap', [ServerController::class, 'bootstrap'])->name('servers.bootstrap');
    Route::delete('servers/{server}', [ServerController::class, 'destroy'])->name('servers.destroy');

    Route::get('sites', [SiteController::class, 'index'])->name('sites.index');
    Route::get('sites/create', [SiteController::class, 'create'])->name('sites.create');
    Route::post('sites', [SiteController::class, 'store'])->name('sites.store');
    Route::get('sites/{site}', [SiteController::class, 'show'])->name('sites.show');
    Route::delete('sites/{site}', [SiteController::class, 'destroy'])->name('sites.destroy');

    Route::post('sites/{site}/deploy', [DeployController::class, 'deploy'])->name('sites.deploy');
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

    Route::get('servers/{server}/metrics', [ServerController::class, 'metrics'])->name('servers.metrics');

    Route::get('databases', [DatabaseController::class, 'index'])->name('databases.index');
    Route::get('databases/create', [DatabaseController::class, 'create'])->name('databases.create');
    Route::post('databases', [DatabaseController::class, 'store'])->name('databases.store');
    Route::delete('databases/{database}', [DatabaseController::class, 'destroy'])->name('databases.destroy');

    Route::get('providers', [ProviderController::class, 'index'])->name('providers.index');
    Route::post('providers', [ProviderController::class, 'store'])->name('providers.store');
    Route::delete('providers/{providerCredential}', [ProviderController::class, 'destroy'])->name('providers.destroy');
    Route::post('providers/create-server', [ProviderController::class, 'createServer'])->name('providers.create-server');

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
});

require __DIR__.'/settings.php';
