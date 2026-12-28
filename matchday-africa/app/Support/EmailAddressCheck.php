<?php

namespace App\Support;

use Closure;

/**
 * Is this address worth sending to? Syntax, a short list of throwaway domains, and a mail host
 * in DNS (MX, else A/AAAA). Any DNS failure counts as "do not send". No paid service.
 */
class EmailAddressCheck
{
    /** Common disposable and throwaway mail domains; the full maintained list is DisposableDomains. */
    public const DISPOSABLE = [
        '10minutemail.com', '10minutemail.net', '20minutemail.com', '33mail.com', 'anonaddy.me', 'burnermail.io',
        'byom.de', 'discard.email', 'dispostable.com', 'dropmail.me', 'emailondeck.com',
        'fakeinbox.com', 'fakemail.net', 'getairmail.com', 'getnada.com', 'guerrillamail.biz',
        'guerrillamail.com', 'guerrillamail.de', 'guerrillamail.info', 'guerrillamail.net', 'guerrillamail.org',
        'guerrillamailblock.com', 'harakirimail.com', 'inboxbear.com', 'incognitomail.org', 'jetable.org',
        'mail.tm', 'mailcatch.com', 'maildrop.cc', 'mailinator.com', 'mailinator.net', 'mailinator2.com',
        'mailnesia.com', 'mailpoof.com', 'mintemail.com', 'moakt.com', 'mohmal.com', 'mytemp.email', 'nada.email',
        'sharklasers.com', 'spam4.me', 'spambog.com', 'spamgourmet.com', 'temp-mail.io', 'temp-mail.org',
        'tempail.com', 'tempmail.dev', 'tempmail.net', 'tempmailo.com', 'tempr.email', 'throwawaymail.com',
        'tmail.ws', 'tmpmail.net', 'tmpmail.org', 'trashmail.com', 'trashmail.de', 'trashmail.net', 'yopmail.com',
        'yopmail.fr', 'yopmail.net',
    ];

    /** @var Closure(string): bool */
    private Closure $mailHost;

    /** @param (Closure(string): bool)|null $mailHost tells whether a domain can receive mail */
    public function __construct(?Closure $mailHost = null)
    {
        $this->mailHost = $mailHost ?? static fn (string $domain): bool => self::dnsHasMailHost($domain);
    }

    public function deliverable(string $email): bool
    {
        $email = strtolower(trim($email));
        if (strlen($email) > 254 || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            return false;
        }
        $domain = substr($email, strrpos($email, '@') + 1);
        if ($domain === '' || !str_contains($domain, '.') || self::disposable($domain)) {
            return false;
        }

        try {
            return (bool) ($this->mailHost)($domain);
        } catch (\Throwable) {
            return false;
        }
    }

    public static function disposable(string $domain): bool
    {
        $domain = strtolower(rtrim($domain, '.'));
        if (DisposableDomains::contains($domain)) {
            return true; // the bundled maintained list (includes the short list below)
        }
        foreach (self::DISPOSABLE as $bad) {
            if ($domain === $bad || str_ends_with($domain, '.'.$bad)) {
                return true;
            }
        }

        return false;
    }

    private static function dnsHasMailHost(string $domain): bool
    {
        $fqdn = rtrim($domain, '.').'.';
        $mx = @dns_get_record($fqdn, DNS_MX);
        if (is_array($mx) && $mx !== []) {
            return self::mxAcceptsMail($mx);
        }

        return @checkdnsrr($fqdn, 'A') || @checkdnsrr($fqdn, 'AAAA');
    }

    /**
     * Do these MX records name a real mail host? A "null MX" (RFC 7505: target ".") says the
     * domain takes no mail, as example.com does.
     *
     * @param array<int, array<string, mixed>> $records from dns_get_record(..., DNS_MX)
     */
    public static function mxAcceptsMail(array $records): bool
    {
        foreach ($records as $record) {
            if (trim((string) ($record['target'] ?? ''), '.') !== '') {
                return true;
            }
        }

        return false;
    }
}
