<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Brotli (when the PHP extension is there) or gzip for HTML responses the host sends uncompressed.
 * Leaves alone anything already encoded, streamed, a file, small, or not HTML.
 * Off with RESPONSE_COMPRESSION=false.
 */
class CompressResponse
{
    private const MIN_BYTES = 1024;

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if (!config('app.response_compression', true)
            || $response instanceof StreamedResponse || $response instanceof BinaryFileResponse
            || $response->headers->has('Content-Encoding')
            || !str_starts_with(strtolower((string) $response->headers->get('Content-Type')), 'text/html')) {
            return $response;
        }

        $content = $response->getContent();
        if (!is_string($content) || strlen($content) < self::MIN_BYTES) {
            return $response;
        }

        $accept = strtolower((string) $request->headers->get('Accept-Encoding'));
        $encoded = null;
        if (self::accepts($accept, 'br') && function_exists('brotli_compress')) {
            $encoded = [brotli_compress($content, 5), 'br'];
        } elseif (self::accepts($accept, 'gzip') && function_exists('gzencode')) {
            $encoded = [gzencode($content, 6), 'gzip'];
        }

        $this->addVary($response);
        if (!$encoded || !is_string($encoded[0])) {
            return $response;
        }

        $response->setContent($encoded[0]);
        $response->headers->set('Content-Encoding', $encoded[1]);
        $response->headers->set('Content-Length', (string) strlen($encoded[0]));

        return $response;
    }

    /** "gzip, deflate, br" or "gzip;q=1.0" accept; "gzip;q=0" does not. */
    private static function accepts(string $header, string $coding): bool
    {
        foreach (explode(',', $header) as $part) {
            $bits = array_map('trim', explode(';', $part));
            if ($bits[0] !== $coding) {
                continue;
            }
            foreach (array_slice($bits, 1) as $param) {
                if (preg_match('/^q=([0-9.]+)$/', $param, $m) && (float) $m[1] <= 0) {
                    return false;
                }
            }

            return true;
        }

        return false;
    }

    private function addVary(Response $response): void
    {
        $vary = $response->getVary();
        if (!in_array('accept-encoding', array_map('strtolower', $vary), true)) {
            $response->setVary(array_merge($vary, ['Accept-Encoding']));
        }
    }
}
