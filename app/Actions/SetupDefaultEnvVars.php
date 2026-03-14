<?php

namespace App\Actions;

use App\Models\Site;
use Illuminate\Support\Facades\Crypt;

class SetupDefaultEnvVars
{
    public function execute(Site $site): void
    {
        $defaults = [
            'APP_NAME' => $site->domain,
            'APP_ENV' => 'production',
            'APP_DEBUG' => 'false',
            'APP_URL' => "https://{$site->domain}",
            'APP_KEY' => '',
            'LOG_CHANNEL' => 'stack',
            'DB_CONNECTION' => 'sqlite',
        ];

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
