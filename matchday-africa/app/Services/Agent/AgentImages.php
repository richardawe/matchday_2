<?php

namespace App\Services\Agent;

use App\Models\Blog;
use App\Models\User;
use App\Services\SocialQueue;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Pictures the agent uploads for articles (POST /api/agent/images): JPEG, PNG or WebP up to 10 MB, the
 * type read from the file's bytes. Kept for good next to the editor's article pictures, on the public disk
 * at storage/app/public/blog-images/agent-{random}.{ext}, served by /media/blog/{file} (BlogController::image).
 * The MP4 clean-up (AgentMedia::prune, public/generated/agent) never touches this folder.
 *
 * Also checks the picture URLs the agent gives for articles (featured_image and images in the body): only
 * our own site, so an article never shows another site's picture (App\Services\NewsImages).
 */
class AgentImages
{
    public const MAX_KB = 10240; // 10 MB

    public const MAX_PIXELS = 40_000_000;

    public const DIR = 'blog-images';

    /** Detected type => [extension, content type]. */
    private const TYPES = [
        'jpeg' => ['jpg', 'image/jpeg'],
        'png' => ['png', 'image/png'],
        'webp' => ['webp', 'image/webp'],
    ];

    /**
     * The real type of the file ("jpeg", "png", "webp") from its bytes, or null. The magic bytes, PHP's
     * image header parser and fileinfo must all agree, and the file must hold no markup or script, so an
     * HTML page or a script renamed to .jpg, or a picture with a page tacked on, is refused.
     */
    public static function detect(string $path): ?string
    {
        $head = @file_get_contents($path, false, null, 0, 16);
        if (!is_string($head) || strlen($head) < 12) {
            return null;
        }
        $type = match (true) {
            str_starts_with($head, "\xFF\xD8\xFF") => 'jpeg',
            str_starts_with($head, "\x89PNG\r\n\x1A\n") => 'png',
            substr($head, 0, 4) === 'RIFF' && substr($head, 8, 4) === 'WEBP' => 'webp',
            default => null,
        };
        if (!$type) {
            return null;
        }
        $info = @getimagesize($path);
        if (!$info || ($info['mime'] ?? '') !== self::TYPES[$type][1] || ($info[0] ?? 0) < 1 || ($info[1] ?? 0) < 1) {
            return null;
        }
        $finfo = function_exists('finfo_open') ? @finfo_open(FILEINFO_MIME_TYPE) : false;
        if ($finfo) {
            $mime = @finfo_file($finfo, $path);
            finfo_close($finfo);
            if ($mime !== self::TYPES[$type][1]) {
                return null;
            }
        }

        return self::hasMarkup($path) ? null : $type;
    }

    /** True when the file contains HTML, SVG, PHP or script openings anywhere. */
    private static function hasMarkup(string $path): bool
    {
        $handle = @fopen($path, 'rb');
        if (!$handle) {
            return true;
        }
        $carry = '';
        try {
            while (!feof($handle)) {
                $chunk = $carry.fread($handle, 1 << 20);
                if (preg_match('/<\?php|<\?=|<script|<html|<!doctype|<svg|<iframe|<body|<head[\s>]|javascript:/i', $chunk)) {
                    return true;
                }
                $carry = substr($chunk, -16);
            }
        } finally {
            fclose($handle);
        }

        return false;
    }

    /** Saves the checked file under a random name and returns what the API sends back. */
    public function store(UploadedFile $file, string $type, User $by): array
    {
        [$ext, $mime] = self::TYPES[$type];
        [$width, $height] = getimagesize($file->getRealPath());
        $name = 'agent-'.bin2hex(random_bytes(16)).'.'.$ext;
        $disk = Storage::disk('public');
        $disk->makeDirectory(self::DIR);
        $stream = fopen($file->getRealPath(), 'rb');
        try {
            $disk->writeStream(self::DIR.'/'.$name, $stream);
        } finally {
            if (is_resource($stream)) {
                fclose($stream);
            }
        }
        @chmod($disk->path(self::DIR.'/'.$name), 0644);

        return ['id' => pathinfo($name, PATHINFO_FILENAME), 'url' => self::url($name), 'content_type' => $mime,
            'bytes' => $disk->size(self::DIR.'/'.$name), 'width' => (int) $width, 'height' => (int) $height,
            'uploaded_by' => $by->id, 'created_at' => now()->utc()->toIso8601ZuluString()];
    }

    public static function url(string $name): string
    {
        return SocialQueue::https(route('blogs.image', ['filename' => $name]));
    }

