<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Mail\WaitlistConfirmationMail;
use App\Models\Waitlist;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Tests\TestCase;

final class WaitlistTest extends TestCase
{
    use RefreshDatabase;

    // --- Landing page ---

    public function test_landing_page_is_publicly_accessible(): void
    {
        $response = $this->get('/');
        $response->assertOk();
    }

    public function test_roadmap_page_is_publicly_accessible(): void
    {
        $response = $this->get(route('roadmap'));
        $response->assertOk();
    }

    // --- Waitlist store ---

    public function test_guests_can_join_the_waitlist_with_valid_email(): void
    {
        Mail::fake();

        $response = $this->post(route('waitlist.store'), [
            'email' => 'test@example.com',
        ]);

        $response->assertRedirect();
        $this->assertDatabaseHas('waitlists', ['email' => 'test@example.com']);
    }

    public function test_waitlist_entry_gets_a_referral_token(): void
    {
        Mail::fake();

        $this->post(route('waitlist.store'), ['email' => 'ref@example.com']);

        $entry = Waitlist::where('email', 'ref@example.com')->first();
        $this->assertNotNull($entry);
        $this->assertNotEmpty($entry->referral_token);
        $this->assertEquals(12, strlen($entry->referral_token));
    }

    public function test_waitlist_entry_gets_a_sequential_position(): void
    {
        Mail::fake();

        $this->post(route('waitlist.store'), ['email' => 'first@example.com']);
        $this->post(route('waitlist.store'), ['email' => 'second@example.com']);

        $first = Waitlist::where('email', 'first@example.com')->firstOrFail();
        $second = Waitlist::where('email', 'second@example.com')->firstOrFail();

        $this->assertEquals(1, $first->position);
        $this->assertEquals(2, $second->position);
    }

    public function test_waitlist_sends_confirmation_email_on_signup(): void
    {
        Mail::fake();

        $this->post(route('waitlist.store'), ['email' => 'notify@example.com']);

        Mail::assertSent(WaitlistConfirmationMail::class, function ($mail) {
            return $mail->hasTo('notify@example.com');
        });
    }

    public function test_waitlist_silently_succeeds_for_duplicate_email(): void
    {
        Mail::fake();
        Waitlist::factory()->create(['email' => 'dupe@example.com']);

        $response = $this->post(route('waitlist.store'), ['email' => 'dupe@example.com']);

        $response->assertRedirect();
        $response->assertSessionHasNoErrors();
        $this->assertDatabaseCount('waitlists', 1);
    }

    public function test_waitlist_rejects_invalid_email(): void
    {
        $response = $this->post(route('waitlist.store'), ['email' => 'not-an-email']);

        $response->assertSessionHasErrors('email');
        $this->assertDatabaseMissing('waitlists', ['email' => 'not-an-email']);
    }

    public function test_waitlist_rejects_missing_email(): void
    {
        $response = $this->post(route('waitlist.store'), []);

        $response->assertSessionHasErrors('email');
    }

    public function test_waitlist_accepts_optional_name(): void
    {
        Mail::fake();

        $this->post(route('waitlist.store'), [
            'email' => 'named@example.com',
            'name' => 'Jane Smith',
        ]);

        $this->assertDatabaseHas('waitlists', [
            'email' => 'named@example.com',
            'name' => 'Jane Smith',
        ]);
    }

    // --- Model behavior ---

    public function test_is_invited_returns_true_when_invited_at_is_set(): void
    {
        $entry = Waitlist::factory()->invited()->create();
        $this->assertTrue($entry->isInvited());
    }

    public function test_is_invited_returns_false_when_invited_at_is_null(): void
    {
        $entry = Waitlist::factory()->create();
        $this->assertFalse($entry->isInvited());
    }

    public function test_referred_by_returns_the_referrer(): void
    {
        $referrer = Waitlist::factory()->create();
        $referred = Waitlist::factory()->create(['referred_by_id' => $referrer->id]);

        $referredBy = $referred->referredBy;
        $this->assertNotNull($referredBy);
        $this->assertTrue($referredBy->is($referrer));
    }

    public function test_referrals_returns_all_referred_entries(): void
    {
        $referrer = Waitlist::factory()->create();
        Waitlist::factory()->count(2)->create(['referred_by_id' => $referrer->id]);
        Waitlist::factory()->create(); // unrelated

        $this->assertCount(2, $referrer->referrals);
    }

    // --- Join route (magic link) ---

    public function test_join_route_with_valid_signed_url_returns_ok(): void
    {
        $entry = Waitlist::factory()->invited()->create();

        $signedUrl = URL::temporarySignedRoute(
            'waitlist.join',
            now()->addDays(7),
            ['token' => $entry->invite_token]
        );

        $response = $this->get($signedUrl);
        $response->assertOk();
    }

    public function test_join_route_stores_invite_token_in_session(): void
    {
        $entry = Waitlist::factory()->invited()->create();

        $signedUrl = URL::temporarySignedRoute(
            'waitlist.join',
            now()->addDays(7),
            ['token' => $entry->invite_token]
        );

        $this->get($signedUrl)->assertOk();

        $this->assertEquals($entry->invite_token, session(Waitlist::SESSION_INVITE_KEY));
    }

    public function test_join_route_rejects_uninvited_entry(): void
    {
        // Entry has invite_token but invited_at is null (token exists but invite not sent yet)
        $entry = Waitlist::factory()->create(['invite_token' => Str::random(32)]);

        $signedUrl = URL::temporarySignedRoute(
            'waitlist.join',
            now()->addDays(7),
            ['token' => $entry->invite_token]
        );

        $response = $this->get($signedUrl);
        $response->assertForbidden();
    }

    public function test_join_route_rejects_already_redeemed_invite(): void
    {
        $entry = Waitlist::factory()->invited()->create(['redeemed_at' => now()]);

        $signedUrl = URL::temporarySignedRoute(
            'waitlist.join',
            now()->addDays(7),
            ['token' => $entry->invite_token]
        );

        $response = $this->get($signedUrl);
        $response->assertStatus(410);
    }

    public function test_join_route_rejects_unsigned_url(): void
    {
        $entry = Waitlist::factory()->invited()->create();

        $response = $this->get(route('waitlist.join', ['token' => $entry->invite_token]));
        $response->assertForbidden();
    }

    public function test_join_route_rejects_tampered_signature(): void
    {
        $signedUrl = URL::temporarySignedRoute(
            'waitlist.join',
            now()->addDays(7),
            ['token' => 'validtoken']
        );

        $tamperedUrl = str_replace('validtoken', 'hackedtoken', $signedUrl);

        $response = $this->get($tamperedUrl);
        $response->assertForbidden();
    }
}
