<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\CheckServiceStatus;
use App\Actions\GenerateSshKeyPair;
use App\Actions\LogActivity;
use App\Actions\TestServerConnection;
use App\Http\Requests\StoreServerRequest;
use App\Jobs\BootstrapServer;
use App\Models\Server;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;
use Inertia\Response;
use phpseclib3\Crypt\PublicKeyLoader;
use phpseclib3\Net\SSH2;
use Throwable;

final class ServerController extends Controller
{
    public function index(Request $request): Response
    {
        return Inertia::render('servers/index', [
            'servers' => $request->user()->servers()->latest()->get(),
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('servers/create');
    }

    public function store(StoreServerRequest $request, GenerateSshKeyPair $generateSshKeyPair): RedirectResponse
    {
        $validated = $request->validated();
        $rootPassword = $validated['root_password'] ?? null;
        unset($validated['root_password']);

        $server = $request->user()->servers()->create($validated);
        $sshKey = $generateSshKeyPair->handle($server);

        // Install public key via password if provided
        if ($rootPassword !== null && $rootPassword !== '') {
            try {
                $ssh = new SSH2($server->ip, $server->ssh_port);
                $ssh->setTimeout(15);

                if ($ssh->login($server->ssh_user, $rootPassword)) {
                    $safeKey = escapeshellarg($sshKey->public_key);
                    $ssh->exec("mkdir -p ~/.ssh && echo {$safeKey} >> ~/.ssh/authorized_keys && chmod 600 ~/.ssh/authorized_keys && chmod 700 ~/.ssh");
                    $ssh->disconnect();
                }
            } catch (Throwable $e) {
                Log::warning('Password-based SSH key install failed', [
                    'server_id' => $server->id,
                    'error' => $e->getMessage(),
                ]);
            }

            // Auto-test connection and bootstrap if key was installed
            $testResult = (new TestServerConnection)->handle($server);

            if ($testResult['success']) {
                BootstrapServer::dispatch($server);

                return to_route('servers.show', $server)
                    ->with('flash', ['message' => 'Server connected! Bootstrapping in progress...']);
            }
        }

        return to_route('servers.show', $server)
            ->with('flash', ['message' => 'Server added. Copy the public key below and add it to your server, then test the connection.']);
    }

    public function show(Server $server): Response
    {
        $this->authorize('view', $server);

        $latestMetric = $server->metrics()->latest('recorded_at')->first();

        $serverData = $server->load(['sites', 'services', 'sshKey']);

        if ($latestMetric) {
            $serverData->cpu_usage = $latestMetric->cpu_percent;
            $serverData->ram_usage = $latestMetric->ram_percent;
            $serverData->disk_usage = $latestMetric->disk_percent;
        }

        return Inertia::render('servers/show', [
            'server' => $serverData,
        ]);
    }

    public function testConnection(Server $server, TestServerConnection $testServerConnection): JsonResponse
    {
        $this->authorize('view', $server);

        $result = $testServerConnection->handle($server);

        LogActivity::log('server.connection_tested', $server, ['name' => $server->name, 'success' => $result['success']]);

        return response()->json($result);
    }

    public function bootstrap(Server $server): RedirectResponse
    {
        $this->authorize('update', $server);

        LogActivity::log('server.bootstrap_started', $server, ['name' => $server->name]);

        BootstrapServer::dispatch($server);

        return back()->with('flash', ['message' => 'Server bootstrap has been queued.']);
    }

    public function metrics(Server $server): JsonResponse
    {
        $this->authorize('view', $server);

        $metrics = $server->metrics()
            ->latest('recorded_at')
            ->limit(60)
            ->get();

        return response()->json($metrics);
    }

    public function refreshServices(Server $server, CheckServiceStatus $checkServiceStatus): RedirectResponse
    {
        $this->authorize('update', $server);

        $checkServiceStatus->handle($server);

        return back()->with('flash', ['message' => 'Service statuses refreshed.']);
    }

    public function terminal(Server $server): Response
    {
        $this->authorize('view', $server);

        return Inertia::render('servers/terminal', [
            'server' => $server,
        ]);
    }

    public function executeCommand(Request $request, Server $server): JsonResponse
    {
        $this->authorize('update', $server);

        $validated = $request->validate([
            'command' => ['required', 'string', 'max:2000'],
        ]);

        $sshKey = $server->sshKey;

        if (! $sshKey) {
            return response()->json(['output' => 'No SSH key found for this server.', 'exit_code' => 1]);
        }

        try {
            $privateKey = PublicKeyLoader::load(
                Crypt::decryptString($sshKey->private_key_encrypted)
            );

            $ssh = new SSH2($server->ip, $server->ssh_port);
            $ssh->setTimeout(30);

            if (! $ssh->login($server->ssh_user, $privateKey)) {
                return response()->json(['output' => 'SSH authentication failed.', 'exit_code' => 1]);
            }

            $output = $ssh->exec($validated['command']);
            $exitCode = $ssh->getExitStatus();
            $ssh->disconnect();

            return response()->json([
                'output' => $output,
                'exit_code' => $exitCode,
            ]);
        } catch (Throwable $e) {
            return response()->json(['output' => "Error: {$e->getMessage()}", 'exit_code' => 1]);
        }
    }

    public function destroy(Server $server): RedirectResponse
    {
        $this->authorize('delete', $server);

        $server->delete();

        return to_route('servers.index');
    }
}
