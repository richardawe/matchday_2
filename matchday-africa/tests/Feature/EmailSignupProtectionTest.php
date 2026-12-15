<?php

namespace Tests\Feature;

use App\Http\Controllers\EmailSubscriptionController;
use App\Mail\ConfirmWeekendEmail;
use App\Models\EmailSubscriber;
use App\Support\EmailAddressCheck;
use App\Support\Turnstile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\TestCase;

/** The five protections on the footer weekend email signup (POST /subscribe). */
class EmailSignupProtectionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        config(['services.turnstile.secret_key' => 'test-secret', 'services.turnstile.site_key' => 'test-site-key', 'services.subscribe.hourly_cap' => 30]);
        Http::fake([Turnstile::VERIFY_URL => fn ($request) => Http::response(['success' => $request['response'] === 'good-token'])]);
        $this->app->instance(EmailAddressCheck::class, new EmailAddressCheck(fn (string $domain) => $domain !== 'no-mail-host.org'));
        $this->withoutMiddleware(ThrottleRequests::class); // the per-IP throttle is not what these tests check
    }

    private function signUp(string $email, ?string $token = 'good-token')
    {
        return $this->from('/terms')->post(route('subscribe'), array_filter(['email' => $email, Turnstile::FIELD => $token]));
    }

    public function test_a_normal_signup_stores_one_unconfirmed_row_and_sends_one_email(): void
    {
        $this->signUp('fan@example.org')->assertRedirect()->assertSessionHas('subscribed', EmailSubscriptionController::NEUTRAL);

        $subscriber = EmailSubscriber::sole();
        $this->assertNull($subscriber->confirmed_at);
        $this->assertNotNull($subscriber->confirmation_token);
        $this->assertNotNull($subscriber->last_emailed_at);
        Mail::assertSent(ConfirmWeekendEmail::class, fn ($mail) => $mail->hasTo('fan@example.org'));
        Mail::assertSentCount(1);
        Http::assertSent(fn ($request) => $request['secret'] === 'test-secret' && $request['response'] === 'good-token');
    }

    public function test_the_confirm_link_asks_then_confirms(): void
    {
        $this->signUp('fan@example.org');
        $subscriber = EmailSubscriber::sole();
        $text = (new ConfirmWeekendEmail($subscriber))->render();
        $this->assertStringContainsString(route('subscribe.confirm', $subscriber->confirmation_token), $text);
        $this->assertStringNotContainsString('—', $text);

        // Opening the link (as a mail scanner would) confirms nothing.
        $this->get(route('subscribe.confirm', $subscriber->confirmation_token))->assertOk()->assertSee('Confirm my email');
        $this->assertNull($subscriber->fresh()->confirmed_at);

        $this->post(route('subscribe.confirm.store', $subscriber->confirmation_token))->assertRedirect(route('subscribe.confirm', $subscriber->confirmation_token));
        $this->assertNotNull($subscriber->fresh()->confirmed_at);
        $this->assertSame(1, EmailSubscriber::active()->count());

        $this->get(route('subscribe.confirm', Str::random(48)))->assertOk()->assertSee('This link has expired.');
    }

    public function test_the_form_renders_the_turnstile_widget_when_a_site_key_is_set(): void
    {
        $this->get('/terms')->assertOk()->assertSee('class="cf-turnstile" data-sitekey="test-site-key"', false)
            ->assertSee('challenges.cloudflare.com/turnstile/v0/api.js', false);
    }

    public function test_a_missing_or_failed_token_stores_and_sends_nothing(): void
    {
        $this->signUp('fan@example.org', null)->assertSessionHas('subscribed', EmailSubscriptionController::NEUTRAL);
        $this->signUp('fan@example.org', 'bad-token')->assertSessionHas('subscribed', EmailSubscriptionController::NEUTRAL);

        $this->assertDatabaseCount('email_subscribers', 0);
        Mail::assertNothingSent();
    }

    public function test_without_a_secret_the_challenge_is_skipped(): void
    {
        config(['services.turnstile.secret_key' => '']);
        $this->signUp('fan@example.org', null)->assertSessionHas('subscribed');

        Mail::assertSentCount(1);
        Http::assertNothingSent();
    }

    public function test_a_repeat_within_a_day_sends_nothing_and_after_a_day_sends_once_more(): void
    {
        $this->signUp('fan@example.org');
        $this->signUp('FAN@example.org ')->assertSessionHas('subscribed', EmailSubscriptionController::NEUTRAL);
        $this->travel(23)->hours();
        $this->signUp('fan@example.org');

        Mail::assertSentCount(1);
        $this->assertDatabaseCount('email_subscribers', 1);

        $this->travel(2)->hours();
        $this->signUp('fan@example.org');
        Mail::assertSentCount(2);
        $this->assertDatabaseCount('email_subscribers', 1);
    }

    public function test_the_31st_signup_in_an_hour_sends_and_stores_nothing(): void
    {
        for ($i = 1; $i <= 31; $i++) {
            $this->signUp("fan{$i}@example.org")->assertSessionHas('subscribed', EmailSubscriptionController::NEUTRAL);
        }

        Mail::assertSentCount(30);
        $this->assertDatabaseCount('email_subscribers', 30);
        $this->assertDatabaseMissing('email_subscribers', ['email' => 'fan31@example.org']);

        $this->travel(61)->minutes(); // the hour rolls on
        $this->signUp('fan31@example.org');
        Mail::assertSentCount(31);
    }

    public function test_undeliverable_and_disposable_addresses_get_nothing(): void
    {
        $this->signUp('fan@no-mail-host.org')->assertSessionHas('subscribed', EmailSubscriptionController::NEUTRAL);
        $this->signUp('fan@mailinator.com')->assertSessionHas('subscribed', EmailSubscriptionController::NEUTRAL);
        $this->signUp('fan@inbox.yopmail.com');

        $this->assertDatabaseCount('email_subscribers', 0);
        Mail::assertNothingSent();
    }

    public function test_an_unsubscribed_or_confirmed_address_gets_no_email(): void
    {
        foreach (['gone@example.org' => ['unsubscribed_at' => now()], 'in@example.org' => ['confirmed_at' => now()]] as $email => $state) {
            EmailSubscriber::create(['email' => $email, 'list' => 'weekend', 'unsubscribe_token' => Str::random(48), 'consented_at' => now()->subMonth()] + $state);
        }

        $this->signUp('gone@example.org')->assertSessionHas('subscribed', EmailSubscriptionController::NEUTRAL);
        $this->signUp('in@example.org')->assertSessionHas('subscribed', EmailSubscriptionController::NEUTRAL);

        Mail::assertNothingSent();
        $this->assertNotNull(EmailSubscriber::where('email', 'gone@example.org')->value('unsubscribed_at'));
    }

    public function test_json_answers_are_the_same_whatever_happened(): void
    {
        EmailSubscriber::create(['email' => 'gone@example.org', 'list' => 'weekend', 'unsubscribe_token' => Str::random(48), 'consented_at' => now(), 'unsubscribed_at' => now()]);
        $answers = collect(['new@example.org' => 'good-token', 'gone@example.org' => 'good-token', 'bot@example.org' => 'bad-token'])
            ->map(fn ($token, $email) => $this->postJson(route('subscribe'), ['email' => $email, Turnstile::FIELD => $token])->assertOk()->json())
            ->unique();

        $this->assertCount(1, $answers);
        Mail::assertSentCount(1);
    }

    public function test_the_address_checker_rules(): void
    {
        $check = new EmailAddressCheck(fn () => true);
        $this->assertTrue($check->deliverable('fan@gmail.com'));
        $this->assertFalse($check->deliverable('not an email'));
        $this->assertFalse($check->deliverable('fan@localhost'));
        $this->assertFalse($check->deliverable('fan@mailinator.com'));
        $this->assertFalse((new EmailAddressCheck(fn () => false))->deliverable('fan@gmail.com'));
        $this->assertFalse((new EmailAddressCheck(fn () => throw new \RuntimeException('dns')))->deliverable('fan@gmail.com'));

        $this->assertTrue(EmailAddressCheck::mxAcceptsMail([['host' => 'gmail.com', 'pri' => 5, 'target' => 'gmail-smtp-in.l.google.com']]));
        $this->assertFalse(EmailAddressCheck::mxAcceptsMail([['host' => 'example.com', 'pri' => 0, 'target' => '']]));
        $this->assertFalse(EmailAddressCheck::mxAcceptsMail([['host' => 'example.com', 'pri' => 0, 'target' => '.']]));
    }
}
