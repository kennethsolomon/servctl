<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\GenerateSshKeyPair;
use App\Actions\SetupDefaultEnvVars;
use App\Actions\TestServerConnection;
use App\Jobs\BootstrapServer;
use App\Jobs\DeploySite;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;
use Inertia\Response;
use phpseclib3\Net\SSH2;
use Throwable;

final class OnboardingController extends Controller
{
    public function index(Request $request): Response|RedirectResponse
    {
        $user = $request->user();

        if ($user->servers()->exists()) {
            return to_route('dashboard');
        }

        return Inertia::render('onboarding/index');
    }

    public function storeServer(Request $request, GenerateSshKeyPair $generateSshKeyPair, TestServerConnection $testServerConnection): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'ip' => ['required', 'ip'],
            'ssh_port' => ['required', 'integer', 'min:1', 'max:65535'],
            'ssh_user' => ['required', 'string', 'max:255'],
            'root_password' => ['nullable', 'string', 'max:255'],
        ]);

        $server = $request->user()->servers()->create([
            'name' => $validated['name'],
            'ip' => $validated['ip'],
            'ssh_port' => $validated['ssh_port'],
            'ssh_user' => $validated['ssh_user'],
        ]);

        $sshKey = $generateSshKeyPair->handle($server);

        $rootPassword = $validated['root_password'] ?? null;

        if ($rootPassword !== null && $rootPassword !== '') {
            try {
                $ssh = new SSH2($server->ip, $server->ssh_port);
                $ssh->setTimeout(15);

                if ($ssh->login($server->ssh_user, $rootPassword)) {
                    $publicKey = $sshKey->public_key;
                    $ssh->exec("mkdir -p ~/.ssh && echo '{$publicKey}' >> ~/.ssh/authorized_keys && chmod 600 ~/.ssh/authorized_keys && chmod 700 ~/.ssh");
                    $ssh->disconnect();
                }
            } catch (Throwable $e) {
                Log::warning('Password-based SSH key install failed during onboarding', [
                    'server_id' => $server->id,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        $connectionResult = $testServerConnection->handle($server);

        if ($connectionResult['success']) {
            BootstrapServer::dispatch($server);
        }

        return response()->json([
            'server' => $server->fresh()->load('sshKey'),
            'connection' => $connectionResult,
        ]);
    }

    public function storeSite(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'server_id' => ['required', 'integer', 'exists:servers,id'],
            'domain' => ['nullable', 'string', 'max:255'],
            'type' => ['required', 'string', 'in:laravel,nextjs,nuxtjs,nodejs,static'],
            'repository' => ['nullable', 'url', 'max:255'],
            'branch' => ['nullable', 'string', 'max:255'],
        ]);

        $server = $request->user()->servers()->findOrFail($validated['server_id']);

        $domain = $validated['domain'] ?: $server->ip;

        $site = $request->user()->sites()->create([
            'server_id' => $server->id,
            'domain' => $domain,
            'type' => $validated['type'],
            'repository' => $validated['repository'] ?? null,
            'branch' => $validated['branch'] ?? 'main',
        ]);

        (new SetupDefaultEnvVars)->execute($site);

        $deployment = null;

        if ($site->repository) {
            $deployment = $site->deployments()->create([
                'branch' => $site->branch ?? 'main',
                'status' => 'pending',
            ]);

            DeploySite::dispatch($deployment);
        }

        return response()->json([
            'site' => $site->load('server'),
            'deployment' => $deployment,
        ]);
    }

    public function skip(Request $request): RedirectResponse
    {
        $request->session()->put('onboarding_completed', true);

        return to_route('dashboard');
    }

    public function complete(Request $request): RedirectResponse
    {
        $request->session()->put('onboarding_completed', true);

        return to_route('dashboard');
    }
}
