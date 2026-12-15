<?php

namespace App\Support;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Cloudflare Turnstile check for public forms that email a typed address.
 * The site key is public (page markup); the secret stays in the server environment.
 * With no secret configured the check is skipped (one warning per process), so the code
 * can go live before the keys are added.
 */
class Turnstile
{
    public const FIELD = 'cf-turnstile-response';

    public const VERIFY_URL = 'https://challenges.cloudflare.com/turnstile/v0/siteverify';

    private static bool $warned = false;

    public static function siteKey(): ?string
    {
        $key = trim((string) config('services.turnstile.site_key'));

        return $key !== '' ? $key : null;
    }

    public static function enabled(): bool
    {
        return trim((string) config('services.turnstile.secret_key')) !== '';
    }

    public function passes(?string $token, ?string $ip = null): bool
    {
        if (!self::enabled()) {
            if (!self::$warned) {
                self::$warned = true;
                Log::warning('Turnstile secret is not configured; form challenge skipped.');
            }

            return true;
        }
        if (!is_string($token) || $token === '' || strlen($token) > 2048) {
            return false;
        }

        try {
            $response = Http::asForm()->timeout(5)->post(self::VERIFY_URL, array_filter([
                'secret' => (string) config('services.turnstile.secret_key'),
                'response' => $token,
                'remoteip' => $ip,
            ]));
        } catch (Throwable $e) {
            Log::warning('Turnstile verification failed to complete.', ['error' => class_basename($e)]);

            return false;
        }

        return $response->successful() && $response->json('success') === true;
    }
}
