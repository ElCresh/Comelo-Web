<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Sets the language of API messages: the person's saved locale when the request is
 * authenticated, otherwise Accept-Language ("it" or "en", default "en").
 */
class SetLocale
{
    /**
     * Supported locales; the first is the default.
     */
    public const LOCALES = ['en', 'it'];

    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        App::setLocale(self::forRequest($request));

        return $next($request);
    }

    public static function forRequest(Request $request): string
    {
        $locale = Auth::guard('sanctum')->user()?->locale;

        return in_array($locale, self::LOCALES, true) ? $locale : self::fromHeader($request);
    }

    /**
     * The supported locale preferred by Accept-Language, or the default.
     */
    public static function fromHeader(Request $request): string
    {
        $locale = $request->getPreferredLanguage(self::LOCALES);

        return in_array($locale, self::LOCALES, true) ? $locale : self::LOCALES[0];
    }
}
