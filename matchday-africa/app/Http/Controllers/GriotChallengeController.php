<?php

namespace App\Http\Controllers;

use App\Models\GriotChallenge;
use App\Models\GriotChallengeEntry;
use App\Models\GriotChallengeWinner;
use App\Services\Griot;
use App\Services\Griot\ChallengeCardRenderer;
use App\Services\Griot\ChallengeLines;
use App\Services\Griot\GriotChallengeService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Beat the Griot: the open round's three calls, the fan's own calls, and last round's verdict. */
class GriotChallengeController extends Controller
{
    public function show(Request $request, GriotChallengeService $service, ChallengeLines $lines)
    {
        abort_unless(GriotChallengeService::ready(), 404);
        $open = $service->open();
        $last = $service->lastScored();
        $voice = Griot::voiceFor($request);
        $user = $request->user();

        return view('griot.challenge', [
            'open' => $open,
            'last' => $last,
            'voice' => $voice,
            'lines' => $lines,
            'service' => $service,
            'calls' => $open ? $service->callsFor($open, $user, $request) : [],
            'lastEntry' => $last && $user ? $last->entries()->where('user_id', $user->id)->first() : null,
            'myWin' => $last && $user ? $last->winners->firstWhere('user_id', $user->id) : null,
        ]);
    }

    public function store(Request $request, GriotChallengeService $service)
    {
        abort_unless(GriotChallengeService::ready(), 404);
        $open = $service->open();
        abort_unless($open, 422, 'There is no open round right now.');
        $data = $request->validate([
            'calls' => 'required|array',
            'calls.*.home' => 'required|integer|min:0|max:20',
            'calls.*.away' => 'required|integer|min:0|max:20',
        ]);
        $saved = $service->submit($open, $request->user(), $request, $data['calls']);
        if (!$request->user()) {
            // Signing up from the prompt brings the visitor back here with the calls saved.
            $request->session()->put('url.intended', route('griot.challenge'));
        }

        return redirect()->route('griot.challenge')->with('griot_saved', $saved);
    }

    /** A drawn winner's own claim page: their round, points and code, and the phone + network form. */
    public function showClaim(Request $request, string $code)
    {
        $winner = $this->claimableWinner($request, $code);
        $entry = GriotChallengeEntry::where('griot_challenge_id', $winner->griot_challenge_id)
            ->where('user_id', $winner->user_id)->first();

        return view('griot.claim', [
            'winner' => $winner,
            'challenge' => $winner->challenge,
            'entry' => $entry,
            'networks' => config('griot_challenge.networks'),
        ]);
    }

    public function storeClaim(Request $request, string $code)
    {
        $winner = $this->claimableWinner($request, $code);
        if ($winner->credited_at) {
            return redirect()->route('griot.claim', $winner->code)
                ->with('griot_claim', 'This prize has already been credited, so your details can no longer be changed.');
        }
        $data = $request->validate([
            'phone' => ['required', 'string', 'max:32', function (string $attribute, mixed $value, \Closure $fail) {
                if (self::nigerianPhone((string) $value) === null) {
                    $fail('Enter a Nigerian mobile number, like 0803 123 4567 or +234 803 123 4567.');
                }
            }],
            'network' => ['required', Rule::in(config('griot_challenge.networks'))],
        ]);
        $winner->update([
            'phone' => self::nigerianPhone($data['phone']),
            'network' => $data['network'],
            'claimed_at' => now(),
        ]);

        return redirect()->route('griot.claim', $winner->code)
            ->with('griot_claim', 'Thanks! We have your number and network. We credit the data by hand, usually within a day.');
    }

    /**
     * A Nigerian mobile number in its local 11-digit form (08031234567), from local or +234/234
     * input with spaces, hyphens, dots or brackets; null when it isn't one.
     */
    public static function nigerianPhone(string $raw): ?string
    {
        $digits = preg_replace('/[\s\-().]/', '', trim($raw));
        if (preg_match('/^(?:\+?234)([789][01]\d{8})$/', $digits, $m)) {
            $digits = '0'.$m[1];
        }

        return preg_match('/^0(70|80|81|90|91)\d{8}$/', $digits) ? $digits : null;
    }

    private function claimableWinner(Request $request, string $code): GriotChallengeWinner
    {
        abort_unless(GriotChallengeService::ready(), 404);
        $winner = GriotChallengeWinner::with(['challenge', 'user'])->where('code', $code)->firstOrFail();
        abort_unless((int) $winner->user_id === (int) $request->user()->id, 403);

        return $winner;
    }

    public function card(GriotChallenge $challenge, string $kind, ChallengeCardRenderer $cards)
    {
        abort_unless(GriotChallengeService::tablesReady(), 404);
        abort_if($kind === 'verdict' && $challenge->status !== 'scored', 404);
        $challenge->load('picks.match.homeTeam', 'picks.match.awayTeam');

        return response()->file($cards->cardPath($challenge, $kind), [
            'Content-Type' => 'image/png',
            'Cache-Control' => 'public, max-age=3600',
        ]);
    }
}
