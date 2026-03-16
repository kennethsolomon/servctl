<?php

declare(strict_types=1);

namespace Tests\Feature\Actions;

use App\Actions\JoinWaitlist;
use App\Mail\WaitlistConfirmationMail;
use App\Models\Waitlist;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

final class JoinWaitlistTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_creates_a_waitlist_entry(): void
    {
        Mail::fake();

        app(JoinWaitlist::class)->handle('newuser@example.com');

        $this->assertDatabaseHas('waitlists', ['email' => 'newuser@example.com']);
    }

    public function test_it_generates_a_referral_token(): void
    {
        Mail::fake();

        $entry = app(JoinWaitlist::class)->handle('token@example.com');

        $this->assertNotEmpty($entry->referral_token);
        $this->assertEquals(12, strlen($entry->referral_token));
    }

    public function test_it_generates_unique_referral_tokens(): void
    {
        Mail::fake();

        $first = app(JoinWaitlist::class)->handle('first@example.com');
        $second = app(JoinWaitlist::class)->handle('second@example.com');

        $this->assertNotEquals($first->referral_token, $second->referral_token);
    }

    public function test_it_assigns_position_1_to_first_entry(): void
    {
        Mail::fake();

        $entry = app(JoinWaitlist::class)->handle('first@example.com');

        $this->assertEquals(1, $entry->position);
    }

    public function test_it_assigns_sequential_positions(): void
    {
        Mail::fake();
        $existing = Waitlist::factory()->count(4)->create();
        $maxPosition = $existing->max('position');
        $expectedPosition = (is_numeric($maxPosition) ? (int) $maxPosition : 0) + 1;

        $entry = app(JoinWaitlist::class)->handle('fifth@example.com');

        $this->assertEquals($expectedPosition, $entry->position);
    }

    public function test_it_stores_optional_name(): void
    {
        Mail::fake();

        $entry = app(JoinWaitlist::class)->handle('named@example.com', 'Alice');

        $this->assertEquals('Alice', $entry->name);
    }

    public function test_it_stores_null_name_when_not_provided(): void
    {
        Mail::fake();

        $entry = app(JoinWaitlist::class)->handle('noname@example.com');

        $this->assertNull($entry->name);
    }

    public function test_it_records_the_referrer_when_ref_token_is_valid(): void
    {
        Mail::fake();
        $referrer = Waitlist::factory()->create();

        $entry = app(JoinWaitlist::class)->handle(
            email: 'referred@example.com',
            referralToken: $referrer->referral_token
        );

        $this->assertEquals($referrer->id, $entry->referred_by_id);
    }

    public function test_it_ignores_invalid_referral_token(): void
    {
        Mail::fake();

        $entry = app(JoinWaitlist::class)->handle(
            email: 'referred@example.com',
            referralToken: 'nonexistenttoken'
        );

        $this->assertNull($entry->referred_by_id);
    }

    public function test_it_sends_confirmation_email(): void
    {
        Mail::fake();

        app(JoinWaitlist::class)->handle('confirm@example.com');

        Mail::assertSent(WaitlistConfirmationMail::class, function ($mail) {
            return $mail->hasTo('confirm@example.com');
        });
    }

    public function test_it_returns_the_created_waitlist_entry(): void
    {
        Mail::fake();

        $result = app(JoinWaitlist::class)->handle('return@example.com');

        $this->assertInstanceOf(Waitlist::class, $result);
        $this->assertEquals('return@example.com', $result->email);
    }

    public function test_it_silently_returns_existing_entry_for_duplicate_email(): void
    {
        Mail::fake();
        $existing = Waitlist::factory()->create(['email' => 'dupe@example.com']);

        $result = app(JoinWaitlist::class)->handle('dupe@example.com');

        $this->assertTrue($result->is($existing));
        $this->assertDatabaseCount('waitlists', 1);
    }

    public function test_it_does_not_send_email_for_duplicate_email(): void
    {
        Mail::fake();
        Waitlist::factory()->create(['email' => 'dupe@example.com']);

        app(JoinWaitlist::class)->handle('dupe@example.com');

        Mail::assertNothingSent();
    }
}
