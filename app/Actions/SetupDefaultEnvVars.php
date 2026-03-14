<?php

declare(strict_types=1);

namespace App\Actions;

use App\Models\Site;
use Illuminate\Support\Facades\Crypt;

final class SetupDefaultEnvVars
{
    public function execute(Site $site): void
    {
        $defaults = match ($site->type) {
            'laravel', 'laravel-echo' => [
                'APP_NAME' => $site->domain,
                'APP_ENV' => 'production',
                'APP_DEBUG' => 'false',
                'APP_URL' => "https://{$site->domain}",
                'APP_KEY' => '',
                'LOG_CHANNEL' => 'stack',
                'DB_CONNECTION' => 'sqlite',
            ],
            'nextjs' => [
                'NODE_ENV' => 'production',
                'PORT' => '3000',
            ],
            'nuxtjs' => [
                'NODE_ENV' => 'production',
                'NUXT_PORT' => '3000',
            ],
            'nodejs' => [
                'NODE_ENV' => 'production',
                'PORT' => '3000',
            ],
            'static' => [],
            default => [],
        };

        if ($defaults === []) {
            return;
        }

        $existingKeys = $site->environmentVariables()->pluck('key')->toArray();

        foreach ($defaults as $key => $value) {
            if (in_array($key, $existingKeys, true)) {
                continue;
            }

            $site->environmentVariables()->create([
                'key' => $key,
                'value_encrypted' => Crypt::encryptString($value),
            ]);
        }
    }
}
