<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Actions\ProvisionMailbox;
use App\Models\Mailbox;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

final class ProvisionMailboxJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 120;

    public int $tries = 1;

    public function __construct(
        public Mailbox $mailbox,
    ) {}

    public function handle(ProvisionMailbox $provisionMailbox): void
    {
        $provisionMailbox->execute($this->mailbox);
    }
}
