<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\CreateDatabaseUser;
use App\Actions\LinkDatabaseToSite;
use App\Actions\LogActivity;
use App\Actions\UnlinkDatabaseFromSite;
use App\Http\Requests\ImportDatabaseRequest;
use App\Http\Requests\StoreDatabaseRequest;
use App\Jobs\BackupDatabase;
use App\Jobs\CreateDatabaseJob;
use App\Jobs\ImportDatabase;
use App\Jobs\RestoreDatabase;
use App\Models\Database;
use App\Models\DatabaseBackup;
use App\Models\DatabaseUser;
use App\Models\Project;
use App\Models\Server;
use App\Services\SshService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Inertia\Inertia;
use Inertia\Response;
use phpseclib3\Net\SSH2;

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

    public function deleteBackup(Project $project, Database $database, DatabaseBackup $databaseBackup): RedirectResponse
    {
        $this->authorize('update', $database);

        abort_unless($databaseBackup->database_id === $database->id, 404);

        /** @var \App\Models\Server|null $server */
        $server = $database->server;

        if ($databaseBackup->filename !== null && $server) {
            $ssh = app(SshService::class)->connectToServer($server, 15);

            if ($ssh) {
                $safeFilename = escapeshellarg($databaseBackup->filename);
                $ssh->exec("rm -f /home/backups/{$safeFilename}");
                $ssh->disconnect();
            }
        }

        $databaseBackup->delete();

        return back()->with('flash', ['message' => 'Backup deleted.']);
    }

    public function downloadBackup(Project $project, Database $database, DatabaseBackup $databaseBackup): \Symfony\Component\HttpFoundation\StreamedResponse|RedirectResponse
    {
        $this->authorize('view', $database);

        abort_unless($databaseBackup->database_id === $database->id, 404);

        if ($databaseBackup->status !== 'completed' || $databaseBackup->filename === null) {
            return back()->with('flash', ['message' => 'Backup is not available for download.']);
        }

        /** @var \App\Models\Server $dbServer */
        $dbServer = $database->server;
        $sftp = app(SshService::class)->connectSftp($dbServer);

        if (! $sftp) {
            return back()->with('flash', ['message' => 'Could not connect to server.']);
        }

        $remotePath = "/home/backups/{$databaseBackup->filename}";
        $content = $sftp->get($remotePath);
        $sftp->disconnect();

        if ($content === false || $content === '') {
            return back()->with('flash', ['message' => 'Backup file not found on server.']);
        }

        $filename = $databaseBackup->filename;

        return response()->streamDownload(function () use ($content): void {
            echo $content;
        }, $filename, [
            'Content-Type' => 'application/gzip',
        ]);
    }

    public function import(ImportDatabaseRequest $request, Project $project, Database $database): JsonResponse|RedirectResponse
    {
        $this->authorize('update', $database);

        /** @var \Illuminate\Http\UploadedFile $file */
        $file = $request->file('file');
        $tempPath = $file->store('imports', 'local');

        if (! $tempPath) {
            if ($request->wantsJson()) {
                return response()->json(['error' => 'Failed to store uploaded file.'], 500);
            }

            return back()->with('flash', ['message' => 'Failed to store uploaded file.']);
        }

        $fullPath = storage_path('app/private/'.$tempPath);

        $dropExisting = filter_var($request->input('drop_existing', false), FILTER_VALIDATE_BOOLEAN);

        ImportDatabase::dispatch($database, $fullPath, $file->getClientOriginalName(), $dropExisting);

        LogActivity::log('database.import_started', $database, ['name' => $database->name, 'drop_existing' => $dropExisting]);

        if ($request->wantsJson()) {
            return response()->json(['message' => 'Import has been queued.']);
        }

        return back()->with('flash', ['message' => 'Import has been queued.']);
    }

    public function importStatus(Project $project, Database $database): JsonResponse
    {
        $this->authorize('view', $database);

        $progress = cache()->get("import-progress-{$database->id}");

        if (! $progress) {
            return response()->json(['percent' => 0, 'stage' => 'Waiting...', 'status' => 'pending']);
        }

        return response()->json($progress);
    }

    public function updateBackupSchedule(Request $request, Project $project, Database $database): RedirectResponse
    {
        $this->authorize('update', $database);

        $validated = $request->validate([
            'backup_frequency' => ['required', 'in:none,daily,weekly'],
            'backup_retention_days' => ['required', 'integer', 'min:1', 'max:365'],
        ]);

        $database->update($validated);

        return back()->with('flash', ['message' => 'Backup schedule updated.']);
    }

    public function dropAllTables(Project $project, Database $database): RedirectResponse
    {
        $this->authorize('update', $database);

        $ssh = $this->connectSsh($database);

        if (! $ssh) {
            return back()->with('flash', ['message' => 'Could not connect to server.']);
        }

        $name = (string) preg_replace('/[^a-zA-Z0-9_]/', '', (string) $database->name);
        $safeName = escapeshellarg($name);

        if ($database->type === 'mysql') {
            $ssh->exec("mysql -e ".escapeshellarg("DROP DATABASE `{$name}`; CREATE DATABASE `{$name}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"));
        } else {
            $ssh->exec("sudo -u postgres psql -c ".escapeshellarg("DROP SCHEMA public CASCADE; CREATE SCHEMA public;")." {$safeName}");
        }

        $ssh->disconnect();

        LogActivity::log('database.dropped', $database, ['name' => $database->name]);

        return back()->with('flash', ['message' => 'Database has been reset.']);
    }

    public function runQuery(Request $request, Project $project, Database $database): JsonResponse
    {
        $this->authorize('update', $database);

        $validated = $request->validate([
            'query' => ['required', 'string', 'max:10000'],
        ]);

        LogActivity::log('database.query_executed', $database, [
            'name' => $database->name,
            'query' => mb_substr($validated['query'], 0, 200),
        ]);

        $ssh = $this->connectSsh($database);

        if (! $ssh) {
            return response()->json(['error' => 'Could not connect to server.'], 503);
        }

        $name = (string) preg_replace('/[^a-zA-Z0-9_]/', '', (string) $database->name);
        $safeName = escapeshellarg($name);
        $safeQuery = escapeshellarg($validated['query']);

        $start = microtime(true);

        if ($database->type === 'mysql') {
            $output = (string) $ssh->exec("mysql {$safeName} -e {$safeQuery} -B --column-names 2>&1 | head -n 1001");
        } else {
            $output = (string) $ssh->exec("sudo -u postgres psql {$safeName} -A -F'\t' -c {$safeQuery} 2>&1 | head -n 1001");
        }

        $elapsed = round(microtime(true) - $start, 3);
        $exitStatus = $ssh->getExitStatus();
        $ssh->disconnect();

        if ($exitStatus !== 0 && $exitStatus !== false) {
            return response()->json(['error' => trim($output)], 422);
        }

        return $this->parseQueryOutput($output, $elapsed, $database->type);
    }

    public function tables(Project $project, Database $database): JsonResponse
    {
        $this->authorize('view', $database);

        $ssh = $this->connectSsh($database);

        if (! $ssh) {
            return response()->json(['error' => 'Could not connect to server.'], 503);
        }

        $name = (string) preg_replace('/[^a-zA-Z0-9_]/', '', (string) $database->name);
        $safeName = escapeshellarg($name);

        if ($database->type === 'mysql') {
            $output = (string) $ssh->exec("mysql {$safeName} -e 'SHOW TABLE STATUS' -B --column-names 2>&1");
        } else {
            $output = (string) $ssh->exec("sudo -u postgres psql {$safeName} -A -F'|' -c \"SELECT tablename AS name, n_live_tup AS rows FROM pg_stat_user_tables ORDER BY tablename\" 2>&1");
        }

        $ssh->disconnect();

        return $this->parseTablesOutput($output, $database->type);
    }

    public function dropTable(Project $project, Database $database, string $table): JsonResponse
    {
        $this->authorize('update', $database);

        if (! preg_match('/^[a-zA-Z_][a-zA-Z0-9_]*$/', $table)) {
            return response()->json(['error' => 'Invalid table name.'], 422);
        }

        $ssh = $this->connectSsh($database);

        if (! $ssh) {
            return response()->json(['error' => 'Could not connect to server.'], 503);
        }

        $name = (string) preg_replace('/[^a-zA-Z0-9_]/', '', (string) $database->name);
        $safeName = escapeshellarg($name);

        if ($database->type === 'mysql') {
            $ssh->exec("mysql {$safeName} -e ".escapeshellarg("DROP TABLE IF EXISTS `{$table}`")." 2>&1");
        } else {
            $ssh->exec("sudo -u postgres psql {$safeName} -c ".escapeshellarg("DROP TABLE IF EXISTS \"{$table}\" CASCADE")." 2>&1");
        }

        $ssh->disconnect();

        LogActivity::log('database.table_dropped', $database, ['name' => $database->name, 'table' => $table]);

        return response()->json(['message' => "Table '{$table}' dropped."]);
    }

    public function tableStructure(Project $project, Database $database, string $table): JsonResponse
    {
        $this->authorize('view', $database);

        if (! preg_match('/^[a-zA-Z_][a-zA-Z0-9_]*$/', $table)) {
            return response()->json(['error' => 'Invalid table name.'], 422);
        }

        $ssh = $this->connectSsh($database);

        if (! $ssh) {
            return response()->json(['error' => 'Could not connect to server.'], 503);
        }

        $name = (string) preg_replace('/[^a-zA-Z0-9_]/', '', (string) $database->name);
        $safeName = escapeshellarg($name);
        $safeTable = escapeshellarg($table);

        if ($database->type === 'mysql') {
            $output = (string) $ssh->exec("mysql {$safeName} -e ".escapeshellarg("DESCRIBE {$table}")." -B --column-names 2>&1");
        } else {
            $query = "SELECT column_name, data_type, is_nullable, column_default FROM information_schema.columns WHERE table_schema = 'public' AND table_name = {$safeTable} ORDER BY ordinal_position";
            $output = (string) $ssh->exec("sudo -u postgres psql {$safeName} -A -F'|' -c ".escapeshellarg($query)." 2>&1");
        }

        $ssh->disconnect();

        return $this->parseStructureOutput($output, $database->type);
    }

    private function parseQueryOutput(string $output, float $elapsed, string $type): JsonResponse
    {
        $output = trim($output);

        if ($output === '' || str_starts_with(strtoupper($output), 'QUERY OK') || str_starts_with(strtoupper($output), 'INSERT') || str_starts_with(strtoupper($output), 'UPDATE') || str_starts_with(strtoupper($output), 'DELETE') || str_starts_with(strtoupper($output), 'DROP') || str_starts_with(strtoupper($output), 'CREATE') || str_starts_with(strtoupper($output), 'ALTER')) {
            return response()->json(['message' => $output ?: 'Query executed successfully.', 'execution_time' => $elapsed]);
        }

        $lines = explode("\n", $output);
        $lines = array_filter($lines, fn (string $line): bool => $line !== '' && ! str_starts_with($line, '('));

        if (count($lines) < 1) {
            return response()->json(['message' => 'Query executed successfully.', 'execution_time' => $elapsed]);
        }

        $columns = explode("\t", array_shift($lines));
        $rows = array_map(fn (string $line): array => explode("\t", $line), array_values($lines));
        $truncated = count($rows) >= 1000;

        return response()->json([
            'columns' => $columns,
            'rows' => $rows,
            'row_count' => count($rows),
            'truncated' => $truncated,
            'execution_time' => $elapsed,
        ]);
    }

    private function parseTablesOutput(string $output, string $type): JsonResponse
    {
        $output = trim($output);
        $lines = array_filter(explode("\n", $output), fn (string $line): bool => $line !== '' && ! str_starts_with($line, '('));

        if (count($lines) < 2) {
            return response()->json([]);
        }

        if ($type === 'mysql') {
            $headers = explode("\t", array_shift($lines));
            $nameIdx = array_search('Name', $headers, true);
            $rowsIdx = array_search('Rows', $headers, true);
            $engineIdx = array_search('Engine', $headers, true);
            $dataLenIdx = array_search('Data_length', $headers, true);

            $tables = [];
            foreach ($lines as $line) {
                $cols = explode("\t", $line);
                $tables[] = [
                    'name' => $cols[$nameIdx] ?? '',
                    'rows' => (int) ($cols[$rowsIdx] ?? 0),
                    'engine' => $cols[$engineIdx] ?? '',
                    'size' => (int) ($cols[$dataLenIdx] ?? 0),
                ];
            }

            return response()->json($tables);
        }

        // PostgreSQL
        array_shift($lines); // Remove header line
        $tables = [];
        foreach ($lines as $line) {
            $cols = explode('|', $line);
            if (count($cols) >= 2) {
                $tables[] = [
                    'name' => $cols[0],
                    'rows' => (int) $cols[1],
                    'engine' => '',
                    'size' => 0,
                ];
            }
        }

        return response()->json($tables);
    }

    private function parseStructureOutput(string $output, string $type): JsonResponse
    {
        $output = trim($output);
        $lines = array_filter(explode("\n", $output), fn (string $line): bool => $line !== '' && ! str_starts_with($line, '('));

        if (count($lines) < 2) {
            return response()->json([]);
        }

        array_shift($lines); // Remove header line

        $columns = [];
        if ($type === 'mysql') {
            foreach ($lines as $line) {
                $cols = explode("\t", $line);
                $columns[] = [
                    'column' => $cols[0],
                    'type' => $cols[1] ?? '',
                    'nullable' => ($cols[2] ?? '') === 'YES',
                    'key' => $cols[3] ?? '',
                    'default' => $cols[4] ?? '',
                    'extra' => $cols[5] ?? '',
                ];
            }
        } else {
            foreach ($lines as $line) {
                $cols = explode('|', $line);
                if (count($cols) >= 3) {
                    $columns[] = [
                        'column' => $cols[0],
                        'type' => $cols[1],
                        'nullable' => $cols[2] === 'YES',
                        'key' => '',
                        'default' => $cols[3] ?? '',
                    ];
                }
            }
        }

        return response()->json($columns);
    }

    private function connectSsh(Database $database): ?SSH2
    {
        /** @var Server $server */
        $server = $database->server;

        return app(SshService::class)->connectToServer($server);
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
