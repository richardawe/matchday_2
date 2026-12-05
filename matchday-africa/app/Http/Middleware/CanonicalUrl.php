<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * One address per page: plain http goes to https (when APP_URL is https), and /index.php/<path>
 * goes to /<path>, path and query kept, in a single 301 (308 for anything but GET/HEAD, so a form
 * post keeps its method). Runs first, before anything else touches the request.
 */
class CanonicalUrl
{
    private const LOCAL_HOSTS = ['localhost', '127.0.0.1', '::1', '[::1]'];

    public function handle(Request $request, Closure $next): Response
    {
        $uri = $request->getRequestUri();
        $clean = self::stripFrontController($uri);
        $toHttps = self::forceHttps() && !self::isHttps($request) && !in_array(strtolower($request->getHost()), self::LOCAL_HOSTS, true);

        if ($clean === $uri && !$toHttps) {
            return $next($request);
        }

        $scheme = ($toHttps || self::isHttps($request)) ? 'https' : $request->getScheme();
        $status = in_array($request->getMethod(), ['GET', 'HEAD'], true) ? 301 : 308;

        return redirect()->away($scheme.'://'.$request->getHttpHost().$clean, $status);
    }

    /** "/index.php/blogs?x=1" → "/blogs?x=1", "/index.php" → "/"; anything else unchanged. */
    public static function stripFrontController(string $uri): string
    {
        if (!preg_match('#^/index\.php(?=/|\?|$)#i', $uri)) {
            return $uri;
        }
        $rest = (string) substr($uri, strlen('/index.php'));
        $rest = '/'.ltrim($rest, '/');

        return $rest;
    }

    /** A full URL without the front controller: "https://x/index.php/blogs" → "https://x/blogs". */
    public static function cleanUrl(string $url): string
    {
        return preg_replace('#^(https?://[^/?\#]+)/index\.php(?=/|\?|\#|$)#i', '$1', $url) ?? $url;
    }

    private static function forceHttps(): bool
    {
        return (bool) config('app.force_https');
    }

    /** TLS may end at the host's proxy: accept its forwarded scheme too, so this can never loop. */
    private static function isHttps(Request $request): bool
    {
        if ($request->secure()) {
            return true;
        }
        $proto = strtolower(trim(explode(',', (string) $request->headers->get('X-Forwarded-Proto'))[0]));

        return $proto === 'https'
            || strtolower((string) $request->headers->get('X-Forwarded-Ssl')) === 'on'
            || str_contains((string) $request->headers->get('CF-Visitor'), '"https"');
    }
}
