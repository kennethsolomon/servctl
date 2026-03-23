<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Actions\ProvisionSite;
use App\Models\Site;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

final class ProvisionSiteJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function __construct(
        public Site $site,
    ) {}

    public function handle(ProvisionSite $provisionSite): void
    {
        $provisionSite->execute($this->site);

        $this->site->refresh();
        if ($this->site->status === 'failed') {
            throw new \RuntimeException("Site provisioning failed for {$this->site->domain}");
        }
    }
}
