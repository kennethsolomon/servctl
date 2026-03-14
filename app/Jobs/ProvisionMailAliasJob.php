<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Actions\ProvisionMailAlias;
use App\Models\MailAlias;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

final class ProvisionMailAliasJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 60;

    public int $tries = 1;

    public function __construct(
        public MailAlias $mailAlias,
    ) {}

    public function handle(ProvisionMailAlias $provisionMailAlias): void
    {
        $provisionMailAlias->execute($this->mailAlias);
    }
}
