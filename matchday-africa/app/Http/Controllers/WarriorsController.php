<?php

namespace App\Http\Controllers;

use App\Models\WarriorSignup;
use App\Support\Attribution;
use App\Support\EmailAddressCheck;
use App\Support\Turnstile;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/** /warriors: the African Warriors deck, coming soon, with a "tell me when it's ready" signup. */
class WarriorsController extends Controller
{
    public const MESSAGE = "You're on the list. We'll email you once, when the deck is ready.";

    public function show()
    {
        return view('warriors', [
            'cards' => collect(config('warriors.cards', []))->filter(fn ($card) => !empty($card['image']))->values(),
            'signupOpen' => WarriorSignup::ready(),
        ]);
    }

    public function store(Request $request, Turnstile $turnstile)
    {
        abort_unless(WarriorSignup::ready(), 404);
        $data = $request->validate([
            'email' => 'required|email:rfc|max:255',
            'website' => 'nullable|max:0', // honeypot: people never see or fill it
        ]);
        $email = Str::lower(trim($data['email']));
        $touch = Attribution::read($request);

        // A second signup with the same address changes nothing and gets the same answer,
        // so the form never tells anyone whether an address is already on the list. A failed
        // Turnstile check or a disposable address stores nothing and gets that answer too.
        $at = strrpos($email, '@');
        $disposable = $at !== false && EmailAddressCheck::disposable(substr($email, $at + 1));
        if (!$disposable && $turnstile->passes($request->input(Turnstile::FIELD), $request->ip())) {
            WarriorSignup::firstOrCreate(['email' => $email], [
                'user_id' => $request->user()?->id,
                'consented_at' => now(),
            ] + array_intersect_key($touch, array_flip(['utm_source', 'utm_medium', 'utm_campaign'])));
        }

        if ($request->expectsJson()) {
            return response()->json(['ok' => true, 'message' => self::MESSAGE]);
        }

        return redirect()->to(route('warriors').'#warriors-signup')->with('warriors_signed_up', self::MESSAGE);
    }
}
