<?php

namespace Tests\Feature\Settings;

use App\Account\EmailChange;
use App\Http\Middleware\HandleInertiaRequests;
use App\Models\User;
use App\Notifications\Auth\ConfirmNewEmail;
use App\Notifications\Auth\EmailChangeNotice;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ProfileUpdateTest extends TestCase
{
    use RefreshDatabase;

    public function test_profile_page_is_displayed()
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->get(route('profile.edit'));

        $response->assertOk();
    }

    public function test_a_confirmed_address_stays_in_use_until_the_new_one_is_confirmed()
    {
        Notification::fake();
        $user = User::factory()->create(['email' => 'old@example.com']);

        $response = $this
            ->actingAs($user)
            ->patch(route('profile.update'), [
                'first_name' => 'Test',
                'last_name' => 'User',
                'email' => 'test@example.com',
                'current_password' => 'password',
            ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('profile.edit'));

        $user->refresh();

        $this->assertSame('Test User', $user->name);
        $this->assertSame('old@example.com', $user->email);
        $this->assertNotNull($user->email_verified_at);
        $this->assertSame('test@example.com', $user->pending_email);

        Notification::assertSentOnDemand(ConfirmNewEmail::class, fn ($n, $channels, $notifiable) => $notifiable->routes['mail'] === 'test@example.com');
        Notification::assertSentTo($user, EmailChangeNotice::class, fn ($n) => $n->stage === EmailChangeNotice::REQUESTED && $n->newEmail === 'test@example.com');
        Notification::assertNotSentTo($user, VerifyEmail::class);
    }

    public function test_changing_a_confirmed_address_takes_the_password()
    {
        Notification::fake();
        $user = User::factory()->create(['email' => 'old@example.com']);

        $this->actingAs($user)
            ->from(route('profile.edit'))
            ->patch(route('profile.update'), [
                'first_name' => 'Test',
                'last_name' => 'User',
                'email' => 'test@example.com',
            ])
            ->assertSessionHasErrors('current_password');

        $this->actingAs($user)
            ->from(route('profile.edit'))
            ->patch(route('profile.update'), [
                'first_name' => 'Test',
                'last_name' => 'User',
                'email' => 'test@example.com',
                'current_password' => 'wrong-password',
            ])
            ->assertSessionHasErrors('current_password');

        $this->assertNull($user->refresh()->pending_email);
        Notification::assertNothingSent();
    }

    public function test_the_confirm_link_swaps_the_address_in_and_tells_the_old_one()
    {
        Notification::fake();
        $user = User::factory()->create(['email' => 'old@example.com']);
        EmailChange::request($user, 'new@example.com');

        $this->get(EmailChange::confirmUrl($user))->assertRedirect(route('login'));

        $user->refresh();
        $this->assertSame('new@example.com', $user->email);
        $this->assertNull($user->pending_email);
        $this->assertNotNull($user->email_verified_at);
        Notification::assertSentOnDemand(EmailChangeNotice::class, fn ($n, $channels, $notifiable) => $n->stage === EmailChangeNotice::DONE && $notifiable->routes['mail'] === 'old@example.com');

        // The same link again does nothing.
        $this->actingAs($user)->get(EmailChange::confirmUrl($user->forceFill(['pending_email' => null])))->assertRedirect(route('profile.edit'));
        $this->assertSame('new@example.com', $user->refresh()->email);
    }

    public function test_a_link_for_a_replaced_change_does_nothing()
    {
        Notification::fake();
        $user = User::factory()->create(['email' => 'old@example.com']);
        EmailChange::request($user, 'first@example.com');
        $firstLink = EmailChange::confirmUrl($user);
        EmailChange::request($user, 'second@example.com');

        $this->get($firstLink)->assertRedirect(route('login'));

        $user->refresh();
        $this->assertSame('old@example.com', $user->email);
        $this->assertSame('second@example.com', $user->pending_email);
    }

    public function test_an_address_taken_meanwhile_is_not_swapped_in()
    {
        Notification::fake();
        $user = User::factory()->create(['email' => 'old@example.com']);
        EmailChange::request($user, 'new@example.com');
        $link = EmailChange::confirmUrl($user);
        User::factory()->create(['email' => 'new@example.com']);

        $this->get($link);

        $user->refresh();
        $this->assertSame('old@example.com', $user->email);
        $this->assertNull($user->pending_email);
    }

    public function test_an_unsigned_or_tampered_confirm_link_is_refused()
    {
        Notification::fake();
        $user = User::factory()->create(['email' => 'old@example.com']);
        EmailChange::request($user, 'new@example.com');

        $this->get(route('email-change.confirm', ['user' => $user->id, 'hash' => sha1('new@example.com')]))->assertForbidden();
        $this->get(EmailChange::confirmUrl($user).'x')->assertForbidden();

        $this->assertSame('old@example.com', $user->refresh()->email);
    }

    public function test_the_old_address_can_stop_the_change_with_a_button()
    {
        Notification::fake();
        $user = User::factory()->create(['email' => 'old@example.com']);
        EmailChange::request($user, 'new@example.com');
        $stop = EmailChange::cancelUrl($user);

        // Opening the link (as a mail scanner would) changes nothing.
        $this->get($stop)->assertOk()->assertSee('Stop this change')->assertSee('new@example.com');
        $this->assertSame('new@example.com', $user->refresh()->pending_email);

        $this->post($this->get($stop)->viewData('stopUrl'))->assertRedirect();

        $this->assertNull($user->refresh()->pending_email);
        $this->get($stop)->assertOk()->assertSee('Change stopped')->assertSee('old@example.com');
        $this->get($stop)->assertOk()->assertSee('Nothing to stop');
    }

    public function test_a_stop_link_for_a_replaced_change_stops_nothing()
    {
        Notification::fake();
        $user = User::factory()->create(['email' => 'old@example.com']);
        EmailChange::request($user, 'first@example.com');
        $stop = EmailChange::cancelUrl($user);
        EmailChange::request($user, 'second@example.com');

        // The older link must not offer to stop the newer change.
        $this->get($stop)->assertOk()->assertSee('Nothing to stop')->assertDontSee('second@example.com')->assertDontSee('Stop this change?');
        $this->post($this->get($stop)->viewData('stopUrl'))->assertRedirect();

        $this->assertSame('second@example.com', $user->refresh()->pending_email);
    }

    public function test_a_stop_link_for_a_confirmed_change_says_so()
    {
        Notification::fake();
        $user = User::factory()->create(['email' => 'old@example.com']);
        EmailChange::request($user, 'new@example.com');
        $stop = EmailChange::cancelUrl($user);
        $this->get(EmailChange::confirmUrl($user));

        $this->get($stop)->assertOk()->assertSee('This change was already confirmed')->assertSee('new@example.com');
    }

    public function test_a_waiting_change_can_be_stopped_or_its_link_resent_from_settings()
    {
        Notification::fake();
        $user = User::factory()->create(['email' => 'old@example.com']);
        EmailChange::request($user, 'new@example.com');

        $this->actingAs($user)->get(route('profile.edit'))
            ->assertInertia(fn (Assert $page) => $page->where('pendingEmail', 'new@example.com')->where('emailLinkMinutes', 60));

        $this->actingAs($user)->post(route('email-change.resend'))->assertRedirect(route('profile.edit'));
        Notification::assertSentOnDemandTimes(ConfirmNewEmail::class, 2);

        $this->actingAs($user)->delete(route('email-change.cancel'))->assertRedirect(route('profile.edit'));
        $this->assertNull($user->refresh()->pending_email);
        $this->assertSame('old@example.com', $user->email);
    }

    public function test_an_unconfirmed_address_is_simply_replaced()
    {
        Notification::fake();
        $user = User::factory()->unverified()->create(['email' => 'typo@example.con']);

        $response = $this
            ->actingAs($user)
            ->patch(route('profile.update'), [
                'first_name' => 'Test',
                'last_name' => 'User',
                'email' => 'test@example.com',
            ]);

        // A new address goes back to "Check your email", with a link already sent to it.
        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('verification.notice'));

        $user->refresh();

        $this->assertSame('test@example.com', $user->email);
        $this->assertNull($user->email_verified_at);
        $this->assertNull($user->pending_email);
        Notification::assertSentTo($user, VerifyEmail::class);
    }

    public function test_email_is_stored_in_lowercase_so_the_user_can_still_log_in()
    {
        Notification::fake();
        $user = User::factory()->create();

        $this
            ->actingAs($user)
            ->patch(route('profile.update'), [
                'first_name' => 'Test',
                'last_name' => 'User',
                'email' => 'Test@Example.com',
                'current_password' => 'password',
            ])
            ->assertSessionHasNoErrors();

        $this->assertSame('test@example.com', $user->refresh()->pending_email);
        $this->get(EmailChange::confirmUrl($user));
        $this->assertSame('test@example.com', $user->refresh()->email);

        $this->post(route('logout'));

        $this->post(route('login.store'), [
            'email' => 'Test@Example.com',
            'password' => 'password',
        ]);

        $this->assertAuthenticatedAs($user);
    }

    public function test_email_must_be_unique_regardless_of_case()
    {
        User::factory()->create(['email' => 'taken@example.com']);

        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->from(route('profile.edit'))
            ->patch(route('profile.update'), [
                'first_name' => 'Test',
                'last_name' => 'User',
                'email' => 'Taken@Example.com',
            ]);

        $response
            ->assertSessionHasErrors('email')
            ->assertRedirect(route('profile.edit'));
    }

    public function test_email_verification_status_is_unchanged_when_the_email_address_is_unchanged()
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->patch(route('profile.update'), [
                'first_name' => 'Test',
                'last_name' => 'User',
                'email' => $user->email,
            ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('profile.edit'));

        $this->assertNotNull($user->refresh()->email_verified_at);
    }

    public function test_user_can_delete_their_account()
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->delete(route('profile.destroy'), [
                'password' => 'password',
            ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('home'));

        $this->assertGuest();
        $this->assertNull($user->fresh());
    }

    public function test_deleting_an_account_from_the_settings_page_is_a_full_page_visit()
    {
        $user = User::factory()->create();
        $version = (new HandleInertiaRequests)->version(request());

        $this->actingAs($user)
            ->withHeaders(['X-Inertia' => 'true', 'X-Inertia-Version' => (string) $version])
            ->delete(route('profile.destroy'), ['password' => 'password'])
            ->assertStatus(409)
            ->assertHeader('X-Inertia-Location', route('home'));

        $this->assertGuest();
        $this->assertNull($user->fresh());
    }

    public function test_correct_password_must_be_provided_to_delete_account()
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->from(route('profile.edit'))
            ->delete(route('profile.destroy'), [
                'password' => 'wrong-password',
            ]);

        $response
            ->assertSessionHasErrors('password')
            ->assertRedirect(route('profile.edit'));

        $this->assertNotNull($user->fresh());
    }
}
