<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Sets the language of the web pages: the saved locale of whoever is signed in, otherwise
 * Accept-Language ("it" or "en", default "en").
 */
class SetWebLocale
{
    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        App::setLocale(SetLocale::resolve(Auth::guard('web')->user()?->locale, $request));

        return $next($request);
    }
}