    /** Our own hosts: APP_URL's and matchday.africa, with or without www. */
    public static function ownHost(string $host): bool
    {
        $host = Str::lower(preg_replace('/^www\./i', '', $host));
        $ours = array_filter([Str::lower(preg_replace('/^www\./i', '', (string) parse_url((string) config('app.url'), PHP_URL_HOST))), 'matchday.africa']);

        return $host !== '' && in_array($host, $ours, true);
    }

    /**
     * What to store in blogs.featured_image for a picture URL the agent gave: "blog-images/{file}" for an
     * uploaded article picture (it must exist), else the site path ("/matches/12/card.png") of another
     * picture on our own domain. Null (with the reason in $error) for anything else.
     */
    public static function featuredValue(string $url, ?string &$error = null): ?string
    {
        $path = self::ownPath($url, $error);
        if ($path === null) {
            return null;
        }
        $plain = (string) parse_url($path, PHP_URL_PATH);
        if (preg_match('#^/(?:media/blog|storage/blog-images)/([^/]+)$#', $plain, $m)) {
            $file = rawurldecode($m[1]);
            if ($file !== basename($file) || !Storage::disk('public')->exists(self::DIR.'/'.$file)) {
                $error = 'No uploaded picture with that name. Upload it first with POST /api/agent/images.';

                return null;
            }

            return self::DIR.'/'.$file;
        }

        return $path;
    }

    /**
     * The site path (with its query) of a picture URL on our own domain, or null. Accepts a full https URL
     * on our host or a path starting with "/"; the path must end in .jpg, .jpeg, .png or .webp.
     */
    public static function ownPath(string $url, ?string &$error = null): ?string
    {
        $url = trim($url);
        $error = 'Pictures must be on '.self::siteHost().' (upload with POST /api/agent/images first).';
        if ($url === '' || preg_match('/[\s"\'<>\\\\]/', $url)) {
            return null;
        }
        if (str_starts_with($url, '/') && !str_starts_with($url, '//')) {
            $path = $url;
        } else {
            $parts = parse_url($url);
            if (!$parts || !in_array(Str::lower($parts['scheme'] ?? ''), ['http', 'https'], true) || isset($parts['user']) || isset($parts['port'])
                || !self::ownHost((string) ($parts['host'] ?? ''))) {
                return null;
            }
            $path = ($parts['path'] ?? '/').(isset($parts['query']) ? '?'.$parts['query'] : '');
        }
        $plain = (string) parse_url($path, PHP_URL_PATH);
        if (str_contains($plain, '..') || !preg_match('/\.(jpe?g|png|webp)$/i', $plain)) {
            $error = 'The picture URL must point to a .jpg, .jpeg, .png or .webp file on '.self::siteHost().'.';

            return null;
        }
        $error = null;

        return $path;
    }

    /** Picture URLs used in an article body (Markdown ![alt](url) and HTML <img src> / srcset) that are not ours. */
    public static function foreignImages(string $body): array
    {
        $urls = [];
        if (preg_match_all('/!\[[^\]]*\]\(\s*<?([^)\s>]+)/', $body, $m)) {
            array_push($urls, ...$m[1]);
        }
        if (preg_match_all('/<(?:img|source)\b[^>]*>/i', $body, $tags)) {
            foreach ($tags[0] as $tag) {
                if (preg_match('/\ssrc\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s>]+))/i', $tag, $s)) {
                    $urls[] = html_entity_decode($s[1] !== '' ? $s[1] : ($s[2] ?? '') . ($s[3] ?? ''));
                }
                if (preg_match('/\ssrcset\s*=\s*(?:"([^"]*)"|\'([^\']*)\')/i', $tag, $s)) {
                    foreach (explode(',', html_entity_decode($s[1] !== '' ? $s[1] : ($s[2] ?? ''))) as $candidate) {
                        $urls[] = trim(preg_split('/\s+/', trim($candidate))[0] ?? '');
                    }
                }
            }
        }

        return array_values(array_unique(array_filter($urls, fn ($u) => self::ownPath((string) $u) === null)));
    }

    private static function siteHost(): string
    {
        return (string) (parse_url((string) config('app.url'), PHP_URL_HOST) ?: 'matchday.africa');
    }

    /** The categories articles already use (metadata.category), by spelling. */
    public static function categories(): array
    {
        return Blog::query()->whereNotNull('metadata')->pluck('metadata')
            ->map(fn ($m) => is_array($m) ? trim((string) ($m['category'] ?? '')) : '')
            ->filter()->unique()->sort()->values()->all();
    }

    /** The existing category matching $name (any letter case), or null. */
    public static function category(string $name): ?string
    {
        $name = Str::lower(trim($name));

        return collect(self::categories())->first(fn ($c) => Str::lower($c) === $name);
    }
}
