<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\SignupGuard;
use App\Support\Turnstile;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class RegisteredUserController extends Controller
{
    public const REFUSED = 'We could not create your account right now. Please try again later.';

    public const CHALLENGE = 'Please complete the security check and try again.';

    public const DISPOSABLE = 'Please use a permanent email address, not a disposable one.';

    /**
     * Display the registration view.
     */
    public function create(): View
    {
        return view('auth.register', [
            'googleClientId' => config('services.google.client_id'),
            'twitterClientId' => config('services.twitter.client_id'),
        ]);
    }

    /**
     * Handle an incoming registration request.
     *
     * @throws \Illuminate\Validation\ValidationException
     */
    public function store(Request $request, SignupGuard $guard, Turnstile $turnstile): RedirectResponse
    {
        // Bots: a banned IP or a filled honeypot gets a generic refusal, and no account or login.
        if ($guard->banned($request)) {
            throw ValidationException::withMessages(['email' => self::REFUSED]);
        }
        if ($guard->honeypotFilled($request)) {
            $guard->ban($request, 'honeypot');
            throw ValidationException::withMessages(['email' => self::REFUSED]);
        }
        if (!$turnstile->passes($request->input(Turnstile::FIELD), $request->ip())) {
            throw ValidationException::withMessages(['email' => self::CHALLENGE]);
        }

        // The quick form (guest prediction prompt, league invites) has no confirmation field.
        $quick = !$request->has('password_confirmation');
        $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', 'unique:'.User::class],
            'password' => array_values(array_filter(['required', $quick ? null : 'confirmed', Rules\Password::defaults()])),
        ]);
        if ($guard->disposable((string) $request->email)) {
            $guard->ban($request, 'disposable');
            throw ValidationException::withMessages(['email' => self::DISPOSABLE]);
        }
        $return = (string) $request->input('return');
        if (str_starts_with($return, '/') && !str_starts_with($return, '//')) {
            $request->session()->put('url.intended', url($return));
        }

        $user = User::create([
            'name' => $request->name,
            'email' => $request->email,
            'password' => Hash::make($request->password),
        ]);

        event(new Registered($user));

        Auth::login($user);

        return redirect()->intended(route('dashboard', absolute: false));
    }
}
