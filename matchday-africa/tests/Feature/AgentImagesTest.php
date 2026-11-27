<?php

namespace Tests\Feature;

use App\Models\AgentAuditLog;
use App\Models\ArticlePublishLog;
use App\Models\Blog;
use App\Models\User;
use App\Services\Agent\AgentAccess;
use App\Services\Agent\AgentImages;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AgentImagesTest extends TestCase
{
    use RefreshDatabase;

    private User $agent;

    private string $token;

    private string $tmp;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.url' => 'https://matchday.africa']);
        [$this->agent] = app(AgentAccess::class)->upsert('agent@matchday.africa', 'Matchday agent', 'correct-horse-battery');
        [, $this->token] = app(AgentAccess::class)->issueToken($this->agent);
        $this->tmp = storage_path('app/testing-agent-images');
        File::ensureDirectoryExists($this->tmp);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->tmp);
        foreach (Storage::disk('public')->files(AgentImages::DIR) as $file) {
            if (str_starts_with(basename($file), 'agent-')) {
                Storage::disk('public')->delete($file);
            }
        }
        parent::tearDown();
    }

    /** A real picture of the given type, made with GD. */
    private function picture(string $type, int $w = 64, int $h = 48): string
    {
        $img = imagecreatetruecolor($w, $h);
        imagefill($img, 0, 0, imagecolorallocate($img, 255, 210, 63));
        $path = "{$this->tmp}/".uniqid().".{$type}";
        match ($type) {
            'jpg' => imagejpeg($img, $path, 90),
            'png' => imagepng($img, $path),
            'webp' => imagewebp($img, $path, 90),
            'gif' => imagegif($img, $path),
        };
        imagedestroy($img);

        return $path;
    }

    private function upload(UploadedFile $file, ?string $token = null): \Illuminate\Testing\TestResponse
    {
        return $this->withToken($token ?? $this->token)->post('/api/agent/images', ['file' => $file], ['Accept' => 'application/json']);
    }

    private function uploadPicture(string $type = 'jpg'): array
    {
        $mime = ['jpg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp'][$type];

        return $this->upload(new UploadedFile($this->picture($type), "photo.{$type}", $mime, null, true))->assertCreated()->json();
    }

    private function storedFiles(): array
    {
        return array_values(array_filter(Storage::disk('public')->files(AgentImages::DIR), fn ($f) => str_starts_with(basename($f), 'agent-')));
    }

    private function api(): self
    {
        return $this->withToken($this->token);
    }

    public function test_jpeg_png_and_webp_are_accepted_with_a_public_url_and_size(): void
    {
        foreach (['jpg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp'] as $ext => $mime) {
            // The uploaded name is never used: a path in it changes nothing.
            $res = $this->upload(new UploadedFile($this->picture($ext, 120, 80), "../../evil name.{$ext}", $mime, null, true))
                ->assertCreated()->assertJsonPath('content_type', $mime)->assertJsonPath('width', 120)->assertJsonPath('height', 80);
            $url = $res->json('url');
            $this->assertMatchesRegularExpression('#^https://matchday\.africa/media/blog/agent-[0-9a-f]{32}\.'.$ext.'$#', $url);
            $name = basename($url);
            $this->assertTrue(Storage::disk('public')->exists(AgentImages::DIR.'/'.$name));
            $this->get(parse_url($url, PHP_URL_PATH))->assertOk()->assertHeader('Content-Type', $mime);
        }
        $this->assertCount(3, $this->storedFiles());
    }

    public function test_files_that_are_not_real_pictures_are_refused(): void
    {
        $script = "{$this->tmp}/shell.jpg";
        file_put_contents($script, "<?php echo 'hi'; ?>\n".str_repeat('x', 200));
        $this->upload(new UploadedFile($script, 'shell.jpg', 'image/jpeg', null, true))->assertStatus(422)->assertJsonValidationErrors('file');

        $html = "{$this->tmp}/page.jpg";
        file_put_contents($html, '<!doctype html><html><body><script>alert(1)</script></body></html>');
        $this->upload(new UploadedFile($html, 'page.jpg', 'image/jpeg', null, true))->assertStatus(422)->assertJsonValidationErrors('file');

        // A real JPEG with a page tacked on the end.
        $polyglot = $this->picture('jpg');
        file_put_contents($polyglot, '<script>alert(1)</script>', FILE_APPEND);
        $this->upload(new UploadedFile($polyglot, 'p.jpg', 'image/jpeg', null, true))->assertStatus(422);

        // JPEG magic bytes on something that is not a picture.
        $fakeHead = "{$this->tmp}/head.jpg";
        file_put_contents($fakeHead, "\xFF\xD8\xFF\xE0".str_repeat("\0", 300));
        $this->upload(new UploadedFile($fakeHead, 'head.jpg', 'image/jpeg', null, true))->assertStatus(422);

        $this->upload(new UploadedFile($this->picture('gif'), 'anim.gif', 'image/gif', null, true))->assertStatus(422);
        $svg = "{$this->tmp}/logo.png";
        file_put_contents($svg, '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>');
        $this->upload(new UploadedFile($svg, 'logo.png', 'image/png', null, true))->assertStatus(422);

        $this->assertSame([], $this->storedFiles());
    }

    public function test_pictures_over_10_mb_are_refused(): void
    {
        $this->upload(UploadedFile::fake()->create('huge.jpg', AgentImages::MAX_KB + 1, 'image/jpeg'))
            ->assertStatus(422)->assertJsonValidationErrors('file')->assertJsonPath('errors.file.0', 'The picture may be at most 10 MB.');
        $this->assertSame([], $this->storedFiles());
    }

    public function test_pictures_are_kept_by_the_mp4_clean_up(): void
    {
        $name = basename($this->uploadPicture('png')['url']);
        $path = Storage::disk('public')->path(AgentImages::DIR.'/'.$name);
        touch($path, now()->subDays(60)->getTimestamp());

        $this->artisan('agent:media-prune')->assertSuccessful();

        $this->assertFileExists($path);
        $this->get('/media/blog/'.$name)->assertOk();
    }

    public function test_an_article_gets_a_featured_picture_a_category_and_pictures_in_its_body(): void
    {
        Blog::create(['title' => 'Old news', 'slug' => 'old-news', 'content' => 'x', 'status' => 'published', 'published_at' => now(),
            'metadata' => ['category' => 'Football News']]);
        $main = $this->uploadPicture('jpg')['url'];
        $inline = $this->uploadPicture('webp')['url'];

        $res = $this->api()->postJson('/api/agent/articles', [
            'title' => 'Iwobi rescues Fulham', 'body' => "Late goal.\n\n![Iwobi]({$inline})\n\n<img src=\"/matches/12/card.png?v=3\" alt=\"card\">",
            'summary' => 'A late winner.', 'featured_image' => $main, 'category' => 'football news',
        ])->assertCreated()->assertJsonPath('category', 'Football News')->assertJsonPath('featured_image', $main)
            ->assertJsonPath('excerpt', 'A late winner.');

        $blog = Blog::findOrFail($res->json('id'));
        $this->assertSame('blog-images/'.basename($main), $blog->featured_image);
        $this->assertSame('Football News', $blog->metadata['category']);
        $this->assertStringContainsString("![Iwobi]({$inline})", $blog->content);

        // Another picture on our own site (a match card) works too.
        $id = $this->api()->postJson('/api/agent/articles', ['title' => 'Card', 'content' => 'x', 'featured_image' => 'https://matchday.africa/matches/12/card.png'])
            ->assertCreated()->json('id');
        $this->assertSame('/matches/12/card.png', Blog::find($id)->featured_image);
    }

    public function test_unknown_categories_and_other_sites_pictures_are_refused(): void
    {
        Blog::create(['title' => 'Old', 'slug' => 'old', 'content' => 'x', 'status' => 'draft', 'metadata' => ['category' => 'Transfers']]);
        $count = Blog::count();

        $this->api()->postJson('/api/agent/articles', ['title' => 'A', 'content' => 'x', 'category' => 'Gossip'])
            ->assertStatus(422)->assertJsonValidationErrors('category')->assertJsonPath('errors.category.0', 'Unknown category. Use one of: Transfers.');
        $this->api()->postJson('/api/agent/articles', ['title' => 'A', 'content' => 'x', 'featured_image' => 'https://ichef.bbci.co.uk/news/1.jpg'])
            ->assertStatus(422)->assertJsonValidationErrors('featured_image');
        $this->api()->postJson('/api/agent/articles', ['title' => 'A', 'content' => 'x', 'featured_image' => 'https://matchday.africa.evil.com/a.jpg'])
            ->assertStatus(422)->assertJsonValidationErrors('featured_image');
        $this->api()->postJson('/api/agent/articles', ['title' => 'A', 'content' => 'x', 'featured_image' => 'https://matchday.africa/media/blog/agent-missing.jpg'])
            ->assertStatus(422)->assertJsonValidationErrors('featured_image');
        $this->api()->postJson('/api/agent/articles', ['title' => 'A', 'content' => 'x', 'featured_image' => 'https://matchday.africa/admin/blogs'])
            ->assertStatus(422)->assertJsonValidationErrors('featured_image');
        $this->api()->postJson('/api/agent/articles', ['title' => 'A', 'content' => '<p><img src="https://cdn.example.com/x.jpg"></p>'])
            ->assertStatus(422)->assertJsonValidationErrors('content');
        $this->api()->postJson('/api/agent/articles', ['title' => 'A', 'content' => '![x](https://cdn.example.com/x.png)'])
            ->assertStatus(422)->assertJsonValidationErrors('content');

        $this->assertSame($count, Blog::count());
    }

    public function test_the_agent_edits_its_own_article_after_publishing_without_moving_it(): void
    {
        Blog::create(['title' => 'Old', 'slug' => 'old', 'content' => 'x', 'status' => 'draft', 'metadata' => ['category' => 'Transfers']]);
        $id = $this->api()->postJson('/api/agent/articles', ['title' => 'Iwobi rescues Fulham', 'content' => '<p>Late goal.</p>', 'publish' => true])
            ->assertCreated()->json('id');
        $before = Blog::findOrFail($id);
        $this->travel(5)->minutes();
        $picture = $this->uploadPicture('png')['url'];

        $this->api()->patchJson("/api/agent/articles/{$id}", ['title' => 'Iwobi rescues Fulham late on', 'body' => "<p>Late goal.</p><img src=\"{$picture}\">",
            'summary' => 'Updated.', 'featured_image' => $picture, 'category' => 'Transfers'])
            ->assertOk()->assertJsonPath('title', 'Iwobi rescues Fulham late on')->assertJsonPath('status', 'published')
            ->assertJsonPath('slug', 'iwobi-rescues-fulham')->assertJsonPath('category', 'Transfers')->assertJsonPath('featured_image', $picture);

        $after = $before->fresh();
        $this->assertSame('iwobi-rescues-fulham', $after->slug);
        $this->assertSame('published', $after->status);
        $this->assertTrue($before->published_at->equalTo($after->published_at));
        $this->assertSame($before->author_name, $after->author_name);
        $this->assertSame('Updated.', $after->excerpt);
        $this->assertTrue($after->updated_at->gt($before->updated_at));
        $this->assertSame((int) $this->agent->id, (int) $after->metadata['created_by']);
        $this->assertSame(['publish', 'edit'], ArticlePublishLog::where('blog_id', $id)->orderBy('id')->pluck('action')->all());
        $this->get('/blogs/iwobi-rescues-fulham')->assertOk()->assertSee('Iwobi rescues Fulham late on');

        // Clearing the picture and category.
        $this->api()->patchJson("/api/agent/articles/{$id}", ['featured_image' => null, 'category' => null])->assertOk()
            ->assertJsonPath('featured_image', null)->assertJsonPath('category', null);
        // Fields outside the list are ignored.
        $this->api()->patchJson("/api/agent/articles/{$id}", ['author_name' => 'Someone', 'slug' => 'moved', 'status' => 'draft', 'published_at' => '2020-01-01'])->assertOk();
        $this->assertSame([$before->author_name, 'iwobi-rescues-fulham', 'published'], [$after->fresh()->author_name, $after->fresh()->slug, $after->fresh()->status]);
    }

    public function test_the_agent_cannot_edit_articles_it_did_not_create(): void
    {
        $editor = Blog::create(['title' => 'Editor column', 'slug' => 'editor-column', 'content' => '<p>Ours.</p>', 'status' => 'published',
            'published_at' => now(), 'author_name' => 'Editor']);
        [$other] = app(AgentAccess::class)->upsert('other-agent@matchday.africa', 'Other agent', 'another-horse-battery');
        [, $otherToken] = app(AgentAccess::class)->issueToken($other);
        $theirs = $this->withToken($otherToken)->postJson('/api/agent/articles', ['title' => 'Theirs', 'content' => 'x'])->assertCreated()->json('id');

        $this->api()->patchJson("/api/agent/articles/{$editor->id}", ['title' => 'Hijacked'])->assertForbidden();
        $this->api()->patchJson("/api/agent/articles/{$theirs}", ['title' => 'Hijacked'])->assertForbidden();
        $this->assertSame('Editor column', $editor->fresh()->title);
        $this->assertSame('Theirs', Blog::find($theirs)->title);
    }

    public function test_a_bad_token_gets_401_and_the_token_is_never_logged(): void
    {
        $id = $this->api()->postJson('/api/agent/articles', ['title' => 'Mine', 'content' => 'x'])->assertCreated()->json('id');
        $file = new UploadedFile($this->picture('jpg'), 'a.jpg', 'image/jpeg', null, true);

        $this->upload($file, 'not-a-real-token')->assertUnauthorized();
        $this->withoutToken()->post('/api/agent/images', ['file' => $file], ['Accept' => 'application/json'])->assertUnauthorized();
        $this->withToken('not-a-real-token')->postJson('/api/agent/articles', ['title' => 'A', 'content' => 'x'])->assertUnauthorized();
        $this->withToken('not-a-real-token')->patchJson("/api/agent/articles/{$id}", ['title' => 'Changed'])->assertUnauthorized();
        $this->assertSame('Mine', Blog::find($id)->title);
        $this->assertSame([], $this->storedFiles());

        $logged = AgentAuditLog::all()->toJson();
        $this->assertStringNotContainsString($this->token, $logged);
        $this->assertStringNotContainsString('not-a-real-token', $logged);
        $this->assertStringNotContainsString('Bearer', $logged);
    }
}
