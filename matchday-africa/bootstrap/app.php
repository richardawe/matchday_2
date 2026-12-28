<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->validateCsrfTokens(except: ['stripe/webhook']);
        // Set by the page script (not Laravel), so it is read as is for analytics. The look preference
        // (md_style: classic or cartoon) is not secret either and stays plain.
        $middleware->encryptCookies(except: ['md_visitor', \App\Support\SiteStyle::COOKIE]);
        // Global: a request for a real file may not match a route, so the web group never runs.
        $middleware->prepend(\App\Http\Middleware\ServePublicFiles::class);
        // Gzip/Brotli for HTML (the host sends pages uncompressed), outside everything that changes the body.
        $middleware->prepend(\App\Http\Middleware\CompressResponse::class);
        // First of all: http → https and /index.php/<path> → /<path>, one 301.
        $middleware->prepend(\App\Http\Middleware\CanonicalUrl::class);
        // Before everything: the real visitor IP behind Cloudflare (only from Cloudflare peers, never spoofable).
        $middleware->prepend(\App\Http\Middleware\CloudflareClientIp::class);
        $middleware->web(append: [\App\Http\Middleware\CaptureAttribution::class, \App\Http\Middleware\SiteStylePreview::class, \App\Http\Middleware\PublicPageCache::class]);
        $middleware->alias([
            'admin' => \App\Http\Middleware\AdminMiddleware::class,
        ]);
        // Role checks before route-model binding: a page the agent may not open answers 403 for any id.
        $middleware->prependToPriorityList(\Illuminate\Routing\Middleware\SubstituteBindings::class, \App\Http\Middleware\AdminMiddleware::class);
        $middleware->prependToPriorityList(\Illuminate\Routing\Middleware\SubstituteBindings::class, \App\Http\Middleware\AgentApiToken::class);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
