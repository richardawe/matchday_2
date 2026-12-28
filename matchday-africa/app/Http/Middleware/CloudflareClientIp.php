<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\IpUtils;
use Symfony\Component\HttpFoundation\Response;

/**
 * The real visitor IP behind Cloudflare. CF-Connecting-IP is believed only when the immediate peer is
 * a Cloudflare address, or a listed local proxy whose own peer (the last X-Forwarded-For hop) is
 * Cloudflare. A direct caller sending the header keeps its own address. Runs first, so rate limits,
 * Turnstile and signup bans all see the same IP.
 */
class CloudflareClientIp
{
    public const HEADER = 'CF-Connecting-IP';

    public function handle(Request $request, Closure $next): Response
    {
        $visitor = self::visitorIp($request);
        if ($visitor !== null) {
            $request->server->set('REMOTE_ADDR', $visitor);
        }

        return $next($request);
    }

    public static function visitorIp(Request $request): ?string
    {
        $header = trim((string) $request->headers->get(self::HEADER));
        if ($header === '' || filter_var($header, FILTER_VALIDATE_IP) === false) {
            return null;
        }
        $peer = (string) $request->server->get('REMOTE_ADDR');
        if ($peer === '' || filter_var($peer, FILTER_VALIDATE_IP) === false) {
            return null;
        }
        $cloudflare = (array) config('cloudflare.ranges', []);
        if (IpUtils::checkIp($peer, $cloudflare)) {
            return $header;
        }

        $local = (array) config('cloudflare.local_proxies', []);
        if ($local !== [] && IpUtils::checkIp($peer, $local)) {
            $hops = array_map('trim', explode(',', (string) $request->headers->get('X-Forwarded-For')));
            $last = (string) end($hops);
            if ($last !== '' && filter_var($last, FILTER_VALIDATE_IP) !== false && IpUtils::checkIp($last, $cloudflare)) {
                return $header;
            }
        }

        return null;
    }
}
