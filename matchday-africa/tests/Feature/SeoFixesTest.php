<?php

namespace Tests\Feature;

use App\Http\Middleware\CanonicalUrl;
use App\Http\Middleware\PublicPageCache;
use App\Models\FootballMatch;
use App\Models\League;
use App\Models\Team;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/** December 2026 SEO fixes: https and /index.php redirects, compression, short caching, one H1, Beat the Griot links. */
class SeoFixesTest extends TestCase
{
    use RefreshDatabase;

    private ?League $league = null;

    // 1. http → https

    public function test_plain_http_301s_to_the_same_https_url_with_path_and_query(): void
    {
        config(['app.force_https' => true]);

        $this->get('http://matchday.africa/')->assertStatus(301)->assertRedirect('https://matchday.africa/');
        $this->get('http://matchday.africa/blogs?page=2&utm_source=x')->assertStatus(301)
            ->assertRedirect('https://matchday.africa/blogs?page=2&utm_source=x');
        $this->post('http://matchday.africa/subscribe')->assertStatus(308);
    }

    public function test_https_requests_and_forwarded_https_are_served_without_a_loop(): void
    {
        config(['app.force_https' => true]);

        $this->get('https://matchday.africa/privacy')->assertOk();
        $this->get('http://matchday.africa/privacy', ['X-Forwarded-Proto' => 'https'])->assertOk();
        $this->get('http://localhost/privacy')->assertOk(); // server-side checks on the box itself
    }

    public function test_http_is_left_alone_when_app_url_is_not_https(): void
    {
        config(['app.force_https' => false]);

        $this->get('http://matchday.africa/privacy')->assertOk();
    }

    // 2. /index.php/<path>

    public function test_index_php_paths_301_to_the_clean_path(): void
    {
        $this->get('/index.php/blogs')->assertStatus(301)->assertRedirect('http://localhost/blogs');
        $this->get('/index.php/blogs?page=2')->assertRedirect('http://localhost/blogs?page=2');
        $this->get('/index.php')->assertRedirect('http://localhost/');
        $this->get('/index.php/')->assertRedirect('http://localhost/');

        // Behind a proxy that ends TLS, the clean address stays https.
        $this->get('http://matchday.africa/index.php/blogs', ['X-Forwarded-Proto' => 'https'])->assertRedirect('https://matchday.africa/blogs');

        config(['app.force_https' => true]);
        // One hop for both problems at once.
        $this->get('http://matchday.africa/index.php/blogs?x=1')->assertStatus(301)->assertRedirect('https://matchday.africa/blogs?x=1');
    }

    public function test_canonical_is_always_the_clean_url(): void
    {
        $this->assertSame('https://matchday.africa/blogs', CanonicalUrl::cleanUrl('https://matchday.africa/index.php/blogs'));
        $this->assertSame('https://matchday.africa', CanonicalUrl::cleanUrl('https://matchday.africa/index.php'));
        $this->assertSame('https://matchday.africa/blogs/index.php-tips', CanonicalUrl::cleanUrl('https://matchday.africa/blogs/index.php-tips'));

        $this->get('/blogs')->assertOk()->assertSee('<link rel="canonical" href="http://localhost/blogs">', false);
    }

    // 3. Compression and caching

    public function test_html_is_gzipped_when_the_browser_accepts_it(): void
    {
        $response = $this->get('/privacy', ['Accept-Encoding' => 'gzip, deflate']);

        $response->assertOk()->assertHeader('Content-Encoding', 'gzip');
        $this->assertStringContainsString('Accept-Encoding', (string) $response->headers->get('Vary'));
        $html = gzdecode($response->getContent());
        $this->assertStringContainsString('<title>Privacy policy | Matchday Africa</title>', $html);
        $this->assertSame((string) strlen($response->getContent()), $response->headers->get('Content-Length'));

        $this->get('/privacy')->assertOk()->assertHeaderMissing('Content-Encoding');
        $this->get('/privacy', ['Accept-Encoding' => 'gzip;q=0'])->assertHeaderMissing('Content-Encoding');
        $this->get('/sitemap.xml', ['Accept-Encoding' => 'gzip'])->assertHeaderMissing('Content-Encoding');
    }

