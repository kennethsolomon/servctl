<?php

declare(strict_types=1);

namespace App\Actions;

use App\Models\Database;
use App\Models\Site;

final class UnlinkDatabaseFromSite
{
    private const array ENV_KEYS = [
        'DB_CONNECTION',
        'DB_HOST',
        'DB_PORT',
        'DB_DATABASE',
        'DB_USERNAME',
        'DB_PASSWORD',
        'DATABASE_URL',
    ];

    public function handle(Database $database): void
    {
        /** @var Site|null $site */
        $site = $database->linkedSite()->first();

        if (! $site) {
            return;
        }

        $site->environmentVariables()
            ->whereIn('key', self::ENV_KEYS)
            ->delete();

        $database->update(['linked_site_id' => null]);
    }
}
