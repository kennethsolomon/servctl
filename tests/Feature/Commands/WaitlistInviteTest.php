<?php

declare(strict_types=1);

namespace Tests\Feature\Commands;

use App\Mail\WaitlistInviteMail;
use App\Models\Waitlist;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

final class WaitlistInviteTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_invites_up_to_the_batch_limit(): void
    {
        Mail::fake();
        Waitlist::factory()->count(100)->create();

        /** @var \Illuminate\Testing\PendingCommand $command */
        $command = $this->artisan('waitlist:invite', ['--batch' => 50]);
        $command->run();
        $command->assertExitCode(0);

        $invited = Waitlist::whereNotNull('invited_at')->count();
        $this->assertEquals(50, $invited);
    }

    public function test_it_sets_invited_at_on_invited_entries(): void
    {
        Mail::fake();
        Waitlist::factory()->count(3)->create();

        $this->artisan('waitlist:invite', ['--batch' => 3]);

        Waitlist::all()->each(function (Waitlist $entry) {
            $this->assertNotNull($entry->invited_at);
        });
    }

    public function test_it_skips_already_invited_entries(): void
    {
        Mail::fake();
        Waitlist::factory()->invited()->count(5)->create();
        Waitlist::factory()->count(3)->create();

        $this->artisan('waitlist:invite', ['--batch' => 10]);

        // Only the 3 uninvited should be processed
        $invited = Waitlist::whereNotNull('invited_at')->count();
        $this->assertEquals(8, $invited);

        Mail::assertSentCount(3);
    }

    public function test_it_invites_in_order_of_position(): void
    {
        Mail::fake();
        $late = Waitlist::factory()->create(['position' => 10]);
        $early = Waitlist::factory()->create(['position' => 1]);
        $mid = Waitlist::factory()->create(['position' => 5]);

        $this->artisan('waitlist:invite', ['--batch' => 2]);

        $early->refresh();
        $mid->refresh();
        $late->refresh();

        $this->assertNotNull($early->invited_at);
        $this->assertNotNull($mid->invited_at);
        $this->assertNull($late->invited_at);
    }

    public function test_it_sends_invite_email_to_each_invited_entry(): void
    {
        Mail::fake();
        Waitlist::factory()->count(3)->create();

        $this->artisan('waitlist:invite', ['--batch' => 3]);

        Mail::assertSentCount(3);
        Mail::assertSent(WaitlistInviteMail::class);
    }

    public function test_it_uses_default_batch_of_50(): void
    {
        Mail::fake();
        Waitlist::factory()->count(80)->create();

        $this->artisan('waitlist:invite');

        $this->assertEquals(50, Waitlist::whereNotNull('invited_at')->count());
    }

    public function test_it_handles_empty_waitlist_gracefully(): void
    {
        Mail::fake();

        /** @var \Illuminate\Testing\PendingCommand $command */
        $command = $this->artisan('waitlist:invite', ['--batch' => 50]);
        $command->run();
        $command->assertExitCode(0);

        Mail::assertNothingSent();
    }

    public function test_batch_is_capped_at_500(): void
    {
        Mail::fake();
        Waitlist::factory()->count(600)->create();

        /** @var \Illuminate\Testing\PendingCommand $command */
        $command = $this->artisan('waitlist:invite', ['--batch' => 600]);
        $command->run();
        $command->assertExitCode(0);

        $this->assertEquals(500, Waitlist::whereNotNull('invited_at')->count());
    }
}
