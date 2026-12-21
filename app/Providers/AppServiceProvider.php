<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        RateLimiter::for('flow-auth', fn (Request $r) => [Limit::perMinute(15)->by('auth-ip:'.$r->ip()), Limit::perMinute(5)->by('auth-identity:'.$r->ip().':'.hash('sha256', strtolower((string) ($r->input('email') ?? $r->input('code') ?? $r->input('credential') ?? 'other'))))]);
        RateLimiter::for('flow-terminal', fn (Request $r) => Limit::perMinute(120)->by('terminal:'.$r->ip()));
        RateLimiter::for('flow-webhook', fn (Request $r) => Limit::perMinute(120)->by('hook:'.$r->ip()));
        RateLimiter::for('flow-contact', fn (Request $r) => Limit::perMinute(5)->by('contact:'.$r->ip()));
        RateLimiter::for('flow-mfa', fn (Request $r) => Limit::perMinute(10)->by('mfa:'.$r->ip()));
    }
}