    public function test_guests_get_a_short_public_cache_on_the_listed_pages_only(): void
    {
        config(['radio.enabled' => true]);
        $finished = $this->match(['status' => 'FINISHED', 'home_score' => 2, 'away_score' => 1]);
        $upcoming = $this->match(['status' => 'SCHEDULED', 'match_date' => now('UTC')->addDay()]);

        foreach (['/', '/matches', '/listen', '/blogs', route('matches.show', $finished)] as $url) {
            $this->assertSame($this->directives(PublicPageCache::HEADER), $this->directives($this->cacheControl($this->get($url)->assertOk())), $url);
        }
        $this->assertStringNotContainsString('public', $this->cacheControl($this->get(route('matches.show', $upcoming))->assertOk()));
        $this->assertStringNotContainsString('public', $this->cacheControl($this->get('/privacy')->assertOk()));

        $user = User::factory()->create();
        foreach (['/', '/matches', '/blogs', route('matches.show', $finished)] as $url) {
            $this->assertStringContainsString('private', $this->cacheControl($this->actingAs($user)->get($url)->assertOk()), $url);
        }
    }

    public function test_public_pages_send_an_expires_matching_their_max_age_so_the_host_adds_none(): void
    {
        config(['radio.enabled' => true]);
        $finished = $this->match(['status' => 'FINISHED', 'home_score' => 2, 'away_score' => 1]);

        foreach (['/', '/matches', '/listen', '/blogs', route('matches.show', $finished)] as $url) {
            $response = $this->get($url)->assertOk();
            $this->assertContains('max-age=60', $this->directives($this->cacheControl($response)), $url);
            $this->assertContains('public', $this->directives($this->cacheControl($response)), $url);
            $this->assertExpiresIn($response, 60, $url);
        }
    }

    public function test_sitemap_sends_an_expires_matching_its_max_age(): void
    {
        $response = $this->get('/sitemap.xml')->assertOk();

        $this->assertContains('max-age=3600', $this->directives($this->cacheControl($response)));
        $this->assertExpiresIn($response, 3600, 'sitemap');
    }

    public function test_stream_feed_is_no_store_with_an_expired_expires(): void
    {
        config(['stream.enabled' => true]);
        $response = $this->getJson('/stream/feed')->assertOk();

        $this->assertContains('no-store', $this->directives($this->cacheControl($response)));
        $expires = (string) $response->headers->get('Expires');
        $this->assertTrue($expires === '0' || strtotime($expires) < time(), "Expires: {$expires}");
    }

    public function test_signed_in_pages_and_the_score_api_keep_their_private_headers(): void
    {
        $user = User::factory()->create();
        foreach (['/', '/matches', '/blogs'] as $url) {
            $response = $this->actingAs($user)->get($url)->assertOk();
            $this->assertStringContainsString('private', $this->cacheControl($response), $url);
            $this->assertNoFutureExpires($response, $url);
        }

        $pulse = $this->get('/api/matchday-pulse')->assertOk();
        $this->assertStringNotContainsString('public', $this->cacheControl($pulse));
        $this->assertNoFutureExpires($pulse, 'pulse');
    }

    private function assertExpiresIn($response, int $seconds, string $label): void
    {
        $expires = (string) $response->headers->get('Expires');
        $this->assertMatchesRegularExpression('/^[A-Z][a-z]{2}, \d{2} [A-Z][a-z]{2} \d{4} \d{2}:\d{2}:\d{2} GMT$/', $expires, $label);
        $this->assertEqualsWithDelta(time() + $seconds, strtotime($expires), 5, $label);
    }

    private function assertNoFutureExpires($response, string $label): void
    {
        $expires = $response->headers->get('Expires');
        $this->assertTrue($expires === null || strtotime((string) $expires) <= time(), "{$label} Expires: {$expires}");
    }

    // 4. One H1

