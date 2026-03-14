<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\StoreProviderCredentialRequest;
use App\Jobs\ProvisionServer;
use App\Models\ProviderCredential;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

final class ProviderController extends Controller
{
    public function index(Request $request): Response
    {
        $credentials = $request->user()->providerCredentials()->latest()->get()->map(function ($credential) {
            $decrypted = Crypt::decryptString($credential->api_key_encrypted);
            $credential->masked_key = str_repeat('*', 4).substr($decrypted, -4);

            return $credential;
        });

        return Inertia::render('providers/index', [
            'credentials' => $credentials,
        ]);
    }

    public function store(StoreProviderCredentialRequest $request): RedirectResponse
    {
        $request->user()->providerCredentials()->create([
            'provider' => $request->validated('provider'),
            'api_key_encrypted' => Crypt::encryptString($request->validated('api_key')),
            'label' => $request->validated('label'),
        ]);

        return back();
    }

    public function destroy(ProviderCredential $providerCredential): RedirectResponse
    {
        $this->authorize('delete', $providerCredential);

        $providerCredential->delete();

        return back();
    }

    public function createServer(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'provider_credential_id' => ['required', Rule::exists('provider_credentials', 'id')->where('user_id', $request->user()->id)],
            'region' => ['required', 'string'],
            'plan' => ['required', 'string'],
            'name' => ['required', 'string', 'max:255'],
        ]);

        $credential = $request->user()->providerCredentials()->findOrFail($validated['provider_credential_id']);

        ProvisionServer::dispatch(
            $request->user()->id,
            $credential,
            $validated['region'],
            $validated['plan'],
            $validated['name'],
        );

        return to_route('servers.index')->with('flash', ['message' => 'Server provisioning has been queued.']);
    }
}
