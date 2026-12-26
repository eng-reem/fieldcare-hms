<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

/** User preference, then session, then browser language, then English. */
class SetLocale
{
    public function handle(Request $request, Closure $next)
    {
        $locale = $request->user()?->locale ?? session('locale') ?? $request->getPreferredLanguage(['en', 'ar']);
        app()->setLocale(in_array($locale, ['ar', 'en'], true) ? $locale : 'en');

        return $next($request);
    }
}
