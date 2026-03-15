<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\CreateDatabaseUser;
use App\Actions\LinkDatabaseToSite;
use App\Actions\LogActivity;
use App\Actions\UnlinkDatabaseFromSite;
use App\Http\Requests\StoreDatabaseRequest;
use App\Jobs\BackupDatabase;
use App\Jobs\CreateDatabaseJob;
use App\Jobs\RestoreDatabase;
use App\Models\Database;
use App\Models\DatabaseBackup;
use App\Models\DatabaseUser;
use App\Models\Project;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Inertia\Inertia;
use Inertia\Response;
use phpseclib3\Crypt\PublicKeyLoader;
use phpseclib3\Net\SSH2;
use Throwable;

final class DatabaseController extends Controller
{
    public function create(Request $request, Project $project): Response
    {
        $this->authorize('view', $project);

        return Inertia::render('projects/databases/create', [
            'project' => $project,
            'servers' => $request->user()->servers()->latest()->get(),
        ]);
    }

    public function store(StoreDatabaseRequest $request, Project $project): RedirectResponse
    {
        $this->authorize('update', $project);

        $database = $request->user()->databases()->create(
            array_merge($request->validated(), [
                'project_id' => $project->id,
                'status' => 'pending',
            ])
        );

        CreateDatabaseJob::dispatch($database);

        return to_route('projects.show', $project);
    }

    public function show(Project $project, Database $database): Response
    {
        $this->authorize('view', $database);

        $database->load(['server', 'databaseUsers', 'backups', 'linkedSite']);

        // Connection info without sensitive fields — password fetched on-demand via revealCredentials()
        $connectionInfo = null;
        $firstUser = $database->databaseUsers->first();

        if ($firstUser && $database->server) {
            $host = $database->server->ip;
            $port = $database->type === 'mysql' ? '3306' : '5432';

            $connectionInfo = [
                'host' => $host,
                'port' => $port,
                'database' => $database->name,
                'username' => $firstUser->username,
            ];
        }

        return Inertia::render('projects/databases/show', [
            'project' => $project,
            'database' => $database,
            'connectionInfo' => $connectionInfo,
            'sites' => $database->user->sites()->where('project_id', $project->id)->get(['id', 'domain', 'server_id', 'ssl_status']),
        ]);
    }

    public function revealCredentials(Project $project, Database $database): JsonResponse
    {
        $this->authorize('view', $database);

        $firstUser = $database->databaseUsers()->first();

        if (! $firstUser || ! $database->server) {
            return response()->json(['error' => 'No credentials available.'], 404);
        }

        $host = $database->server->ip;
        $port = $database->type === 'mysql' ? '3306' : '5432';
        $password = Crypt::decryptString($firstUser->password_encrypted);
        $driver = $database->type === 'mysql' ? 'mysql' : 'postgresql';
        $laravelDriver = $database->type === 'mysql' ? 'mysql' : 'pgsql';

        return response()->json([
            'password' => $password,
            'connection_string' => "{$driver}://{$firstUser->username}:{$password}@{$host}:{$port}/{$database->name}",
            'laravel_env' => "DB_CONNECTION={$laravelDriver}\nDB_HOST={$host}\nDB_PORT={$port}\nDB_DATABASE={$database->name}\nDB_USERNAME={$firstUser->username}\nDB_PASSWORD={$password}",
            'database_url' => "{$driver}://{$firstUser->username}:{$password}@{$host}:{$port}/{$database->name}",
        ]);
    }

    public function destroy(Project $project, Database $database): RedirectResponse
    {
        $this->authorize('delete', $database);

        $database->delete();

        return to_route('projects.show', $project);
    }

    public function storeUser(Request $request, Project $project, Database $database): RedirectResponse
    {
        $this->authorize('update', $database);

        $validated = $request->validate([
            'username' => ['required', 'string', 'max:255', 'regex:/^[a-zA-Z][a-zA-Z0-9_]*$/'],
            'password' => ['required', 'string', 'min:8'],
        ]);

        $dbUser = app(CreateDatabaseUser::class)->handle($database, $validated['username'], $validated['password']);

        return back()->with('flash', ['message' => "User '{$validated['username']}' created."]);
    }

