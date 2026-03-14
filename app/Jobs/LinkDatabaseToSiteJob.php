<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Actions\LinkDatabaseToSite;
use App\Models\Database;
use App\Models\DatabaseUser;
use App\Models\Site;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

final class LinkDatabaseToSiteJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function __construct(
        public Database $database,
        public Site $site,
    ) {}

    public function handle(LinkDatabaseToSite $linkAction): void
    {
        $this->database->refresh();

        if ($this->database->status !== 'active') {
            return;
        }

        $firstUser = $this->database->databaseUsers()->first();

        if (! $firstUser) {
            return;
        }

        /** @var DatabaseUser $firstUser */
        $linkAction->handle($this->database, $this->site, $firstUser);
    }
}
