{{-- Cloudflare Turnstile on public forms that email a typed address. Renders nothing until TURNSTILE_SITE_KEY is set. --}}
@if($turnstileKey = \App\Support\Turnstile::siteKey())
    <div class="cf-turnstile" data-sitekey="{{ $turnstileKey }}" data-size="flexible"></div>
    @once
        <script src="https://challenges.cloudflare.com/turnstile/v0/api.js" async defer></script>
    @endonce
@endif
