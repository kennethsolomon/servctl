<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\CheckServiceStatus;
use App\Actions\DeleteServer;
use App\Actions\GenerateSshKeyPair;
use App\Actions\GetFirewallRules;
use App\Actions\GetSslCertificates;
use App\Actions\LogActivity;
use App\Actions\ManageFirewallRule;
use App\Actions\RebootServer as RebootServerAction;
use App\Actions\TestServerConnection;
use App\Http\Requests\DeleteServerRequest;
use App\Http\Requests\StoreFirewallRuleRequest;
use App\Http\Requests\StoreServerRequest;
use App\Jobs\BootstrapServer;
use App\Jobs\DestroyProviderServer;
use App\Models\Server;
use App\Services\SshService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;
use Inertia\Response;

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

    public function store(StoreServerRequest $request, GenerateSshKeyPair $generateSshKeyPair, SshService $sshService): RedirectResponse
    {
        $validated = $request->validated();
        /** @var string|null $rootPassword */
        $rootPassword = $validated['root_password'] ?? null;
        unset($validated['root_password']);

        $server = $request->user()->servers()->create($validated);
        $sshKey = $generateSshKeyPair->handle($server);

        // Install public key via password if provided
        if ($rootPassword !== null && $rootPassword !== '') {
            $ssh = $sshService->connectWithPassword($server->ip, (int) $server->ssh_port, $server->ssh_user, $rootPassword);

            if ($ssh) {
                $safeKey = escapeshellarg($sshKey->public_key);
                $ssh->exec("mkdir -p ~/.ssh && echo {$safeKey} >> ~/.ssh/authorized_keys && chmod 600 ~/.ssh/authorized_keys && chmod 700 ~/.ssh");
                $ssh->disconnect();
            } else {
                Log::warning('Password-based SSH key install failed', [
                    'server_id' => $server->id,
                ]);
            }

            // Auto-test connection and bootstrap if key was installed
            $testResult = app(TestServerConnection::class)->handle($server);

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
            ->where('recorded_at', '>=', now()->subHours(24))
            ->oldest('recorded_at')
            ->get();

        return response()->json($metrics);
    }

    public function reboot(Server $server, RebootServerAction $rebootServer): RedirectResponse
    {
        $this->authorize('update', $server);

        $rebootServer->handle($server);

        return back()->with('flash', ['message' => 'Server is rebooting.']);
    }

    public function refreshServices(Server $server, CheckServiceStatus $checkServiceStatus): RedirectResponse
    {
        $this->authorize('update', $server);

        $checkServiceStatus->handle($server);

        return back()->with('flash', ['message' => 'Service statuses refreshed.']);
    }

    public function manageService(Request $request, Server $server, SshService $sshService): JsonResponse
    {
        $this->authorize('update', $server);

        $validated = $request->validate([
            'service' => ['required', 'string', 'in:nginx,mysql,postgresql,redis-server,redis'],
            'action' => ['required', 'string', 'in:start,stop,restart'],
        ]);

        $ssh = $sshService->connectToServer($server, 15);

        if ($ssh === null) {
            return response()->json(['error' => 'Could not connect to server.'], 502);
        }

        $safeService = escapeshellarg($validated['service']);
        $safeAction = escapeshellarg($validated['action']);

        $output = trim((string) $ssh->exec("sudo systemctl {$safeAction} {$safeService} 2>&1"));
        $ssh->disconnect();

        return response()->json([
            'message' => ucfirst($validated['service']).' '.$validated['action'].'ed.',
            'output' => $output,
        ]);
    }

    public function terminal(Server $server): Response
    {
        $this->authorize('view', $server);

        return Inertia::render('servers/terminal', [
            'server' => $server,
        ]);
    }

    public function executeCommand(Request $request, Server $server, SshService $sshService): JsonResponse
    {
        $this->authorize('update', $server);

        set_time_limit(120);

        $validated = $request->validate([
            'command' => ['required', 'string', 'max:2000'],
        ]);

        $ssh = $sshService->connectToServer($server, 120);

        if (! $ssh) {
            return response()->json(['output' => 'SSH connection failed.', 'exit_code' => 1]);
        }

        $ssh->setTimeout(120);
        $output = $ssh->exec($validated['command']);
        $exitCode = $ssh->getExitStatus();
        $ssh->disconnect();

        return response()->json([
            'output' => $output,
            'exit_code' => $exitCode,
        ]);
    }

    public function destroy(DeleteServerRequest $request, Server $server, DeleteServer $deleteServer): RedirectResponse
    {
        if ($server->provider !== null && $server->provider_id !== null) {
            $server->update(['status' => 'deleting']);

            DestroyProviderServer::dispatch($server);

            return to_route('servers.index')
                ->with('flash', ['message' => 'Server destruction initiated. The VPS will be destroyed shortly.']);
        }

        $cleanupSsh = (bool) $request->validated('cleanup_ssh', false);
        $deleteServer->execute($server, cleanupSsh: $cleanupSsh);

        return to_route('servers.index')
            ->with('flash', ['message' => 'Server removed from servctl.']);
    }

    public function sslCertificates(Server $server, GetSslCertificates $getSslCertificates): JsonResponse
    {
        $this->authorize('view', $server);

        $result = $getSslCertificates->handle($server);

        if ($result === null) {
            return response()->json(['error' => 'Could not connect to server.'], 502);
        }

        return response()->json(['certificates' => $result]);
    }

    public function firewallRules(Server $server, GetFirewallRules $getFirewallRules): JsonResponse
    {
        $this->authorize('view', $server);

        $result = $getFirewallRules->handle($server);

        if ($result === null) {
            return response()->json(['error' => 'Could not connect to server.'], 502);
        }

        return response()->json($result);
    }

    public function addFirewallRule(StoreFirewallRuleRequest $request, Server $server, ManageFirewallRule $manageFirewallRule): JsonResponse
    {
        /** @var array{port: int, protocol: string, action: string, source_ip?: string|null} $validated */
        $validated = $request->validated();

        $result = $manageFirewallRule->addRule(
            $server,
            $validated['port'],
            $validated['protocol'],
            $validated['action'],
            $validated['source_ip'] ?? null,
        );

        if (! $result['success']) {
            return response()->json(['error' => $result['output']], 422);
        }

        return response()->json(['message' => 'Rule added.', 'output' => $result['output']]);
    }

    public function deleteFirewallRule(Request $request, Server $server, ManageFirewallRule $manageFirewallRule): JsonResponse
    {
        $this->authorize('update', $server);

        $validated = $request->validate([
            'number' => ['required', 'integer', 'min:1'],
        ]);

        $result = $manageFirewallRule->deleteRule($server, (int) $validated['number']);

        if (! $result['success']) {
            return response()->json(['error' => $result['output']], 422);
        }

        return response()->json(['message' => 'Rule deleted.', 'output' => $result['output']]);
    }

    public function toggleFirewall(Request $request, Server $server, ManageFirewallRule $manageFirewallRule): JsonResponse
    {
        $this->authorize('update', $server);

        $validated = $request->validate([
            'enable' => ['required', 'boolean'],
        ]);

        $result = $manageFirewallRule->toggle($server, (bool) $validated['enable']);

        if (! $result['success']) {
            return response()->json(['error' => $result['output']], 422);
        }

        $state = $validated['enable'] ? 'enabled' : 'disabled';

        return response()->json(['message' => "Firewall {$state}.", 'output' => $result['output']]);
    }

    public function retryDestroy(Server $server): RedirectResponse
    {
        $this->authorize('delete', $server);

        if ($server->status !== 'destroy_failed') {
            return back()->with('flash', ['message' => 'Server is not in a failed destruction state.']);
        }

        $server->update(['status' => 'deleting']);

        DestroyProviderServer::dispatch($server);

        return back()->with('flash', ['message' => 'Retrying server destruction.']);
    }
}
