<?php

namespace App\Providers;

use App\Domain\Contract\Contract;
use App\Domain\Contract\ContractValidator;
use App\Http\Middleware\SetWebLocale;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Events\Login;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Events\ConnectionEstablished;
use Illuminate\Database\SQLiteConnection;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Livewire\Livewire;
use PDO;
use Pdo\Sqlite;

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
        $this->configureLivewire();
        $this->configureSqlite();
    }

    /**
     * SQLite's lower() folds only ASCII letters. Every SQLite connection (a request, a queue
     * worker, a reconnection) gets a Unicode lowercase function, used by the catalogue search;
     * MySQL and PostgreSQL fold Unicode with their own lower().
     */
    protected function configureSqlite(): void
    {
        Event::listen(function (ConnectionEstablished $event): void {
            if (! $event->connection instanceof SQLiteConnection) {
                return;
            }

            $pdo = $event->connection->getPdo();
            $lower = fn (?string $text): ?string => $text === null ? null : mb_strtolower($text);

            // PHP 8.4+ has the driver subclass; its predecessor is deprecated in 8.5.
            if ($pdo instanceof Sqlite) {
                $pdo->createFunction('lower_unicode', $lower, 1, Sqlite::DETERMINISTIC);
            } else {
                $pdo->sqliteCreateFunction('lower_unicode', $lower, 1, PDO::SQLITE_DETERMINISTIC);
            }
        });
    }

    /**
     * Component updates are separate requests: they apply the same language rule as the pages.
     */
    protected function configureLivewire(): void
    {
        Livewire::addPersistentMiddleware([SetWebLocale::class]);
    }

    /**
     * After a web sign-in, sends the person to the invitation page they opened as a guest, where
     * they confirm joining; signing in never joins a household by itself.
     */
    protected function configureInvitations(): void
    {
        Event::listen(function (Login $event): void {
            $session = request()->hasSession() ? request()->session() : null;
            $token = $session?->get('invitation_token');

            if (is_string($token)) {
                $session->put('url.intended', route('invite.show', ['token' => $token]));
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

        // Product searches by name, per person; Open Food Facts has its own instance limit.
        RateLimiter::for('product-search', fn (Request $request) => Limit::perMinute(10)->by($this->rateLimitKey($request)));

        // Barcodes typed in the web pages, per person, as for the API. Components resolve it
        // with the person; as a route middleware it receives the request.
        RateLimiter::for('web-barcodes', fn (Request|User $by) => Limit::perMinute(30)->by(
            $by instanceof User ? 'user:'.$by->getAuthIdentifier() : $this->rateLimitKey($by),
        ));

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
