<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\WarriorSignup;
use App\Support\Attribution;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class WarriorsPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_page_shows_the_four_aces_the_deck_and_the_signup(): void
    {
        $page = $this->get('/warriors')->assertOk()
            ->assertSee('<title>African Warriors, coming soon | Matchday Africa</title>', false)
            ->assertSee('African Warriors, coming soon')
            ->assertSee('A deck of 54 cards')
            ->assertSee('action="'.route('warriors.signup').'"', false)
            ->assertSee('name="website"', false)
            ->assertSee("We'll use your email only to tell you when the deck is ready.", false)
            ->assertSee('<meta property="og:image" content="'.asset('images/warriors/sundiata-ace-of-spades.jpg').'">', false);

        foreach (['Sundiata', 'A of Spades', 'Shaka', 'A of Clubs', 'Menelik II', 'A of Hearts', 'Njinga', 'A of Diamonds'] as $text) {
            $page->assertSee($text);
        }
        foreach (config('warriors.cards') as $i => $card) {
            $this->assertFileExists(public_path($card['image']));
            $page->assertSee('src="'.asset($card['image']).'"', false)->assertSee('alt="'.e($card['alt']).'"', false);
        }
        $this->assertSame(1, substr_count($page->getContent(), 'fetchpriority="high"'));
        $this->assertSame(count(config('warriors.cards')) - 1, substr_count($page->getContent(), 'loading="lazy" '));
    }

    public function test_page_names_no_price_date_or_checkout(): void
    {
        $html = $this->get('/warriors')->assertOk()->getContent();
        $main = substr($html, strpos($html, 'class="md-warriors"'), strpos($html, '</section>', strpos($html, 'class="md-warriors"')) - strpos($html, 'class="md-warriors"'));

        foreach (['£', '₦', '$', 'price', 'checkout', 'buy', 'pre-order', 'release date', '/shop'] as $word) {
            $this->assertStringNotContainsStringIgnoringCase($word, $main, "Found '{$word}' on /warriors");
        }
    }

    public function test_signup_is_stored_once_with_its_campaign(): void
    {
        $this->withCookie(Attribution::COOKIE, json_encode(['utm_source' => 'tiktok', 'utm_medium' => 'social', 'utm_campaign' => 'warriors']))
            ->post('/warriors', ['email' => ' Fan@Example.com '])
            ->assertRedirect(route('warriors').'#warriors-signup')->assertSessionHas('warriors_signed_up');

        $this->assertDatabaseHas('warrior_signups', ['email' => 'fan@example.com', 'utm_source' => 'tiktok', 'utm_campaign' => 'warriors']);
        $this->assertNotNull(WarriorSignup::first()->consented_at);

        $this->followingRedirects()->post('/warriors', ['email' => 'FAN@example.com'])->assertOk()->assertSee("You're on the list.");
        $this->assertDatabaseCount('warrior_signups', 1);
        $this->assertDatabaseCount('email_subscribers', 0);
    }

    public function test_bad_emails_and_the_honeypot_are_refused(): void
    {
        $this->from('/warriors')->post('/warriors', ['email' => 'not-an-email'])->assertSessionHasErrors('email');
        $this->from('/warriors')->post('/warriors', ['email' => 'bot@example.com', 'website' => 'http://spam.example'])->assertSessionHasErrors('website');
        $this->post('/warriors', [])->assertSessionHasErrors('email');
        $this->assertDatabaseCount('warrior_signups', 0);
    }

    public function test_json_signups_get_a_json_answer(): void
    {
        $this->postJson('/warriors', ['email' => 'fan@example.com'])->assertOk()->assertJson(['ok' => true]);
        $this->postJson('/warriors', ['email' => 'nope'])->assertStatus(422);
    }

    public function test_signups_are_rate_limited(): void
    {
        foreach (range(1, 6) as $i) {
            $this->post('/warriors', ['email' => "fan{$i}@example.com"])->assertRedirect();
        }
        $this->post('/warriors', ['email' => 'fan7@example.com'])->assertStatus(429);
    }

    public function test_admins_list_and_export_signups_and_nobody_else_can(): void
    {
        WarriorSignup::create(['email' => 'first@example.com', 'utm_source' => 'x', 'consented_at' => now()]);
        WarriorSignup::create(['email' => 'second@example.com', 'utm_campaign' => '=HYPERLINK("http://evil")', 'consented_at' => now()]);
        $admin = User::factory()->create(['is_admin' => true]);
        $fan = User::factory()->create();

        $this->get('/admin/warriors')->assertRedirect(route('login'));
        $this->get('/admin/warriors/export.csv')->assertRedirect(route('login'));
        $this->actingAs($fan)->get('/admin/warriors')->assertStatus(403);
        $this->actingAs($fan)->get('/admin/warriors/export.csv')->assertStatus(403);

        $this->actingAs($admin)->get('/admin/warriors')->assertOk()
            ->assertSee('first@example.com')->assertSee('second@example.com')->assertSee('Download CSV');

        $csv = $this->actingAs($admin)->get('/admin/warriors/export.csv')->assertOk()
            ->assertHeader('content-type', 'text/csv; charset=UTF-8')->streamedContent();
        $lines = array_values(array_filter(explode("\n", $csv)));
        $this->assertSame('email,signed_up_at_utc,utm_source,utm_medium,utm_campaign', $lines[0]);
        $this->assertCount(3, $lines);
        $this->assertStringStartsWith('first@example.com,', $lines[1]);
        $this->assertStringContainsString("'=HYPERLINK", $lines[2]);
    }

    public function test_sitemap_lists_the_page(): void
    {
        Cache::forget('sitemap.xml');
        $this->get('/sitemap.xml')->assertOk()->assertSee('<loc>'.route('warriors').'</loc>', false);
    }
}
