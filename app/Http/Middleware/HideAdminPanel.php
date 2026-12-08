<?php

namespace App\Http\Middleware;

use Closure;
use Filament\Facades\Filament;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Answers 404 to signed-in people who cannot use the admin panel, so its existence is not revealed
 * (Filament alone would answer 403). Guests pass: they are sent to the site login.
 */
class HideAdminPanel
{
    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = Auth::guard('web')->user();

        if ($user && ! $user->canAccessPanel(Filament::getCurrentPanel())) {
            abort(404);
        }

        return $next($request);
    }
}
