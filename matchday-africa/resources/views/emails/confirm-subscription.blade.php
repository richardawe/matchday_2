@extends('layouts.public')
@section('meta_title', 'Confirm your email | Matchday Africa')
@section('meta_robots', 'noindex, nofollow')
@section('content')
<section class="md-phase"><div class="md-wrap md-narrow">
    <p class="md-eyebrow">EMAIL UPDATES</p>
    @if($state === 'confirmed')
        <h1>You're in.</h1>
        <p class="md-lead">Weekend fixtures land on Friday, results on Monday. Every email has an unsubscribe link.</p>
        <a class="md-primary" href="{{ route('home') }}">Back to Matchday Africa</a>
    @elseif($state === 'ask')
        <h1>Confirm your email.</h1>
        <p class="md-lead">Press the button to get the weekend fixtures on Friday and the results on Monday.</p>
        <form method="POST" action="{{ route('subscribe.confirm.store', $token) }}">
            @csrf
            <button type="submit" class="md-primary">Confirm my email</button>
        </form>
    @else
        <h1>This link has expired.</h1>
        <p class="md-lead">Nothing has been changed.</p>
        <a class="md-primary" href="{{ route('home') }}">Back to Matchday Africa</a>
    @endif
</div></section>
@endsection
