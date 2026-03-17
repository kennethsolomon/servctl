<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\LogActivity;
use App\Models\SourceProvider;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Inertia\Inertia;
use Inertia\Response;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\AbstractProvider;
use Laravel\Socialite\Two\User as SocialiteUser;
use Symfony\Component\HttpFoundation\RedirectResponse as SymfonyRedirectResponse;

final class SourceProviderController extends Controller
{
    private const array SUPPORTED_PROVIDERS = ['github'];

    public function index(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();

        return Inertia::render('source-providers/index', [
            'providers' => $user->sourceProviders()->latest()->get(),
        ]);
    }

    public function redirect(string $provider): SymfonyRedirectResponse
    {
        abort_unless(in_array($provider, self::SUPPORTED_PROVIDERS, true), 404);

        /** @var AbstractProvider $driver */
        $driver = Socialite::driver($provider);

        return $driver->scopes(['repo'])->redirect();
    }

    public function callback(Request $request, string $provider): RedirectResponse
    {
        abort_unless(in_array($provider, self::SUPPORTED_PROVIDERS, true), 404);

        /** @var User $user */
        $user = $request->user();

        /** @var SocialiteUser $socialUser */
        $socialUser = Socialite::driver($provider)->user();

        $sourceProvider = $user->sourceProviders()->updateOrCreate(
            [
                'provider' => $provider,
                'provider_user_id' => (string) $socialUser->getId(),
            ],
            [
                'name' => $socialUser->getName() ?? $socialUser->getNickname() ?? 'Unknown',
                'nickname' => $socialUser->getNickname(),
                'token' => $socialUser->token,
                'refresh_token' => $socialUser->refreshToken,
                'expires_at' => $socialUser->expiresIn ? now()->addSeconds((int) $socialUser->expiresIn) : null,
            ],
        );

        LogActivity::log('source_provider.connected', $sourceProvider, [
            'provider' => $provider,
            'name' => $socialUser->getName() ?? $socialUser->getNickname() ?? 'Unknown',
        ]);

        return to_route('source-providers.index')
            ->with('flash', ['message' => ucfirst($provider).' account connected.']);
    }

    public function repositories(SourceProvider $sourceProvider): JsonResponse
    {
        $this->authorize('view', $sourceProvider);

        $response = Http::withToken($sourceProvider->token)
            ->get('https://api.github.com/user/repos', [
                'sort' => 'updated',
                'per_page' => 100,
                'type' => 'all',
            ]);

        abort_unless($response->successful(), 502, 'Failed to fetch repositories from GitHub.');

        /** @var array<int, array<string, mixed>> $data */
        $data = $response->json();

        $repos = collect($data)->map(fn (array $repo): array => [
            'id' => $repo['id'],
            'full_name' => $repo['full_name'],
            'clone_url' => $repo['clone_url'],
            'default_branch' => $repo['default_branch'],
            'private' => $repo['private'],
        ]);

        return response()->json($repos);
    }

    public function branches(SourceProvider $sourceProvider, string $owner, string $repo): JsonResponse
    {
        $this->authorize('view', $sourceProvider);

        abort_unless(
            preg_match('/^[a-zA-Z0-9_.\-]+$/', $owner) === 1 &&
            preg_match('/^[a-zA-Z0-9_.\-]+$/', $repo) === 1,
            422,
            'Invalid owner or repository name.',
        );

        $response = Http::withToken($sourceProvider->token)
            ->get("https://api.github.com/repos/{$owner}/{$repo}/branches", [
                'per_page' => 100,
            ]);

        abort_unless($response->successful(), 502, 'Failed to fetch branches from GitHub.');

        /** @var array<int, array<string, mixed>> $data */
        $data = $response->json();

        $branches = collect($data)->map(fn (array $branch): array => [
            'name' => $branch['name'],
        ]);

        return response()->json($branches);
    }

    public function destroy(SourceProvider $sourceProvider): RedirectResponse
    {
        $this->authorize('delete', $sourceProvider);

        $sourceProvider->delete();

        return back()->with('flash', ['message' => 'Source provider disconnected.']);
    }
}
