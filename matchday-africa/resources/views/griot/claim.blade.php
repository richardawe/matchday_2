@extends('layouts.public')
@section('meta_title', 'Claim your Beat the Griot prize | Matchday Africa')
@section('meta_robots', 'noindex, nofollow')
@php($prize = config('griot_challenge.prize'))
@section('content')
<section class="md-phase md-griot"><div class="md-wrap md-griot-wrap">
    <header class="md-griot-head">
        <p class="md-eyebrow">BEAT THE GRIOT · ROUND #{{ $challenge->id }} · {{ mb_strtoupper($challenge->datesLabel()) }}</p>
        <h1>Claim <span>your prize</span></h1>
    </header>

    @if(session('griot_claim'))
        <p class="md-griot-toast" role="status">{{ session('griot_claim') }}</p>
    @endif

    <section class="md-griot-won" aria-labelledby="griot-claim">
        <h2 id="griot-claim">You won {{ $prize }}!</h2>
        @if($entry)
            <div class="md-griot-versus"><div><b>{{ (int) $challenge->griot_points }}</b><small>GRIOT</small></div><span>VS</span><div class="is-win"><b>{{ $entry->points }}</b><small>YOU</small></div></div>
            <p>You scored {{ $entry->points }} to the Griot's {{ (int) $challenge->griot_points }} in round #{{ $challenge->id }} ({{ $challenge->datesLabel() }}).</p>
        @endif
        <p>Your prize code: <b class="md-griot-code">{{ $winner->code }}</b></p>

        @if($winner->credited_at)
            <p>Credited to {{ $winner->network }} {{ $winner->phone }} on {{ $winner->credited_at->format('D j M') }}. Enjoy the data.</p>
        @else
            @if($winner->claimed_at)
                <p>We received your details on {{ $winner->claimed_at->timezone('Africa/Lagos')->format('D j M, H:i') }}: {{ $winner->network }} {{ $winner->phone }}. Spotted a typo? Correct it below before we credit the data.</p>
            @endif
            <form method="POST" action="{{ route('griot.claim.store', $winner->code) }}" class="md-panel md-griot-claim">@csrf
                <label for="griot-phone">Your {{ config('griot_challenge.country') }} phone number</label>
                <input id="griot-phone" name="phone" type="tel" inputmode="tel" autocomplete="tel" required maxlength="32" placeholder="0803 123 4567" value="{{ old('phone', $winner->phone) }}">
                @error('phone')<p class="md-flash-error" role="alert">{{ $message }}</p>@enderror
                <label for="griot-network">Your network</label>
                <select id="griot-network" name="network" required>
                    <option value="" disabled @selected(!old('network', $winner->network))>Choose your network</option>
                    @foreach($networks as $n)<option value="{{ $n }}" @selected(old('network', $winner->network) === $n)>{{ $n }}</option>@endforeach
                </select>
                @error('network')<p class="md-flash-error" role="alert">{{ $message }}</p>@enderror
                <button class="md-primary" type="submit">{{ $winner->claimed_at ? 'Update my details' : 'Claim my data' }}</button>
                <p><small>We credit the data by hand, usually within a day. We never ask for a PIN or a password.</small></p>
            </form>
        @endif
    </section>

    <p class="md-griot-fine"><a href="{{ route('griot.challenge') }}">Back to Beat the Griot</a></p>
</div></section>
@endsection