    public function destroyUser(Project $project, Database $database, DatabaseUser $databaseUser): RedirectResponse
    {
        $this->authorize('update', $database);

        abort_unless($databaseUser->database_id === $database->id, 404);

        $this->sshDropUser($database, $databaseUser->username);

        $databaseUser->delete();

        return back()->with('flash', ['message' => 'User deleted.']);
    }

    public function resetPassword(Request $request, Project $project, Database $database, DatabaseUser $databaseUser): RedirectResponse
    {
        $this->authorize('update', $database);

        abort_unless($databaseUser->database_id === $database->id, 404);

        $validated = $request->validate([
            'password' => ['required', 'string', 'min:8'],
        ]);

        $databaseUser->update([
            'password_encrypted' => Crypt::encryptString($validated['password']),
        ]);

        $this->sshChangePassword($database, $databaseUser->username, $validated['password']);

        LogActivity::log('database_user.password_reset', $databaseUser, ['username' => $databaseUser->username]);

        return back()->with('flash', ['message' => 'Password updated.']);
    }

    public function linkSite(Request $request, Project $project, Database $database): RedirectResponse
    {
        $this->authorize('update', $database);

        $validated = $request->validate([
            'site_id' => ['required', 'exists:sites,id'],
        ]);

        $site = $database->user->sites()->findOrFail($validated['site_id']);

        /** @var DatabaseUser|null $firstUser */
        $firstUser = $database->databaseUsers()->first();

        if (! $firstUser) {
            return back()->with('flash', ['message' => 'No database user found. Create a user first.']);
        }

        app(LinkDatabaseToSite::class)->handle($database, $site, $firstUser);

        LogActivity::log('database.linked_to_site', $database, ['name' => $database->name, 'site' => $site->domain]);

        return back()->with('flash', ['message' => "Database linked to {$site->domain}."]);
    }

    public function unlinkSite(Project $project, Database $database): RedirectResponse
    {
        $this->authorize('update', $database);

        LogActivity::log('database.unlinked_from_site', $database, ['name' => $database->name]);

        app(UnlinkDatabaseFromSite::class)->handle($database);

        return back()->with('flash', ['message' => 'Database unlinked.']);
    }

    public function backup(Project $project, Database $database): RedirectResponse
    {
        $this->authorize('update', $database);

        $backup = $database->backups()->create([
            'status' => 'pending',
        ]);

        LogActivity::log('database.backup_started', $database, ['name' => $database->name]);

        BackupDatabase::dispatch($backup);

        return back()->with('flash', ['message' => 'Backup has been queued.']);
    }

    public function restore(Project $project, Database $database, DatabaseBackup $databaseBackup): RedirectResponse
    {
        $this->authorize('update', $database);

        abort_unless($databaseBackup->database_id === $database->id, 404);

        LogActivity::log('database.restore_started', $database, ['name' => $database->name]);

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

    private function sshDropUser(Database $database, string $username): void
    {
        $ssh = $this->connectSsh($database);

        if (! $ssh) {
            return;
        }

        $safeUser = preg_replace('/[^a-zA-Z0-9_]/', '', $username);

        if ($database->type === 'mysql') {
            $ssh->exec('mysql -e '.escapeshellarg("DROP USER IF EXISTS '{$safeUser}'@'%'"));
        } else {
            $ssh->exec('sudo -u postgres psql -c '.escapeshellarg("DROP USER IF EXISTS {$safeUser}"));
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
        $sqlSafePassword = str_replace("'", "''", $password);

        if ($database->type === 'mysql') {
            $ssh->exec('MYSQL_PWD='.escapeshellarg($password).' mysql -e '.escapeshellarg("ALTER USER '{$safeUser}'@'%' IDENTIFIED BY '{$sqlSafePassword}'"));
        } else {
            $ssh->exec('PGPASSWORD='.escapeshellarg($password).' sudo -u postgres psql -c '.escapeshellarg("ALTER USER {$safeUser} WITH PASSWORD '{$sqlSafePassword}'"));
        }

        $ssh->disconnect();
    }
}
