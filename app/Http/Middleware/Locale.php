<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class Locale
{
    public function handle(Request $r, Closure $next)
    {
        $locale = $r->header('X-Locale') ?: $r->getPreferredLanguage(['fr', 'en']) ?: 'fr';
        app()->setLocale(in_array($locale, ['fr', 'en'], true) ? $locale : 'fr');
        $response = $next($r);
        $response->headers->set('Content-Language', app()->getLocale());

        return $response;
    }
}
