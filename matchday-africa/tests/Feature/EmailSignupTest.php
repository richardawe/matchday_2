<?php

namespace Tests\Feature;

use App\Models\EmailSubscriber;
use App\Models\User;
use App\Support\Attribution;
use App\Support\EmailAddressCheck;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class EmailSignupTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        config(['services.turnstile.secret_key' => null, 'services.turnstile.site_key' => null]);
        $this->app->instance(EmailAddressCheck::class, new EmailAddressCheck(fn () => true));
    }

    public function test_footer_offers_the_optional_weekend_email(): void
    {
        $this->get('/terms')->assertOk()->assertSee('Get weekend fixtures + results')->assertSee('action="'.route('subscribe').'"', false)
            ->assertDontSee('cf-turnstile', false);
    }

    public function test_signup_is_stored_with_its_page_and_campaign(): void
    {
        $this->withCookie(Attribution::COOKIE, json_encode(['utm_source' => 'x', 'utm_campaign' => 'reel']))
            ->from('/matches/12')
            ->post(route('subscribe'), ['email' => 'Fan@Example.org ', 'source' => '/matches/12?tab=stats'])
            ->assertRedirect()->assertSessionHas('subscribed');

        $this->assertDatabaseHas('email_subscribers', ['email' => 'fan@example.org', 'list' => 'weekend', 'source' => '/matches/12', 'utm_source' => 'x', 'utm_campaign' => 'reel', 'confirmed_at' => null]);
    }

    public function test_bots_filling_the_honeypot_and_bad_emails_are_rejected(): void
    {
        $this->post(route('subscribe'), ['email' => 'bot@example.org', 'website' => 'spam'])->assertSessionHasErrors('website');
        $this->post(route('subscribe'), ['email' => 'not-an-email'])->assertSessionHasErrors('email');
        $this->assertDatabaseCount('email_subscribers', 0);
        Mail::assertNothingSent();
    }

    public function test_unsubscribe_link_works_and_signing_up_again_does_not_resubscribe(): void
    {
        $this->post(route('subscribe'), ['email' => 'fan@example.org']);
        $subscriber = EmailSubscriber::firstOrFail();
        $subscriber->forceFill(['confirmed_at' => now()])->save();

        $this->get(route('unsubscribe', $subscriber->unsubscribe_token))->assertOk()->assertSee('unsubscribed.');
        $this->assertNotNull($subscriber->fresh()->unsubscribed_at);

        $this->travel(2)->days();
        $this->post(route('subscribe'), ['email' => 'fan@example.org'])->assertSessionHas('subscribed');
        $this->assertNotNull($subscriber->fresh()->unsubscribed_at);
        $this->assertDatabaseCount('email_subscribers', 1);
        Mail::assertSentCount(1); // only the first confirmation
    }

    public function test_signups_page_counts_email_subscribers(): void
    {
        $this->post(route('subscribe'), ['email' => 'fan@example.org', 'source' => '/reels']);

        $this->actingAs(User::factory()->create(['is_admin' => true]))->get(route('admin.users.index'))->assertOk()
            ->assertSee('EMAIL SUBSCRIBERS')->assertSee('direct · /reels');
    }

    public function test_only_confirmed_subscribers_are_active(): void
    {
        $this->post(route('subscribe'), ['email' => 'fan@example.org']);
        $this->assertSame(0, EmailSubscriber::active()->count());

        EmailSubscriber::firstOrFail()->forceFill(['confirmed_at' => now()])->save();
        $this->assertSame(1, EmailSubscriber::active()->count());

        EmailSubscriber::firstOrFail()->forceFill(['unsubscribed_at' => now()])->save();
        $this->assertSame(0, EmailSubscriber::active()->count());
    }
}
