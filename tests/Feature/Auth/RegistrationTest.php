<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Models\Waitlist;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\URL;
use Laravel\Fortify\Features;
use Tests\TestCase;

final class RegistrationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->skipUnlessFortifyFeature(Features::registration());
    }

    public function test_registration_screen_can_be_rendered(): void
    {
        $response = $this->get(route('register'));

        $response->assertOk();
    }

    /** Visit the join route to set the session invite token (mirrors real user flow). */
    private function visitJoin(Waitlist $entry): void
    {
        $url = URL::temporarySignedRoute('waitlist.join', now()->addDays(7), ['token' => $entry->invite_token]);
        $this->get($url);
    }

    public function test_new_users_can_register(): void
    {
        $entry = Waitlist::factory()->invited()->create();
        $this->visitJoin($entry);

        $response = $this->post(route('register.store'), [
            'name' => 'Test User',
            'email' => 'test@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
        ]);

        $this->assertAuthenticated();
        $response->assertRedirect(route('dashboard', absolute: false));
    }

    public function test_registration_is_blocked_without_invite_token(): void
    {
        $response = $this->post(route('register.store'), [
            'name' => 'Test User',
            'email' => 'test@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
        ]);

        $response->assertForbidden();
        $this->assertGuest();
    }

    public function test_registration_is_blocked_with_invalid_invite_token(): void
    {
        $entry = Waitlist::factory()->invited()->create();
        $this->visitJoin($entry);
        $entry->delete(); // token is in session but entry no longer exists

        $response = $this->post(route('register.store'), [
            'name' => 'Test User',
            'email' => 'test@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
        ]);

        $response->assertForbidden();
        $this->assertGuest();
    }

    public function test_registration_is_blocked_with_already_redeemed_invite(): void
    {
        $entry = Waitlist::factory()->invited()->create();
        $this->visitJoin($entry);
        $entry->redeemed_at = now();
        $entry->save(); // redeemed after session was set

        $response = $this->post(route('register.store'), [
            'name' => 'Test User',
            'email' => 'test@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
        ]);

        $response->assertForbidden();
        $this->assertGuest();
    }

    public function test_registration_marks_invite_as_redeemed(): void
    {
        $entry = Waitlist::factory()->invited()->create();
        $this->visitJoin($entry);

        $this->post(route('register.store'), [
            'name' => 'Test User',
            'email' => 'test@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
        ]);

        $fresh = $entry->fresh();
        $this->assertNotNull($fresh);
        $this->assertNotNull($fresh->redeemed_at);
    }

    public function test_registration_clears_invite_token_from_session(): void
    {
        $entry = Waitlist::factory()->invited()->create();
        $this->visitJoin($entry);

        $this->post(route('register.store'), [
            'name' => 'Test User',
            'email' => 'test@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
        ]);

        $this->assertNull(session(Waitlist::SESSION_INVITE_KEY));
    }
}
