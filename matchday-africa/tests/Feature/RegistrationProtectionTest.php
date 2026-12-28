<?php

namespace Tests\Feature;

use App\Http\Controllers\Auth\RegisteredUserController;
use App\Models\User;
use App\Models\WarriorSignup;
use App\Support\DisposableDomains;
use App\Support\Turnstile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/** POST /register: Cloudflare visitor IP, Turnstile, honeypot, disposable domains, rate limit and the 48-hour ban. */
class RegistrationProtectionTest extends TestCase
{
    use RefreshDatabase;

    private const CF_PEER = '173.245.48.10';

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        config(['services.turnstile.secret_key' => 'test-secret', 'services.turnstile.site_key' => 'test-site-key']);
        Http::fake([Turnstile::VERIFY_URL => fn ($request) => Http::response(['success' => $request['response'] === 'good-token'])]);
        Route::get('/_test/ip', fn (Request $request) => $request->ip());
    }

    private function register(array $overrides = [], string $ip = '203.0.113.7')
    {
        return $this->withServerVariables(['REMOTE_ADDR' => $ip])->from('/register')->post('/register', array_filter(array_merge([
            'name' => 'Ada Fan',
            'email' => 'ada@example.org',
            'password' => 'password-123',
            'password_confirmation' => 'password-123',
            Turnstile::FIELD => 'good-token',
        ], $overrides), fn ($value) => $value !== null));
    }

    public function test_a_normal_registration_reaches_the_dashboard(): void
    {
        $this->register()->assertRedirect(route('dashboard', absolute: false));

        $this->assertAuthenticated();
        $this->assertSame('ada@example.org', User::sole()->email);
        Http::assertSent(fn ($request) => $request['response'] === 'good-token' && $request['remoteip'] === '203.0.113.7');
    }

    public function test_the_quick_form_without_confirmation_still_works(): void
    {
        $this->register(['password_confirmation' => null, 'return' => '/matches'])->assertRedirect(url('/matches'));
        $this->assertAuthenticated();
    }

    public function test_both_forms_render_the_honeypot_and_turnstile_widget(): void
    {
        $this->get('/register')->assertOk()
            ->assertSee('name="website"', false)
            ->assertSee('class="cf-turnstile" data-sitekey="test-site-key"', false);
        $this->assertStringContainsString('class="cf-turnstile"', view('partials.signup-options')->render());
        $this->assertStringContainsString('name="website"', view('partials.signup-options')->render());
    }

    public function test_a_missing_or_failed_turnstile_token_creates_nobody(): void
    {
        $this->register([Turnstile::FIELD => null])->assertSessionHasErrors(['email' => RegisteredUserController::CHALLENGE]);
        $this->register([Turnstile::FIELD => 'bad-token'])->assertSessionHasErrors('email');

        $this->assertGuest();
        $this->assertDatabaseCount('users', 0);
        // A failed challenge is not a ban: the real visitor can try again.
        $this->register()->assertRedirect(route('dashboard', absolute: false));
    }

    public function test_without_a_secret_turnstile_is_skipped(): void
    {
        config(['services.turnstile.secret_key' => null]);
        $this->register([Turnstile::FIELD => null])->assertRedirect(route('dashboard', absolute: false));
        $this->assertAuthenticated();
        Http::assertNothingSent();
    }

    public function test_a_filled_honeypot_creates_nobody_and_bans_the_ip_for_48_hours(): void
    {
        $this->register(['website' => 'http://spam.example'])->assertSessionHasErrors(['email' => RegisteredUserController::REFUSED]);
        $this->assertGuest();
        $this->assertDatabaseCount('users', 0);

        // The same IP is refused even with a clean form, for 48 hours.
        $this->register(['email' => 'other@example.org'])->assertSessionHasErrors(['email' => RegisteredUserController::REFUSED]);
        $this->assertGuest();
        $this->assertDatabaseCount('users', 0);

        $this->travel(47)->hours();
        $this->register(['email' => 'other@example.org'])->assertSessionHasErrors('email');
        $this->assertDatabaseCount('users', 0);

        $this->travel(2)->hours();
        $this->register(['email' => 'other@example.org'])->assertRedirect(route('dashboard', absolute: false));
        $this->assertAuthenticated();
    }

    public function test_the_ban_is_per_ip(): void
    {
        $this->register(['website' => 'x'], '198.51.100.1');
        $this->register([], '198.51.100.2')->assertRedirect(route('dashboard', absolute: false));
        $this->assertSame(1, User::count());
    }

    public function test_a_disposable_address_from_the_maintained_list_is_refused_and_bans_the_ip(): void
    {
        $this->assertGreaterThan(10000, DisposableDomains::count());
        // 0-mail.com is only in the bundled list, not in the short EmailAddressCheck list.
        $this->assertTrue(DisposableDomains::contains('0-mail.com'));
        $this->assertTrue(DisposableDomains::contains('inbox.mailinator.com'));
        $this->assertFalse(DisposableDomains::contains('gmail.com'));

        $this->register(['email' => 'bot@0-mail.com'])->assertSessionHasErrors(['email' => RegisteredUserController::DISPOSABLE]);
        $this->assertGuest();
        $this->assertDatabaseCount('users', 0);

        $this->register()->assertSessionHasErrors(['email' => RegisteredUserController::REFUSED]);
        $this->assertDatabaseCount('users', 0);
    }

    public function test_registration_is_rate_limited_per_ip(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->register(['email' => 'not-an-email'])->assertSessionHasErrors('email');
        }
        $this->register()->assertStatus(429);
        $this->assertDatabaseCount('users', 0);

        // A different visitor is not limited.
        $this->register([], '198.51.100.9')->assertRedirect(route('dashboard', absolute: false));
    }

    public function test_cf_connecting_ip_is_used_only_from_a_cloudflare_peer(): void
    {
        $this->withServerVariables(['REMOTE_ADDR' => self::CF_PEER])->withHeader('CF-Connecting-IP', '41.58.1.2')
            ->get('/_test/ip')->assertSeeText('41.58.1.2');
        $this->withServerVariables(['REMOTE_ADDR' => '2606:4700::1'])->withHeader('CF-Connecting-IP', '41.58.1.3')
            ->get('/_test/ip')->assertSeeText('41.58.1.3');
    }

    public function test_a_direct_caller_cannot_spoof_cf_connecting_ip(): void
    {
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.50'])->withHeader('CF-Connecting-IP', '41.58.1.2')
            ->get('/_test/ip')->assertSeeText('203.0.113.50');
        // Nonsense from a Cloudflare peer is ignored too.
        $this->withServerVariables(['REMOTE_ADDR' => self::CF_PEER])->withHeader('CF-Connecting-IP', 'not-an-ip')
            ->get('/_test/ip')->assertSeeText(self::CF_PEER);
        // Without the header, the peer address as before.
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.51'])->get('/_test/ip')->assertSeeText('203.0.113.51');
    }

    public function test_a_listed_local_proxy_passes_cf_connecting_ip_only_when_cloudflare_reached_it(): void
    {
        config(['cloudflare.local_proxies' => ['127.0.0.1']]);
        $this->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])
            ->withHeaders(['CF-Connecting-IP' => '41.58.1.2', 'X-Forwarded-For' => '41.58.1.2, '.self::CF_PEER])
            ->get('/_test/ip')->assertSeeText('41.58.1.2');
        $this->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])
            ->withHeaders(['CF-Connecting-IP' => '41.58.1.2', 'X-Forwarded-For' => '203.0.113.60'])
            ->get('/_test/ip')->assertSeeText('127.0.0.1');
        // A proxy that is not listed is not trusted.
        config(['cloudflare.local_proxies' => []]);
        $this->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])
            ->withHeaders(['CF-Connecting-IP' => '41.58.1.2', 'X-Forwarded-For' => self::CF_PEER])
            ->get('/_test/ip')->assertSeeText('127.0.0.1');
    }

    public function test_a_spoofed_header_cannot_dodge_the_ban(): void
    {
        $this->register(['website' => 'x'], '203.0.113.70');
        $this->withHeader('CF-Connecting-IP', '41.58.9.9');
        $this->register([], '203.0.113.70')->assertSessionHasErrors(['email' => RegisteredUserController::REFUSED]);
        $this->assertDatabaseCount('users', 0);
    }

    public function test_warriors_signup_checks_turnstile_and_disposable_domains(): void
    {
        if (!WarriorSignup::ready()) {
            $this->markTestSkipped('warrior_signups is not migrated');
        }
        $this->get('/warriors')->assertOk()->assertSee('class="cf-turnstile"', false);

        $this->post(route('warriors.signup'), ['email' => 'fan@example.org', Turnstile::FIELD => 'bad-token'])->assertSessionHas('warriors_signed_up');
        $this->post(route('warriors.signup'), ['email' => 'bot@0-mail.com', Turnstile::FIELD => 'good-token'])->assertSessionHas('warriors_signed_up');
        $this->assertDatabaseCount('warrior_signups', 0);

        $this->post(route('warriors.signup'), ['email' => 'fan@example.org', Turnstile::FIELD => 'good-token'])->assertSessionHas('warriors_signed_up');
        $this->assertDatabaseCount('warrior_signups', 1);
    }

    public function test_war_council_signup_drops_disposable_addresses(): void
    {
        $this->postJson('/war/api/growth/subscribe', ['email' => 'bot@0-mail.com'])->assertOk()->assertJson(['ok' => true]);
        $this->assertDatabaseCount('war_subscribers', 0);
        $this->postJson('/war/api/growth/subscribe', ['email' => 'fan@example.org'])->assertOk();
        $this->assertDatabaseCount('war_subscribers', 1);
    }
}
