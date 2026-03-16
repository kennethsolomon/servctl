<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Actions\InviteFromWaitlist;
use App\Models\Waitlist;
use Illuminate\Console\Command;

final class WaitlistInvite extends Command
{
    protected $signature = 'waitlist:invite {--batch=50 : Number of entries to invite}';

    protected $description = 'Send invite emails to the oldest uninvited waitlist entries';

    public function handle(InviteFromWaitlist $action): int
    {
        $batch = min((int) $this->option('batch'), 500);

        $entries = Waitlist::whereNull('invited_at')
            ->orderBy('position')
            ->limit($batch)
            ->get();

        foreach ($entries as $entry) {
            $action->handle($entry);
        }

        $this->info("Invited {$entries->count()} waitlist entries.");

        return Command::SUCCESS;
    }
}
