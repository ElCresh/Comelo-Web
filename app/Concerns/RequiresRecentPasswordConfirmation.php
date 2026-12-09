<?php

namespace App\Concerns;

use Illuminate\Support\Facades\Date;
use Laravel\Fortify\Features;

/**
 * For the Livewire actions of the security page: the page asks for the password when it loads
 * (the password.confirm middleware), and each sensitive action asks again if that confirmation
 * has expired meanwhile, with the rule of Laravel's RequirePassword middleware.
 */
trait RequiresRecentPasswordConfirmation
{
    /**
     * True when the person must confirm the password first: they are sent to the confirmation
     * page, which brings them back to the security page, and the action must not run.
     */
    protected function passwordConfirmationExpired(): bool
    {
        if (! Features::optionEnabled(Features::twoFactorAuthentication(), 'confirmPassword')) {
            return false;
        }

        $timeout = config('auth.password_timeout') ?: 10800;

        if (Date::now()->unix() - session('auth.password_confirmed_at', 0) <= $timeout) {
            return false;
        }

        session()->put('url.intended', route('settings.security'));
        $this->redirect(route('password.confirm'));

        return true;
    }
}
