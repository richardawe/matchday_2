<?php

namespace App\Support;

/**
 * The maintained list of disposable mail domains (CC0, disposable-email-domains on GitHub), bundled at
 * resources/data/disposable-domains.json. Read from disk once per process, never fetched at request time.
 * A subdomain of a listed domain counts too (x.mailinator.com).
 */
class DisposableDomains
{
    public const PATH = 'data/disposable-domains.json';

    /** @var array<string, true>|null */
    private static ?array $set = null;

    public static function contains(string $domain): bool
    {
        $domain = strtolower(trim(rtrim($domain, '.')));
        if ($domain === '') {
            return false;
        }
        $set = self::set();
        $parts = explode('.', $domain);
        while (count($parts) >= 2) {
            if (isset($set[implode('.', $parts)])) {
                return true;
            }
            array_shift($parts);
        }

        return false;
    }

    public static function count(): int
    {
        return count(self::set());
    }

    /** @return array<string, true> */
    private static function set(): array
    {
        if (self::$set !== null) {
            return self::$set;
        }
        $domains = EmailAddressCheck::DISPOSABLE;
        $file = resource_path(self::PATH);
        $data = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;
        if (is_array($data['domains'] ?? null)) {
            $domains = array_merge($domains, array_filter($data['domains'], 'is_string'));
        }

        return self::$set = array_fill_keys(array_map('strtolower', $domains), true);
    }
}
