<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Actions\DisableSpamFiltering;
use App\Actions\EnableSpamFiltering;
use App\Models\MailDomain;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

final class ToggleSpamFilteringJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 300;

    public int $tries = 1;

    public function __construct(
        public MailDomain $mailDomain,
        public bool $enable,
    ) {}

    public function handle(EnableSpamFiltering $enableAction, DisableSpamFiltering $disableAction): void
    {
        if ($this->enable) {
            $enableAction->execute($this->mailDomain);
        } else {
            $disableAction->execute($this->mailDomain);
        }
    }
}
