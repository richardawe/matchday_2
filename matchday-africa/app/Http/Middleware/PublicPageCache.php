<?php

namespace App\Http\Middleware;

use App\Models\FootballMatch;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * A short public cache for what guests see on the homepage, /matches, /listen, /blogs and finished
 * match pages. Signed-in visitors, flashed messages, errors and anything else keep the default
 * private headers.
 */
class PublicPageCache
{
    public const MAX_AGE = 60;

    public const HEADER = 'public, max-age=60, stale-while-revalidate=300';

    private const ROUTES = ['home', 'matches.index', 'radio.index', 'blogs.index'];

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if (!$request->isMethodCacheable() || $response->getStatusCode() !== 200
            || $request->user() || $this->hasFlash($request) || !$this->cacheableRoute($request)
            || !str_starts_with(strtolower((string) $response->headers->get('Content-Type')), 'text/html')) {
            return $response;
        }

        $response->headers->set('Cache-Control', self::HEADER);
        $response->headers->remove('Pragma');
        // The host adds its own max-age=600 and Expires to any response without an Expires header,
        // so send one that matches our max-age.
        $response->headers->set('Expires', self::expires(self::MAX_AGE));

        return $response;
    }

    /** An HTTP date (GMT) the given number of seconds from now. */
    public static function expires(int $seconds): string
    {
        return gmdate('D, d M Y H:i:s', time() + $seconds).' GMT';
    }

    private function cacheableRoute(Request $request): bool
    {
        if ($request->routeIs(...self::ROUTES)) {
            return true;
        }
        $match = $request->routeIs('matches.show') ? $request->route('match') : null;

        return $match instanceof FootballMatch && $match->isFinished() && !$match->statusInferred();
    }

    private function hasFlash(Request $request): bool
    {
        return $request->hasSession()
            && (!empty($request->session()->get('_flash.old')) || !empty($request->session()->get('_flash.new')));
    }
}
