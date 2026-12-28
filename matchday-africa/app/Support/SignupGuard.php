<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Bot checks for account signup (POST /register): a hidden honeypot field, the bundled disposable
 * domain list, and a 48-hour ban on the IP after either trips. The IP is the real visitor address
 * (CloudflareClientIp sets it only for requests that really came through Cloudflare).
 */
class SignupGuard
{
    public const HONEYPOT = 'website';

    public const BAN_HOURS = 48;

    public function banned(Request $request): bool
    {
        return Cache::has($this->key($request->ip()));
    }

    public function honeypotFilled(Request $request): bool
    {
        $value = $request->input(self::HONEYPOT);

        return $value !== null && (!is_string($value) || trim($value) !== '');
    }

    public function disposable(string $email): bool
    {
        $at = strrpos($email, '@');

        return $at !== false && DisposableDomains::contains(substr($email, $at + 1));
    }

    public function ban(Request $request, string $reason): void
    {
        $ip = (string) $request->ip();
        Cache::put($this->key($ip), $reason, now()->addHours(self::BAN_HOURS));
        Log::warning('Signup blocked; IP banned for '.self::BAN_HOURS.' hours.', ['reason' => $reason, 'ip_hash' => substr(hash('sha256', $ip), 0, 12)]);
    }

    private function key(?string $ip): string
    {
        return 'signup-ban:'.hash('sha256', (string) $ip);
    }
}
