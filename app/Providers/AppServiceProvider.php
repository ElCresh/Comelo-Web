<?php

namespace App\Providers;

use App\Domain\Contract\Contract;
use App\Domain\Contract\ContractValidator;
use App\Domain\Households\AcceptInvitation;
use App\Exceptions\CodedHttpException;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Events\Login;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(Contract::class);
        $this->app->singleton(ContractValidator::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();
        $this->configureApi();
        $this->configureInvitations();
    }

    /**
     * After a web sign-in, accepts the invitation whose link the person opened as a guest.
     */
    protected function configureInvitations(): void
    {
        Event::listen(function (Login $event): void {
            $token = request()->hasSession() ? request()->session()->pull('invitation_token') : null;

            if (! is_string($token)) {
                return;
            }

            try {
                app(AcceptInvitation::class)($event->user, $token);
            } catch (ModelNotFoundException|CodedHttpException) {
                // Expired, used, revoked, or already a member: signing in goes on regardless.
            }
        });
    }

    /**
     * Configure the API: unwrapped resources and named rate limiters.
     */
    protected function configureApi(): void
    {
        JsonResource::withoutWrapping();

        // Registration and sign-in, per IP.
        RateLimiter::for('auth', fn (Request $request) => Limit::perMinute(10)->by($request->ip()));

        // Invitation preview and acceptance, per IP.
        RateLimiter::for('invitations', fn (Request $request) => Limit::perMinute(20)->by($request->ip()));

        // Barcode lookups, per person.
        RateLimiter::for('barcodes', fn (Request $request) => Limit::perMinute(30)->by($this->rateLimitKey($request)));

        // The rest of the API, per person (per IP for public endpoints).
        RateLimiter::for('api', fn (Request $request) => Limit::perMinute(120)->by($this->rateLimitKey($request)));
    }

    private function rateLimitKey(Request $request): string
    {
        $user = $request->user();

        return $user === null ? 'ip:'.$request->ip() : 'user:'.$user->getAuthIdentifier();
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }
}