    public function test_each_listed_page_has_exactly_one_h1_with_the_agreed_words(): void
    {
        config(['home.v2' => true, 'radio.enabled' => true]);
        $finished = $this->match(['status' => 'FINISHED', 'home_score' => 2, 'away_score' => 1]);
        $upcoming = $this->match(['status' => 'SCHEDULED', 'match_date' => now('UTC')->addDay()]);

        $this->assertSame(['Matchday Africa: live football for African fans'], $this->h1s($this->get('/')));
        $this->assertSame(['Live scores and fixtures today'], $this->h1s($this->get('/matches')));
        $this->assertSame(['Matchday Radio'], $this->h1s($this->get('/listen')));
        $this->assertSame(['Arsenal FC 2–1 Chelsea FC'], $this->h1s($this->get(route('matches.show', $finished))));
        $this->assertSame(['Arsenal FC v Chelsea FC'], $this->h1s($this->get(route('matches.show', $upcoming))));

        // Signed in, the welcome line is a second-level heading now.
        $this->assertCount(1, $this->h1s($this->actingAs(User::factory()->create())->get('/')));
    }

    // 5. Beat the Griot links and the sitemap

    public function test_menu_and_article_sidebar_link_to_beat_the_griot_not_predictions(): void
    {
        config(['griot_challenge.enabled' => true]);
        $blog = \App\Models\Blog::create(['title' => 'Osimhen returns', 'slug' => 'osimhen-returns', 'excerpt' => 'Back.', 'content' => str_repeat('Story. ', 20),
            'status' => 'published', 'published_at' => now()->subHour()]);

        $griot = 'href="'.route('griot.challenge').'"';
        $predictions = 'href="'.route('predictions.index').'"';
        foreach (['/matches', route('blogs.show', $blog)] as $url) {
            $html = $this->get($url)->assertOk()->getContent();
            $this->assertTrue((bool) preg_match('#<nav\b.*?</nav>#s', $html, $nav), $url);
            $this->assertStringContainsString($griot, $nav[0], $url);
            $this->assertStringNotContainsString($predictions, $nav[0], $url);
        }
        $html = $this->get(route('blogs.show', $blog))->getContent();
        $this->assertTrue((bool) preg_match('#<aside class="md-article-rail">.*?</aside>#s', $html, $rail));
        $this->assertStringContainsString($griot, $rail[0]);
        $this->assertStringNotContainsString($predictions, $rail[0]);

        // While the challenge is off the menu goes straight to the match centre, as /predictions would.
        config(['griot_challenge.enabled' => false]);
        preg_match('#<nav\b.*?</nav>#s', $this->get('/blogs')->getContent(), $nav);
        $this->assertStringContainsString('href="'.route('matches.index').'"', $nav[0]);
        $this->assertStringNotContainsString($predictions, $nav[0]);
    }

    public function test_sitemap_lists_beat_the_griot_and_start_with_lastmod(): void
    {
        config(['griot_challenge.enabled' => true]);
        Cache::forget('sitemap.xml');

        $xml = $this->get('/sitemap.xml')->assertOk()->getContent();

        $this->assertMatchesRegularExpression('#<url><loc>'.preg_quote(route('griot.challenge'), '#').'</loc><lastmod>[^<]+</lastmod>#', $xml);
        $this->assertMatchesRegularExpression('#<url><loc>'.preg_quote(route('start'), '#').'</loc><lastmod>[^<]+</lastmod>#', $xml);
    }

    /** Cache-Control directives in any order (Symfony sorts them). */
    private function directives(string $header): array
    {
        $parts = array_map('trim', explode(',', $header));
        sort($parts);

        return $parts;
    }

    private function cacheControl($response): string
    {
        return (string) $response->headers->get('Cache-Control');
    }

    /** @return list<string> the text of every <h1> on the page */
    private function h1s($response): array
    {
        $response->assertOk();
        preg_match_all('#<h1\b[^>]*>(.*?)</h1>#s', $response->getContent(), $m);

        return array_map(fn ($h) => trim(preg_replace('/\s+/', ' ', html_entity_decode(strip_tags($h)))), $m[1]);
    }

    private function match(array $attributes): FootballMatch
    {
        $this->league ??= League::create(['football_data_id' => 2021, 'name' => 'Premier League', 'short_code' => 'PL']);
        $team = fn ($name) => Team::firstOrCreate(['name' => $name])->id;

        return FootballMatch::withoutEvents(fn () => FootballMatch::create($attributes + ['league_id' => $this->league->id,
            'match_date' => now('UTC')->subHours(3), 'home_team_id' => $team('Arsenal FC'), 'away_team_id' => $team('Chelsea FC')]));
    }
}
