@extends('layouts.public')
@section('meta_title', 'African Warriors, coming soon | Matchday Africa')
@section('meta_description', 'A 54-card deck of African warriors and rulers, from Sundiata Keita to Queen Njinga, each rated for leadership, strategy and courage. Leave your email to hear when it is ready.')
@if($cards->isNotEmpty())@section('meta_image', asset($cards->first()['image']))@endif
@section('content')
<section class="md-warriors" aria-labelledby="warriors-title">
    <div class="md-wrap md-warriors-hero">
        <p class="md-warriors-kicker">Matchday Africa</p>
        <h1 id="warriors-title">African Warriors, coming soon</h1>
        <p class="md-warriors-intro">A deck of 54 cards: the warriors and rulers who led armies, built empires and held their ground across Africa.<br>
            Every card tells their story and rates them for leadership, strategy and courage.</p>
    </div>

    @if($cards->isNotEmpty())
        <div class="md-warriors-strip" role="region" aria-label="Cards from the deck (scroll sideways)" tabindex="0">
            <ul>
                @foreach($cards as $card)
                    <li class="md-warriors-item">
                        <figure>
                            <img src="{{ asset($card['image']) }}" alt="{{ $card['alt'] ?? $card['name'] }}"
                                 width="{{ $card['width'] ?? 719 }}" height="{{ $card['height'] ?? 1005 }}" decoding="async"
                                 @if($loop->first) fetchpriority="high" @else loading="lazy" @endif>
                            <figcaption><b>{{ $card['name'] }}</b>@if(!empty($card['rank'])) <span>{{ $card['rank'] }}</span>@endif</figcaption>
                        </figure>
                    </li>
                @endforeach
            </ul>
        </div>
    @endif

    <div class="md-wrap md-warriors-signup" id="warriors-signup">
        @if($signupOpen)
            <h2>Tell me when it's ready</h2>
            @if(session('warriors_signed_up'))
                <p class="md-warriors-done" role="status">{{ session('warriors_signed_up') }}</p>
            @else
                <form method="POST" action="{{ route('warriors.signup') }}" class="md-warriors-form">
                    @csrf
                    <label class="sr-only" for="warriors-email">Email address</label>
                    <input id="warriors-email" type="email" name="email" required maxlength="255" autocomplete="email" placeholder="Your email" value="{{ old('email') }}"
                           @error('email') aria-invalid="true" aria-describedby="warriors-email-error" @enderror>
                    <input type="text" name="website" tabindex="-1" autocomplete="off" class="md-hp" aria-hidden="true">
                    @include('partials.turnstile')
                    <button type="submit" class="md-primary">Tell me when it's ready</button>
                    @error('email')<span class="md-warriors-error" id="warriors-email-error" role="alert">{{ $message }}</span>@enderror
                </form>
                <p class="md-warriors-consent">We'll use your email only to tell you when the deck is ready.</p>
            @endif
        @else
            <p class="md-warriors-consent">Sign-up for news of the deck opens soon.</p>
        @endif
    </div>
</section>
@endsection
