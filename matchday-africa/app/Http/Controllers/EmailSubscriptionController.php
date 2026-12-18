<?php

namespace App\Http\Controllers;

use App\Mail\ConfirmWeekendEmail;
use App\Models\EmailSubscriber;
use App\Support\Attribution;
use App\Support\EmailAddressCheck;
use App\Support\Turnstile;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Throwable;

/**
 * The footer's optional "Get weekend fixtures + results" email signup, with double opt-in.
 *
 * Every accepted post gets the same answer, whatever happened, so the form never shows whether
 * an address is known. An address is emailed at most once a day, the whole form sends at most
 * SUBSCRIBE_HOURLY_CAP emails in a rolling hour, and an unsubscribed address is never emailed or
 * re-subscribed.
 */
class EmailSubscriptionController extends Controller
{
    public const NEUTRAL = 'Thanks. Check your inbox for a link to confirm your email.';

    public function store(Request $request, Turnstile $turnstile, EmailAddressCheck $addresses)
    {
        abort_unless(EmailSubscriber::ready(), 404);
        $data = $request->validate([
            'email' => 'required|email:rfc|max:255',
            'source' => 'nullable|string|max:255',
            'website' => 'nullable|max:0', // honeypot: people never see or fill it
        ]);

        if ($turnstile->passes($request->input(Turnstile::FIELD), $request->ip())) {
            $this->signUp($request, Str::lower(trim($data['email'])), $data['source'] ?? null, $addresses);
        }

        return $this->neutral($request);
    }

    /** Store and email only when every check allows it; otherwise do nothing. */
    private function signUp(Request $request, string $email, ?string $source, EmailAddressCheck $addresses): void
    {
        if (!EmailSubscriber::confirmable()) {
            return; // the confirmation columns are not migrated yet: send and store nothing
        }

        $subscriber = EmailSubscriber::where('email', $email)->first();
        if ($subscriber && ($subscriber->unsubscribed_at || $subscriber->confirmed_at)) {
            return; // unsubscribed stays unsubscribed; confirmed needs nothing
        }
        if ($subscriber?->last_emailed_at && $subscriber->last_emailed_at->gt(now()->subDay())) {
            return; // one email per address per day
        }
        if ($this->overHourlyCap()) {
            return;
        }
        if (!$addresses->deliverable($email)) {
            return;
        }

        if (!$subscriber) {
            $touch = Attribution::read($request);
            $subscriber = new EmailSubscriber(['email' => $email]);
            $subscriber->fill([
                'list' => 'weekend',
                'user_id' => $request->user()?->id,
                'consented_at' => now(),
                'source' => $this->path($source) ?? $this->path((string) $request->headers->get('referer')) ?? ($touch['signup_landing'] ?? null),
                'unsubscribe_token' => Str::random(48),
            ] + array_intersect_key($touch, array_flip(array_filter(['utm_source', 'utm_medium', 'utm_campaign',
                Schema::hasColumn('email_subscribers', 'utm_content') ? 'utm_content' : null]))));
        }
        $subscriber->confirmation_token ??= Str::random(48);
        $subscriber->save();

        try {
            Mail::to($subscriber->email)->send(new ConfirmWeekendEmail($subscriber));
        } catch (Throwable $e) {
            Log::warning('Weekend email confirmation could not be sent.', ['subscriber' => $subscriber->id, 'error' => class_basename($e)]);

            return;
        }
        $subscriber->forceFill(['last_emailed_at' => now()])->save();
    }

    /** Rows are emailed at most once a day, so rows emailed in the last hour = emails sent in the last hour. */
    private function overHourlyCap(): bool
    {
        $cap = max(0, (int) config('services.subscribe.hourly_cap', 30));
        if (EmailSubscriber::where('last_emailed_at', '>', now()->subHour())->count() < $cap) {
            return false;
        }
        Log::warning('Weekend email signup hourly cap reached; nothing sent.', ['cap' => $cap]);

        return true;
    }

    private function neutral(Request $request)
    {
        if ($request->expectsJson()) {
            return response()->json(['ok' => true, 'message' => self::NEUTRAL]);
        }

        return redirect()->to(url()->previous().'#footer-signup')->with('subscribed', self::NEUTRAL);
    }

    /** The confirm link shows a button; only pressing it confirms, so mail scanners that open links confirm nothing. */
    public function showConfirm(string $token)
    {
        abort_unless(EmailSubscriber::confirmable(), 404);
        $subscriber = EmailSubscriber::where('confirmation_token', $token)->first();

        return view('emails.confirm-subscription', [
            'state' => $subscriber && !$subscriber->unsubscribed_at ? ($subscriber->confirmed_at ? 'confirmed' : 'ask') : 'expired',
            'token' => $token,
        ]);
    }

    public function confirm(string $token)
    {
        abort_unless(EmailSubscriber::confirmable(), 404);
        $subscriber = EmailSubscriber::where('confirmation_token', $token)->first();
        if ($subscriber && !$subscriber->unsubscribed_at) {
            $subscriber->forceFill(['confirmed_at' => $subscriber->confirmed_at ?? now()])->save();
        }

        return redirect()->route('subscribe.confirm', $token);
    }

    public function unsubscribe(string $token)
    {
        abort_unless(EmailSubscriber::ready(), 404);
        $subscriber = EmailSubscriber::where('unsubscribe_token', $token)->firstOrFail();
        $subscriber->update(['unsubscribed_at' => $subscriber->unsubscribed_at ?? now()]);

        return view('emails.unsubscribed', ['email' => $subscriber->email]);
    }

    /** The page path a signup came from (never a full URL from another site). */
    private function path(?string $value): ?string
    {
        if (!$value) {
            return null;
        }
        $host = parse_url($value, PHP_URL_HOST);
        if ($host && strcasecmp($host, request()->getHost()) !== 0) {
            return null;
        }
        $path = '/'.ltrim((string) parse_url($value, PHP_URL_PATH), '/');

        return Str::limit($path, 250, '');
    }
}
