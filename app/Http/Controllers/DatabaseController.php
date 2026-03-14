<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use Throwable;
use App\Http\Requests\StoreDatabaseRequest;
use App\Jobs\BackupDatabase;
use App\Jobs\CreateDatabaseJob;
use App\Jobs\RestoreDatabase;
use App\Models\Database;
use App\Models\DatabaseBackup;
use App\Models\DatabaseUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Inertia\Inertia;
use Inertia\Response;
use phpseclib3\Crypt\PublicKeyLoader;
use phpseclib3\Net\SSH2;

final class DatabaseController extends Controller
{
    public function index(Request $request): Response
    {
        return Inertia::render('databases/index', [
            'databases' => $request->user()->databases()->with('server')->latest()->get(),
        ]);
    }

    public function create(Request $request): Response
    {
        return Inertia::render('databases/create', [
            'servers' => $request->user()->servers()->latest()->get(),
        ]);
    }

    public function store(StoreDatabaseRequest $request): RedirectResponse
    {
        $database = $request->user()->databases()->create(
            array_merge($request->validated(), ['status' => 'pending'])
        );

        CreateDatabaseJob::dispatch($database);

        return to_route('databases.index');
    }

    public function show(Database $database): Response
    {
        return Inertia::render('databases/show', [
            'database' => $database->load(['server', 'databaseUsers', 'backups']),
            'sites' => $database->user->sites()->get(['id', 'domain']),
        ]);
    }

    public function destroy(Database $database): RedirectResponse
    {
        $database->delete();

        return to_route('databases.index');
    }

    public function storeUser(Request $request, Database $database): RedirectResponse
    {
        $validated = $request->validate([
            'username' => ['required', 'string', 'max:255', 'regex:/^[a-zA-Z][a-zA-Z0-9_]*$/'],
            'password' => ['required', 'string', 'min:8'],
        ]);

        $dbUser = $database->databaseUsers()->create([
            'username' => $validated['username'],
            'password_encrypted' => Crypt::encryptString($validated['password']),
        ]);

        $this->sshCreateUser($database, $validated['username'], $validated['password']);

        return back()->with('flash', ['message' => "User '{$dbUser->username}' created."]);
    }

    public function destroyUser(Database $database, DatabaseUser $databaseUser): RedirectResponse
    {
        $this->sshDropUser($database, $databaseUser->username);

        $databaseUser->delete();

        return back()->with('flash', ['message' => 'User deleted.']);
    }

    public function resetPassword(Request $request, Database $database, DatabaseUser $databaseUser): RedirectResponse
    {
        $validated = $request->validate([
            'password' => ['required', 'string', 'min:8'],
        ]);

        $databaseUser->update([
            'password_encrypted' => Crypt::encryptString($validated['password']),
        ]);

        $this->sshChangePassword($database, $databaseUser->username, $validated['password']);

        return back()->with('flash', ['message' => 'Password updated.']);
    }

    public function linkSite(Request $request, Database $database): RedirectResponse
    {
        $validated = $request->validate([
            'site_id' => ['required', 'exists:sites,id'],
        ]);

        $site = $database->user->sites()->findOrFail($validated['site_id']);
        $server = $database->server;
        $firstUser = $database->databaseUsers()->first();

        $envVars = [
            'DB_CONNECTION' => $database->type === 'mysql' ? 'mysql' : 'pgsql',
            'DB_HOST' => $server->ip,
            'DB_PORT' => $database->type === 'mysql' ? '3306' : '5432',
            'DB_DATABASE' => $database->name,
            'DB_USERNAME' => $firstUser?->username ?? '',
            'DB_PASSWORD' => $firstUser ? Crypt::decryptString($firstUser->password_encrypted) : '',
        ];

        foreach ($envVars as $key => $value) {
            $site->environmentVariables()->updateOrCreate(
                ['key' => $key],
                ['value_encrypted' => Crypt::encryptString($value)]
            );
        }

        return back()->with('flash', ['message' => "Database linked to {$site->domain}."]);
    }

    public function backup(Database $database): RedirectResponse
    {
        $backup = $database->backups()->create([
            'status' => 'pending',
        ]);

        BackupDatabase::dispatch($backup);

        return back()->with('flash', ['message' => 'Backup has been queued.']);
    }

    public function restore(Database $database, DatabaseBackup $databaseBackup): RedirectResponse
    {
        RestoreDatabase::dispatch($databaseBackup);

        return back()->with('flash', ['message' => 'Restore has been queued.']);
    }

    private function connectSsh(Database $database): ?SSH2
    {
        $server = $database->server;
        $sshKey = $server->sshKey;

        if (! $sshKey) {
            return null;
        }

        try {
            $privateKey = PublicKeyLoader::load(
                Crypt::decryptString($sshKey->private_key_encrypted)
            );

            $ssh = new SSH2($server->ip, $server->ssh_port);
            $ssh->setTimeout(30);

            if (! $ssh->login($server->ssh_user, $privateKey)) {
                return null;
            }

            return $ssh;
        } catch (Throwable) {
            return null;
        }
    }

    private function sshCreateUser(Database $database, string $username, string $password): void
    {
        $ssh = $this->connectSsh($database);

        if (! $ssh) {
            return;
        }

        $name = preg_replace('/[^a-zA-Z0-9_]/', '', $database->name);
        $safeUser = preg_replace('/[^a-zA-Z0-9_]/', '', $username);
        $safePass = addslashes($password);

        if ($database->type === 'mysql') {
            $ssh->exec("mysql -e \"CREATE USER IF NOT EXISTS '{$safeUser}'@'%' IDENTIFIED BY '{$safePass}'\"");
            $ssh->exec("mysql -e \"GRANT ALL PRIVILEGES ON \`{$name}\`.* TO '{$safeUser}'@'%'\"");
            $ssh->exec('mysql -e "FLUSH PRIVILEGES"');
        } else {
            $ssh->exec("sudo -u postgres psql -c \"CREATE USER {$safeUser} WITH PASSWORD '{$safePass}'\"");
            $ssh->exec("sudo -u postgres psql -c \"GRANT ALL PRIVILEGES ON DATABASE {$name} TO {$safeUser}\"");
        }

        $ssh->disconnect();
    }

    private function sshDropUser(Database $database, string $username): void
    {
        $ssh = $this->connectSsh($database);

        if (! $ssh) {
            return;
        }

        $safeUser = preg_replace('/[^a-zA-Z0-9_]/', '', $username);

        if ($database->type === 'mysql') {
            $ssh->exec("mysql -e \"DROP USER IF EXISTS '{$safeUser}'@'%'\"");
        } else {
            $ssh->exec("sudo -u postgres psql -c \"DROP USER IF EXISTS {$safeUser}\"");
        }

        $ssh->disconnect();
    }

    private function sshChangePassword(Database $database, string $username, string $password): void
    {
        $ssh = $this->connectSsh($database);

        if (! $ssh) {
            return;
        }

        $safeUser = preg_replace('/[^a-zA-Z0-9_]/', '', $username);
        $safePass = addslashes($password);

        if ($database->type === 'mysql') {
            $ssh->exec("mysql -e \"ALTER USER '{$safeUser}'@'%' IDENTIFIED BY '{$safePass}'\"");
        } else {
            $ssh->exec("sudo -u postgres psql -c \"ALTER USER {$safeUser} WITH PASSWORD '{$safePass}'\"");
        }

        $ssh->disconnect();
    }
}
