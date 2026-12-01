@extends('layouts.admin')
@section('title','African Warriors signups')
@section('header')
<div class="md-admin-heading"><div><p class="md-eyebrow">AFRICAN WARRIORS</p><h1>Deck signups.</h1><p>People who asked on <a href="{{ route('warriors') }}">/warriors</a> to hear when the deck is ready. Use these addresses only for that email.</p></div></div>
@endsection
@section('content')
<div class="md-xdesk md-signups">
 @if(!$ready)
  <p class="md-notice">The <code>warrior_signups</code> table does not exist yet: run <code>php artisan migrate --force</code>. Until then the page shows the cards without the form.</p>
 @else
  <p><b>{{ number_format($total) }}</b> {{ Str::plural('signup', $total) }}. <a class="md-primary" href="{{ route('admin.warriors.export') }}">Download CSV</a></p>
  @if($signups->isEmpty())<p>No signups yet.</p>@else
  <table class="md-signup-table"><thead><tr><th>Email</th><th>Signed up (Lagos)</th><th>Source</th><th>Campaign</th></tr></thead><tbody>
   @foreach($signups as $signup)
    <tr><td>{{ $signup->email }}</td><td>{{ $signup->created_at?->copy()->setTimezone('Africa/Lagos')->format('D j M Y H:i') }}</td>
     <td>{{ collect([$signup->utm_source, $signup->utm_medium])->filter()->join(' / ') ?: '—' }}</td><td>{{ $signup->utm_campaign ?: '—' }}</td></tr>
   @endforeach
  </tbody></table>
  {{ $signups->links() }}
  @endif
 @endif
</div>
@endsection
